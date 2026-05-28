<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CX_Promi_Admin_Pages {

	public static function dashboard() {
		include CX_PROMI_PATH . 'templates/admin/page-dashboard.php';
	}

	public static function index() {
		include CX_PROMI_PATH . 'templates/admin/page-index.php';
	}
    
    public static function queue() {
		include CX_PROMI_PATH . 'templates/admin/page-queue.php';
	}
	
	public static function ignore_skus() {
		include CX_PROMI_PATH . 'templates/admin/page-ignore_skus.php';
	}
	
	public static function ignore_rules() {
		include CX_PROMI_PATH . 'templates/admin/page-ignore_rules.php';
	}
	
	public static function render_queue_filters() {
		global $wpdb;

		$table = CX_Promi_DB::queue_table();

		// Current filters
		$current_action = isset($_GET['queue_action']) ? sanitize_text_field($_GET['queue_action']) : '';
		$current_status = isset($_GET['queue_status']) ? sanitize_text_field($_GET['queue_status']) : '';

		// Get counts for STATUS
		$status_counts = $wpdb->get_results("
			SELECT status, COUNT(*) as count
			FROM $table
			GROUP BY status
		", OBJECT_K);

		// Get counts for ACTION
		$action_counts = $wpdb->get_results("
			SELECT action, COUNT(*) as count
			FROM $table
			GROUP BY action
		", OBJECT_K);

		echo '<div class="cx-filters" style="margin:10px 0;">';

		// STATUS FILTERS
		echo '<strong>Status:</strong> ';

		$statuses = ['pending', 'done', 'running', 'failed'];

		foreach ($statuses as $status) {
			$count = isset($status_counts[$status]) ? $status_counts[$status]->count : 0;

			$url = add_query_arg([
				'queue_status' => $status,
			]);

			$active = $current_status === $status ? 'style="font-weight:bold;text-decoration:underline;"' : '';

			echo "<a $active href='$url'>$status ($count)</a> | ";
		}

		echo ' <a href="' . remove_query_arg('queue_status') . '">All</a>';

		echo '<br><br>';

		// ACTION FILTERS
		echo '<strong>Action:</strong> ';

		foreach ($action_counts as $action => $row) {

			$url = add_query_arg([
				'queue_action' => $action,
			]);

			$active = $current_action === $action ? 'style="font-weight:bold;text-decoration:underline;"' : '';

			echo "<a $active href='$url'>$action ({$row->count})</a> | ";
		}

		echo ' <a href="' . remove_query_arg('queue_action') . '">All</a>';

		echo '</div>';
	}
}