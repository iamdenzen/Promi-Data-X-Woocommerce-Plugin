<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class CX_Promi_Image {
	
	public function __construct(){
		$this->init_hooks();
	}
	
	private function init_hooks(){
		/*
		 * Image related WP Hooks
		 * 
		 * */

		add_filter('wp_editor_set_quality', function() {
			return 82;
		});
		add_filter('jpeg_quality', function() {
			return 82;
		});
		add_filter('image_editor_output_format', function($formats) {
			$formats['image/jpeg'] = 'image/webp';
			return $formats;
		});
		add_action('restrict_manage_posts', function ($post_type) {
			if ($post_type !== 'attachment') {
				return;
			}

			$selected = isset($_GET['promi_filter']) ? $_GET['promi_filter'] : '';
			?>
			<select name="promi_filter">
				<option value="">All Media</option>
				<option value="promi" <?php selected($selected, 'promi'); ?>>Imported (Promi)</option>
				<option value="manual" <?php selected($selected, 'manual'); ?>>Manual Uploads</option>
			</select>
			<?php
		});

		add_action('pre_get_posts', function ($query) {
			global $pagenow;
			if (!is_admin() || $pagenow !== 'upload.php') {
				return;
			}
			if (!isset($_GET['promi_filter']) || $_GET['promi_filter'] === '') {
				return;
			}
			$filter = $_GET['promi_filter'];
			if ($filter === 'promi') {
				// Attachments WITH _promi_filename
				$query->set('meta_query', [
					[
						'key'     => '_promi_filename',
						'compare' => 'EXISTS',
					]
				]);
			} elseif ($filter === 'manual') {
				// Attachments WITHOUT _promi_filename
				$query->set('meta_query', [
					[
						'key'     => '_promi_filename',
						'compare' => 'NOT EXISTS',
					]
				]);
			}
		});

		add_filter('ajax_query_attachments_args', function ($args) {
			if (!isset($_REQUEST['promi_filter']) || $_REQUEST['promi_filter'] === '') {
				return $args;
			}
			if ($_REQUEST['promi_filter'] === 'promi') {
				$args['meta_query'] = [
					[
						'key'     => '_promi_filename',
						'compare' => 'EXISTS',
					]
				];
			} elseif ($_REQUEST['promi_filter'] === 'manual') {
				$args['meta_query'] = [
					[
						'key'     => '_promi_filename',
						'compare' => 'NOT EXISTS',
					]
				];
			}
			return $args;
		});
	}

    /**
	 * Synchronizes product and variation images in WooCommerce.
	 *
	 * This function:
	 * 1. Builds an image map from the provided product data.
	 * 2. Ensures all images exist in the media library (creates or retrieves attachments).
	 * 3. Assigns images to the parent product:
	 *    - Sets the first image as the featured image (thumbnail)
	 *    - Assigns the rest as the product gallery
	 * 4. Assigns images to each variation (by SKU):
	 *    - Sets the first image as the variation thumbnail
	 *    - Assigns remaining images as the variation gallery
	 *
	 * Key behaviors:
	 * - Prevents duplicate uploads by reusing existing images via `get_or_create_image`
	 * - Matches variations using SKU via WooCommerce lookup
	 * - Maintains correct image ordering (first = main, rest = gallery)
	 *
	 * @param int   $parent_id The WooCommerce parent product ID
	 * @param array $data      Product data containing variations and image details
	 *
	 * @return void
	 */
	public static function sync_images($parent_id, $data){

		$parent_title = get_the_title($parent_id);

        $map = self::build_image_map($data);

        $attachments = [];

		foreach($map['all'] as $filename => $img){
			$attachments[$filename] = self::get_or_create_image(
				$filename,
				$img['url'],
				$img['desc'],
				$parent_id,
				$parent_title
			);
		}

        // Assign parent gallery
        $gallery = array_values($attachments);
        set_post_thumbnail($parent_id, array_shift($gallery));
        update_post_meta($parent_id, '_product_image_gallery', implode(',', $gallery));

        // Assign variation images
        foreach($map['variations'] as $sku => $files){
            $variation_id = wc_get_product_id_by_sku($sku);
            if(!$variation_id) continue;

            $main = $attachments[array_shift($files)];
            set_post_thumbnail($variation_id, $main);

            $gallery_ids = [];
            foreach($files as $file){
                $gallery_ids[] = $attachments[$file];
            }

            update_post_meta($variation_id, '_product_image_gallery', implode(',', $gallery_ids));
        }
    }

	
	
	/**
	 * Builds a structured image map from product variation data.
	 *
	 * This function processes child products and extracts both main and gallery
	 * images for each SKU. It creates:
	 *
	 * 1. A global image collection (`all`) indexed by image file name, containing:
	 *    - url  : Image URL
	 *    - desc : Optional image description
	 *
	 * 2. A variation-specific mapping (`variations`) where each SKU maps to
	 *    an array of associated image file names (main + gallery).
	 *
	 * This ensures:
	 * - No duplicate image entries in the global collection (keyed by FileName)
	 * - Easy lookup of images per SKU
	 *
	 * @param array $data Product data containing ChildProducts and their details
	 *
	 * @return array{
	 *     all: array<string, array{url: string, desc: string}>,
	 *     variations: array<string, string[]>
	 * }
	 */
    private static function build_image_map($data){

        $all = [];
        $variations = [];

		// Loop through variations
        foreach($data['ChildProducts'] as $child){

            $sku = $child['Sku'];

            // Main image
            $main = $child['ProductDetails']['de']['Image'] ?? '';
			if(!empty($main)){
				
				// Collecting all images
				$all[$main['FileName']] = [
					'url'  => $main['Url'],
					'desc' => $main['Description'] ?? ''
				];
				
				// Collecting main image under sku
				$variations[$sku][] = $main['FileName'];
			}

            // Gallery images
            foreach($child['ProductDetails']['de']['MediaGalleryImages'] as $img){
				
				// Collecting all images
				$all[$img['FileName']] = [
					'url'  => $img['Url'],
					'desc' => $img['Description'] ?? ''
				];
				
				// Collecting gallery images under sku
                $variations[$sku][] = $img['FileName'];
            }
        }

        return ['all'=>$all, 'variations'=>$variations];
    }

	
	
	/**
	 * Handles importing of an external image with validation.
	 *
	 * This function:
	 * 1. Validates and sanitizes the provided remote URL
	 * 2. Extracts and sanitizes the filename from the URL path
	 * 3. Verifies that the file extension is an allowed image type
	 * 4. If valid:
	 *    - Delegates to `get_or_create_image()` to fetch or reuse the image
	 * 5. If invalid:
	 *    - Returns a WP_Error for unsupported formats or empty input
	 *
	 * Allowed formats: jpg, jpeg, png, webp, gif
	 *
	 * Key behaviors:
	 * - Prevents unsupported file types from being processed
	 * - Reuses existing images when possible (deduplication by filename)
	 * - Provides clear error handling using WP_Error
	 *
	 * @param string $remote_url   External image URL
	 * @param string $desc         Optional image description
	 * @param int    $parent_id    Parent post ID (currently unused in this call)
	 * @param string $parent_title Parent title for metadata fallback
	 *
	 * @return int|WP_Error Attachment ID on success, or WP_Error on failure
	 */
	public static function handle_other_image($remote_url, $desc = "", $parent_id = 0, $parent_title = ""){
		if (!empty($remote_url)) {
			$url = esc_url_raw($remote_url);

			$path = wp_parse_url($url, PHP_URL_PATH);
			$filename = sanitize_file_name(basename($path));

			// Allow only images
			$allowed_ext = ['jpg','jpeg','png','webp','gif'];
			$ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

			if (in_array($ext, $allowed_ext, true)) {
				$attachment_id = self::get_or_create_image(
					$filename,
					$url,
					$desc,
					$parent_id,
					$parent_title
				);
				return $attachment_id;
			}else{
				return new WP_Error('invalid_image', 'This image format is not allowed');
			}
		}else{
			return new WP_Error('empty_url', 'empty string provided instead of a remote URL');
		}
	}
	
	
	
	/**
	 * Retrieves an existing image attachment by filename or downloads and creates it.
	 *
	 * This function:
	 * 1. Attempts to find an existing media attachment using a custom filename lookup.
	 *    - If found, updates its metadata (description, title) and returns the attachment ID.
	 * 2. If not found:
	 *    - Downloads the image from the provided URL to a temporary location
	 *    - Sideloads it into the WordPress media library and attaches it to the parent post
	 *    - Stores the original filename in custom meta (`_promi_filename`)
	 *    - Updates metadata (description, parent title)
	 *
	 * Key behaviors:
	 * - Prevents duplicate uploads by reusing images based on filename
	 * - Gracefully handles download or upload failures (returns 0)
	 * - Associates uploaded images with a parent product if provided
	 *
	 * @param string     $filename      Image file name (used for deduplication)
	 * @param string     $url           Source URL of the image
	 * @param string     $desc          Image description (optional)
	 * @param int|string $parent_id     Parent post ID to attach the image to (optional)
	 * @param string     $parent_title  Parent product title for metadata (optional)
	 *
	 * @return int Attachment ID on success, 0 on failure
	 */
	private static function get_or_create_image($filename, $url, $desc, $parent_id = "", $parent_title = ""){

		$existing = self::find_by_filename($filename);
		if($existing){
			self::update_meta($existing, $desc, $parent_title);
			return $existing;
		}

		$tmp = download_url($url);
		if(is_wp_error($tmp)) return 0;
		
		// normalize image BEFORE sideload
		$tmp = self::normalize_image($tmp);

		$file = ['name'=>$filename,'tmp_name'=>$tmp];

		$id = media_handle_sideload($file, $parent_id);
		if(is_wp_error($id)) return 0;

		update_post_meta($id, '_promi_filename', $filename);

		self::update_meta($id, $desc, $parent_title);

		return $id;
	}
	
	
	
	/**
	 * Normalizes and optimizes an image file using Imagick.
	 *
	 * This function enhances image consistency and performance by applying
	 * a series of transformations, if the Imagick extension is available.
	 * If not, or if processing fails, the original file is returned unchanged.
	 *
	 * Processing steps:
	 * 1. Orientation Reset
	 *    - Forces a standard orientation (top-left) to avoid rotation issues
	 *
	 * 2. Resize (Performance Optimization)
	 *    - Scales down large images so neither width nor height exceeds 1600px
	 *    - Maintains aspect ratio
	 *
	 * 3. Extreme Aspect Ratio Handling
	 *    - Detects very wide/tall images (ratio > 2.5)
	 *    - Places them centered on a square white canvas to improve display consistency
	 *
	 * 4. Compression
	 *    - Converts image to JPEG format
	 *    - Applies lossy compression (quality: 82)
	 *    - Strips metadata to reduce file size
	 *
	 * 5. Sharpening
	 *    - Applies slight sharpening to preserve perceived clarity after compression
	 *
	 * 6. Save
	 *    - Writes optimized image back to the original file path
	 *
	 * Key behaviors:
	 * - Improves loading performance and storage efficiency
	 * - Normalizes inconsistent image formats and dimensions
	 * - Gracefully degrades if Imagick is unavailable or errors occur
	 *
	 * @param string $file_path Absolute path to the image file
	 *
	 * @return string Processed file path (same as input)
	 */
	private static function normalize_image($file_path) {
		if (!class_exists('Imagick')) {
			return $file_path;
		}

		try {
			$img = new \Imagick($file_path);
			$img->setImageOrientation(\Imagick::ORIENTATION_TOPLEFT);

			$width  = $img->getImageWidth();
			$height = $img->getImageHeight();

			// ---------- 1. Resize (performance critical) ----------
			$max_dim = 1600;

			if ($width > $max_dim || $height > $max_dim) {
				$img->resizeImage($max_dim, $max_dim, \Imagick::FILTER_LANCZOS, 1, true);
				$width  = $img->getImageWidth();
				$height = $img->getImageHeight();
			}

			// ---------- 2. Detect extreme ratios ----------
			$ratio = max($width / $height, $height / $width);

			if ($ratio > 2.5) {
				$size = max($width, $height);

				$canvas = new \Imagick();
				$canvas->newImage($size, $size, new \ImagickPixel('white'));
				$canvas->setImageFormat('jpeg');

				$x = ($size - $width) / 2;
				$y = ($size - $height) / 2;

				$canvas->compositeImage($img, \Imagick::COMPOSITE_OVER, $x, $y);

				$img->clear();
				$img = $canvas;
			}

			// ---------- 3. Compression ----------
			$img->setImageFormat('jpeg');
			$img->setImageCompression(\Imagick::COMPRESSION_JPEG);
			$img->setImageCompressionQuality(82);

			// strip metadata (huge savings)
			$img->stripImage();

			// ---------- 4. Sharpen slightly ----------
			$img->sharpenImage(0, 0.5);

			// ---------- 5. Save ----------
			$img->writeImage($file_path);
			$img->clear();

			return $file_path;

		} catch (\Exception $e) {
			return $file_path;
		}
	}
	
	
	
	
	/**
	 * Updates metadata for a media attachment.
	 *
	 * This function:
	 * 1. Updates the attachment post title (typically to match the parent product title)
	 * 2. Sets the image ALT text for accessibility and SEO:
	 *    - Uses the provided description if available
	 *    - Falls back to the parent title if description is empty
	 *
	 * Key behaviors:
	 * - Ensures consistent naming across product images
	 * - Improves accessibility by always setting ALT text
	 *
	 * @param int    $id            Attachment ID
	 * @param string $desc          Image description (optional)
	 * @param string $parent_title  Parent product title used as fallback
	 *
	 * @return void
	 */
	private static function update_meta($id, $desc, $parent_title){
		wp_update_post([
			'ID'         => $id,
			'post_title' => $parent_title
		]);

		$alt = !empty($desc) ? $desc : $parent_title;
		update_post_meta($id, '_wp_attachment_image_alt', $alt);
	}

	
	/**
	 * Finds an existing media attachment ID by its stored filename.
	 *
	 * This function queries the WordPress database for an attachment that has
	 * a matching custom meta value (`_promi_filename`). This meta key is used
	 * to uniquely identify images and prevent duplicate uploads.
	 *
	 * Key behaviors:
	 * - Performs a direct database lookup using the WordPress `$wpdb` object
	 * - Returns the first matching attachment ID (if any)
	 * - Used as a deduplication mechanism before creating new media entries
	 *
	 * @global wpdb $wpdb WordPress database abstraction object
	 *
	 * @param string $filename Image file name to search for
	 *
	 * @return int|null Attachment ID if found, or null if no match exists
	 */
    private static function find_by_filename($filename){
        global $wpdb;

        return $wpdb->get_var($wpdb->prepare("
            SELECT post_id FROM $wpdb->postmeta
            WHERE meta_key='_promi_filename'
            AND meta_value=%s
            LIMIT 1
        ", $filename));
    }
    
}