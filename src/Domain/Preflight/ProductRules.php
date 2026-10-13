<?php
/**
 * Product Designer tab restrictions.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Domain\Preflight;

use Visuaro\ProductDesigner\Domain\Design\DesignDocument;

defined( 'ABSPATH' ) || exit;

/**
 * Checks a design against what the product allows (text, uploads, shapes,
 * clipart and stickers, QR codes and barcodes, and the object limit). The
 * designer applies the same rules (ui/ProductRules.ts); this keeps a design
 * that was changed outside the designer from reaching the cart.
 */
final class ProductRules {

	/**
	 * @param array<string, mixed> $settings Resolved product settings.
	 * @return list<Finding> Blockers, one per view and rule.
	 */
	public static function findings( DesignDocument $document, array $settings ): array {
		$findings = array();
		$max      = max( 1, (int) ( $settings['max_layers'] ?? 200 ) );
		foreach ( $document->views() as $view ) {
			$view_id = (string) ( $view['id'] ?? '' );
			$layers  = is_array( $view['layers'] ?? null ) ? $view['layers'] : array();
			if ( count( $layers ) > $max ) {
				/* translators: 1: number of objects, 2: limit */
				$findings[] = new Finding( 'too_many_objects', Severity::Blocker(), sprintf( __( 'This view has %1$d objects; this product allows %2$d.', 'visuaro-product-designer-for-woocommerce' ), count( $layers ), $max ), $view_id );
			}
			$blocked = array();
			foreach ( DesignDocument::flatten( $layers ) as $layer ) {
				$rule = self::ruleFor( $layer );
				if ( null !== $rule && false === ( $settings[ $rule ] ?? true ) ) {
					$blocked[ $rule ][] = (string) ( $layer['id'] ?? '' );
				}
			}
			foreach ( $blocked as $rule => $ids ) {
				$findings[] = new Finding( 'not_allowed', Severity::Blocker(), self::message( $rule ), $view_id, $ids );
			}
		}
		return $findings;
	}

	/**
	 * The product setting that governs a layer, or null when none applies.
	 *
	 * @param array<string, mixed> $layer Layer.
	 */
	private static function ruleFor( array $layer ): ?string {
		switch ( (string) ( $layer['type'] ?? '' ) ) {
			case 'text':
			case 'field':
				return 'allow_text';
			case 'image':
				$source = (string) ( $layer['source'] ?? 'upload' );
				if ( 'template' === $source ) {
					return null;
				}
				return 'clipart' === $source ? 'allow_clipart' : 'allow_uploads';
			case 'shape':
			case 'path':
				return 'allow_shapes';
			case 'qrcode':
			case 'barcode':
				return 'allow_qr';
			default:
				return null;
		}
	}

	private static function message( string $rule ): string {
		switch ( $rule ) {
			case 'allow_text':
				return __( 'This product does not allow text.', 'visuaro-product-designer-for-woocommerce' );
			case 'allow_uploads':
				return __( 'This product does not allow your own images.', 'visuaro-product-designer-for-woocommerce' );
			case 'allow_shapes':
				return __( 'This product does not allow shapes or drawings.', 'visuaro-product-designer-for-woocommerce' );
			case 'allow_clipart':
				return __( 'This product does not allow clipart or stickers.', 'visuaro-product-designer-for-woocommerce' );
			default:
				return __( 'This product does not allow QR codes or barcodes.', 'visuaro-product-designer-for-woocommerce' );
		}
	}
}
