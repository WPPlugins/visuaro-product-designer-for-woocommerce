<?php
/**
 * Preflight engine.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Domain\Preflight;

use Visuaro\ProductDesigner\Domain\Color\InkCoverage;
use Visuaro\ProductDesigner\Domain\Color\Rgb;
use Visuaro\ProductDesigner\Domain\Design\DesignDocument;
use Visuaro\ProductDesigner\Domain\PrintArea\PrintArea;
use Visuaro\ProductDesigner\Domain\PrintMethod\PrintMethodProfile;
use Visuaro\ProductDesigner\Domain\Transform\LayerBounds;
use Visuaro\ProductDesigner\Support\Units;

defined( 'ABSPATH' ) || exit;

/**
 * Runs every check against a document and produces a structured report.
 * The same checks run in the browser for live feedback; this server copy is
 * the one that gates add to cart and production.
 *
 * Messages are translated with the plugin text domain, because the server
 * report replaces the browser one when the customer adds to cart.
 */
final class PreflightEngine {

	/**
	 * @param array<string, PrintArea>                          $print_areas Keyed by view id.
	 * @param array<string, array{width: int, height: int}>    $assets      Source pixel sizes keyed by asset uuid.
	 */
	public function run( DesignDocument $document, array $print_areas, array $assets, PrintMethodProfile $profile ): PreflightReport {
		$report          = new PreflightReport();
		$colors          = array();
		$has_any_content = false;

		foreach ( $document->views() as $view ) {
			$view_id = (string) ( $view['id'] ?? '' );
			$area    = $print_areas[ $view_id ] ?? null;
			$layers  = DesignDocument::flatten( $view['layers'] ?? array() );
			if ( null === $area ) {
				if ( array() !== $layers ) {
					$report->add( new Finding( 'unknown_view', Severity::Blocker(), __( 'This view has no matching print area.', 'visuaro-product-designer-for-woocommerce' ), $view_id ) );
				}
				continue;
			}
			$trim = array(
				'x' => 0.0,
				'y' => 0.0,
				'w' => $area->widthPt(),
				'h' => $area->heightPt(),
			);
			$safe = array(
				'x' => $area->safePt(),
				'y' => $area->safePt(),
				'w' => $area->widthPt() - 2 * $area->safePt(),
				'h' => $area->heightPt() - 2 * $area->safePt(),
			);

			foreach ( $layers as $layer ) {
				if ( 'group' === ( $layer['type'] ?? '' ) || false === ( $layer['visible'] ?? true ) ) {
					continue;
				}
				$has_any_content = true;
				$this->checkLayer( $report, $layer, $view_id, $trim, $safe, $area, $assets, $profile, $colors );
			}
		}

		if ( ! $has_any_content ) {
			$report->add( new Finding( 'empty_design', Severity::Blocker(), __( 'The design is empty. Add text, an image or a shape before continuing.', 'visuaro-product-designer-for-woocommerce' ) ) );
		}

		if ( null !== $profile->maxColors && count( $colors ) > $profile->maxColors ) {
			/* translators: 1: number of colours used, 2: print method name, 3: colour limit */
			$report->add( new Finding( 'too_many_colors', Severity::Warning(), sprintf( __( 'The design uses %1$d colors, the %2$s method allows %3$d.', 'visuaro-product-designer-for-woocommerce' ), count( $colors ), $profile->method->label(), $profile->maxColors ) ) );
		}
		$ink = InkCoverage::analyse( array_keys( $colors ), (float) $profile->tacLimit );
		if ( array() !== $ink['offenders'] ) {
			$report->add(
				new Finding(
					'ink_over_limit',
					Severity::Warning(),
					/* translators: 1: highest ink coverage in percent, 2: ink limit in percent */
					sprintf( __( 'Total ink coverage reaches %1$s%%, above the %2$d%% limit. Very dark colors may bleed or dry slowly.', 'visuaro-product-designer-for-woocommerce' ), $ink['max'], $profile->tacLimit ),
					'',
					array(),
					array(
						'type'    => 'clamp_ink',
						'colors'  => $ink['offenders'],
						'replace' => self::clampedColors( $ink['offenders'], (float) $profile->tacLimit ),
					)
				)
			);
		}
		return $report;
	}

	/**
	 * Replacement colours for the clamp_ink fix: each offender with its ink scaled
	 * just under the limit (a small margin absorbs rounding to 8 bit channels).
	 *
	 * @param list<string> $hex_colors Offending colours.
	 * @return array<string, string> Lowercase source hex to replacement hex.
	 */
	public static function clampedColors( array $hex_colors, float $tac_limit ): array {
		$out = array();
		foreach ( $hex_colors as $hex ) {
			$rgb = Rgb::fromHex( $hex );
			if ( null === $rgb ) {
				continue;
			}
			$out[ strtolower( $hex ) ] = $rgb->toCmyk()->clampToTac( max( 0.0, $tac_limit - 2.0 ) )->toRgb()->toHex();
		}
		return $out;
	}

