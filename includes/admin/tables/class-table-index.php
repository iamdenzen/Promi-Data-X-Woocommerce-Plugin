<?php
if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class CX_Promi_Index_Table extends WP_List_Table {

    public function get_columns() {
        return [
            'sku'       => 'SKU',
			'product'   => 'Product',
            'hash'      => 'Hash',
            'json_url'  => 'JSON URL',
            'last_seen' => 'Last Seen',
			'is_ignored'=> 'Is Ignored?'
        ];
    }

	public function prepare_items() {
		global $wpdb;

		$per_page = 20;
		$current_page = $this->get_pagenum();

		$search = isset($_REQUEST['s'])
			? sanitize_text_field($_REQUEST['s'])
			: '';

		$table = CX_Promi_DB::index_table();

		$where = '';

		if ($search) {
			$where = $wpdb->prepare(
				"WHERE sku LIKE %s OR hash LIKE %s",
				"%$search%",
				"%$search%"
			);
		}

		$total_items = $wpdb->get_var(
			"SELECT COUNT(*) FROM $table $where"
		);

		$offset = ($current_page - 1) * $per_page;
		
		$orderby = isset($_GET['orderby']) ? sanitize_text_field($_GET['orderby']) : 'last_seen';
		$order   = isset($_GET['order']) ? sanitize_text_field($_GET['order']) : 'desc';

		// Whitelist allowed columns (IMPORTANT for security)
		$allowed_orderby = ['sku', 'last_seen'];

		if ( ! in_array($orderby, $allowed_orderby) ) {
			$orderby = 'last_seen';
		}

		$order = strtoupper($order) === 'ASC' ? 'ASC' : 'DESC';

		$this->items = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM $table
         $where
         ORDER BY $orderby $order
         LIMIT %d OFFSET %d",
				$per_page,
				$offset
			),
			ARRAY_A
		);

		// IMPORTANT
		$this->_column_headers = [
			$this->get_columns(),
			[],
			$this->get_sortable_columns()
		];

		$this->set_pagination_args([
			'total_items' => $total_items,
			'per_page'    => $per_page,
		]);
	}

	protected function get_sortable_columns() {
		return ['last_seen' => ['last_seen', true]];
	}
	
    public function column_default($item, $column_name) {
        return esc_html($item[$column_name]);
    }
	
	public function column_product($item) {

		if ( ! function_exists('wc_get_product_id_by_sku') ) {
			return 'WooCommerce not active';
		}

		$product_id = wc_get_product_id_by_sku($item['sku']);

		if ($product_id) {

			$edit_link = get_edit_post_link($product_id);

			/*return sprintf(
				'<a href="%s" target="_blank" class="button button-small">Edit Product</a>',
				esc_url($edit_link)
			);*/
			$product = wc_get_product($product_id);

			return sprintf(
				'<a href="%s" target="_blank"><strong>%s</strong></a><br>
     <a href="%s" class="button button-small">Edit</a>',
				esc_url(get_permalink($product_id)),
				esc_html($product->get_name()),
				esc_url(get_edit_post_link($product_id))
			);

		}

		return 'N/A';
	}
	
	public function column_is_ignored($item){
		if(CX_Promi_Ignore::is_ignored_sku($item['sku'])){
			return 'Yes';
		}
		
		return 'No';
	}
}