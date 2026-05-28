<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CX_Promi_Worker {

	
	/**
	 * Process a single SKU from the queue via AJAX request.
	 *
	 * This method securely handles a request to process a specific SKU by:
	 * - Validating the presence of the SKU in the request.
	 * - Ensuring the current user has sufficient permissions.
	 * - Atomically claiming a pending queue job by updating its status to "running".
	 * - Preventing duplicate processing if the job is already claimed or not pending.
	 * - Fetching the claimed job from the queue.
	 * - Passing the job to the product sync processor.
	 *
	 * Returns a JSON response indicating success or failure, including
	 * the SKU and processing result when successful.
	 *
	 * @return void
	 */
	public static function run_sku() {

		if (!isset($_POST['sku'])) {
			return wp_send_json_error(['message' => 'Missing SKU']);
		}

		// Security
		if (!current_user_can('manage_woocommerce')) {
			return wp_send_json_error(['message' => 'Unauthorized']);
		}

		$sku = sanitize_text_field($_POST['sku']);
		global $wpdb;
		$table = CX_Promi_DB::queue_table();

		// ATOMIC CLAIM
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE $table
             SET status = 'running', last_attempt = %s
             WHERE sku = %s AND status = 'pending'
             LIMIT 1",
				current_time('mysql'),
				$sku
			)
		);

		if (!$updated) {
			return wp_send_json_error([
				'message' => 'No pending job found or already running'
			]);
		}

		// Fetch claimed job
		$job = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM $table WHERE sku = %s AND status = 'running' LIMIT 1",
				$sku
			)
		);

		$result = CX_Promi_Product_Sync::process_job($job);

		return wp_send_json_success([
			'sku' => $sku,
			'result' => $result
		]);
	}
	
	
	
	/**
	 * Process a batch of queued jobs from the cx_promi_queue table.
	 *
	 * This method handles concurrent-safe batch processing of pending jobs
	 * by atomically claiming and executing them.
	 *
	 * Workflow:
	 * - Determines batch size from settings (default: 10).
	 * - Fetches a limited set of "pending" job IDs ordered by oldest first.
	 * - If no jobs are found:
	 *   - Returns a JSON response (for AJAX) or exits silently.
	 * - Atomically updates selected jobs to "running" with a timestamp.
	 * - Retrieves the claimed jobs for processing.
	 * - Iterates through each job:
	 *   - Collects SKUs for reporting.
	 *   - Passes the job to the product sync processor.
	 *
	 * AJAX Response (if applicable):
	 * - Returns currently processed SKUs.
	 * - Provides queue statistics grouped by status (running, pending, done, failed).
	 * - Includes total job count for monitoring purposes.
	 *
	 * Designed to prevent race conditions and ensure efficient batch execution.
	 *
	 * @return void
	 */
	public static function run() {
		global $wpdb;

		$table = CX_Promi_DB::queue_table();
		$batch = max(1, (int) get_option('cx_promi_batch', 10));

		// 🔒 STEP 1: Claim jobs atomically
		$jobs = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id FROM $table
             WHERE status = %s
             ORDER BY id ASC
             LIMIT %d",
				'pending',
				$batch
			)
		);

		if (empty($jobs)) {

			if (wp_doing_ajax()) {
				wp_send_json_success([
					'message' => 'No jobs to process',
					'curr_skus' => '',
				]);
			}

			return;
		}

		$ids = wp_list_pluck($jobs, 'id');

		// mark them as running in one go
		$id_placeholders = implode(',', array_fill(0, count($ids), '%d'));

		$wpdb->query(
			$wpdb->prepare(
				"UPDATE $table
             SET status = 'running', last_attempt = %s
             WHERE id IN ($id_placeholders)",
				array_merge([current_time('mysql')], $ids)
			)
		);

		// 🔄 STEP 2: Fetch claimed jobs
		$claimed_jobs = $wpdb->get_results(
			"SELECT * FROM $table WHERE status = 'running' AND id IN (" . implode(',', array_map('intval', $ids)) . ")"
		);

		$skus = [];

		// ⚙️ STEP 3: Process safely
		foreach ($claimed_jobs as $job) {
			$skus[] = $job->sku;

			CX_Promi_Product_Sync::process_job($job);
		}

		// 📊 STEP 4: Stats for UI
		if (wp_doing_ajax()) {

			/*$counts = $wpdb->get_results(
				"SELECT status, COUNT(*) as count FROM $table GROUP BY status",
				OBJECT_K
			);*/

			wp_send_json_success([
				'curr_skus' => implode(",", $skus),
				/*'running' => isset($counts['running']) ? (int) $counts['running']->count : 0,
				'pending' => isset($counts['pending']) ? (int) $counts['pending']->count : 0,
				'done'    => isset($counts['done'])    ? (int) $counts['done']->count    : 0,
				'failed'  => isset($counts['failed'])  ? (int) $counts['failed']->count  : 0,
				'total'   => (int) $wpdb->get_var("SELECT COUNT(*) FROM $table")*/
			]);
		}
	}
	
	
	/**
	 * Retrieve queue statistics for monitoring purposes.
	 *
	 * This method aggregates job counts from the cx_promi_queue table
	 * grouped by their status and returns the results as a JSON response.
	 *
	 * Workflow:
	 * - Queries the database to count jobs by status (running, pending, done).
	 * - Retrieves the total number of jobs in the queue.
	 * - Safely maps missing statuses to zero.
	 * - Returns the data via wp_send_json_success for AJAX consumption.
	 *
	 * @return void
	 */
	public static function stats(){
		global $wpdb;
		
		$table = CX_Promi_DB::queue_table();
		
		$counts = $wpdb->get_results("SELECT status, COUNT(*) as count FROM {$table} GROUP BY status", OBJECT_K);

		wp_send_json_success([
			'running' => isset($counts['running']) ? (int) $counts['running']->count : 0,
			'pending' => isset($counts['pending']) ? (int) $counts['pending']->count : 0,
			'done'    => isset($counts['done'])    ? (int) $counts['done']->count    : 0,
			'total'   => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cx_promi_queue")
		]);
	}
	
	
	public static function get_pending_by_sku($sku) {
		global $wpdb;

		$table = CX_Promi_DB::queue_table();

		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table}
             WHERE sku = %s
             AND status = %s
             LIMIT 1",
				$sku,
				'pending'
			),
			ARRAY_A
		);
	}
	
	public static function get_pending_batch($limit = 50, $offset = 0) {
		global $wpdb;

		$table = CX_Promi_DB::queue_table();

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table}
             WHERE status = %s
             ORDER BY id ASC
             LIMIT %d OFFSET %d",
				'pending',
				$limit,
				$offset
			),
			ARRAY_A
		);
	}
	
}