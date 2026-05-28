<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CX_Promi_Indexer {

	/**
	 * Retrieve a single record from the cx_promi_index table by SKU.
	 *
	 * This function queries the WordPress database for a row matching
	 * the provided SKU and returns the result as an associative array.
	 *
	 * @param string $sku The product SKU to search for.
	 *
	 * @return array|null Associative array of the row data if found,
	 *                    or null if no matching record exists.
	 */
	public static function get( $sku ) {
		global $wpdb;
		$table = CX_Promi_DB::index_table();
		
		$result = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE sku = %s LIMIT 1",
				$sku
			),
			ARRAY_A // return as associative array
		);
		return $result; // null if not found
	}
	
	
	/**
	 * Run the Promi indexing process.
	 *
	 * This method fetches the remote product feed, parses its contents,
	 * and synchronizes it with the local cx_promi_index table.
	 *
	 * Workflow:
	 * - Retrieves the feed URL from WordPress options and performs an HTTP request.
	 * - Validates the response and ensures the feed contains usable data.
	 * - Imports category data from the first line of the feed.
	 * - Applies a safety check to prevent processing unusually small feeds.
	 * - Parses remaining lines into a dataset of SKUs with associated hash and URL.
	 * - Fetches existing indexed records in bulk and maps them by SKU.
	 * - Iterates through feed data:
	 *   - Inserts new SKUs and queues them for creation.
	 *   - Updates changed SKUs (based on hash comparison) and queues updates.
	 *   - Refreshes last_seen timestamp for unchanged SKUs.
	 * - Detects SKUs missing from the current feed and queues them for disable.
	 *
	 * Logging is performed for error conditions such as failed requests,
	 * empty feeds, invalid data, or safety aborts.
	 *
	 * @return void
	 */
    public static function run() {
		global $wpdb;

		$index_table = CX_Promi_DB::index_table();

		$feed = get_option('cx_promi_feed');
		$response = wp_remote_get($feed);

		if (is_wp_error($response)) {
			error_log('Promi Indexer: Feed request failed');
			return;
		}

		$content = wp_remote_retrieve_body($response);
		if (empty($content)) {
			error_log('Promi Indexer: Empty feed');
			return;
		}

		$lines = array_filter(array_map('trim', explode("\n", $content)));

		if (empty($lines)) {
			error_log('Promi Indexer: No lines in feed');
			return;
		}

		// Import Categories
		CX_Promi_Product_Sync::import_categories($lines[0] ?? '');
		unset($lines[0]);

		// Safety: prevent accidental mass-disable
		if (count($lines) < 10) {
			error_log('Promi Indexer: Feed too small, aborting to avoid mass disable');
			return;
		}

		// Build feed dataset
		$feed_data = []; // sku => [hash, url]

		foreach ($lines as $line) {
			if (strpos($line, '|') === false) continue;

			[$url, $hash] = array_map('trim', explode('|', $line));
			$sku = basename($url, '.json');

			if (!$sku) continue;

			$feed_data[$sku] = [
				'hash' => $hash,
				'url'  => $url,
			];
		}

		if (empty($feed_data)) {
			error_log('Promi Indexer: No valid feed data');
			return;
		}

		$feed_skus = array_keys($feed_data);

		// Fetch existing index rows in one query
		$placeholders = implode(',', array_fill(0, count($feed_skus), '%s'));

		$existing_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM $index_table WHERE sku IN ($placeholders)",
				...$feed_skus
			),
			ARRAY_A
		);

		// Map existing rows by SKU
		$existing_map = [];
		foreach ($existing_rows as $row) {
			$existing_map[$row['sku']] = $row;
		}

		$seen = [];

		// Process feed items
		foreach ($feed_data as $sku => $data) {

			$seen[] = $sku;

			if (!isset($existing_map[$sku])) {

				// New SKU
				$wpdb->insert($index_table, [
					'sku'       => $sku,
					'hash'      => $data['hash'],
					'json_url'  => $data['url'],
					'last_seen' => current_time('mysql'),
				]);

				self::queue($sku, 'create');

			} else {

				$row = $existing_map[$sku];

				if ($row['hash'] !== $data['hash']) {

					// Updated
					$wpdb->update($index_table, [
						'hash'      => $data['hash'],
						'json_url'  => $data['url'],
						'last_seen' => current_time('mysql'),
					], ['sku' => $sku]);

					self::queue($sku, 'update');

				} else {

					// Unchanged
					$wpdb->update($index_table, [
						'last_seen' => current_time('mysql'),
					], ['sku' => $sku]);
				}
			}
		}

		// Detect missing SKUs (NOT in current feed)
		$existing_all_skus = $wpdb->get_col("SELECT sku FROM $index_table");

		$missing_skus = array_diff($existing_all_skus, $seen);

		foreach ($missing_skus as $sku) {
			self::queue($sku, 'disable');
		}
	}
	
	

	/**
	 * Queue a SKU for processing with a given action.
	 *
	 * This method ensures that a SKU is scheduled in the cx_promi_queue table
	 * for background processing while preventing duplicate or lower-priority jobs.
	 *
	 * Workflow:
	 * - Skips the SKU if it is marked as ignored.
	 * - Checks for an existing queue job with status "pending" or "running".
	 * - If no existing job is found, inserts a new queue record.
	 * - If a job exists, applies priority-based upgrade logic:
	 *   - "disable" > "create" > "update"
	 *   - Updates the existing job only if the new action has higher priority.
	 *
	 * @param string $sku    The product SKU to queue.
	 * @param string $action The action to perform (e.g., create, update, disable).
	 *
	 * @return void
	 */
	private static function queue($sku, $action){
		global $wpdb;

		// Check if is ignored then skip
		if (CX_Promi_Ignore::is_ignored_sku($sku)) {
			return;
		}
		
		$index_table = CX_Promi_DB::index_table();
		$queue_table = CX_Promi_DB::queue_table();
		
		$row = $wpdb->get_row($wpdb->prepare(
			"SELECT id, action FROM {$queue_table} 
         WHERE sku = %s 
         AND status IN ('pending','running')
         LIMIT 1",
			$sku
		));

		if (!$row) {
			// no job → insert
			$wpdb->insert($queue_table, [
				'sku'    => $sku,
				'action' => $action,
				'status' => 'pending'
			]);
		} else {
			// upgrade logic
			$priority = ['disable' => 3, 'create' => 2, 'update' => 1];

			if ($priority[$action] > $priority[$row->action]) {
				$wpdb->update(
					$queue_table,
					['action' => $action],
					['id' => $row->id]
				);
			}
		}
	}
	
	
	
	/**
	 * Recheck and maintain the integrity of the processing queue.
	 *
	 * This method performs housekeeping tasks on the cx_promi_queue table
	 * to ensure jobs are not stuck and can be retried when necessary.
	 *
	 * Workflow:
	 * - (Currently disabled) Previously included logic to revalidate 'done' jobs
	 *   in batches by checking if their corresponding WooCommerce SKUs still exist,
	 *   and resetting missing ones back to 'pending'. This is commented out because
	 *   'done' entries are retained for historical purposes across multiple actions.
	 *
	 * - Actively handles stalled jobs:
	 *   - գտ Identifies rows with status "running" that have not been updated
	 *     within the last hour.
	 *   - Resets their status back to "pending" so they can be retried.
	 *
	 * Logging is used to track execution and batch size.
	 *
	 * @return void
	 */
	public static function recheck_queue() {
		$batch_size = 500;
		error_log("Rechecking Queue: ".$batch_size);
		global $wpdb;

		$table = CX_Promi_DB::queue_table();
		$offset = 0;

		// Process 'done' rows in batches
		/*
		 * Commented - because 'done' entries are for history and they can belong to not only 'create' but also actions like 'update', 'disable' 
		 * 
		 * do {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, sku FROM $table WHERE status = %s LIMIT %d OFFSET %d",
					'done',
					$batch_size,
					$offset
				)
			);
			error_log("Checking rows. limit: ".$batch_size.", offset: ".$offset);

			if (empty($rows)) break;

			// Collect SKUs in this batch
			$skus = wp_list_pluck($rows, 'sku');

			// Query WooCommerce products in bulk
			$placeholders = implode(',', array_fill(0, count($skus), '%s'));
			$query = $wpdb->prepare(
				"SELECT meta_value FROM {$wpdb->prefix}postmeta WHERE meta_key='_sku' AND meta_value IN ($placeholders)",
				...$skus
			);
			$existing_skus = $wpdb->get_col($query);

			// Update rows whose SKU does NOT exist
			foreach ($rows as $row) {
				error_log("Checking SKU: {$row->sku}");
				if (!in_array($row->sku, $existing_skus)) {
					error_log("SKU missing, updating to pending: {$row->sku}");
					$wpdb->update(
						$table,
						['status' => 'pending'],
						['id' => $row->id],
						['%s'],
						['%d']
					);
				}
			}

			$offset += $batch_size;
		} while (count($rows) === $batch_size);*/

		// Handle 'running' rows older than 1 hour
		$one_hour_ago = date('Y-m-d H:i:s', strtotime('-1 hour', current_time('timestamp')));
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE $table SET status = %s WHERE status = %s AND last_attempt <= %s",
				'failed',
				'running',
				$one_hour_ago
			)
		);
	}

}