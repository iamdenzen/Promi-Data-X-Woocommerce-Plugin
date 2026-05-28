<?php
if ( ! defined( 'ABSPATH' ) ) exit;

global $wpdb;
		$product = wc_get_product( $post->ID );

		if ( ! $product ) {
			echo '<p>No product found.</p>';
			return;
		}

		$sku = $product->get_sku();

		if ( ! $sku ) {
			echo '<p>This product has no SKU.</p>';
			return;
		}

		$table = CX_Promi_DB::index_table();

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE sku = %s LIMIT 1",
				$sku
			),
			ARRAY_A
		);

		if ( ! $row ) {
			echo '<p>No data found for SKU: <strong>' . esc_html( $sku ) . '</strong></p>';
			return;
		}

?>
<table class="widefat striped" style="margin-top:10px;">
	<thead>
		<tr>
			<th>Field</th>
			<th>Value</th>
		</tr>
	</thead>
	<tbody>
		<tr>
			<td><strong>SKU</strong></td>
			<td><?php echo esc_html( $row['sku'] ); ?></td>
		</tr>
		<tr>
			<td><strong>Hash</strong></td>
			<td><?php echo esc_html( $row['hash'] ); ?></td>
		</tr>
		<tr>
			<td><strong>JSON URL</strong></td>
			<td>
				<a href="<?php echo esc_url( $row['json_url'] ); ?>" target="_blank">
					<?php echo esc_html( $row['json_url'] ); ?>
				</a>
			</td>
		</tr>
		<tr>
			<td><strong>Last Seen</strong></td>
			<td><?php echo esc_html( $row['last_seen'] ); ?></td>
		</tr>
	</tbody>
</table>
<?php