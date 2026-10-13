<?php
/**
 * SVG print file writer.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Render\Vector;

use Visuaro\ProductDesigner\Domain\Design\DesignDocument;
use Visuaro\ProductDesigner\Domain\Generator\Code128Encoder;
use Visuaro\ProductDesigner\Domain\Generator\QrCodeEncoder;
use Visuaro\ProductDesigner\Domain\PrintArea\AreaShape;
use Visuaro\ProductDesigner\Infrastructure\Render\Effects\SvgEffects;
use Visuaro\ProductDesigner\Domain\PrintArea\PrintArea;
use Visuaro\ProductDesigner\Domain\Transform\ShapeFactory;
use Visuaro\ProductDesigner\Infrastructure\Render\AssetResolver;
use Visuaro\ProductDesigner\Support\Units;

defined( 'ABSPATH' ) || exit;

/**
 * Emits an SVG at the physical print size (mm) with a point based viewBox.
 * Text stays live text, shapes and paths stay vectors, and raster images are
 * embedded as data URIs at their original bytes (never re-encoded).
 */
final class SvgWriter {

	private AssetResolver $assets;
	private bool $mirror = false;
	private SvgEffects $effects;

	public function __construct( AssetResolver $assets, bool $mirror = false ) {
		$this->assets  = $assets;
		$this->mirror  = $mirror;
		$this->effects = new SvgEffects();
	}

	public function write( DesignDocument $document, string $view_id, PrintArea $area ): string {
		$view      = $document->view( $view_id ) ?? array( 'layers' => array() );
		$bleed     = $area->bleedPt();
		$width     = $area->widthPt() + 2 * $bleed;
		$height    = $area->heightPt() + 2 * $bleed;
		$out       = sprintf(
			'<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="%smm" height="%smm" viewBox="0 0 %s %s" data-visuaro-view="%s" data-trim-pt="%s %s %s %s">' . "\n",
			$this->n( Units::ptToMm( $width ) ),
			$this->n( Units::ptToMm( $height ) ),
			$this->n( $width ),
			$this->n( $height ),
			esc_attr( $view_id ),
			$this->n( $bleed ),
			$this->n( $bleed ),
			$this->n( $area->widthPt() ),
			$this->n( $area->heightPt() )
		);
		$transform = sprintf( 'translate(%s %s)', $this->n( $bleed ), $this->n( $bleed ) );
		if ( $this->mirror ) {
			$transform = sprintf( 'translate(%s 0) scale(-1 1) ', $this->n( $width ) ) . $transform;
		}
		$outline = AreaShape::pathPt( $area, $bleed );
		if ( null !== $outline ) {
			$out .= sprintf( '<defs><clipPath id="area-clip" transform="%s"><path d="%s"/></clipPath></defs>' . "\n", esc_attr( $transform ), esc_attr( $outline ) );
		}
		$this->effects = new SvgEffects();
		$body          = '';
		if ( ! empty( $view['background'] ) && 'transparent' !== $view['background'] ) {
			$body .= sprintf( '<rect x="%s" y="%s" width="%s" height="%s" fill="%s"/>' . "\n", $this->n( -$bleed ), $this->n( -$bleed ), $this->n( $width ), $this->n( $height ), esc_attr( (string) $view['background'] ) );
		}
		foreach ( $view['layers'] ?? array() as $layer ) {
			$body .= $this->layer( $layer );
		}
		$out .= $this->effects->defs();
		$out .= '<g id="artwork" transform="' . $transform . '"' . ( null !== $outline ? ' clip-path="url(#area-clip)"' : '' ) . '>' . "\n";
		return $out . $body . "</g>\n</svg>\n";
	}

