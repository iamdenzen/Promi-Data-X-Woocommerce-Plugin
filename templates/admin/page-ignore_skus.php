<?php
if ( ! defined( 'ABSPATH' ) ) exit;

// Load table class ONLY when needed
require_once CX_PROMI_PATH . 'includes/admin/tables/class-table-ignore_skus.php';

$table = new CX_Promi_IgnoreSKUs_Table();
$table->prepare_items();
?>

<div class="wrap">
    <h1>CX Promi - Ignore SKUs</h1>

    <form method="get">
		<input type="hidden" name="page" value="cx-promi-ignore_skus" />
		<?php $table->search_box('Search', 'search_id'); ?>
        <?php $table->display(); ?>
    </form>
	
	<div class="cx-promi-ignore-sku">

		<h2>Ignore Entire SKU</h2>

		<input type="text" id="cx_ignore_sku_full" placeholder="Enter SKU">
		<input type="text" id="cx_ignore_reason" placeholder="Reason (optional)">

		<button class="button" id="cx-add-ignore-sku">
			Ignore SKU
		</button>

		<div id="cx-ignore-sku-message" style="margin-top:10px;"></div>
	</div>
</div>

<?php