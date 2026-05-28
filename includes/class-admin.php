<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CX_Promi_Admin {

	public function __construct() {
		$this->load_dependencies();
		$this->init_components();
	}

	private function load_dependencies() {
		require_once CX_PROMI_PATH . '/includes/admin/class-enqueue.php';
		require_once CX_PROMI_PATH . '/includes/admin/class-menu.php';
		require_once CX_PROMI_PATH . '/includes/admin/class-ajax.php';
		require_once CX_PROMI_PATH . '/includes/admin/class-pages.php';
		require_once CX_PROMI_PATH . '/includes/admin/class-meta-box.php';
		require_once CX_PROMI_PATH . '/includes/admin/class-settings.php';
		require_once CX_PROMI_PATH . '/includes/admin/class-product-deleter.php';
	}

	private function init_components() {
		new CX_Promi_Admin_Enqueue();
        new CX_Promi_Admin_Menu();
		new CX_Promi_Admin_Ajax();
		new CX_Promi_Admin_Meta_Box();
	}
	
}