	/**
	 * @param array<string, mixed> $layer Layer.
	 */
	private function layer( array $layer ): string {
		if ( false === ( $layer['visible'] ?? true ) ) {
			return '';
		}
		$type  = (string) ( $layer['type'] ?? '' );
		$w     = (float) ( $layer['width'] ?? 0 );
		$h     = (float) ( $layer['height'] ?? 0 );
		$attrs = sprintf( ' id="%s" transform="%s" opacity="%s"', esc_attr( (string) $layer['id'] ), $this->transform( $layer ), $this->n( (float) ( $layer['opacity'] ?? 1 ) ) );
		if ( 'normal' !== ( $layer['blendMode'] ?? 'normal' ) ) {
			$attrs .= ' style="mix-blend-mode:' . esc_attr( (string) $layer['blendMode'] ) . '"';
		}
		$attrs .= $this->effects->filter( $layer );
		switch ( (string) $type ) {
			case 'group':
				$body = $this->children( $layer );
				break;
			case 'shape':
				$body = $this->path( ShapeFactory::pathFor( $layer ), $layer, 'nonzero' );
				break;
			case 'path':
				$body = $this->pathLayer( $layer );
				break;
			case 'text':
				$body = $this->text( $layer );
				break;
			case 'image':
			case 'placeholder':
				$body = $this->image( $layer, $w, $h );
				break;
			case 'qrcode':
				$body = $this->qr( $layer, $w, $h );
				break;
			case 'barcode':
				$body = $this->barcode( $layer, $w, $h );
				break;
			case 'field':
				$body = $this->text( array_merge( $layer, array( 'text' => (string) ( $layer['value'] ?? '' ) ) ) );
				break;
			default:
				$body = '';
				break;
		}
		return '' === $body ? '' : '<g' . $attrs . ' data-type="' . esc_attr( $type ) . '">' . $body . "</g>\n";
	}

	/**
	 * @param array<string, mixed> $layer Layer.
	 */
	private function children( array $layer ): string {
		$out = '';
		foreach ( $layer['children'] ?? array() as $child ) {
			$out .= $this->layer( $child );
		}
		return $out;
	}

	/**
	 * @param array<string, mixed> $layer Layer.
	 */
	private function transform( array $layer ): string {
		$x  = (float) ( $layer['x'] ?? 0 );
		$y  = (float) ( $layer['y'] ?? 0 );
		$w  = (float) ( $layer['width'] ?? 0 );
		$h  = (float) ( $layer['height'] ?? 0 );
		$sx = (float) ( $layer['scaleX'] ?? 1 ) * ( ! empty( $layer['flipX'] ) ? -1 : 1 );
		$sy = (float) ( $layer['scaleY'] ?? 1 ) * ( ! empty( $layer['flipY'] ) ? -1 : 1 );
		$cx = $w / 2;
		$cy = $h / 2;
		return sprintf( 'translate(%s %s) rotate(%s %s %s) translate(%s %s) scale(%s %s) translate(%s %s)', $this->n( $x ), $this->n( $y ), $this->n( (float) ( $layer['rotation'] ?? 0 ) ), $this->n( $cx * abs( (float) ( $layer['scaleX'] ?? 1 ) ) ), $this->n( $cy * abs( (float) ( $layer['scaleY'] ?? 1 ) ) ), $this->n( $cx * abs( (float) ( $layer['scaleX'] ?? 1 ) ) ), $this->n( $cy * abs( (float) ( $layer['scaleY'] ?? 1 ) ) ), $this->n( $sx ), $this->n( $sy ), $this->n( -$cx ), $this->n( -$cy ) );
	}

	/**
	 * @param array<string, mixed> $layer Layer.
	 */
	private function paint( array $layer ): string {
		$out = ' fill="' . esc_attr( $this->effects->fill( $layer ) ) . '"';
		if ( ! empty( $layer['stroke'] ) && 'transparent' !== $layer['stroke'] && (float) ( $layer['strokeWidth'] ?? 0 ) > 0 ) {
			$out .= sprintf( ' stroke="%s" stroke-width="%s" stroke-linejoin="round" stroke-linecap="%s"', esc_attr( (string) $layer['stroke'] ), $this->n( (float) $layer['strokeWidth'] ), 'path' === ( $layer['type'] ?? '' ) ? 'round' : 'butt' );
		}
		return $out;
	}

	/**
	 * @param array<string, mixed> $layer Layer.
	 */
	private function path( string $d, array $layer, string $rule ): string {
		return sprintf( '<path d="%s" fill-rule="%s"%s/>', esc_attr( $d ), esc_attr( $rule ), $this->paint( $layer ) );
	}

