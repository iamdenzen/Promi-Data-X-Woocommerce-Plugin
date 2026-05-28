<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CX_Promi_DB {

	/**
	 * Get table names
	 */
	public static function index_table() {
		global $wpdb;
		return $wpdb->prefix . 'cx_promi_index';
	}

	public static function queue_table() {
		global $wpdb;
		return $wpdb->prefix . 'cx_promi_queue';
	}

	public static function ignore_skus_table() {
		global $wpdb;
		return $wpdb->prefix . 'cx_promi_ignore_skus';
	}

	public static function ignore_rules_table() {
		global $wpdb;
		return $wpdb->prefix . 'cx_promi_ignore_rules';
	}


	/**
	 * Install DB tables
	 */
	public static function install(){
		global $wpdb;
		$charset = $wpdb->get_charset_collate();

		$index_table = self::index_table();
		$queue_table = self::queue_table();
		$ignore_skus_table = self::ignore_skus_table();
		$ignore_rules_table = self::ignore_rules_table();

		$wpdb->query("CREATE TABLE {$index_table} (
			sku VARCHAR(100) PRIMARY KEY,
			hash CHAR(40),
			json_url TEXT,
			last_seen DATETIME
		) $charset");

		$wpdb->query("CREATE TABLE {$queue_table} (
			id BIGINT AUTO_INCREMENT PRIMARY KEY,
			sku VARCHAR(100),
			action VARCHAR(20),
			status VARCHAR(20) DEFAULT 'pending',
			last_attempt DATETIME,
			KEY sku_status_idx (sku, status)
		) $charset");

		$wpdb->query("CREATE TABLE {$ignore_skus_table} (
			sku VARCHAR(100) NOT NULL,
			reason TEXT NULL,
			created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (sku)
		) $charset");

		$wpdb->query("CREATE TABLE {$ignore_rules_table} (
			id BIGINT UNSIGNED AUTO_INCREMENT,
			sku VARCHAR(100) NULL,
			type VARCHAR(20) NOT NULL,
			field_key VARCHAR(100) NOT NULL,
			created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			UNIQUE KEY unique_rule (sku, type, field_key),
			KEY sku (sku),
			KEY type_key (type, field_key)
		) $charset");
	}
}