<?php
/**
 * Preflight engine.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Domain\Preflight;

use Visuaro\ProductDesigner\Domain\Color\InkCoverage;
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
 * Messages are plain English here; the REST layer translates them by code.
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
					$report->add( new Finding( 'unknown_view', Severity::Blocker(), 'This view has no matching print area.', $view_id ) );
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
			$report->add( new Finding( 'empty_design', Severity::Blocker(), 'The design is empty. Add text, an image or a shape before continuing.' ) );
		}

		if ( null !== $profile->maxColors && count( $colors ) > $profile->maxColors ) {
			$report->add( new Finding( 'too_many_colors', Severity::Warning(), sprintf( 'The design uses %d colors, the %s method allows %d.', count( $colors ), $profile->method->label(), $profile->maxColors ) ) );
		}
		$ink = InkCoverage::analyse( array_keys( $colors ), (float) $profile->tacLimit );
		if ( array() !== $ink['offenders'] ) {
			$report->add(
				new Finding(
					'ink_over_limit',
					Severity::Warning(),
					sprintf( 'Total ink coverage reaches %s%%, above the %d%% limit. Very dark colors may bleed or dry slowly.', $ink['max'], $profile->tacLimit ),
					'',
					array(),
					array(
						'type'   => 'clamp_ink',
						'colors' => $ink['offenders'],
					)
				)
			);
		}
		return $report;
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
			$report->add( new Finding( 'empty_layer', Severity::Info(), 'A layer has no size and will not print.', $view_id, array( $id ), array( 'type' => 'remove_layer' ) ) );
			return;
		}
		if ( ! LayerBounds::intersects( $bounds, $trim ) ) {
			$report->add( new Finding( 'off_canvas', Severity::Blocker(), 'An object is completely outside the print area.', $view_id, array( $id ), array( 'type' => 'remove_layer' ) ) );
			return;
		}
		if ( ! LayerBounds::inside( $bounds, $trim ) ) {
			$report->add( new Finding( 'crosses_trim', Severity::Warning(), 'An object extends past the print area edge and will be cut off.', $view_id, array( $id ), array( 'type' => 'fit_to_area' ) ) );
		} elseif ( ! LayerBounds::inside( $bounds, $safe ) ) {
			$report->add( new Finding( 'outside_safe_zone', Severity::Warning(), sprintf( 'An object is inside the %s mm safe margin and may be trimmed.', rtrim( rtrim( number_format( $area->safeMm, 2, '.', '' ), '0' ), '.' ) ), $view_id, array( $id ), array( 'type' => 'fit_to_safe' ) ) );
		}

		foreach ( array( 'fill', 'stroke', 'color' ) as $key ) {
			if ( ! empty( $layer[ $key ] ) && is_string( $layer[ $key ] ) && strncmp( $layer[ $key ], '#', strlen( '#' ) ) === 0 ) {
				$colors[ strtolower( $layer[ $key ] ) ] = true;
			}
		}

		if ( 'text' === $type ) {
			$this->checkText( $report, $layer, $view_id, $id, $profile );
		} elseif ( 'image' === $type ) {
			$this->checkImage( $report, $layer, $view_id, $id, $bounds, $assets, $profile );
		}

		$stroke_width = (float) ( $layer['strokeWidth'] ?? 0 );
		if ( $stroke_width > 0 && $stroke_width < $profile->minStrokePt && ! empty( $layer['stroke'] ) ) {
			$report->add(
				new Finding(
					'hairline',
					Severity::Warning(),
					sprintf( 'A stroke is thinner than %s pt and may not print.', $profile->minStrokePt ),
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
			$report->add( new Finding( 'gradient_not_allowed', Severity::Warning(), sprintf( 'Gradients cannot be reproduced with %s.', $profile->method->label() ), $view_id, array( $id ) ) );
		}
	}

	/**
	 * @param array<string, mixed> $layer Layer.
	 */
	private function checkText( PreflightReport $report, array $layer, string $view_id, string $id, PrintMethodProfile $profile ): void {
		$size = (float) ( $layer['fontSize'] ?? 0 ) * (float) ( $layer['scaleY'] ?? 1 );
		if ( '' === trim( (string) ( $layer['text'] ?? '' ) ) ) {
			$report->add( new Finding( 'empty_text', Severity::Info(), 'A text object is empty.', $view_id, array( $id ), array( 'type' => 'remove_layer' ) ) );
			return;
		}
		if ( $size > 0 && $size < $profile->minTextPt ) {
			$report->add(
				new Finding(
					'text_too_small',
					Severity::Warning(),
					sprintf( 'Text below %s pt may be unreadable when printed.', $profile->minTextPt ),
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
			$report->add( new Finding( 'missing_asset', Severity::Blocker(), 'An image file is missing. Re-upload it or remove the layer.', $view_id, array( $id ) ) );
			return;
		}
		if ( ! $profile->allowRaster && ! $is_vector ) {
			$report->add( new Finding( 'raster_not_allowed', Severity::Blocker(), sprintf( '%s needs vector artwork. Photos and PNG files cannot be used.', $profile->method->label() ), $view_id, array( $id ) ) );
			return;
		}
		if ( $is_vector || 0 === $profile->minDpi ) {
			return;
		}
		$source   = $assets[ $asset_id ];
		$placed_w = (float) ( $layer['width'] ?? 0 ) * (float) ( $layer['scaleX'] ?? 1 );
		$placed_h = (float) ( $layer['height'] ?? 0 ) * (float) ( $layer['scaleY'] ?? 1 );
		$dpi      = min( Units::effectiveDpi( (int) $source['width'], $placed_w ), Units::effectiveDpi( (int) $source['height'], $placed_h ) );
		if ( $dpi < $profile->minDpi ) {
			$report->add(
				new Finding(
					'low_dpi',
					$dpi < $profile->minDpi / 2 ? Severity::Blocker() : Severity::Warning(),
					sprintf( 'This image prints at %d DPI. At least %d DPI is needed for a sharp result.', (int) round( $dpi ), $profile->minDpi ),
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
			$report->add( new Finding( 'distorted', Severity::Info(), 'An image is stretched unevenly.', $view_id, array( $id ), array( 'type' => 'reset_aspect' ) ) );
		}
	}
}
