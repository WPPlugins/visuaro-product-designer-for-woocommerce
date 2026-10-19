<?php
/**
 * Production queue view.
 *
 * @var list<array<string, mixed>> $rows
 * @var string                     $status
 * @var \Visuaro\ProductDesigner\Database\Query\Paginator $paginator
 * @var bool                       $can_manage
 * @package Visuaro\ProductDesigner
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variables are local to the method that includes this file.
$statuses = \Visuaro\ProductDesigner\Admin\Screens\ProductionQueueScreen::statusLabels();
?>
<ul class="subsubsub">
	<?php foreach ( $statuses as $key => $label ) : ?>
		<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=visuaro-production' . ( '' !== $key ? '&status=' . $key : '' ) ) ); ?>" class="<?php echo $status === $key ? 'current' : ''; ?>"><?php echo esc_html( $label ); ?></a><?php echo array_key_last( $statuses ) !== $key ? ' | ' : ''; ?></li>
	<?php endforeach; ?>
</ul>
<form method="post" class="dsgn-inline-form" style="float:right;margin:0">
	<?php wp_nonce_field( 'visuaro_production_export', '_dsgn_nonce' ); ?>
	<input type="hidden" name="dsgn_action" value="export_csv">
	<input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>">
	<button type="submit" class="button"><?php '' !== $status ? esc_html_e( 'Export these rows to CSV', 'visuaro-product-designer-for-woocommerce' ) : esc_html_e( 'Export to CSV', 'visuaro-product-designer-for-woocommerce' ); ?></button>
</form>
<p class="description" style="clear:both;margin:8px 0 0"><?php esc_html_e( 'Print files are created automatically when an order becomes Processing or Completed (change this in Settings). Click Generate to create them now, then download each file from the Print files column.', 'visuaro-product-designer-for-woocommerce' ); ?></p>
<?php if ( $can_manage ) : ?>
<div class="dsgn-inline-form" style="clear:both;margin:8px 0">
	<button type="button" class="button" data-dsgn-generate-selected><?php esc_html_e( 'Generate print files for selected', 'visuaro-product-designer-for-woocommerce' ); ?></button>
	<span id="dsgn-bulk-status" class="description" aria-live="polite"></span>
	<?php
	/**
	 * Fires in the production queue toolbar, for extra bulk tools.
	 *
	 * @since 1.0.0
	 */
	do_action( 'visuaro/production/toolbar' );
	?>
</div>
<?php endif; ?>
<table class="widefat striped dsgn-table" style="clear:both">
	<thead><tr><th style="width:24px"><input type="checkbox" data-dsgn-select-all aria-label="<?php esc_attr_e( 'Select all', 'visuaro-product-designer-for-woocommerce' ); ?>"></th><th style="width:72px"></th><th><?php esc_html_e( 'Order', 'visuaro-product-designer-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Customer', 'visuaro-product-designer-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Status', 'visuaro-product-designer-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Print files', 'visuaro-product-designer-for-woocommerce' ); ?></th><th></th></tr></thead>
	<tbody>
	<?php
	if ( array() === $rows ) :
		?>
		<tr><td colspan="7"><?php esc_html_e( 'Nothing in the queue.', 'visuaro-product-designer-for-woocommerce' ); ?></td></tr><?php endif; ?>
	<?php foreach ( $rows as $entry ) : ?>
		<?php
		$row   = $entry['row'];
		$order = $entry['order'];
		?>
		<tr data-dsgn-order-design="<?php echo esc_attr( (string) $row['id'] ); ?>">
			<td><input type="checkbox" class="dsgn-select-row" value="<?php echo esc_attr( (string) $row['id'] ); ?>" aria-label="<?php esc_attr_e( 'Select', 'visuaro-product-designer-for-woocommerce' ); ?>"></td>
			<td>
			<?php
			if ( $entry['thumb'] ) :
				?>
				<a href="<?php echo esc_url( (string) $entry['thumb'] ); ?>" target="_blank" rel="noopener"><img src="<?php echo esc_url( (string) $entry['thumb'] ); ?>" alt="" width="56" height="56" style="object-fit:contain;background:#fff;border:1px solid #e5e7eb;border-radius:6px"></a><?php endif; ?></td>
			<td>
			<?php
			if ( $order ) :
				?>
				<a href="<?php echo esc_url( $order->get_edit_order_url() ); ?>">#<?php echo esc_html( $order->get_order_number() ); ?></a><br><small><?php echo esc_html( $order->get_date_created() ? $order->get_date_created()->date_i18n( get_option( 'date_format' ) ) : '' ); ?></small>
				<?php
