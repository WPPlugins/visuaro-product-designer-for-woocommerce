<?php
/**
 * Basic SVG shape extraction.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Render;

use Visuaro\ProductDesigner\Domain\PrintArea\AreaShape;

defined( 'ABSPATH' ) || exit;

/**
 * Reads sanitized SVG artwork into flat shapes (path data, solid fill,
 * stroke and fill rule) for the PDF and PNG writers. Artwork is "simple" when
 * it uses no transforms, gradients, masks, clip paths, references or text;
 * simple artwork (such as the bundled stickers) renders exactly as drawn.
 */
final class SvgShapes {

	private const COMPLEX = array( 'linearGradient', 'radialGradient', 'pattern', 'clipPath', 'mask', 'use', 'text', 'image', 'filter', 'symbol', 'foreignObject' );

	/**
	 * @return array{view_box: array{0: float, 1: float, 2: float, 3: float}, simple: bool, shapes: list<array{d: string, fill: string, stroke: string, stroke_width: float, evenodd: bool}>}|null
	 */
	public static function parse( string $svg, int $fallback_w = 1, int $fallback_h = 1 ): ?array {
		$previous = libxml_use_internal_errors( true );
		$dom      = new \DOMDocument();
		$ok       = '' !== $svg && $dom->loadXML( $svg, LIBXML_NONET );
		libxml_use_internal_errors( $previous );
		if ( ! $ok || null === $dom->documentElement ) {
			return null;
		}
		$view_box = array_map( 'floatval', preg_split( '/[\s,]+/', trim( (string) $dom->documentElement->getAttribute( 'viewBox' ) ) ) ?: array() );
		if ( 4 !== count( $view_box ) || $view_box[2] <= 0 || $view_box[3] <= 0 ) {
			$view_box = array( 0.0, 0.0, (float) max( 1, $fallback_w ), (float) max( 1, $fallback_h ) );
		}
		$simple = true;
		$shapes = array();
		foreach ( $dom->getElementsByTagName( '*' ) as $el ) {
			if ( in_array( $el->localName, self::COMPLEX, true ) || $el->hasAttribute( 'transform' ) || strpos( (string) $el->getAttribute( 'fill' ), 'url(' ) !== false ) {
				$simple = false;
			}
			switch ( (string) $el->localName ) {
				case 'path':
					$d = (string) $el->getAttribute( 'd' );
					break;
				case 'rect':
					$d = sprintf( 'M%1$s %2$s h%3$s v%4$s h-%3$s Z', (float) $el->getAttribute( 'x' ), (float) $el->getAttribute( 'y' ), (float) $el->getAttribute( 'width' ), (float) $el->getAttribute( 'height' ) );
					break;
				case 'circle':
					$d = AreaShape::ellipse( (float) $el->getAttribute( 'cx' ), (float) $el->getAttribute( 'cy' ), (float) $el->getAttribute( 'r' ), (float) $el->getAttribute( 'r' ) );
					break;
				case 'ellipse':
					$d = AreaShape::ellipse( (float) $el->getAttribute( 'cx' ), (float) $el->getAttribute( 'cy' ), (float) $el->getAttribute( 'rx' ), (float) $el->getAttribute( 'ry' ) );
					break;
				case 'polygon':
					$d = 'M' . trim( (string) $el->getAttribute( 'points' ) ) . ' Z';
					break;
				case 'polyline':
					$d = 'M' . trim( (string) $el->getAttribute( 'points' ) );
					break;
				default:
					$d = '';
					break;
			}
			if ( '' === $d ) {
				continue;
			}
			$shapes[] = array(
				'd'            => $d,
				'fill'         => self::paint( $el, 'fill', '#000000' ),
				'stroke'       => self::paint( $el, 'stroke', 'none' ),
				'stroke_width' => (float) ( $el->getAttribute( 'stroke-width' ) ?: 1 ),
				'evenodd'      => 'evenodd' === $el->getAttribute( 'fill-rule' ),
			);
		}
		return array(
			'view_box' => array( $view_box[0], $view_box[1], $view_box[2], $view_box[3] ),
			'simple'   => $simple,
			'shapes'   => $shapes,
		);
	}

	/** Resolves a fill or stroke attribute (or style declaration) to a six digit hex or "none". */
	public static function paint( \DOMElement $el, string $attr, string $default ): string {
		$value = trim( (string) $el->getAttribute( $attr ) );
		if ( '' === $value && preg_match( '/(?:^|;)\s*' . $attr . '\s*:\s*([^;]+)/i', (string) $el->getAttribute( 'style' ), $m ) ) {
			$value = trim( $m[1] );
		}
		if ( '' === $value ) {
			$value = $default;
		}
		if ( 'none' === $value || 'transparent' === $value ) {
			return 'none';
		}
		if ( preg_match( '/^#([0-9a-f]{3})$/i', $value, $m ) ) {
			return strtolower( '#' . $m[1][0] . $m[1][0] . $m[1][1] . $m[1][1] . $m[1][2] . $m[1][2] );
		}
		if ( preg_match( '/^#[0-9a-f]{6}$/i', $value ) ) {
			return strtolower( $value );
		}
		if ( preg_match( '/^rgb\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)/i', $value, $m ) ) {
			return sprintf( '#%02x%02x%02x', min( 255, (int) $m[1] ), min( 255, (int) $m[2] ), min( 255, (int) $m[3] ) );
		}
		return '#000000';
	}
}
