<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CX_Promi_Product_Sync {
	
	public static function process_job($job) {
		global $wpdb;
		
		$queue_table = CX_Promi_DB::queue_table();
		$index_table = CX_Promi_DB::index_table();

		try {

			$index = $wpdb->get_row($wpdb->prepare(
				"SELECT * FROM $index_table WHERE sku=%s",
				$job->sku
			));

			if (!$index) {
				throw new Exception('Index not found');
			}

			if ($job->action === 'disable') {
				self::disable_product($job->sku);

				$wpdb->update($queue_table, ['status' => 'done'], ['id' => $job->id]);
				return 'disabled';
			}

			$response = wp_remote_get($index->json_url);

			if (is_wp_error($response)) {
				throw new Exception('HTTP request failed');
			}

			$json = wp_remote_retrieve_body($response);
			$data = json_decode($json, true);

			if (!$data) {
				throw new Exception('Invalid JSON');
			}

			self::sync_product($data);

			$wpdb->update($queue_table, ['status' => 'done'], ['id' => $job->id]);

			return 'synced';

		} catch (Exception $e) {

			// mark as failed instead of leaving stuck
			$wpdb->update(
				$queue_table,
				['status' => 'failed'],
				['id' => $job->id]
			);

			error_log('Promi Job Failed: ' . $e->getMessage());

			return 'failed';
		}
	}

    private static function sync_product($data){
        $parent_sku = $data['Sku'];
        $product_id = wc_get_product_id_by_sku($parent_sku);
		$attributes = array();
		$attr_objects = array();
		$is_variable = false;
		$updating = false;
		
		// Create or Retrieve
        if(!$product_id){
            $product = new WC_Product_Variable();
            $product->set_sku($parent_sku);
			$product->save();
			$product_id = $product->get_id();
			
			do_action('cx_promi_inserting_product', $product_id);
        } else {
            $product = wc_get_product($product_id);
			do_action('cx_promi_updating_product', $product_id);
			$updating = true;
        }

        $details = $data['ProductDetails']['de'] ?? [];
		$other_data = $data['NonLanguageDependedProductDetails'] ?? [];

		// Set basic insfo
        $product->set_name( sanitize_text_field( $details['Name'] ?? '' ) );
        $product->set_status('publish');
		
		if($updating === false){
			$product->set_description( wp_kses_post( $details['Description'] ?? '') );
			$product->set_short_description( wp_kses_post( $details['ShortDescription'] ?? '') );
		}
		
		// Prices
		$prices = $data['ProductPriceCountryBased']['DEU']['RecommendedSellingPrice'] ?? [];
		if(!empty($prices)){
			$product->set_regular_price( floatval($prices[array_key_last($prices)]['Price'] ?? 0) );
		}
		
		// Brands
		$brand = self::get_or_create_brand($other_data['Brand']);
		if($brand){
			wp_set_object_terms($product_id, [$brand->term_id], $brand->taxonomy, false);
		}
		
		// Categories
		if( isset($other_data['Category']) ){
			$category = self::get_category_by_key( $other_data['Category'] );
			if($category){
				$product->set_category_ids( array( $category->term_id ) );
			}
		}
		
		$product->save();
		
		// Check Child Products
		$children = $data['ChildProducts'] ?? [];
		if( is_array($children) ){
			if( count( $children ) > 0 ){
				$is_variable = true;
				
				// Collect Attributes from Child Products
				foreach($children as $variation){
					$atts = $variation['ProductDetails']['de']['ConfigurationFields'] ?? [];
					foreach($atts as $att){
						$value = $att['ConfigurationName'] === "Color" 
									? self::normalize_color_name($att['ConfigurationValue'])
									: sanitize_text_field($att['ConfigurationValue']);
						
						$attributes[$att['ConfigurationNameTranslated']][] = $value;
					}
				}
			}
		}
		
		$child_other_data = $children[0]['NonLanguageDependedProductDetails'] ?? [];
		self::apply_dimensions_and_weight($product, $other_data, $child_other_data);
		/*
		$weight = $other_data['Weight'] ?? $child_other_data['Weight'] ?? 0;
		$length = $other_data['DimensionsLength'] ?? $child_other_data['DimensionsLength'] ?? 0;
		$width  = $other_data['DimensionsWidth']  ?? $child_other_data['DimensionsWidth']  ?? 0;
		$height = $other_data['DimensionsHeight'] ?? $child_other_data['DimensionsHeight'] ?? 0;

		$product->set_weight((float) $weight);
		$product->set_length((float) $length);
		$product->set_width((float) $width);
		$product->set_height((float) $height);*/
		
		// 'Color' => ['Red', 'Blue']
		foreach( $attributes as $attr_label => $terms ){
			$slug = sanitize_title($attr_label); // 'color
			
			// Create Main attributes if not exists
			self::maybe_create_attribute($attr_label, $slug);

			// Add terms ['Red', 'Blue']
			wp_set_object_terms( $product_id, $terms, 'pa_'.$slug );
			if($slug == "farbe"){
				foreach($terms as $term){
					$t = get_term_by('name', $term, 'pa_'.$slug);
					if ( $t instanceof WP_Term ) {
						update_term_meta( $t->term_id, 'hex', self::get_hexcode($term) );
					}
				}
			}
			
			// Create product-specific attribute
			$attr_obj = new WC_Product_Attribute();
			$attr_obj->set_id( wc_attribute_taxonomy_id_by_name('pa_'.$slug) );
			$attr_obj->set_name('pa_'.$slug);
			$attr_obj->set_options($terms); // ['Red', 'Blue']
			$attr_obj->set_visible(true);
			$attr_obj->set_variation(true);
			
			// Collect attr objects
			$attr_objects[] = $attr_obj;
		}
		
		// Assign attributes to Product
		if( !empty($attr_objects) ){
			$product->set_attributes($attr_objects);
		}

        $product->save();
		
		// Add / Update global print options
		self::add_update_global_print_options($data['ImprintReferences']);
		
		// Handle Variations / Child products
        self::sync_variations($product_id, $data);
		
		// Sync Images
		CX_Promi_Image::sync_images($product_id, $data);
    }

	
	
	private static function sync_variations($parent_id, $data){
		$children = $data['ChildProducts'] ?? [];
        foreach($children as $child){

            $sku = $child['Sku'];
            $variation_id = wc_get_product_id_by_sku($sku);

            if(!$variation_id || $variation_id == 0){
                $variation = new WC_Product_Variation();
                $variation->set_parent_id($parent_id);
                $variation->set_sku($sku);
				$variation->save();
				$variation_id = $variation->get_id();
            } else {
                $variation = wc_get_product($variation_id);
            }

            $details = $child['ProductDetails']['de'];
			$other_data = $child['NonLanguageDependedProductDetails'] ?? [];
			
			self::apply_dimensions_and_weight($variation, $other_data);
			
			/*$variation->set_weight( $other_data['Weight'] ?? 0 );
			$variation->set_length( $other_data['DimensionsLength'] ?? 0 );
			$variation->set_width( $other_data['DimensionsWidth'] ?? 0 );
			$variation->set_height( $other_data['DimensionsHeight'] ?? 0 );*/
			
            $variation->set_status('publish');
			
			if(isset($child['ProductPriceCountryBased']['DEU']['RecommendedSellingPrice'])){
				$prices = $child['ProductPriceCountryBased']['DEU']['RecommendedSellingPrice'];
			}else{
				// Fallback added because some products have 'EURO' key many have 'DEU' price array key
				$prices = $child['ProductPriceCountryBased']['EURO']['RecommendedSellingPrice'];
			}
			
			if( !empty( $prices ) ){
				$variation->set_regular_price( floatval( $prices[array_key_last($prices)]['Price'] ?? 0 ) );
			}

            // Attributes
            $attributes = [];
            if(!empty($details['ConfigurationFields'])){
                foreach($details['ConfigurationFields'] as $attr){
					$taxonomy = 'pa_' . sanitize_title( $attr['ConfigurationNameTranslated'] );
					$value    = $taxonomy === "pa_farbe"
									? self::normalize_color_name( $attr['ConfigurationValue'] )
									: sanitize_text_field( $attr['ConfigurationValue'] );
					
					// Make sure term exists
					$term = get_term_by( 'name', $value, $taxonomy );

					if ( ! $term ) {
						$created = wp_insert_term( $value, $taxonomy );
						if ( ! is_wp_error($created) ) {
							$term = get_term( $created['term_id'], $taxonomy );
						}
					}

					if ( $term ) {
						$attributes[ $taxonomy ] = $term->slug;
						
						if($taxonomy === "pa_farbe"){
							update_term_meta( $term->term_id, 'hex', self::get_hexcode($value) );
						}
					}
                }
            }

            $variation->set_attributes($attributes);

            $variation->save();
			
			self::add_update_prices($parent_id, $variation_id, $prices);
			//self::add_update_printers($parent_id, $variation_id, $child);
			self::import_imprint_positions($parent_id, $variation_id, $data, $child['ImprintPositions']);
        }
		WC_Product_Variable::sync( $parent_id );
		wc_delete_product_transients( $parent_id );
    }

	
	
    private static function disable_product($sku){
        $id = wc_get_product_id_by_sku($sku);
        if($id){
            wp_update_post(['ID'=>$id,'post_status'=>'draft']);
			update_post_meta($id, 'cx_promi_disabled_product', 1);
        }
    }
	
	
	private static function add_update_prices($parent_id, $variation_id, $prices){
		if ( class_exists('CX_Tiered_Pricing') && method_exists('CX_Tiered_Pricing', 'replace_tiers') ){
			// Tiered Pricing
			$tiers = [];
			foreach ($prices as $row) {
				if ($row['OnRequest']) continue;
				$tiers[] = [
					'qty'   => max(1, (int) $row['Quantity'] ),
					'price' => (float) $row['Price'],
				];
			}
			CX_Tiered_Pricing::replace_tiers($parent_id, $variation_id, $tiers);
		}
	}
	
	
	private static function import_imprint_positions($product_id, $variation_id, $data, $imprint_positions) {
		$db = CX_Print::db();
		
		// ---------------------------------
		// 0. CLEAN OLD DATA (IMPORTANT)
		// ---------------------------------
		CX_Print::delete_positions_by_variation($variation_id);

		// ---------------------------------
		// 1. PREP: ImprintReferences map
		// ---------------------------------
		$references = $data['ImprintReferences'] ?? [];
		if (empty($references) || empty($imprint_positions)) {
			return;
		}

		// ---------------------------------
		// 2. LOOP POSITIONS
		// ---------------------------------

		foreach ($imprint_positions as $position) {
			// -----------------------------
			// A. CREATE POSITION
			// -----------------------------
			$code  = sanitize_key($position['PositionCode']);
			$label = $position['ImprintLocationTexts']['de']['Name']
				?? $code;
			
			$image_text = $code !== $label ? $code . " - " . $label : $code;

			// Optional: extract area
			$area = '';
			if (!empty($position['PositionInformation'])) {
				$w = $position['PositionInformation']['MaxWidth'] ?? '';
				$h = $position['PositionInformation']['MaxHeigth'] ?? '';
				$area = trim($w . ' x ' . $h);
			}else{
				$area = $position['UnstructuredInformation']['MaxPrintArea'] ?? '';
			}
			
			$print_image_url = $position['ImprintLocationTexts']['de']['Images'][0]['Url'] ?? "";
			$image_id = CX_Promi_Image::handle_other_image($print_image_url, $image_text, $product_id, $image_text );

			$position_id = CX_Print::add_position($product_id, [
				'variation_id'   => $variation_id,
				'position_code'  => $code,
				'position_label' => $label,
				'area'           => $area,
				'image'			 => is_wp_error($image_id) ? 0 : $image_id
			]);

			if (!$position_id) continue;


			// -----------------------------
			// B. LINK OPTIONS
			// -----------------------------

			$refs = $position['ImprintOptionsReferences'] ?? [];
			if (empty($refs)) continue;

			foreach ($refs as $hash => $ref_data) {

				// 1. Find in main references
				if (empty($references[$hash])) continue;

				$ref = $references[$hash];

				$sku = $ref['Sku'] ?? null;
				if (!$sku) continue;

				// 2. Find option_id by SKU
				$option_id = $db->get_var(
					$db->prepare(
						"SELECT id FROM " . CX_Print::table('options') . " WHERE sku = %s",
						$sku
					)
				);
				
				if (!$option_id){
					error_log("Promi Import: Print Option ID not found by SKU: ". $sku);
					continue;
				} 
				
				// 3. Create relation
				CX_Print::assign_option_to_position(
					$product_id,
					$variation_id,
					$position_id,
					$option_id
				);
			}
		}
	}
	
	
	/*private static function add_update_printers($parent_id, $variation_id, $child){
		// ===============================
		// Printer Data
		// ===============================
		if ( class_exists('CX_Printer') && !empty($child['ImprintPositions']) ) {

			foreach($child['ImprintPositions'] as $pos){

				$position_code = $pos['PositionCode'];
				$position_label = $pos['ImprintLocationTexts']['de']['Name'] ?? $position_code;
				$image_text = $position_code !== $position_label ? $position_code . " - " . $position_label : $position_code;
				
				$print_image_url = $pos['ImprintLocationTexts']['de']['Images'][0]['Url'] ?? "";
				
				$image_id = CX_Promi_Image::handle_other_image($print_image_url, $image_text, $parent_id, $image_text );
				$position = [
					'code'  => $position_code,
					'label' => $position_label,
					'image'	=> !is_wp_error($image_id) ? $image_id : 0,
					'area'	=> $pos['UnstructuredInformation']['MaxPrintArea'] ?? ""
				];

				$printers = [];

				foreach($pos['ImprintOptions'] as $opt){

					$printer = [
						'sku'    => $opt['Sku'],
						'name'   => $opt['ImprintTexts']['de']['Name'] ?? '',
						'colors' => intval($opt['PrintColor'] ?? 0),
						'prices' => [],
						'fees'   => []
					];

					// Unit price tiers
					$tiers = $opt['ProductPriceCountryBased']['DEU']['RecommendedSellingPrice'] ?? [];
					foreach($tiers as $t){
						if($t['OnRequest']) continue;

						$printer['prices'][] = [
							'qty'   => (int)$t['Quantity'],
							'price' => (float)$t['Price']
						];
					}

					// Fees
					foreach(($opt['ImprintCosts'] ?? []) as $fee){

						$fee_price = $fee['ProductPriceCountryBased']['DEU']['RecommendedSellingPrice'][0]['Price'] ?? 0;

						$printer['fees'][] = [
							'type'  => strtolower($fee['Texts']['de']['Name']) == 'einrichtungskosten' ? 'setup' : 'handling',
							'calc'  => strtolower($fee['CalculationType']) == 'unique' ? 'unique' : 'multiplied',
							'amount'=> (float)$fee_price
						];
					}

					$printers[] = $printer;
				}

				CX_Printer::store_printer($parent_id, $variation_id, $position, $printers);
			}
		}

	}*/
	
	
	private static function add_update_global_print_options($imprints) {
		if(!class_exists('CX_Print') || empty($imprints) || !is_array($imprints)){
			return;
		}
		error_log("Adding updating global print options");
		foreach ($imprints as $hash => $imprint) {
			// -----------------------------
			// 1. OPTION
			// -----------------------------

			$sku  = sanitize_text_field($imprint['Sku']);
			$name = $imprint['ImprintTexts']['de']['Name'] ?? $sku;
			
			error_log($sku);

			// Check if exists
			$existing = CX_Print::db()->get_var(
				CX_Print::db()->prepare(
					"SELECT id FROM " . CX_Print::table('options') . " WHERE sku = %s",
					$sku
				)
			);

			if ($existing) {
				$option_id = $existing;

				CX_Print::update_option($option_id, [
					'name' => $name
				]);
				error_log("Existing: " . $option_id);
			} else {
				$option_id = CX_Print::add_option([
					'sku'  => $sku,
					'name' => $name
				]);
				error_log("Created: " . $option_id);
			}

			if (!$option_id) continue;


			// -----------------------------
			// 2. PRICES (RESET + INSERT)
			// -----------------------------

			CX_Print::db()->delete(
				CX_Print::table('prices'),
				['print_option_id' => $option_id]
			);

			$prices = $imprint['ProductPriceCountryBased']['DEU']['RecommendedSellingPrice'] ?? $imprint['ProductPriceCountryBased']['EURO']['RecommendedSellingPrice'];

			foreach ($prices as $tier) {

				if (!empty($tier['OnRequest'])) continue;

				CX_Print::add_price(
					$option_id,
					intval($tier['Quantity']),
					floatval($tier['Price'])
				);
			}

			// -----------------------------
			// 3. FEES (RESET + INSERT)
			// -----------------------------

			CX_Print::db()->delete(
				CX_Print::table('fees'),
				['print_option_id' => $option_id]
			);

			$costs = $imprint['ImprintCosts'] ?? [];

			foreach ($costs as $cost) {

				$label = strtolower($cost['Texts']['de']['Name'] ?? '');

				// Detect type
				if (strpos($label, 'einrichtung') !== false) {
					$type = 'setup';
				} elseif (strpos($label, 'handling') !== false) {
					$type = 'handling';
				} else {
					continue; // skip unknown
				}

				// Calculation type
				$calc = strtolower($cost['CalculationType']) === 'multiplied'
					? 'multiplied'
					: 'unique';

				// Price
				$cost_price = $cost['ProductPriceCountryBased']['DEU'] ?? $cost['ProductPriceCountryBased']['EURO'];
				$fee_price = $cost_price['RecommendedSellingPrice'][0]['Price'] ?? null;
				$on_request = $cost_price['RecommendedSellingPrice'][0]['OnRequest'] ?? false;

				if ($on_request || $fee_price === null) continue;

				CX_Print::add_fee(
					$option_id,
					$type,
					$calc,
					floatval($fee_price)
				);
			}
		}
	}
	
	
	private static function maybe_create_attribute( $name, $slug ) {

		if ( ! taxonomy_exists( 'pa_' . $slug ) ) {

			$attr_id = wc_create_attribute([
				'name' => $name,
				'slug' => $slug,
				'type' => 'select',
				'order_by' => 'menu_order',
				'has_archives' => false,
			]);

			if ( is_wp_error( $attr_id ) ) return;

			register_taxonomy(
				'pa_' . $slug,
				['product'],
				[
					'hierarchical' => false,
					'show_ui' => false,
					'query_var' => true,
					'rewrite' => false,
				]
			);
		}
	}
	
	
	public static function import_categories($csv_url) {

		if (empty($csv_url)) return new WP_Error('no_url', 'CSV URL missing');

		$response = wp_remote_get($csv_url, ['timeout' => 60]);

		if (is_wp_error($response)) return $response;

		$csv = wp_remote_retrieve_body($response);
		if (!$csv) return new WP_Error('empty_csv', 'CSV is empty');

		//$lines = array_map('str_getcsv', explode("\n", $csv), array_fill(0, 10000, ';'));
		$rows = explode("\n", (string) $csv);

		$rows = array_filter($rows, function($line) {
			return trim((string)$line) !== '';
		});

		$lines = array_map(function($line) {
			return str_getcsv((string)$line, ';');
		}, $rows);

		$header = array_map('trim', array_shift($lines));

		foreach ($lines as $row) {

			if (count($row) < 3) continue;

			$data = array_combine($header, $row);

			if (empty($data['DE'])) continue;

			$levels = array_map('trim', explode('/', $data['DE']));
			$parent_id = 0;

			foreach ($levels as $index => $name) {

				if (!$name) continue;

				$existing = term_exists($name, 'product_cat', $parent_id);

				if (!$existing) {
					$existing = wp_insert_term($name, 'product_cat', [
						'parent' => $parent_id,
						'slug'   => sanitize_title($name),
					]);
				}

				if (is_wp_error($existing)) break;

				$parent_id = $existing['term_id'];

				// Save icon only on the final level
				if ($index === array_key_last($levels)) {
					if (!empty($data['KEY'])) {
						update_term_meta($parent_id, 'cx_category_key', sanitize_text_field($data['KEY']));
					}
					
					if(!empty($data['ICON'])){
						update_term_meta($parent_id, 'cx_category_icon', sanitize_text_field($data['ICON']));
					}
					
					$attachment_id = CX_Promi_Image::handle_other_image($data['IMAGE'], $name, '', $name);
					if (!is_wp_error($attachment_id)) {
						update_term_meta($parent_id, 'thumbnail_id', $attachment_id);
					}
				}
			}
		}

		return true;
	}


	public static function get_category_by_key($key) {

		$terms = get_terms([
			'taxonomy'   => 'product_cat',
			'hide_empty' => false,
			'meta_query' => [
				[
					'key'   => 'cx_category_key',
					'value' => $key,
				],
			],
			'number' => 1,
		]);

		if (is_wp_error($terms) || empty($terms)) {
			return false;
		}

		return $terms[0];
	}

	
	public static function get_or_create_brand($brand_name, $taxonomy = 'product_brand') {

		$term = term_exists($brand_name, $taxonomy);

		if (!$term) {
			$term = wp_insert_term($brand_name, $taxonomy, [
				'slug' => sanitize_title($brand_name),
			]);
		}

		if (is_wp_error($term)) return false;

		return get_term($term['term_id'], $taxonomy);
	}

	
	
	private static function apply_dimensions_and_weight( $product, array $other_data = [], array $child_other_data = [] ) {

		// =========================
		// PRODUCT-LEVEL DATA
		// =========================

		$weight = self::resolve_value(
			$other_data['Weight'] ?? null,
			$child_other_data['Weight'] ?? null
		);

		$length = self::resolve_value(
			$other_data['DimensionsLength'] ?? null,
			$child_other_data['DimensionsLength'] ?? null
		);

		$width = self::resolve_value(
			$other_data['DimensionsWidth'] ?? null,
			$child_other_data['DimensionsWidth'] ?? null
		);

		$height = self::resolve_value(
			$other_data['DimensionsHeight'] ?? null,
			$child_other_data['DimensionsHeight'] ?? null
		);

		$depth = self::resolve_value(
			$other_data['DimensionsDepth'] ?? null,
			$child_other_data['DimensionsDepth'] ?? null
		);

		$diameter = self::resolve_value(
			$other_data['DimensionsDiameter'] ?? null,
			$child_other_data['DimensionsDiameter'] ?? null
		);

		// Fallback: depth → height
		if ($height <= 0 && $depth > 0) {
			$height = $depth;
		}

		// Fallback via diameter (ONLY if needed)
		if ($diameter > 0) {
			if ($length <= 0) $length = $diameter;
			if ($width  <= 0) $width  = $diameter;
		}

		// IMPORTANT: Weight in Promidata seems to be grams → convert to kg
		if ($weight > 0) {
			$weight = $weight / 1000;
		}

		$product->set_weight( $weight );
		$product->set_length( $length );
		$product->set_width(  $width );
		$product->set_height( $height );


		// =========================
		// CARTON-LEVEL DATA
		// =========================

		$product_id = $product->get_id();

		$carton_length = self::resolve_value(
			$other_data['OuterCartonLengthCM'] ?? null,
			$child_other_data['OuterCartonLengthCM'] ?? null
		);

		$carton_width = self::resolve_value(
			$other_data['OuterCartonWidthCM'] ?? null,
			$child_other_data['OuterCartonWidthCM'] ?? null
		);

		$carton_height = self::resolve_value(
			$other_data['OuterCartonHeightCM'] ?? null,
			$child_other_data['OuterCartonHeightCM'] ?? null
		);

		$carton_weight_gross = self::resolve_value(
			$other_data['OuterCartonWeightGrossKG'] ?? null,
			$child_other_data['OuterCartonWeightGrossKG'] ?? null
		);

		$carton_weight_net = self::resolve_value(
			$other_data['OuterCartonWeightNetKG'] ?? null,
			$child_other_data['OuterCartonWeightNetKG'] ?? null
		);

		$carton_qty = self::resolve_value(
			$other_data['OuterCartonQuantityPerCarton'] ?? null,
			$child_other_data['OuterCartonQuantityPerCarton'] ?? null
		);

		// Save as meta (only if valid)
		if ($carton_length > 0) {
			update_post_meta($product_id, '_outer_length', $carton_length);
		}

		if ($carton_width > 0) {
			update_post_meta($product_id, '_outer_width', $carton_width);
		}

		if ($carton_height > 0) {
			update_post_meta($product_id, '_outer_height', $carton_height);
		}

		if ($carton_weight_gross > 0) {
			update_post_meta($product_id, '_outer_weight_gross', $carton_weight_gross);
		}

		if ($carton_weight_net > 0) {
			update_post_meta($product_id, '_outer_weight_net', $carton_weight_net);
		}

		if ($carton_qty > 0) {
			update_post_meta($product_id, '_outer_qty', $carton_qty);
		}

		// Optional: store diameter separately (for shipping logic)
		if ($diameter > 0) {
			update_post_meta($product_id, '_diameter', $diameter);
		}
	}


	
	private static function resolve_value( $primary, $fallback, $default = 0 ) {
		if (is_numeric($primary) && (float) $primary > 0) {
			return (float) $primary;
		}
		if (is_numeric($fallback) && (float) $fallback > 0) {
			return (float) $fallback;
		}
		return (float) $default;
	}
	
	
	private static function normalize_color_name($input) {

		$input = trim($input);

		// Remove everything inside brackets
		$input = preg_replace('/\s*\(.*?\)/', '', $input);

		// Normalize
		$key = mb_strtolower(trim($input));

		if(str_contains($key, ",")){
			$key = trim(explode(",", $key)[0]);
		}
		if(str_contains($key, "/")){
			$key = trim(explode("/", $key)[0]);
		}
		
		return ucwords($key);
	}

	private static function get_hexcode($color){
		$color = strtolower($color);
		// Canonical color map
		$map = [
			// Basic colors
			'schwarz'        => '#000000',
			'weiß'           => '#FFFFFF',
			'navy blau'		 => '#000080',
			'navy-blau'		 => '#000080',
			'navyblau'		 => '#000080',
			'navy'			 => '#000080',
			'rot'            => '#FF0000',
			'grün'           => '#008000',
			'blau'           => '#0000FF',
			'gelb'           => '#FFFF00',
			'orange'         => '#FFA500',
			'lila'           => '#800080',
			'violett'        => '#8F00FF',
			'rosa'           => '#FFC0CB',
			'pink'           => '#FF69B4',
			'braun'          => '#8B4513',
			'grau'           => '#808080',
			'hellgrau'       => '#D3D3D3',
			'dunkelgrau'     => '#A9A9A9',
			'beige'          => '#F5F5DC',
			'türkis'         => '#40E0D0',
			'cyan'           => '#00FFFF',
			'magenta'        => '#FF00FF',
			'gold'           => '#FFD700',
			'silber'         => '#C0C0C0',

			// Extended / e-commerce friendly
			'dunkelblau'     => '#00008B',
			'hellblau'       => '#ADD8E6',
			'marineblau'     => '#000080',
			'königsblau'     => '#4169E1',
			'petrol'         => '#005F6A',
			'mint'           => '#98FF98',
			'oliv'           => '#808000',
			'olivgrün'       => '#6B8E23',
			'khaki'          => '#F0E68C',
			'bordeaux'       => '#800020',
			'weinrot'        => '#722F37',
			'koralle'        => '#FF7F50',
			'apricot'        => '#FBCEB1',
			'creme'          => '#FFFDD0',
			'anthrazit'      => '#303030',
			'elfenbein'      => '#FFFFF0',
			'sand'           => '#C2B280',
			'terrakotta'     => '#E2725B',
			'lachs'          => '#FA8072',
			'flieder'        => '#C8A2C8',

			// CSS standard colors
			'dunkelrot'      => '#8B0000',
			'feuerrot'       => '#B22222',
			'scharlachrot'   => '#DC143C',
			'indigo'         => '#4B0082',
			'mitternachtsblau'=> '#191970',
			'himmelblau'     => '#87CEEB',
			'stahlblau'      => '#4682B4',
			'waldgrün'       => '#228B22',
			'smaragdgrün'    => '#50C878',
			'limette'        => '#00FF00',
			'schokoladenbraun'=> '#D2691E',
			'peru'           => '#CD853F',
			'tomatenrot'     => '#FF6347',
			'orangerot'      => '#FF4500',
			'pflaume'        => '#DDA0DD',
			'lavendel'       => '#E6E6FA',
			'gainsboro'      => '#DCDCDC',
			'schiefergrau'   => '#708090'
		];
		
		return $map[$color] ?? null;
	}
	
}