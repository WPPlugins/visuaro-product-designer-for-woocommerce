<?php
/**
 * SVG sanitizer.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Security\Sanitizer;

use DOMDocument;
use DOMElement;
use DOMNode;
use Visuaro\ProductDesigner\Support\Result;

defined( 'ABSPATH' ) || exit;

/**
 * Rebuilds an SVG from an allowlist of elements and attributes. The input
 * document is only ever read; the output is a brand new DOM, so nothing that
 * was not explicitly copied can survive (scripts, event handlers, external
 * references, foreignObject, entities, processing instructions, CDATA).
 */
final class SvgSanitizer {

	public const MAX_BYTES = 4 * 1024 * 1024;
	public const MAX_NODES = 20000;
	/** Elements drawn once every reference (use, pattern, mask, marker) is followed. */
	public const MAX_DRAWN = 500000;

	/** @var array<string, bool> */
	private const ELEMENTS = array(
		'svg'            => true,
		'g'              => true,
		'path'           => true,
		'rect'           => true,
		'circle'         => true,
		'ellipse'        => true,
		'line'           => true,
		'polyline'       => true,
		'polygon'        => true,
		'text'           => true,
		'tspan'          => true,
		'textPath'       => true,
		'defs'           => true,
		'linearGradient' => true,
		'radialGradient' => true,
		'stop'           => true,
		'clipPath'       => true,
		'mask'           => true,
		'pattern'        => true,
		'symbol'         => true,
		'use'            => true,
		'title'          => true,
		'desc'           => true,
		'image'          => true,
		'filter'         => true,
		'feGaussianBlur' => true,
		'feOffset'       => true,
		'feBlend'        => true,
		'feColorMatrix'  => true,
		'feFlood'        => true,
		'feComposite'    => true,
		'feMerge'        => true,
		'feMergeNode'    => true,
		'marker'         => true,
		'metadata'       => true,
	);

	/** @var array<string, bool> */
	private const ATTRIBUTES = array(
		'id'                  => true,
		'class'               => true,
		'x'                   => true,
		'y'                   => true,
		'width'               => true,
		'height'              => true,
		'viewBox'             => true,
		'preserveAspectRatio' => true,
		'fill'                => true,
		'fill-opacity'        => true,
		'fill-rule'           => true,
		'stroke'              => true,
		'stroke-width'        => true,
		'stroke-opacity'      => true,
		'stroke-linecap'      => true,
		'stroke-linejoin'     => true,
		'stroke-miterlimit'   => true,
		'stroke-dasharray'    => true,
		'stroke-dashoffset'   => true,
		'opacity'             => true,
		'transform'           => true,
		'd'                   => true,
		'points'              => true,
		'cx'                  => true,
		'cy'                  => true,
		'r'                   => true,
		'rx'                  => true,
		'ry'                  => true,
		'x1'                  => true,
		'y1'                  => true,
		'x2'                  => true,
		'y2'                  => true,
		'offset'              => true,
		'stop-color'          => true,
		'stop-opacity'        => true,
		'gradientUnits'       => true,
		'gradientTransform'   => true,
		'spreadMethod'        => true,
		'clip-path'           => true,
		'clip-rule'           => true,
		'mask'                => true,
		'font-family'         => true,
		'font-size'           => true,
		'font-weight'         => true,
		'font-style'          => true,
		'text-anchor'         => true,
		'letter-spacing'      => true,
		'dominant-baseline'   => true,
		'alignment-baseline'  => true,
		'xmlns'               => true,
		'xmlns:xlink'         => true,
		'xlink:href'          => true,
		'href'                => true,
		'style'               => true,
		'version'             => true,
		'patternUnits'        => true,
		'patternContentUnits' => true,
		'patternTransform'    => true,
		'dx'                  => true,
		'dy'                  => true,
		'display'             => true,
		'visibility'          => true,
		'overflow'            => true,
		'color'               => true,
		'vector-effect'       => true,
		'paint-order'         => true,
		'stdDeviation'        => true,
		'in'                  => true,
		'in2'                 => true,
		'result'              => true,
		'mode'                => true,
		'type'                => true,
		'values'              => true,
		'flood-color'         => true,
		'flood-opacity'       => true,
		'operator'            => true,
		'markerWidth'         => true,
		'markerHeight'        => true,
		'refX'                => true,
		'refY'                => true,
		'orient'              => true,
		'marker-end'          => true,
		'marker-start'        => true,
		'marker-mid'          => true,
		'filter'              => true,
		'lang'                => true,
		'xml:space'           => true,
		'enable-background'   => true,
	);

