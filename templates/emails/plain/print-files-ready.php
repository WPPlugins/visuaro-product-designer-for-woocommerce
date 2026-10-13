<?php
/**
 * "Print files ready" email (plain text).
 *
 * @var WC_Order                                 $order
 * @var list<array{label: string, url: string}> $links
 * @var string                                   $email_heading
 * @package Visuaro\ProductDesigner
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variables are local to the method that includes this file.

echo esc_html( wp_strip_all_tags( $email_heading ) ) . "\n\n";
/* translators: %s: order number */
echo esc_html( sprintf( __( 'The print files for order #%s are ready.', 'visuaro-product-designer-for-woocommerce' ), $order->get_order_number() ) ) . "\n\n";
foreach ( $links as $link ) {
	echo esc_html( $link['label'] ) . ': ' . esc_url( $link['url'] ) . "\n";
}
echo "\n" . esc_html__( 'Download links work for seven days. You can always download the files again from Visuaro, Production queue.', 'visuaro-product-designer-for-woocommerce' ) . "\n";
