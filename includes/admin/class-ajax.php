<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CX_Promi_Admin_Ajax {

	public function __construct() {

		add_action('wp_ajax_cx_promi_config', ['CX_Promi_Admin_Settings', 'save']);

		add_action('wp_ajax_cx_promi_delete_all_products', ['CX_Promi_Product_Deleter', 'handle']);

		add_action('wp_ajax_cx_promi_index', ['CX_Promi_Indexer','run']);
		add_action('wp_ajax_cx_promi_recheck_queue', ['CX_Promi_Indexer','recheck_queue']);

		add_action('wp_ajax_cx_promi_run_worker', ['CX_Promi_Worker','run']);
		add_action('wp_ajax_cx_promi_fetch_queue', ['CX_Promi_Worker','stats']);

		add_action('wp_ajax_cx_promi_resume_cron', ['CX_Promi_Cron', 'resume']);
		add_action('wp_ajax_cx_promi_pause_cron', ['CX_Promi_Cron', 'pause']);
		
		add_action('wp_ajax_cx_promi_process_sku', ['CX_Promi_Worker', 'run_sku']);
		
		add_action('wp_ajax_cx_promi_add_ignore_rule', ['CX_Promi_Ignore', 'add_rule']);
		add_action('wp_ajax_cx_promi_add_ignore_sku', ['CX_Promi_Ignore', 'add_sku']);
		
	}
}