else :
	?>
				#<?php echo esc_html( (string) $row['order_id'] ); ?><?php endif; ?></td>
			<td><?php echo $order ? esc_html( $order->get_formatted_billing_full_name() ) : ''; ?></td>
			<td>
				<?php if ( $can_manage ) : ?>
					<select data-dsgn-status="<?php echo esc_attr( (string) $row['id'] ); ?>">
						<?php foreach ( array( 'pending', 'ready', 'in_production', 'completed', 'on_hold', 'cancelled' ) as $s ) : ?>
							<option value="<?php echo esc_attr( $s ); ?>" <?php selected( $row['production_status'], $s ); ?>><?php echo esc_html( $statuses[ $s ] ?? $s ); ?></option>
						<?php endforeach; ?>
						<?php
						if ( in_array( $row['production_status'], array( 'partial', 'failed' ), true ) ) :
							?>
							<option value="<?php echo esc_attr( (string) $row['production_status'] ); ?>" selected><?php echo esc_html( $statuses[ $row['production_status'] ] ); ?></option><?php endif; ?>
					</select>
				<?php else : ?>
					<?php echo esc_html( $statuses[ $row['production_status'] ] ?? (string) $row['production_status'] ); ?>
				<?php endif; ?>
			</td>
			<td>
				<?php
				if ( array() === $entry['files'] ) :
					?>
					<span class="description"><?php esc_html_e( 'Not generated yet.', 'visuaro-product-designer-for-woocommerce' ); ?></span><?php endif; ?>
				<?php foreach ( $entry['files'] as $file ) : ?>
					<a class="button button-small" href="<?php echo esc_url( (string) $file['url'] ); ?>" style="margin:0 4px 4px 0" title="<?php echo esc_attr( trim( ( ! empty( $file['meta']['stitches'] ) ? sprintf( /* translators: %d: stitch count */ __( '%d stitches', 'visuaro-product-designer-for-woocommerce' ), (int) $file['meta']['stitches'] ) . ' ' : '' ) . implode( ' ', array_map( 'strval', (array) ( $file['meta']['warnings'] ?? array() ) ) ) ) ); ?>"><?php echo esc_html( $file['area'] . ' ' . strtoupper( (string) $file['format'] ) . ( 'artwork' === ( $file['role'] ?? 'artwork' ) ? '' : ' (' . $file['role'] . ')' ) . ( ! empty( $file['variant'] ) ? ' v' . (int) $file['variant'] : '' ) . ( ! empty( $file['meta']['warnings'] ) ? ' (!)' : '' ) ); ?></a>
				<?php endforeach; ?>
				<?php
				if ( ! empty( $row['notes'] ) ) :
					?>
					<br><small style="color:#b91c1c"><?php echo esc_html( (string) $row['notes'] ); ?></small><?php endif; ?>
			</td>
			<td>
			<?php
			if ( $can_manage ) :
				?>
				<button type="button" class="button button-small" data-dsgn-regenerate="<?php echo esc_attr( (string) $row['id'] ); ?>"><?php array() === $entry['files'] ? esc_html_e( 'Generate', 'visuaro-product-designer-for-woocommerce' ) : esc_html_e( 'Regenerate', 'visuaro-product-designer-for-woocommerce' ); ?></button>
				<?php
				/**
				 * Fires in the actions cell of a production queue row.
				 *
				 * @since 1.0.0
				 * @param array<string, mixed> $row Order design row.
				 */
				do_action( 'visuaro/production/row_actions', $row );
				?>
			<?php endif; ?></td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
<?php if ( $paginator->pages() > 1 ) : ?>
	<div class="tablenav"><div class="tablenav-pages">
	<?php
	echo wp_kses_post(
		paginate_links(
			array(
				'base'    => add_query_arg( 'paged', '%#%' ),
				'format'  => '',
				'current' => $paginator->page,
				'total'   => $paginator->pages(),
			)
		) ?? ''
	);
	?>
														</div></div>
<?php endif; ?>
