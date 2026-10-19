<?php
/**
 * Full page editor. Rendered without the theme so the CSP can be strict.
 *
 * @var \WC_Product $product
 * @var bool        $built
 * @var string      $csp_nonce
 * @var string      $design_uuid Design being edited, if any.
 * @var string      $cart_key    Cart item being edited, if any.
 * @var array{id: int, attributes: array<string, string>} $variation Variation chosen on the product page.
 * @package Visuaro\ProductDesigner
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variables are local to the method that includes this file.
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, viewport-fit=cover">
	<meta name="robots" content="noindex">
	<title><?php echo esc_html( sprintf( /* translators: %s: product name */ __( 'Design your %s', 'visuaro-product-designer-for-woocommerce' ), $product->get_name() ) ); ?></title>
	<?php wp_print_styles( array( 'visuaro-editor' ) ); ?>
</head>
<body class="dsgn-fullpage">
	<div class="dsgn-mount" data-dsgn-product="<?php echo esc_attr( (string) $product->get_id() ); ?>" data-dsgn-mode="fullpage" data-dsgn-design="<?php echo esc_attr( $design_uuid ); ?>" data-dsgn-cart="<?php echo esc_attr( $cart_key ); ?>">
		<form method="post" action="<?php echo esc_url( $product->get_permalink() ); ?>" class="dsgn-fullpage-form">
			<input type="hidden" name="add-to-cart" value="<?php echo esc_attr( (string) $product->get_id() ); ?>" />
			<input type="hidden" name="visuaro_design" class="dsgn-field-design" value="<?php echo esc_attr( $design_uuid ); ?>" />
			<input type="hidden" name="visuaro_hash" class="dsgn-field-hash" value="" />
			<input type="hidden" name="visuaro_replace" class="dsgn-field-replace" value="<?php echo esc_attr( $cart_key ); ?>" />
			<input type="hidden" name="quantity" value="1" />
			<?php if ( ! empty( $variation['id'] ) ) : ?>
				<input type="hidden" name="variation_id" value="<?php echo esc_attr( (string) $variation['id'] ); ?>" />
				<?php foreach ( $variation['attributes'] as $attribute_key => $attribute_value ) : ?>
					<input type="hidden" name="<?php echo esc_attr( $attribute_key ); ?>" value="<?php echo esc_attr( $attribute_value ); ?>" />
				<?php endforeach; ?>
			<?php endif; ?>
		</form>
		<div class="dsgn-inline-root dsgn-inline-root--full" data-dsgn-inline-root></div>
	</div>
	<?php
	if ( $built ) {
		$scripts = wp_scripts();
		$scripts->do_items( array( 'visuaro-editor' ) );
	}
	?>
</body>
</html>
