<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CX_Promi_Admin_Meta_Box {

	public function __construct() {
		add_action('add_meta_boxes', [$this, 'register']);
	}

	public function register() {
		add_meta_box(
			'cx_promi_index_box',
			'Promi Index Data',
			[$this, 'render_index_metabox'],
			'product'
		);
	}

	public function render_index_metabox($post) {
		include CX_PROMI_PATH . 'templates/admin/metabox-product-index.php';
	}
}