	/**
	 * @return Result<string> Sanitized SVG markup.
	 */
	public function sanitize( string $svg ): Result {
		if ( strlen( $svg ) > self::MAX_BYTES ) {
			return Result::fail( 'svg_too_large', 'SVG file is too large.' );
		}
		if ( '' === trim( $svg ) ) {
			return Result::fail( 'svg_empty', 'SVG file is empty.' );
		}
		$svg = (string) preg_replace( '/^\xEF\xBB\xBF/', '', $svg );
		if ( preg_match( '/<!DOCTYPE|<!ENTITY|<\?xml-stylesheet|<!\[CDATA\[/i', $svg ) ) {
			return Result::fail( 'svg_forbidden_construct', 'SVG contains a DOCTYPE, entity, CDATA or stylesheet instruction, which is not allowed.' );
		}

		$previous = libxml_use_internal_errors( true );
		// Block external entities while parsing, then put back whatever loader the site had (PHP 8.2+ can read it; older versions get the default back).
		$loader = function_exists( 'libxml_get_external_entity_loader' ) ? libxml_get_external_entity_loader() : null;
		libxml_set_external_entity_loader( static fn() => null );
		try {
			$source = new DOMDocument();
			$loaded = $source->loadXML( $svg, LIBXML_NONET | LIBXML_NOBLANKS | LIBXML_NOCDATA );
		} finally {
			libxml_set_external_entity_loader( $loader );
			libxml_clear_errors();
			libxml_use_internal_errors( $previous );
		}

		if ( ! $loaded || null === $source->documentElement || 'svg' !== $source->documentElement->localName ) {
			return Result::fail( 'svg_invalid', 'The file is not a valid SVG document.' );
		}
		if ( null !== $source->doctype ) {
			return Result::fail( 'svg_forbidden_construct', 'DOCTYPE is not allowed.' );
		}

		$target = new DOMDocument( '1.0', 'UTF-8' );
		$count  = 0;
		$root   = $this->copyElement( $source->documentElement, $target, $count );
		if ( null === $root ) {
			return Result::fail( 'svg_invalid', 'The SVG root element could not be processed.' );
		}
		if ( $count > self::MAX_NODES ) {
			return Result::fail( 'svg_too_complex', 'SVG has too many elements.' );
		}
		if ( ! self::drawable( $root ) ) {
			return Result::fail( 'svg_too_complex', 'SVG repeats its own parts too many times.' );
		}
		if ( ! $root->hasAttribute( 'xmlns' ) ) {
			$root->setAttribute( 'xmlns', 'http://www.w3.org/2000/svg' );
		}
		$target->appendChild( $root );
		$output = $target->saveXML( $root );
		return false === $output ? Result::fail( 'svg_invalid', 'The SVG could not be serialised.' ) : Result::ok( $output );
	}

	/**
	 * Whether the file stays small when it is drawn. A few nested references
	 * can stand for billions of elements, and a part can refer to itself; both
	 * would keep a server that rasterises the file busy.
	 */
	private static function drawable( DOMElement $root ): bool {
		$by_id = array();
		$stack = array( $root );
		while ( array() !== $stack ) {
			$element = array_pop( $stack );
			$id      = $element->getAttribute( 'id' );
			if ( '' !== $id && ! isset( $by_id[ $id ] ) ) {
				$by_id[ $id ] = $element;
			}
			foreach ( $element->childNodes as $child ) {
				if ( $child instanceof DOMElement ) {
					$stack[] = $child;
				}
			}
		}
		$known = array();
		return null !== self::drawn( $root, $by_id, $known, 0 );
	}

	/**
	 * Elements drawn for one element, or null when there are too many or it contains itself.
	 *
	 * @param array<string, DOMElement> $by_id Elements by id.
	 * @param array<string, int|null>   $known Results by id; null while an id is being counted.
	 */
	private static function drawn( DOMElement $element, array $by_id, array &$known, int $depth ): ?int {
		if ( $depth > 64 ) {
			return null;
		}
		$total = 0;
		$stack = array( $element );
		while ( array() !== $stack ) {
			$node = array_pop( $stack );
			++$total;
			$ids = array();
			foreach ( $node->attributes as $attribute ) {
				$value = (string) $attribute->nodeValue;
				if ( 'href' === $attribute->localName && strncmp( $value, '#', 1 ) === 0 ) {
					$ids[] = substr( $value, 1 );
				} elseif ( stripos( $value, 'url(' ) !== false && preg_match_all( '/url\(\s*["\']?#([A-Za-z0-9_.:-]+)/i', $value, $m ) ) {
					$ids = array_merge( $ids, $m[1] );
				}
			}
			foreach ( $ids as $id ) {
				if ( ! isset( $by_id[ $id ] ) ) {
					continue;
				}
				if ( ! array_key_exists( $id, $known ) ) {
					$known[ $id ] = null;
					$known[ $id ] = self::drawn( $by_id[ $id ], $by_id, $known, $depth + 1 );
				}
				if ( null === $known[ $id ] ) {
					return null;
				}
				$total += $known[ $id ];
			}
			if ( $total > self::MAX_DRAWN ) {
				return null;
			}
			foreach ( $node->childNodes as $child ) {
				if ( $child instanceof DOMElement ) {
					$stack[] = $child;
				}
			}
		}
		return $total;
	}

