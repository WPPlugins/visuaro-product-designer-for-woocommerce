<?php
/**
 * Saved designs list in My Account.
 *
 * @var list<array<string, mixed>> $designs
 * @package Visuaro\ProductDesigner
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variables are local to the method that includes this file.
?>
<div class="dsgn-saved-designs">
	<?php if ( array() === $designs ) : ?>
		<p><?php esc_html_e( 'You have no saved designs yet.', 'visuaro-product-designer-for-woocommerce' ); ?></p>
	<?php else : ?>
		<div class="dsgn-saved-grid">
			<?php foreach ( $designs as $design ) : ?>
				<?php $product = wc_get_product( (int) $design['product_id'] ); ?>
				<div class="dsgn-saved-card">
					<div class="dsgn-saved-card__thumb">
						<?php if ( ! empty( $design['thumbnail'] ) ) : ?>
							<img src="<?php echo esc_url( (string) $design['thumbnail'] ); ?>" alt="" loading="lazy" />
						<?php endif; ?>
					</div>
					<div class="dsgn-saved-card__body">
						<strong><?php echo esc_html( '' !== $design['name'] ? (string) $design['name'] : __( 'Untitled design', 'visuaro-product-designer-for-woocommerce' ) ); ?></strong>
						<span><?php echo $product ? esc_html( $product->get_name() ) : ''; ?></span>
						<span class="dsgn-saved-card__status"><?php echo esc_html( ucfirst( str_replace( '_', ' ', (string) $design['status'] ) ) ); ?></span>
					</div>
					<div class="dsgn-saved-card__actions">
						<?php if ( $product ) : ?>
							<a class="button" href="<?php echo esc_url( add_query_arg( 'visuaro_design', $design['id'], $product->get_permalink() ) ); ?>"><?php esc_html_e( 'Open', 'visuaro-product-designer-for-woocommerce' ); ?></a>
						<?php endif; ?>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
</div>