	/**
	 * @param array<string, mixed> $layer Layer.
	 */
	private function pathLayer( array $layer ): string {
		$vb = $layer['viewBox'] ?? array( 0, 0, $layer['width'], $layer['height'] );
		$sx = (float) $layer['width'] / max( 0.0001, (float) $vb[2] );
		$sy = (float) $layer['height'] / max( 0.0001, (float) $vb[3] );
		return sprintf( '<g transform="scale(%s %s) translate(%s %s)">%s</g>', $this->n( $sx ), $this->n( $sy ), $this->n( - (float) $vb[0] ), $this->n( - (float) $vb[1] ), $this->path( (string) ( $layer['d'] ?? '' ), $layer, (string) ( $layer['fillRule'] ?? 'nonzero' ) ) );
	}

	/**
	 * @param array<string, mixed> $layer Layer.
	 */
	private function text( array $layer ): string {
		$size  = (float) ( $layer['fontSize'] ?? 24 );
		$lh    = $size * (float) ( $layer['lineHeight'] ?? 1.2 );
		$align = (string) ( $layer['align'] ?? 'left' );
		switch ( (string) $align ) {
			case 'center':
				$anchor = 'middle';
				break;
			case 'right':
				$anchor = 'end';
				break;
			default:
				$anchor = 'start';
				break;
		}
		switch ( (string) $align ) {
			case 'center':
				$x = (float) $layer['width'] / 2;
				break;
			case 'right':
				$x = (float) $layer['width'];
				break;
			default:
				$x = 0.0;
				break;
		}
		$text = (string) ( $layer['text'] ?? '' );
		if ( ! empty( $layer['uppercase'] ) ) {
			$text = mb_strtoupper( $text );
		}
		$out = sprintf(
			'<text font-family="%s" font-size="%s" font-weight="%s" font-style="%s" text-anchor="%s" letter-spacing="%s" fill="%s"%s xml:space="preserve">',
			esc_attr( (string) ( $layer['fontFamily'] ?? 'sans-serif' ) ),
			$this->n( $size ),
			esc_attr( (string) ( $layer['fontWeight'] ?? 400 ) ),
			esc_attr( (string) ( $layer['fontStyle'] ?? 'normal' ) ),
			$anchor,
			$this->n( (float) ( $layer['letterSpacing'] ?? 0 ) ),
			esc_attr( $this->effects->fill( $layer + array( 'fill' => '#000000' ) ) ),
			! empty( $layer['underline'] ) ? ' text-decoration="underline"' : ''
		);
		$y   = $size * 0.8 + ( $lh - $size ) / 2;
		foreach ( preg_split( '/\r\n|\r|\n/', $text ) ?: array() as $line ) {
			$out .= sprintf( '<tspan x="%s" y="%s">%s</tspan>', $this->n( $x ), $this->n( $y ), esc_html( $line ) );
			$y   += $lh;
		}
		return $out . '</text>';
	}

