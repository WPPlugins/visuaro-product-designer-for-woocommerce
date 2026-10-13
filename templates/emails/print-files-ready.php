<?php
/**
 * "Print files ready" email (HTML).
 *
 * Override by copying to yourtheme/woocommerce/emails/print-files-ready.php.
 *
 * @var WC_Order                                 $order
 * @var list<array{label: string, url: string}> $links
 * @var string                                   $email_heading
 * @var WC_Email                                 $email
 * @package Visuaro\ProductDesigner
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variables are local to the method that includes this file.

do_action( 'woocommerce_email_header', $email_heading, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core email hook.
?>
<p>
<?php
/* translators: %s: order number */
echo esc_html( sprintf( __( 'The print files for order #%s are ready.', 'visuaro-product-designer-for-woocommerce' ), $order->get_order_number() ) );
?>
</p>
<ul>
	<?php foreach ( $links as $link ) : ?>
		<li><a href="<?php echo esc_url( $link['url'] ); ?>"><?php echo esc_html( $link['label'] ); ?></a></li>
	<?php endforeach; ?>
</ul>
<p><?php esc_html_e( 'Download links work for seven days. You can always download the files again from Visuaro, Production queue.', 'visuaro-product-designer-for-woocommerce' ); ?></p>
<?php
do_action( 'woocommerce_email_footer', $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core email hook.
