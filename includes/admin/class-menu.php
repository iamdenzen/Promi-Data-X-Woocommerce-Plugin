<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CX_Promi_Admin_Menu {

	public function __construct() {
		add_action('admin_menu', [$this, 'register']);
	}

	public function register() {

		add_menu_page(
			'CX Promi',
			'CX Promi',
			'manage_options',
			'cx-promi',
			['CX_Promi_Admin_Pages', 'dashboard'],
			'dashicons-admin-generic',
			10000
		);

		add_submenu_page(
			'cx-promi',
			'Index',
			'Index',
			'manage_options',
			'cx-promi-index',
			['CX_Promi_Admin_Pages', 'index']
		);
        
        add_submenu_page(
			'cx-promi',
			'Queue',
			'Queue',
			'manage_options',
			'cx-promi-queue',
			['CX_Promi_Admin_Pages', 'queue']
		);
		
		add_submenu_page(
			'cx-promi',
			'Ignore SKUs',
			'Ignore SKUs',
			'manage_options',
			'cx-promi-ignore_skus',
			['CX_Promi_Admin_Pages', 'ignore_skus']
		);
		
		add_submenu_page(
			'cx-promi',
			'Ignore Rules',
			'Ignore Rules',
			'manage_options',
			'cx-promi-ignore_rules',
			['CX_Promi_Admin_Pages', 'ignore_rules']
		);
	}
}