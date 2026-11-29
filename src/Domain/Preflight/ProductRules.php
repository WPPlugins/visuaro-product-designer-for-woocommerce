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
 * clipart and stickers, QR codes and barcodes, and the object limit, plus a
 * colour palette and a font list when the product has them) and against the
 * constraints of the store authored design it started from. The designer
 * applies the same rules (ui/ProductRules.ts, core/state/LayerConstraints.ts);
 * this keeps a design that was changed outside the designer from reaching the cart.
 */
final class ProductRules {

	/**
	 * @param array<string, mixed> $settings Resolved product settings.
	 * @return list<Finding> Blockers, one per view and rule.
	 */
	public static function findings( DesignDocument $document, array $settings ): array {
		/**
		 * Filter the store authored design a document started from (a ready-made
		 * design), so its constraints (fixed position and size, not removable,
		 * fixed style, fixed content, maximum length) are checked. Null when the
		 * design did not start from one.
		 *
		 * @since 1.2.0
		 * @param DesignDocument|null  $source   Source design.
		 * @param DesignDocument       $document Customer design.
		 * @param array<string, mixed> $settings Resolved product settings.
		 */
		$source = apply_filters( 'visuaro/design/constraint_source', null, $document, $settings );
		return self::check( $document, $settings, $source instanceof DesignDocument ? $source : null );
	}

