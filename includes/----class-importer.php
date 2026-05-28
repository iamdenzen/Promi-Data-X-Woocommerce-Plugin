<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CX_Promi_Importer {

    public static function run_import($feed_url){
        global $wpdb;

        $import_id = $wpdb->insert_id;
        $content = wp_remote_retrieve_body(wp_remote_get($feed_url));
        $lines = array_filter(explode("\n", $content));

        $wpdb->insert("{$wpdb->prefix}cx_promi_imports",[
            'started'=>current_time('mysql'),
            'total'=>count($lines),
            'processed'=>0,
            'status'=>'running'
        ]);

        foreach($lines as $line){
            [$url,$hash] = array_map('trim', explode('|',$line));

            $sku = basename($url,'.json');

            $row = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}cx_promi_products WHERE sku=%s",$sku
            ));

            if($row && $row->hash === $hash) continue;

            $json = wp_remote_retrieve_body(wp_remote_get($url));

            if($row){
                $wpdb->update("{$wpdb->prefix}cx_promi_products",[
                    'hash'=>$hash,
                    'json_url'=>$url,
                    'data'=>$json,
                    'last_sync'=>current_time('mysql')
                ],['sku'=>$sku]);
            } else {
                $wpdb->insert("{$wpdb->prefix}cx_promi_products",[
                    'sku'=>$sku,
                    'hash'=>$hash,
                    'json_url'=>$url,
                    'data'=>$json,
                    'last_sync'=>current_time('mysql')
                ]);
            }

            $wpdb->query("UPDATE {$wpdb->prefix}cx_promi_imports SET processed = processed + 1 WHERE status='running'");
        }

        $wpdb->update("{$wpdb->prefix}cx_promi_imports",[
            'finished'=>current_time('mysql'),
            'status'=>'completed'
        ],['status'=>'running']);
    }
}