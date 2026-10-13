<?php
/**
 * Customize button and modal root. Override by copying to yourtheme/visuaro/editor/mount.php.
 *
 * @var \WC_Product $product
 * @var string      $label
 * @var bool        $built
 * @var string      $design_uuid
 * @var string      $cart_key
 * @var string      $mode
 * @var string      $page_url Full page mode: address of the designer page.
 * @package Visuaro\ProductDesigner
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variables are local to the method that includes this file.
?>
<div class="dsgn-mount" data-dsgn-product="<?php echo esc_attr( (string) $product->get_id() ); ?>" data-dsgn-mode="<?php echo esc_attr( $mode ); ?>" data-dsgn-design="<?php echo esc_attr( $design_uuid ); ?>" data-dsgn-cart="<?php echo esc_attr( $cart_key ); ?>"<?php echo ! empty( $page_url ) ? ' data-dsgn-page="' . esc_url( $page_url ) . '"' : ''; ?>>
	<?php if ( ! $built ) : ?>
		<?php if ( current_user_can( 'manage_woocommerce' ) ) : ?>
			<p class="dsgn-notice"><?php esc_html_e( 'Visuaro: the editor bundle has not been built. Run "npm install && npm run build" in the plugin directory.', 'visuaro-product-designer-for-woocommerce' ); ?></p>
		<?php endif; ?>
	<?php else : ?>
		<input type="hidden" name="visuaro_design" class="dsgn-field-design" value="<?php echo esc_attr( $design_uuid ); ?>" />
		<input type="hidden" name="visuaro_hash" class="dsgn-field-hash" value="" />
		<input type="hidden" name="visuaro_replace" class="dsgn-field-replace" value="<?php echo esc_attr( $cart_key ); ?>" />
		<button type="button" class="button dsgn-open-button single_add_to_cart_button alt" data-dsgn-open>
			<span class="dsgn-open-button__icon" aria-hidden="true">&#9998;</span>
			<span class="dsgn-open-button__label"><?php echo esc_html( $label ); ?></span>
		</button>
		<div class="dsgn-preview" data-dsgn-preview hidden>
			<img alt="<?php esc_attr_e( 'Your design', 'visuaro-product-designer-for-woocommerce' ); ?>" />
		</div>
		<?php if ( 'inline' === $mode ) : ?>
			<div class="dsgn-inline-root" data-dsgn-inline-root></div>
		<?php endif; ?>
	<?php endif; ?>
</div>