	/**
	 * Fraction of the source image that is visible after the layer crop, per axis.
	 *
	 * @param array<string, mixed> $layer Layer.
	 * @return array{0: float, 1: float}
	 */
	public static function cropFraction( array $layer ): array {
		$crop = isset( $layer['crop'] ) && is_array( $layer['crop'] ) ? $layer['crop'] : array();
		return array(
			min( 1.0, max( 0.01, (float) ( $crop['w'] ?? 1 ) ) ),
			min( 1.0, max( 0.01, (float) ( $crop['h'] ?? 1 ) ) ),
		);
	}

	/**
	 * @param array<string, mixed>                              $layer   Layer.
	 * @param array{x: float, y: float, w: float, h: float}     $trim    Trim box.
	 * @param array{x: float, y: float, w: float, h: float}     $safe    Safe box.
	 * @param array<string, array{width: int, height: int}>    $assets  Assets.
	 * @param array<string, bool>                               $colors  Accumulator.
	 */
	private function checkLayer( PreflightReport $report, array $layer, string $view_id, array $trim, array $safe, PrintArea $area, array $assets, PrintMethodProfile $profile, array &$colors ): void {
		$id     = (string) ( $layer['id'] ?? '' );
		$type   = (string) ( $layer['type'] ?? '' );
		$bounds = LayerBounds::of( $layer );

		if ( $bounds['w'] <= 0.01 || $bounds['h'] <= 0.01 ) {
			$report->add( new Finding( 'empty_layer', Severity::Info(), __( 'A layer has no size and will not print.', 'visuaro-product-designer-for-woocommerce' ), $view_id, array( $id ), array( 'type' => 'remove_layer' ) ) );
			return;
		}
		if ( ! LayerBounds::intersects( $bounds, $trim ) ) {
			$report->add( new Finding( 'off_canvas', Severity::Blocker(), __( 'An object is completely outside the print area.', 'visuaro-product-designer-for-woocommerce' ), $view_id, array( $id ), array( 'type' => 'remove_layer' ) ) );
			return;
		}
		if ( ! LayerBounds::inside( $bounds, $trim ) ) {
			$report->add( new Finding( 'crosses_trim', Severity::Warning(), __( 'An object extends past the print area edge and will be cut off.', 'visuaro-product-designer-for-woocommerce' ), $view_id, array( $id ), array( 'type' => 'fit_to_area' ) ) );
		} elseif ( ! LayerBounds::inside( $bounds, $safe ) ) {
			$report->add( new Finding( 'outside_safe_zone', Severity::Warning(), __( 'An object is inside the safe margin and may be trimmed.', 'visuaro-product-designer-for-woocommerce' ), $view_id, array( $id ), array( 'type' => 'fit_to_safe' ) ) );
		}

		foreach ( array( 'fill', 'stroke', 'color' ) as $key ) {
			if ( ! empty( $layer[ $key ] ) && is_string( $layer[ $key ] ) && strncmp( $layer[ $key ], '#', strlen( '#' ) ) === 0 ) {
				$colors[ strtolower( $layer[ $key ] ) ] = true;
			}
		}

		if ( 'text' === $type ) {
			$this->checkText( $report, $layer, $view_id, $id, $profile );
		} elseif ( 'image' === $type && ! empty( $layer['frame'] ) && '' === (string) ( $layer['assetId'] ?? '' ) ) {
			// An empty photo frame prints nothing.
			$report->add( new Finding( 'frame_empty', Severity::Warning(), __( 'A photo frame is still empty. It will print blank.', 'visuaro-product-designer-for-woocommerce' ), $view_id, array( $id ) ) );
		} elseif ( 'image' === $type ) {
			$this->checkImage( $report, $layer, $view_id, $id, $bounds, $assets, $profile );
		}

		$stroke_width = (float) ( $layer['strokeWidth'] ?? 0 );
		if ( $stroke_width > 0 && $stroke_width < $profile->minStrokePt && ! empty( $layer['stroke'] ) ) {
			$report->add(
				new Finding(
					'hairline',
					Severity::Warning(),
					/* translators: %s: minimum stroke width in points */
					sprintf( __( 'A stroke is thinner than %s pt and may not print.', 'visuaro-product-designer-for-woocommerce' ), $profile->minStrokePt ),
					$view_id,
					array( $id ),
					array(
						'type'  => 'set',
						'key'   => 'strokeWidth',
						'value' => $profile->minStrokePt,
					)
				)
			);
		}
		if ( ! $profile->allowGradients && isset( $layer['gradient'] ) && is_array( $layer['gradient'] ) ) {
			/* translators: %s: print method name */
			$report->add( new Finding( 'gradient_not_allowed', Severity::Warning(), sprintf( __( 'Gradients cannot be reproduced with %s.', 'visuaro-product-designer-for-woocommerce' ), $profile->method->label() ), $view_id, array( $id ) ) );
		}
	}

