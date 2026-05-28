<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CX_Promi_Admin_Settings {

	public static function save() {

		$config = $_POST['config'];

		update_option('cx_promi_feed', sanitize_url($config['feed']));
		update_option('cx_promi_batch', intval($config['batch']));

		wp_send_json_success();
	}
}