	/**
	 * The checks behind findings(), with the store authored design (if any) given directly.
	 *
	 * @param array<string, mixed> $settings Resolved product settings.
	 * @param DesignDocument|null  $source   Ready-made design the document started from.
	 * @return list<Finding> Blockers, one per view and rule.
	 */
	public static function check( DesignDocument $document, array $settings, ?DesignDocument $source ): array {
		$findings = array();
		$max      = max( 1, (int) ( $settings['max_layers'] ?? 200 ) );
		// The store's own layers follow the store, not the product's customer tools.
		$store = null !== $source ? self::storeLayers( $source ) : array();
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
				if ( null === $rule || false !== ( $settings[ $rule ] ?? true ) || self::claimStoreLayer( $layer, $store ) ) {
					continue;
				}
				$blocked[ $rule ][] = (string) ( $layer['id'] ?? '' );
			}
			foreach ( $blocked as $rule => $ids ) {
				$findings[] = new Finding( 'not_allowed', Severity::Blocker(), self::message( $rule ), $view_id, $ids );
			}
			$findings = array_merge( $findings, self::paletteFindings( $view, self::list( $settings['palette'] ?? array() ) ), self::fontFindings( $view, self::list( $settings['allowed_fonts'] ?? array() ) ) );
		}
		if ( null !== $source ) {
			$findings = array_merge( $findings, self::constraintFindings( $document, $source ) );
		}
		return $findings;
	}

	/**
	 * The layers of a ready-made design, by id: what a customer layer must
	 * still match to count as the store's own.
	 *
	 * @return array<string, array{type: string, source: string, asset: string}>
	 */
	private static function storeLayers( DesignDocument $source ): array {
		$out = array();
		foreach ( $source->views() as $view ) {
			foreach ( DesignDocument::flatten( is_array( $view['layers'] ?? null ) ? $view['layers'] : array() ) as $layer ) {
				$id = (string) ( $layer['id'] ?? '' );
				if ( '' !== $id && ! isset( $out[ $id ] ) ) {
					$out[ $id ] = array(
						'type'   => (string) ( $layer['type'] ?? '' ),
						'source' => (string) ( $layer['source'] ?? '' ),
						'asset'  => (string) ( $layer['assetId'] ?? '' ),
					);
				}
			}
		}
		return $out;
	}

	/**
	 * Whether a layer is one the store placed in the ready-made design: same
	 * id and type, and for images the same picture. Each store layer is claimed
	 * once, so a copy or a layer given a store layer's id is checked like any
	 * other. Text the customer reworded is still the store's field.
	 *
	 * @param array<string, mixed>                                            $layer Customer layer.
	 * @param array<string, array{type: string, source: string, asset: string}> $store Unclaimed store layers.
	 */
	private static function claimStoreLayer( array $layer, array &$store ): bool {
		$id = (string) ( $layer['id'] ?? '' );
		if ( '' === $id || ! isset( $store[ $id ] ) || $store[ $id ]['type'] !== (string) ( $layer['type'] ?? '' ) ) {
			return false;
		}
		if ( 'image' === $store[ $id ]['type'] && ( $store[ $id ]['asset'] !== (string) ( $layer['assetId'] ?? '' ) || $store[ $id ]['source'] !== (string) ( $layer['source'] ?? '' ) ) ) {
			return false;
		}
		unset( $store[ $id ] );
		return true;
	}

	/**
	 * Colours a layer or view uses that are not in the product's palette. An
	 * empty palette allows every colour; "transparent" is always allowed. The
	 * pixels of images are not checked, only colours set in the designer.
	 *
	 * @param array<string, mixed> $view    View.
	 * @param list<string>         $palette Allowed colours (#rrggbb).
	 * @return list<Finding>
	 */
	public static function paletteFindings( array $view, array $palette ): array {
		if ( array() === $palette ) {
			return array();
		}
		$allowed = array_flip( array_map( 'strtolower', $palette ) );
		$ids     = array();
		$bad     = array();
		$check   = static function ( $color, string $id ) use ( $allowed, &$ids, &$bad ): void {
			if ( ! is_string( $color ) || '' === $color ) {
				return;
			}
			$color = strtolower( $color );
			if ( 'transparent' === $color || isset( $allowed[ substr( $color, 0, 7 ) ] ) ) {
				return;
			}
			$ids[ $id ]                    = true;
			$bad[ substr( $color, 0, 7 ) ] = true;
		};
		$check( $view['background'] ?? null, '' );
		foreach ( DesignDocument::flatten( is_array( $view['layers'] ?? null ) ? $view['layers'] : array() ) as $layer ) {
			$id   = (string) ( $layer['id'] ?? '' );
			$type = (string) ( $layer['type'] ?? '' );
			if ( 'group' === $type ) {
				continue;
			}
			if ( ! in_array( $type, array( 'image', 'placeholder' ), true ) ) {
				$check( $layer['fill'] ?? null, $id );
			}
			if ( (float) ( $layer['strokeWidth'] ?? 0 ) > 0 ) {
				$check( $layer['stroke'] ?? null, $id );
			}
			foreach ( array( 'color', 'background', 'tint' ) as $key ) {
				$check( $layer[ $key ] ?? null, $id );
			}
			if ( isset( $layer['shadow'] ) && is_array( $layer['shadow'] ) ) {
				$check( $layer['shadow']['color'] ?? null, $id );
			}
			if ( isset( $layer['gradient']['stops'] ) && is_array( $layer['gradient']['stops'] ) ) {
				foreach ( $layer['gradient']['stops'] as $stop ) {
					$check( is_array( $stop ) ? ( $stop['color'] ?? null ) : null, $id );
				}
			}
		}
		if ( array() === $bad ) {
			return array();
		}
		/* translators: %s: comma separated colour codes */
		$message = sprintf( __( 'This product only allows the colours of its palette. Change these colours: %s.', 'visuaro-product-designer-for-woocommerce' ), implode( ', ', array_slice( array_keys( $bad ), 0, 8 ) ) );
		return array( new Finding( 'color_not_allowed', Severity::Blocker(), $message, (string) ( $view['id'] ?? '' ), array_values( array_filter( array_map( 'strval', array_keys( $ids ) ) ) ) ) );
	}

	/**
	 * Text in fonts the product does not offer. An empty list allows every font.
	 *
	 * @param array<string, mixed> $view    View.
	 * @param list<string>         $allowed Allowed font families.
	 * @return list<Finding>
	 */
	public static function fontFindings( array $view, array $allowed ): array {
		if ( array() === $allowed ) {
			return array();
		}
		$families = array_flip( array_map( static fn( string $f ): string => strtolower( trim( $f ) ), $allowed ) );
		$ids      = array();
		$bad      = array();
		foreach ( DesignDocument::flatten( is_array( $view['layers'] ?? null ) ? $view['layers'] : array() ) as $layer ) {
			if ( ! in_array( (string) ( $layer['type'] ?? '' ), array( 'text', 'field' ), true ) ) {
				continue;
			}
			$family = trim( (string) ( $layer['fontFamily'] ?? '' ) );
			if ( ! isset( $families[ strtolower( $family ) ] ) ) {
				$ids[]          = (string) ( $layer['id'] ?? '' );
				$bad[ $family ] = true;
			}
		}
		if ( array() === $ids ) {
			return array();
		}
		/* translators: %s: comma separated font names */
		$message = sprintf( __( 'This product does not offer these fonts: %s. Choose one of its fonts.', 'visuaro-product-designer-for-woocommerce' ), implode( ', ', array_slice( array_keys( $bad ), 0, 5 ) ) );
		return array( new Finding( 'font_not_allowed', Severity::Blocker(), $message, (string) ( $view['id'] ?? '' ), $ids ) );
	}

	/**
	 * Compares a customer design with the store authored design it started
	 * from. Layers keep their ids when a ready-made design is applied; view i
	 * of the source is placed on view i of the product, scaled to fit when the
	 * print areas differ (see fit()). Checks: a layer that is not removable or
	 * not editable is still there; a layer with a fixed position and size (or
	 * not editable) has not moved, been resized, rotated or flipped; a text with
	 * a fixed style (or not editable) keeps its style; a layer that is not
	 * editable keeps its content; a text stays within its maximum length.
	 *
	 * @return list<Finding>
	 */
	public static function constraintFindings( DesignDocument $document, DesignDocument $source ): array {
		$mine = array();
		foreach ( $document->views() as $index => $view ) {
			foreach ( DesignDocument::flatten( is_array( $view['layers'] ?? null ) ? $view['layers'] : array() ) as $layer ) {
				$mine[ (string) ( $layer['id'] ?? '' ) ] = array( $layer, (string) ( $view['id'] ?? '' ) );
			}
		}
		$target_views = $document->views();
		$problems     = array();
		foreach ( $source->views() as $index => $source_view ) {
			$target = $target_views[ $index ] ?? null;
			if ( ! is_array( $target ) ) {
				break;
			}
			$fit = self::fit( $source_view, $target );
			foreach ( DesignDocument::flatten( is_array( $source_view['layers'] ?? null ) ? $source_view['layers'] : array() ) as $original ) {
				$id        = (string) ( $original['id'] ?? '' );
				$fixed     = false === ( $original['editable'] ?? true );
				$keep      = $fixed || false === ( $original['removable'] ?? true );
				$transform = $fixed || ! empty( $original['lockTransform'] );
				$style     = $fixed || ! empty( $original['styleLocked'] );
				$max       = 'text' === ( $original['type'] ?? '' ) ? (int) ( $original['maxChars'] ?? 0 ) : 0;
				if ( '' === $id || ( ! $keep && ! $transform && ! $style && $max <= 0 ) ) {
					continue;
				}
				if ( ! isset( $mine[ $id ] ) || ( $mine[ $id ][0]['type'] ?? '' ) !== ( $original['type'] ?? '' ) ) {
					if ( $keep ) {
						$problems['constraint_removed'][ (string) ( $target['id'] ?? '' ) ][] = $id;
					}
					continue;
				}
				list( $layer, $view_id ) = $mine[ $id ];
				if ( $transform && ! self::sameTransform( $original, $layer, $fit ) ) {
					$problems['constraint_moved'][ $view_id ][] = $id;
				}
				if ( $style && ! self::sameStyle( $original, $layer, $fit[0] ) ) {
					$problems['constraint_style'][ $view_id ][] = $id;
				}
				if ( $fixed && ! self::sameContent( $original, $layer ) ) {
					$problems['constraint_content'][ $view_id ][] = $id;
				}
				if ( $max > 0 && mb_strlen( (string) ( $layer['text'] ?? '' ) ) > $max ) {
					$problems['constraint_too_long'][ $view_id ][] = $id;
				}
			}
		}
		$findings = array();
		foreach ( $problems as $code => $views ) {
			foreach ( $views as $view_id => $ids ) {
				$findings[] = new Finding( $code, Severity::Blocker(), self::constraintMessage( $code ), (string) $view_id, array_values( array_unique( $ids ) ) );
			}
		}
		return $findings;
	}

	/**
	 * How a source view is placed on a target view: the same size when the two
	 * print areas match within 1%, otherwise scaled to fit and centred. The
	 * designer (ready-made designs) places layers with the same rule.
	 *
	 * @param array<string, mixed> $source Source view.
	 * @param array<string, mixed> $target Target view.
	 * @return array{0: float, 1: float, 2: float} Scale, x offset, y offset.
	 */
	public static function fit( array $source, array $target ): array {
		$sw = (float) ( $source['width'] ?? 0 );
		$sh = (float) ( $source['height'] ?? 0 );
		$tw = (float) ( $target['width'] ?? 0 );
		$th = (float) ( $target['height'] ?? 0 );
		if ( $sw <= 0 || $sh <= 0 || $tw <= 0 || $th <= 0 ) {
			return array( 1.0, 0.0, 0.0 );
		}
		$scale = min( $tw / $sw, $th / $sh );
		if ( abs( $scale - 1 ) <= 0.01 && abs( $tw - $sw ) <= $sw * 0.01 && abs( $th - $sh ) <= $sh * 0.01 ) {
			return array( 1.0, 0.0, 0.0 );
		}
		return array( $scale, ( $tw - $sw * $scale ) / 2, ( $th - $sh * $scale ) / 2 );
	}

	private static function near( float $expected, float $actual ): bool {
		return abs( $expected - $actual ) <= max( 0.5, abs( $expected ) * 0.005 );
	}

	/**
	 * @param array<string, mixed>              $original Source layer.
	 * @param array<string, mixed>              $layer    Customer layer.
	 * @param array{0: float, 1: float, 2: float} $fit      Placement.
	 */
	private static function sameTransform( array $original, array $layer, array $fit ): bool {
		list( $scale, $ox, $oy ) = $fit;
		$text                    = in_array( (string) ( $original['type'] ?? '' ), array( 'text', 'field' ), true );
		$same                    = self::near( $ox + (float) ( $original['x'] ?? 0 ) * $scale, (float) ( $layer['x'] ?? 0 ) )
			&& self::near( $oy + (float) ( $original['y'] ?? 0 ) * $scale, (float) ( $layer['y'] ?? 0 ) )
			&& self::near( (float) ( $original['width'] ?? 0 ) * $scale, (float) ( $layer['width'] ?? 0 ) )
			// Text boxes grow taller on their own as lines are added.
			&& ( $text || self::near( (float) ( $original['height'] ?? 0 ) * $scale, (float) ( $layer['height'] ?? 0 ) ) );
		foreach ( array( 'rotation', 'scaleX', 'scaleY' ) as $key ) {
			$same = $same && abs( (float) ( $original[ $key ] ?? ( 'rotation' === $key ? 0 : 1 ) ) - (float) ( $layer[ $key ] ?? ( 'rotation' === $key ? 0 : 1 ) ) ) <= 0.01;
		}
		return $same && ! empty( $original['flipX'] ) === ! empty( $layer['flipX'] ) && ! empty( $original['flipY'] ) === ! empty( $layer['flipY'] );
	}

	/**
	 * @param array<string, mixed> $original Source layer.
	 * @param array<string, mixed> $layer    Customer layer.
	 */
	private static function sameStyle( array $original, array $layer, float $scale ): bool {
		foreach ( array( 'fontFamily', 'fontWeight', 'fontStyle', 'align', 'underline', 'uppercase', 'curve', 'lineHeight', 'letterSpacing', 'fill', 'stroke', 'opacity', 'color', 'background', 'tint', 'shape', 'mask' ) as $key ) {
			if ( ( 'stroke' === $key && (float) ( $original['strokeWidth'] ?? 0 ) <= 0 && (float) ( $layer['strokeWidth'] ?? 0 ) <= 0 ) ) {
				continue;
			}
			$a = $original[ $key ] ?? null;
			$b = $layer[ $key ] ?? null;
			if ( is_string( $a ) && is_string( $b ) ? 0 !== strcasecmp( $a, $b ) : ( is_numeric( $a ) || is_numeric( $b ) ? abs( (float) $a - (float) $b ) > 0.01 : $a !== $b ) ) {
				return false;
			}
		}
		foreach ( array( 'fontSize', 'strokeWidth' ) as $key ) {
			if ( isset( $original[ $key ] ) && ! self::near( (float) $original[ $key ] * $scale, (float) ( $layer[ $key ] ?? 0 ) ) ) {
				return false;
			}
		}
		return wp_json_encode( $original['gradient'] ?? null ) === wp_json_encode( $layer['gradient'] ?? null );
	}

	/**
	 * @param array<string, mixed> $original Source layer.
	 * @param array<string, mixed> $layer    Customer layer.
	 */
	private static function sameContent( array $original, array $layer ): bool {
		foreach ( array( 'text', 'value', 'data', 'assetId', 'd', 'symbology' ) as $key ) {
			if ( (string) ( $original[ $key ] ?? '' ) !== (string) ( $layer[ $key ] ?? '' ) ) {
				return false;
			}
		}
		return ! empty( $original['visible'] ?? true ) === ! empty( $layer['visible'] ?? true );
	}

	private static function constraintMessage( string $code ): string {
		switch ( $code ) {
			case 'constraint_removed':
				return __( 'A part of this design that the store made required was removed. Start again from the ready-made design.', 'visuaro-product-designer-for-woocommerce' );
			case 'constraint_moved':
				return __( 'A part of this design that the store fixed in place was moved or resized.', 'visuaro-product-designer-for-woocommerce' );
			case 'constraint_style':
				return __( 'The style of a text the store fixed was changed. Only its wording can change.', 'visuaro-product-designer-for-woocommerce' );
			case 'constraint_content':
				return __( 'A part of this design that the store fixed was changed.', 'visuaro-product-designer-for-woocommerce' );
			default:
				return __( 'A text is longer than the store allows.', 'visuaro-product-designer-for-woocommerce' );
		}
	}

	/**
	 * A stored list setting (array or comma or newline separated string) as a list of strings.
	 *
	 * @param mixed $value Setting.
	 * @return list<string>
	 */
	private static function list( $value ): array {
		if ( is_string( $value ) ) {
			$value = preg_split( '/[\r\n,]+/', $value ) ?: array();
		}
		if ( ! is_array( $value ) ) {
			return array();
		}
		return array_values( array_filter( array_map( static fn( $v ): string => is_scalar( $v ) ? trim( (string) $v ) : '', $value ), static fn( string $v ): bool => '' !== $v ) );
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