	/**
	 * @param array<string, mixed> $layer Layer.
	 */
	private function checkText( PreflightReport $report, array $layer, string $view_id, string $id, PrintMethodProfile $profile ): void {
		$size = (float) ( $layer['fontSize'] ?? 0 ) * (float) ( $layer['scaleY'] ?? 1 );
		if ( '' === trim( (string) ( $layer['text'] ?? '' ) ) ) {
			$report->add( new Finding( 'empty_text', Severity::Info(), __( 'A text object is empty.', 'visuaro-product-designer-for-woocommerce' ), $view_id, array( $id ), array( 'type' => 'remove_layer' ) ) );
			return;
		}
		if ( $size > 0 && $size < $profile->minTextPt ) {
			$report->add(
				new Finding(
					'text_too_small',
					Severity::Warning(),
					/* translators: %s: minimum text size in points */
					sprintf( __( 'Text below %s pt may be unreadable when printed.', 'visuaro-product-designer-for-woocommerce' ), $profile->minTextPt ),
					$view_id,
					array( $id ),
					array(
						'type'  => 'set',
						'key'   => 'fontSize',
						'value' => $profile->minTextPt,
					)
				)
			);
		}
	}

	/**
	 * @param array<string, mixed>                              $layer  Layer.
	 * @param array{x: float, y: float, w: float, h: float}     $bounds Bounds.
	 * @param array<string, array{width: int, height: int}>    $assets Assets.
	 */
	private function checkImage( PreflightReport $report, array $layer, string $view_id, string $id, array $bounds, array $assets, PrintMethodProfile $profile ): void {
		$asset_id  = (string) ( $layer['assetId'] ?? '' );
		$is_vector = 'svg' === ( $layer['format'] ?? '' );
		if ( '' === $asset_id || ! isset( $assets[ $asset_id ] ) ) {
			$report->add( new Finding( 'missing_asset', Severity::Blocker(), __( 'An image file is missing. Re-upload it or remove the layer.', 'visuaro-product-designer-for-woocommerce' ), $view_id, array( $id ) ) );
			return;
		}
		if ( ! $profile->allowRaster && ! $is_vector ) {
			/* translators: %s: print method name */
			$report->add( new Finding( 'raster_not_allowed', Severity::Blocker(), sprintf( __( '%s needs vector artwork. Photos and PNG files cannot be used.', 'visuaro-product-designer-for-woocommerce' ), $profile->method->label() ), $view_id, array( $id ) ) );
			return;
		}
		if ( $is_vector || 0 === $profile->minDpi ) {
			return;
		}
		$source   = $assets[ $asset_id ];
		$placed_w = (float) ( $layer['width'] ?? 0 ) * abs( (float) ( $layer['scaleX'] ?? 1 ) );
		$placed_h = (float) ( $layer['height'] ?? 0 ) * abs( (float) ( $layer['scaleY'] ?? 1 ) );
		// Only the cropped part of the source fills the placed box.
		list( $crop_w, $crop_h ) = self::cropFraction( $layer );
		$dpi                     = min( Units::effectiveDpi( (int) round( (int) $source['width'] * $crop_w ), $placed_w ), Units::effectiveDpi( (int) round( (int) $source['height'] * $crop_h ), $placed_h ) );
		if ( $dpi < $profile->minDpi ) {
			$report->add(
				new Finding(
					'low_dpi',
					$dpi < $profile->minDpi / 2 ? Severity::Blocker() : Severity::Warning(),
					/* translators: 1: effective DPI of the image, 2: minimum DPI */
					sprintf( __( 'This image prints at %1$d DPI. At least %2$d DPI is needed for a sharp result.', 'visuaro-product-designer-for-woocommerce' ), (int) round( $dpi ), $profile->minDpi ),
					$view_id,
					array( $id ),
					array(
						'type' => 'scale_to_dpi',
						'dpi'  => $profile->minDpi,
					)
				)
			);
		}
		if ( abs( (float) ( $layer['scaleX'] ?? 1 ) / max( 0.0001, (float) ( $layer['scaleY'] ?? 1 ) ) - 1 ) > 0.02 && empty( $layer['allowDistortion'] ) ) {
			$report->add( new Finding( 'distorted', Severity::Info(), __( 'An image is stretched unevenly.', 'visuaro-product-designer-for-woocommerce' ), $view_id, array( $id ), array( 'type' => 'reset_aspect' ) ) );
		}
	}
}
