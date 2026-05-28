<?php
if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class CX_Promi_IgnoreRules_Table extends WP_List_Table {

    public function __construct() {
        parent::__construct([
            'singular' => 'ignorerules_item',
            'plural'   => 'ignorerules_items',
            'ajax'     => false,
        ]);
    }

    public function get_columns() {
        return [
            'id'           => 'ID',
            'sku'          => 'SKU',
            'type'         => 'Type',
            'field_key'     => 'Field Key',
            'created_at'     => 'Created At',
        ];
    }

    public function get_sortable_columns() {
        return [
            'id'           => ['id', false],
            'sku'          => ['sku', false],
            'type'       => ['type', false],
            'created_at' => ['created_at', true],
        ];
    }

	public function prepare_items() {
		global $wpdb;

		$table = CX_Promi_DB::ignore_rules_table();

		$per_page     = 20;
		$current_page = $this->get_pagenum();
		$offset       = ($current_page - 1) * $per_page;

		// Inputs
		$search        = isset($_REQUEST['s']) ? sanitize_text_field($_REQUEST['s']) : '';

		// Build WHERE conditions safely
		$where  = [];
		$params = [];

		if (!empty($search)) {
			$where[]  = "sku LIKE %s";
			$params[] = '%' . $wpdb->esc_like($search) . '%';
		}

		$where_sql = '';
		if (!empty($where)) {
			$where_sql = 'WHERE ' . implode(' AND ', $where);
		}

		// Sorting
		$orderby = isset($_GET['orderby']) ? sanitize_text_field($_GET['orderby']) : 'last_attempt';
		$order   = isset($_GET['order']) ? strtoupper($_GET['order']) : 'DESC';

		$allowed_orderby = ['id', 'sku', 'type', 'created_at'];
		if (!in_array($orderby, $allowed_orderby, true)) {
			$orderby = 'created_at';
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
	
}