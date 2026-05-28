<?php
if ( ! defined( 'ABSPATH' ) ) exit;

// Load table class ONLY when needed
require_once CX_PROMI_PATH . 'includes/admin/tables/class-table-ignore_rules.php';

$table = new CX_Promi_IgnoreRules_Table();
$table->prepare_items();
?>

<div class="wrap">
    <h1>CX Promi - Ignore Rules</h1>

    <form method="get">
		<input type="hidden" name="page" value="cx-promi-ignore_rules" />
        <?php $table->search_box('Search', 'search_id'); ?>
        <?php $table->display(); ?>
    </form>
	
	<div class="cx-promi-ignore-form">
		<h2>Add Ignore Rule</h2>
		<table class="form-table">
			<tr>
				<th><label>SKU (optional)</label></th>
				<td>
					<input type="text" id="cx_ignore_sku" placeholder="Leave empty for global rule">
				</td>
			</tr>

			<tr>
				<th><label>Type</label></th>
				<td>
					<select id="cx_ignore_type">
						<option value="meta">Meta</option>
						<option value="taxonomy">Taxonomy</option>
						<option value="core">Core</option>
					</select>
				</td>
			</tr>

			<tr>
				<th><label>Field Key</label></th>
				<td>
					<input type="text" id="cx_ignore_key" placeholder="_price, product_cat, title">
				</td>
			</tr>
		</table>

		<p>
			<button class="button button-primary" id="cx-add-ignore-rule">
				Add Rule
			</button>
		</p>

		<div id="cx-ignore-message" style="margin-top:10px;"></div>
	</div>
</div>

<?php