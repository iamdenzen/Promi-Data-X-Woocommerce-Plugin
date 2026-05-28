<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CX_Promi_Product_Deleter {

	public static function handle() {

		if ( ! current_user_can('manage_options') ) {
			wp_send_json_error('Unauthorized');
		}

		$input_code  = sanitize_text_field($_POST['code']);
		$actual_code = get_transient('cx_delete_code');

		if ( $input_code !== $actual_code ) {
			wp_send_json_error('Invalid confirmation code');
		}

		$step = $_POST['step'] ?? 'products';
        $batch = 25;

		if ($step === 'products') {
			self::delete_products($batch);
		}

		if ($step === 'images') {
			self::delete_images($batch);
		}
	}

	private static function delete_products($batch) {
		$args = [
            'post_type'      => 'product',
            'post_status'    => 'any',
            'posts_per_page' => $batch,
            'fields'         => 'ids'
        ];

        $products = get_posts($args);

        if (empty($products)) {
            wp_send_json_success([
                'done'  => false,
                'next'  => 'images',
                'message' => 'Products deleted. Moving to images...'
            ]);
        }

        $deleted = 0;

        foreach ($products as $product_id) {
            wp_delete_post($product_id, true);
            $deleted++;
        }

        $remaining = wp_count_posts('product')->publish
            + wp_count_posts('product')->draft
            + wp_count_posts('product')->pending
            + wp_count_posts('product')->private;

        wp_send_json_success([
            'done'      => false,
            'step'      => 'products',
            'deleted'   => $deleted,
            'remaining' => $remaining,
            'next'      => 'products'
        ]);
	}

	private static function delete_images($batch) {
		$args = [
            'post_type'      => 'attachment',
            'post_status'    => 'inherit',
            'posts_per_page' => $batch,
            'fields'         => 'ids',
            'meta_query'     => [
                [
                    'key'     => '_promi_filename',
                    'compare' => 'EXISTS'
                ]
            ]
        ];

        $images = get_posts($args);

        if (empty($images)) {

            delete_transient('cx_delete_code');

            wp_send_json_success([
                'done'    => true,
                'message' => 'All products + images deleted successfully.'
            ]);
        }

        $deleted = 0;

        foreach ($images as $img_id) {
            wp_delete_attachment($img_id, true);
            $deleted++;
        }

        global $wpdb;
        $remaning_count = $wpdb->get_var("
            SELECT COUNT(p.ID)
            FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
            WHERE p.post_type = 'attachment'
            AND p.post_status = 'inherit'
            AND pm.meta_key = '_promi_filename'
        ");

        wp_send_json_success([
            'done'      => false,
            'remaining' => intval($remaning_count),
            'step'      => 'images',
            'deleted'   => $deleted,
            'next'      => 'images'
        ]);
	}
}