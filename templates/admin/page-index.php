<?php
if ( ! defined( 'ABSPATH' ) ) exit;

// Load table class ONLY when needed
require_once CX_PROMI_PATH . 'includes/admin/tables/class-table-index.php';

$table = new CX_Promi_Index_Table();
$table->prepare_items();
?>

<div class="wrap">
    <h1>CX Promi - Index</h1>

    <form method="get">
        <input type="hidden" name="page" value="cx-promi-index" />
        <?php $table->search_box('Search', 'search_id'); ?>
        <?php $table->display(); ?>
    </form>
</div>

<?php