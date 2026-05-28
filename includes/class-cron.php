<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CX_Promi_Cron {

    public function __construct(){
        add_action('cx_promi_cron_index', ['CX_Promi_Indexer', 'run']);
        add_action('cx_promi_cron_worker', ['CX_Promi_Worker', 'run']);

        add_filter('cron_schedules', [$this, 'add_schedules']);
    }

    public function add_schedules($schedules){
        $schedules['every_5_minutes'] = [
            'interval' => 300,
            'display'  => 'Every 5 Minutes'
        ];

        return $schedules;
    }

    public static function activate(){
        if (!wp_next_scheduled('cx_promi_cron_index')) {
            wp_schedule_event(time(), 'daily', 'cx_promi_cron_index');
        }

        if (!wp_next_scheduled('cx_promi_cron_worker')) {
            wp_schedule_event(time(), 'every_5_minutes', 'cx_promi_cron_worker');
        }
    }

    public static function deactivate(){
        wp_clear_scheduled_hook('cx_promi_cron_index');
        wp_clear_scheduled_hook('cx_promi_cron_worker');
    }

    public static function pause(){
        update_option('cx_promi_pause_cron', true);
        self::deactivate();
    }

    public static function resume(){
        delete_option('cx_promi_pause_cron');
        self::activate(); // 🔥 important
    }
}