	private function copyElement( DOMElement $element, DOMDocument $target, int &$count ): ?DOMElement {
		$name = $element->localName;
		if ( null === $name || ! isset( self::ELEMENTS[ $name ] ) ) {
			return null;
		}
		if ( ++$count > self::MAX_NODES ) {
			return null;
		}
		$copy = $target->createElementNS( 'http://www.w3.org/2000/svg', $name );
		foreach ( iterator_to_array( is_array( $element->attributes ?? array() ) ? new \ArrayIterator( $element->attributes ?? array() ) : $element->attributes ?? array() ) as $attribute ) {
			$attr_name = $attribute->nodeName;
			$local     = $attribute->localName ?? $attr_name;
			$value     = (string) $attribute->nodeValue;
			$key       = strncmp( $attr_name, 'xlink:', strlen( 'xlink:' ) ) === 0 ? 'xlink:href' : ( 'xmlns:xlink' === $attr_name ? $attr_name : $local );
			if ( 0 === strncasecmp( $attr_name, 'on', 2 ) || ! isset( self::ATTRIBUTES[ $key ] ) ) {
				continue;
			}
			$clean = $this->attributeValue( $key, $value, $name );
			if ( null === $clean ) {
				continue;
			}
			if ( 'xlink:href' === $key ) {
				$copy->setAttributeNS( 'http://www.w3.org/1999/xlink', 'xlink:href', $clean );
			} elseif ( 'xmlns:xlink' === $key ) {
				$copy->setAttributeNS( 'http://www.w3.org/2000/xmlns/', 'xmlns:xlink', 'http://www.w3.org/1999/xlink' );
			} else {
				$copy->setAttribute( $key, $clean );
			}
		}
		foreach ( iterator_to_array( $element->childNodes ) as $child ) {
			$this->copyChild( $child, $copy, $target, $count );
		}
		return $copy;
	}

	private function copyChild( DOMNode $child, DOMElement $parent, DOMDocument $target, int &$count ): void {
		if ( XML_ELEMENT_NODE === $child->nodeType && $child instanceof DOMElement ) {
			$copy = $this->copyElement( $child, $target, $count );
			if ( null !== $copy ) {
				$parent->appendChild( $copy );
			}
			return;
		}
		if ( XML_TEXT_NODE === $child->nodeType ) {
			$parent_name = $parent->localName;
			if ( in_array( $parent_name, array( 'text', 'tspan', 'textPath', 'title', 'desc' ), true ) ) {
				$parent->appendChild( $target->createTextNode( (string) $child->nodeValue ) );
			}
		}
	}

	private function attributeValue( string $name, string $value, string $element ): ?string {
		$value = trim( $value );
		if ( strlen( $value ) > 200000 ) {
			return null;
		}
		$lower = strtolower( $value );
		if ( strpos( $lower, 'javascript:' ) !== false || strpos( $lower, 'vbscript:' ) !== false || strpos( $lower, '&#' ) !== false ) {
			return null;
		}
		if ( 'href' === $name || 'xlink:href' === $name ) {
			if ( 'image' === $element ) {
				return preg_match( '#^data:image/(png|jpeg|jpg|gif|webp);base64,[A-Za-z0-9+/=\s]+$#', $value ) ? $value : null;
			}
			return preg_match( '/^#[A-Za-z0-9_.:-]{1,128}$/', $value ) ? $value : null;
		}
		if ( 'style' === $name ) {
			return $this->style( $value );
		}
		if ( in_array( $name, array( 'fill', 'stroke', 'clip-path', 'mask', 'filter', 'marker-end', 'marker-start', 'marker-mid' ), true ) && strpos( $lower, 'url(' ) !== false ) {
			return preg_match( '/^url\(\s*["\']?#[A-Za-z0-9_.:-]{1,128}["\']?\s*\)(\s+[a-z#0-9]+)?$/i', $value ) ? $value : null;
		}
		return $value;
	}

	private function style( string $css ): ?string {
		$lower = strtolower( $css );
		if ( strpos( $lower, 'expression' ) !== false || strpos( $lower, '@import' ) !== false || strpos( $lower, 'behavior' ) !== false || strpos( $lower, '\\' ) !== false ) {
			return null;
		}
		if ( preg_match( '/url\s*\(\s*["\']?\s*(?!#)/i', $css ) ) {
			return null;
		}
		$declarations = array();
		foreach ( explode( ';', $css ) as $declaration ) {
			if ( preg_match( '/^\s*([a-z-]{1,40})\s*:\s*([^:;{}<>]{1,300})\s*$/i', $declaration, $m ) ) {
				$declarations[] = strtolower( $m[1] ) . ':' . trim( $m[2] );
			}
		}
		return array() === $declarations ? null : implode( ';', $declarations );
	}
}