	/**
	 * @param array<string, mixed> $layer Layer.
	 */
	private function image( array $layer, float $w, float $h ): string {
		$asset = $this->assets->resolve( (string) ( $layer['assetId'] ?? '' ) );
		if ( null === $asset ) {
			return '';
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$bytes = (string) file_get_contents( $asset['path'] );
		if ( 'image/svg+xml' === $asset['mime'] ) {
			$inner = (string) preg_replace( '/^<\?xml[^>]*>\s*/', '', $bytes );
			return sprintf( '<svg width="%s" height="%s" viewBox="0 0 %d %d" preserveAspectRatio="none">%s</svg>', $this->n( $w ), $this->n( $h ), max( 1, $asset['width'] ), max( 1, $asset['height'] ), $inner );
		}
		$crop = is_array( $layer['crop'] ?? null ) ? $layer['crop'] : array(
			'x' => 0,
			'y' => 0,
			'w' => 1,
			'h' => 1,
		);
		$cw   = max( 0.001, (float) $crop['w'] );
		$ch   = max( 0.001, (float) $crop['h'] );
		$clip = $this->effects->imageClip( $layer, $w, $h );
		$img  = sprintf( '<svg x="0" y="0" width="%s" height="%s" viewBox="%s %s %s %s" preserveAspectRatio="none"%s><image x="0" y="0" width="%s" height="%s" preserveAspectRatio="none" xlink:href="data:%s;base64,%s"/></svg>', $this->n( $w ), $this->n( $h ), $this->n( (float) $crop['x'] * $w / $cw ), $this->n( (float) $crop['y'] * $h / $ch ), $this->n( $w ), $this->n( $h ), $clip, $this->n( $w / $cw ), $this->n( $h / $ch ), esc_attr( $asset['mime'] ), base64_encode( $bytes ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Embeds images as data URLs in SVG print files.
		return $img . $this->border( $layer, $w, $h );
	}

	/** Border drawn around an image (follows the mask or rounded corners). */
	private function border( array $layer, float $w, float $h ): string {
		$stroke = (string) ( $layer['stroke'] ?? '' );
		$sw     = (float) ( $layer['strokeWidth'] ?? 0 );
		if ( '' === $stroke || 'transparent' === $stroke || $sw <= 0 ) {
			return '';
		}
		return sprintf( '<path d="%s" fill="none" stroke="%s" stroke-width="%s"/>', esc_attr( SvgEffects::imageOutline( $layer, $w, $h ) ), esc_attr( $stroke ), $this->n( $sw ) );
	}

	/**
	 * @param array<string, mixed> $layer Layer.
	 */
	private function qr( array $layer, float $w, float $h ): string {
		$matrix = QrCodeEncoder::encode( (string) ( $layer['data'] ?? '' ), (string) ( $layer['ecLevel'] ?? 'M' ) );
		if ( null === $matrix ) {
			return '';
		}
		$n    = count( $matrix );
		$cell = min( $w, $h ) / $n;
		$d    = '';
		foreach ( $matrix as $r => $row ) {
			foreach ( $row as $c => $on ) {
				if ( $on ) {
					$d .= sprintf( 'M%s %sh%sv%sh-%sZ', $this->n( $c * $cell ), $this->n( $r * $cell ), $this->n( $cell ), $this->n( $cell ), $this->n( $cell ) );
				}
			}
		}
		$bg  = (string) ( $layer['background'] ?? 'transparent' );
		$out = 'transparent' === $bg ? '' : sprintf( '<rect width="%s" height="%s" fill="%s"/>', $this->n( $w ), $this->n( $h ), esc_attr( $bg ) );
		return $out . sprintf( '<path d="%s" fill="%s"/>', $d, esc_attr( (string) ( $layer['color'] ?? '#000000' ) ) );
	}

	/**
	 * @param array<string, mixed> $layer Layer.
	 */
	private function barcode( array $layer, float $w, float $h ): string {
		$bars = Code128Encoder::encode( (string) ( $layer['data'] ?? '' ) );
		if ( null === $bars ) {
			return '';
		}
		$modules = 0;
		foreach ( $bars as list( $b, $s ) ) {
			$modules += $b + $s;
		}
		$unit  = $w / max( 1, $modules + 20 );
		$x     = 10 * $unit;
		$bar_h = ! empty( $layer['showText'] ) ? $h * 0.8 : $h;
		$d     = '';
		foreach ( $bars as list( $b, $s ) ) {
			$d .= sprintf( 'M%s 0h%sv%sh-%sZ', $this->n( $x ), $this->n( $b * $unit ), $this->n( $bar_h ), $this->n( $b * $unit ) );
			$x += ( $b + $s ) * $unit;
		}
		$out = sprintf( '<path d="%s" fill="%s"/>', $d, esc_attr( (string) ( $layer['color'] ?? '#000000' ) ) );
		if ( ! empty( $layer['showText'] ) ) {
			$out .= sprintf( '<text x="%s" y="%s" font-family="monospace" font-size="%s" text-anchor="middle" fill="%s">%s</text>', $this->n( $w / 2 ), $this->n( $h * 0.97 ), $this->n( $h * 0.15 ), esc_attr( (string) ( $layer['color'] ?? '#000000' ) ), esc_html( (string) $layer['data'] ) );
		}
		return $out;
	}

	private function n( float $v ): string {
		return rtrim( rtrim( number_format( $v, 3, '.', '' ), '0' ), '.' ) ?: '0';
	}
}
