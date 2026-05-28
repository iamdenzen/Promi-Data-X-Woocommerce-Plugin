<?php
if ( ! defined( 'ABSPATH' ) ) exit;

// Load table class ONLY when needed
require_once CX_PROMI_PATH . 'includes/admin/tables/class-table-queue.php';

$table = new CX_Promi_Queue_Table();
$table->prepare_items();
?>

<div class="wrap">
    <h1>CX Promi - Queue</h1>

    <form method="get">
		<input type="hidden" name="page" value="cx-promi-queue" />
		<input type="hidden" name="queue_status" value="<?php echo esc_attr($_GET['queue_status'] ?? ''); ?>">
		<input type="hidden" name="queue_action" value="<?php echo esc_attr($_GET['queue_action'] ?? ''); ?>">
        <?php $table->search_box('Search', 'search_id'); ?>
		<?php CX_Promi_Admin_Pages::render_queue_filters(); ?>
        <?php $table->display(); ?>
    </form>
</div>

<?php