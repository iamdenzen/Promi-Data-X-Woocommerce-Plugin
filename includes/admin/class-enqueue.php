<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CX_Promi_Admin_Enqueue{
	public function __construct() {
        add_action('admin_enqueue_scripts', [$this, 'enqueue']);
	}
    
    public function enqueue(){
    	wp_enqueue_script(
			'cx-promi',
			CX_PROMI_URL . 'assets/admin.js',
			['jquery'],
			filemtime(CX_PROMI_PATH . 'assets/admin.js'),
			true
		);
        wp_enqueue_style(
			'cx-promi',
			CX_PROMI_URL . 'assets/admin.css',
			[],
			filemtime(CX_PROMI_PATH . 'assets/admin.css')
		);
    }
}