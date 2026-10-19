<?php
/**
 * Design panel under an order line item in admin.
 *
 * @var array<string, mixed>       $order_design
 * @var array<string, mixed>|null  $design
 * @var string|null                $thumb
 * @var list<array<string, mixed>> $links
 * @package Visuaro\ProductDesigner
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variables are local to the method that includes this file.
?>
<div class="dsgn-order-item" data-dsgn-order-design="<?php echo esc_attr( (string) $order_design['id'] ); ?>" style="display:flex;gap:14px;align-items:flex-start;margin:8px 0;padding:10px;border:1px solid #e5e7eb;border-radius:8px;background:#fafafa">
	<?php if ( $thumb ) : ?>
		<a href="<?php echo esc_url( $thumb ); ?>" target="_blank" rel="noopener"><img src="<?php echo esc_url( $thumb ); ?>" alt="" width="96" height="96" style="object-fit:contain;background:#fff;border:1px solid #e5e7eb;border-radius:6px" /></a>
	<?php endif; ?>
	<div style="flex:1;min-width:0">
		<p style="margin:0 0 6px"><strong><?php esc_html_e( 'Visuaro', 'visuaro-product-designer-for-woocommerce' ); ?></strong>
			<span class="dsgn-status dsgn-status--<?php echo esc_attr( (string) $order_design['production_status'] ); ?>" style="margin-left:8px;padding:2px 8px;border-radius:999px;background:#e5e7eb;font-size:11px"><?php echo esc_html( ucfirst( str_replace( '_', ' ', (string) $order_design['production_status'] ) ) ); ?></span>
			<?php if ( $design ) : ?>
				<code style="margin-left:8px"><?php echo esc_html( substr( (string) $design['uuid'], 0, 8 ) ); ?></code>
			<?php endif; ?>
		</p>
		<?php if ( array() === $links ) : ?>
			<p style="margin:0 0 6px;color:#6b7280"><?php esc_html_e( 'Print files are generated when the order reaches a paid status. Use Regenerate to create them now.', 'visuaro-product-designer-for-woocommerce' ); ?></p>
		<?php else : ?>
			<p style="margin:0 0 6px">
				<?php foreach ( $links as $link ) : ?>
					<a class="button button-small" href="<?php echo esc_url( (string) $link['url'] ); ?>" style="margin:0 6px 6px 0"><?php echo esc_html( (string) $link['label'] ); ?> <small>(<?php echo esc_html( size_format( (int) $link['bytes'] ) ); ?>)</small></a>
				<?php endforeach; ?>
			</p>
		<?php endif; ?>
		<?php if ( ! empty( $order_design['notes'] ) ) : ?>
			<p style="margin:0 0 6px;color:#b91c1c;white-space:pre-line"><?php echo esc_html( (string) $order_design['notes'] ); ?></p>
		<?php endif; ?>
		<p style="margin:0">
			<button type="button" class="button button-small" data-dsgn-regenerate="<?php echo esc_attr( (string) $order_design['id'] ); ?>"><?php esc_html_e( 'Regenerate print files', 'visuaro-product-designer-for-woocommerce' ); ?></button>
			<a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=visuaro-production' ) ); ?>"><?php esc_html_e( 'Production queue', 'visuaro-product-designer-for-woocommerce' ); ?></a>
		</p>
		<?php
		/**
		 * Fires at the end of the design panel under an order item on the admin order screen.
		 *
		 * @since 1.2.0
		 * @param array<string, mixed>      $order_design Order design row.
		 * @param array<string, mixed>|null $design       Design row.
		 */
		do_action( 'visuaro/order/admin_item_after', $order_design, $design );
		?>
	</div>
</div>
