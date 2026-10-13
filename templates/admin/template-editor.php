<?php
/**
 * Template editor (views, photos, colours, print areas).
 *
 * @var array<string, mixed> $data
 * @package Visuaro\ProductDesigner
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variables are local to the method that includes this file.
?>
<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=visuaro-templates' ) ); ?>">&larr; <?php esc_html_e( 'All templates', 'visuaro-product-designer-for-woocommerce' ); ?></a></p>
<div id="dsgn-template-editor" class="dsgn-te" data-template="<?php echo esc_attr( (string) wp_json_encode( $data ) ); ?>">
	<noscript><?php esc_html_e( 'JavaScript is required for the template editor.', 'visuaro-product-designer-for-woocommerce' ); ?></noscript>
</div>
