<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CX_Promi_Ignore {

    private static $ignored_skus = null;
    private static $rules = null;

    /**
     * Load ignored SKUs into memory (cached)
     */
    private static function load_skus() {
        if (self::$ignored_skus !== null) return;

        global $wpdb;

        $table = CX_Promi_DB::ignore_skus_table();

        $rows = $wpdb->get_col("SELECT sku FROM $table");

        self::$ignored_skus = array_flip($rows); // faster lookup
    }

    /**
     * Load field rules into memory
     */
    private static function load_rules() {
        if (self::$rules !== null) return;

        global $wpdb;

        $table = CX_Promi_DB::ignore_rules_table();

        $rows = $wpdb->get_results("SELECT sku, type, field_key FROM $table", ARRAY_A);

        $rules = [
            'global' => [],
            'sku'    => []
        ];

        foreach ($rows as $row) {

            $sku  = $row['sku'];
            $type = $row['type'];
            $key  = $row['field_key'];

            if (empty($sku)) {
                $rules['global'][$type][$key] = true;
            } else {
                $rules['sku'][$sku][$type][$key] = true;
            }
        }

        self::$rules = $rules;
    }

    /**
     * Check if SKU is ignored completely
     */
    public static function is_ignored_sku($sku) {
        self::load_skus();
        return isset(self::$ignored_skus[$sku]);
    }

    /**
     * Check if a field should be ignored
     */
    public static function is_ignored_field($sku, $type, $key) {
        self::load_rules();

        // SKU-specific rule
        if (isset(self::$rules['sku'][$sku][$type][$key])) {
            return true;
        }

        // Global rule
        if (isset(self::$rules['global'][$type][$key])) {
            return true;
        }

        return false;
    }

    /**
     * Optional: clear cache (use after insert/update/delete)
     */
    public static function reset_cache() {
        self::$ignored_skus = null;
        self::$rules = null;
    }
	
	
	public static function add_rule(){

		if (!current_user_can('manage_options')) {
			wp_send_json_error('Unauthorized');
		}

		global $wpdb;

		$sku  = sanitize_text_field($_POST['sku'] ?? '');
		$type = sanitize_text_field($_POST['type'] ?? '');
		$key  = sanitize_text_field($_POST['field_key'] ?? '');

		if (!$type || !$key) {
			wp_send_json_error('Missing required fields');
		}

		$table = CX_Promi_DB::ignore_rules_table();
		
		$wpdb->insert($table, [
			'sku'       => $sku ?: null,
			'type'      => $type,
			'field_key' => $key,
			'created_at'=> current_time('mysql')
		]);

		CX_Promi_Ignore::reset_cache();

		wp_send_json_success();
	}
	
	
	public static function add_sku(){

		if (!current_user_can('manage_options')) {
			wp_send_json_error('Unauthorized');
		}

		global $wpdb;

		$sku    = sanitize_text_field($_POST['sku'] ?? '');
		$reason = sanitize_text_field($_POST['reason'] ?? '');

		if (!$sku) {
			wp_send_json_error('SKU required');
		}
		
		$table = CX_Promi_DB::ignore_skus_table();

		$wpdb->replace($table, [
			'sku'        => $sku,
			'reason'     => $reason,
			'created_at' => current_time('mysql')
		]);

		CX_Promi_Ignore::reset_cache();

		wp_send_json_success();
	}
}