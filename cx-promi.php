<?php
/*
Plugin Name: CX Promi Data X Woo
Description: Promidata importer and sync engine for WooCommerce.
Version: 1.0
Author: Creatricx
*/

defined('ABSPATH') || exit;

define('CX_PROMI_PATH', plugin_dir_path(__FILE__));
define('CX_PROMI_URL', plugin_dir_url(__FILE__));

require_once CX_PROMI_PATH.'includes/class-db.php';
require_once CX_PROMI_PATH.'includes/class-ignore.php';
require_once CX_PROMI_PATH.'includes/class-admin.php';
require_once CX_PROMI_PATH.'includes/class-image.php';
require_once CX_PROMI_PATH.'includes/class-indexer.php';
require_once CX_PROMI_PATH.'includes/class-worker.php';
require_once CX_PROMI_PATH.'includes/class-cron.php';
require_once CX_PROMI_PATH.'includes/class-product-sync.php';


function cx_promi_init() {
	new CX_Promi_Admin(); // NOTE: need to implement static class on this and below classes
	new CX_Promi_Cron();
	new CX_Promi_Image();
}
add_action('plugins_loaded', 'cx_promi_init');


register_activation_hook(__FILE__, ['CX_Promi_DB','install']);

register_activation_hook(__FILE__, ['CX_Promi_Cron', 'activate']);
register_deactivation_hook(__FILE__, ['CX_Promi_Cron', 'deactivate']);