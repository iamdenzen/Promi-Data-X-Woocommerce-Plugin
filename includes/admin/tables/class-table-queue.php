<?php
if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class CX_Promi_Queue_Table extends WP_List_Table {

    public function __construct() {
        parent::__construct([
            'singular' => 'queue_item',
            'plural'   => 'queue_items',
            'ajax'     => false,
        ]);
    }

    public function get_columns() {
        return [
            'id'           => 'ID',
            'sku'          => 'SKU',
            'action'       => 'Action',
            'status'       => 'Status',
            'last_attempt' => 'Last Attempt',
			'run'		   => 'Run now'
        ];
    }

    public function get_sortable_columns() {
        return [
            'id'           => ['id', false],
            'sku'          => ['sku', false],
            'status'       => ['status', false],
            'last_attempt' => ['last_attempt', true],
        ];
    }

	public function prepare_items() {
		global $wpdb;

		$table = CX_Promi_DB::queue_table();

		$per_page     = 20;
		$current_page = $this->get_pagenum();
		$offset       = ($current_page - 1) * $per_page;

		// Inputs
		$search        = isset($_REQUEST['s']) ? sanitize_text_field($_REQUEST['s']) : '';
		$action_filter = isset($_GET['queue_action']) ? sanitize_text_field($_GET['queue_action']) : '';
		$status_filter = isset($_GET['queue_status']) ? sanitize_text_field($_GET['queue_status']) : '';

		// Build WHERE conditions safely
		$where  = [];
		$params = [];

		if (!empty($search)) {
			$where[]  = "sku LIKE %s";
			$params[] = '%' . $wpdb->esc_like($search) . '%';
		}

		if (!empty($action_filter)) {
			$where[]  = "action = %s";
			$params[] = $action_filter;
		}

		if (!empty($status_filter)) {
			$where[]  = "status = %s";
			$params[] = $status_filter;
		}

		$where_sql = '';
		if (!empty($where)) {
			$where_sql = 'WHERE ' . implode(' AND ', $where);
		}

		// Sorting
		$orderby = isset($_GET['orderby']) ? sanitize_text_field($_GET['orderby']) : 'last_attempt';
		$order   = isset($_GET['order']) ? strtoupper($_GET['order']) : 'DESC';

		$allowed_orderby = ['id', 'sku', 'status', 'last_attempt'];
		if (!in_array($orderby, $allowed_orderby, true)) {
			$orderby = 'last_attempt';
		}

		$order = ($order === 'ASC') ? 'ASC' : 'DESC';

		// Total items query
		$count_query = "SELECT COUNT(*) FROM $table $where_sql";

		if (!empty($params)) {
			$total_items = $wpdb->get_var(
				$wpdb->prepare($count_query, ...$params)
			);
		} else {
			$total_items = $wpdb->get_var($count_query);
		}

		// Data query
		$data_query = "
        SELECT * FROM $table
        $where_sql
        ORDER BY $orderby $order
        LIMIT %d OFFSET %d
    ";

		$data_params = $params;
		$data_params[] = $per_page;
		$data_params[] = $offset;

		$this->items = $wpdb->get_results(
			$wpdb->prepare($data_query, ...$data_params),
			ARRAY_A
		);

		// Column headers
		$this->_column_headers = [
			$this->get_columns(),
			[],
			$this->get_sortable_columns(),
		];

		// Pagination
		$this->set_pagination_args([
			'total_items' => (int) $total_items,
			'per_page'    => $per_page,
		]);
	}

    public function column_default($item, $column_name) {
        return esc_html($item[$column_name]);
    }
	
	public function column_run($item){
		$status = $item['status'];
		if($status !== "pending"){
			return "";
		}
		
		return sprintf(
			'<button class="button cx-run-sku" data-sku="%s">Run Now</button>',
			esc_attr($item['sku'])
		);
	}
}