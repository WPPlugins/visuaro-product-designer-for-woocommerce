<?php
/**
 * Product type presets for new templates.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Domain\PrintArea;

defined( 'ABSPATH' ) || exit;

/**
 * Sensible starting points when a merchant creates a template from their own
 * product photos: which views exist, the physical print sizes and where the
 * areas roughly sit on a typical photo. Everything can be adjusted afterwards.
 */
final class TemplatePresets {

	/**
	 * @return array<string, array<string, mixed>>
	 */
	public static function all(): array {
		$tee_colors = array(
			array(
				'name' => 'White',
				'hex'  => '#ffffff',
			),
			array(
				'name' => 'Black',
				'hex'  => '#1f2937',
			),
			array(
				'name' => 'Navy',
				'hex'  => '#1e3a8a',
			),
			array(
				'name' => 'Red',
				'hex'  => '#b91c1c',
			),
			array(
				'name' => 'Heather Grey',
				'hex'  => '#9ca3af',
			),
		);
		$apparel    = array( 'dtg', 'dtf', 'screen', 'vinyl', 'embroidery' );
		return array(
			'tshirt'   => self::preset(
				'T-shirt (front and back)',
				'apparel/t-shirts',
				array(
					'front' => 'Front',
					'back'  => 'Back',
				),
				array( self::area( 'front-chest', 'front', 'Front chest', 305, 406, 0.31, 0.29, 0.38, 0.5, $apparel ), self::area( 'full-back', 'back', 'Full back', 305, 406, 0.31, 0.27, 0.38, 0.5, $apparel ) ),
				$tee_colors,
				480,
				640
			),
			'hoodie'   => self::preset(
				'Hoodie (front and back)',
				'apparel/hoodies',
				array(
					'front' => 'Front',
					'back'  => 'Back',
				),
				array( self::area( 'front', 'front', 'Front', 280, 300, 0.32, 0.36, 0.36, 0.38, $apparel ), self::area( 'back', 'back', 'Back', 305, 406, 0.31, 0.28, 0.38, 0.48, $apparel ) ),
				$tee_colors,
				560,
				760
			),
			'cap'      => self::preset(
				'Cap',
				'headwear',
				array(
					'front' => 'Front',
					'side'  => 'Side',
				),
				array( self::area( 'front-panel', 'front', 'Front panel', 120, 60, 0.32, 0.3, 0.36, 0.2, array( 'embroidery', 'vinyl', 'dtf' ) ), self::area( 'side', 'side', 'Side', 70, 40, 0.55, 0.42, 0.22, 0.14, array( 'embroidery', 'vinyl' ) ) ),
				array(
					array(
						'name' => 'Black',
						'hex'  => '#111827',
					),
					array(
						'name' => 'Navy',
						'hex'  => '#1e3a8a',
					),
					array(
						'name' => 'White',
						'hex'  => '#ffffff',
					),
					array(
						'name' => 'Khaki',
						'hex'  => '#a16207',
					),
				),
				300,
				200
			),
			'mug'      => self::preset(
				'Mug (wrap)',
				'drinkware',
				array(
					'front' => 'Front',
					'wrap'  => 'Full wrap',
				),
				array( self::area( 'front', 'front', 'Front', 90, 80, 0.2, 0.22, 0.42, 0.55, array( 'sublimation', 'uv' ) ), self::area( 'wrap', 'wrap', 'Full wrap', 200, 90, 0.05, 0.2, 0.9, 0.6, array( 'sublimation' ) ) ),
				array(
					array(
						'name' => 'White',
						'hex'  => '#ffffff',
					),
					array(
						'name' => 'Black',
						'hex'  => '#111827',
					),
				),
				120,
				100
			),
			'tote'     => self::preset(
				'Tote bag',
				'bags',
				array(
					'front' => 'Front',
					'back'  => 'Back',
				),
				array( self::area( 'front', 'front', 'Front', 280, 300, 0.25, 0.4, 0.5, 0.45, $apparel ), self::area( 'back', 'back', 'Back', 280, 300, 0.25, 0.4, 0.5, 0.45, $apparel ) ),
				array(
					array(
						'name' => 'Natural',
						'hex'  => '#e7dcc3',
					),
					array(
						'name' => 'Black',
						'hex'  => '#1f2937',
					),
				),
				380,
				420
			),
			'phone'    => self::preset( 'Phone case', 'tech', array( 'back' => 'Back' ), array( self::area( 'back', 'back', 'Back', 75, 155, 0.12, 0.06, 0.76, 0.88, array( 'uv', 'sublimation' ) ) ), array(), 80, 165 ),
			'poster'   => self::preset( 'Flat print (poster, card, sticker)', 'print', array( 'front' => 'Front' ), array( self::area( 'front', 'front', 'Front', 297, 420, 0.05, 0.05, 0.9, 0.9, array( 'digital', 'offset', 'wide_format' ) ) ), array(), 300, 425 ),
			'twosided' => self::preset(
				'Flat print, two sided',
				'print',
				array(
					'front' => 'Front',
					'back'  => 'Back',
				),
				array( self::area( 'front', 'front', 'Front', 85, 55, 0.05, 0.05, 0.9, 0.9, array( 'digital', 'offset' ) ), self::area( 'back', 'back', 'Back', 85, 55, 0.05, 0.05, 0.9, 0.9, array( 'digital', 'offset' ) ) ),
				array(),
				90,
				60
			),
			'custom'   => self::preset( 'Custom (one view, one area)', 'custom', array( 'front' => 'Front' ), array( self::area( 'main', 'front', 'Print area', 200, 250, 0.25, 0.25, 0.5, 0.5, array() ) ), array(), 0, 0 ),
		);
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public static function get( string $id ): ?array {
		return self::all()[ $id ] ?? null;
	}

	/**
	 * @param array<string, string>          $views  View id => name.
	 * @param list<array<string, mixed>>     $areas  Print areas.
	 * @param list<array{name: string, hex: string}> $colors Colorways.
	 * @return array<string, mixed>
	 */
	private static function preset( string $name, string $category, array $views, array $areas, array $colors, int $w_mm, int $h_mm ): array {
		$list = array();
		foreach ( $views as $id => $label ) {
			$list[] = array(
				'id'   => $id,
				'name' => $label,
			);
		}
		return array(
			'name'        => $name,
			'category'    => $category,
			'views'       => $list,
			'print_areas' => $areas,
			'colorways'   => $colors,
			'physical'    => $w_mm > 0 ? array(
				'width_mm'  => $w_mm,
				'height_mm' => $h_mm,
			) : array(),
		);
	}

	/**
	 * @param list<string> $methods Allowed print methods.
	 * @return array<string, mixed>
	 */
	private static function area( string $id, string $view, string $name, float $w, float $h, float $mx, float $my, float $mw, float $mh, array $methods ): array {
		return array(
			'id'            => $id,
			'view'          => $view,
			'name'          => $name,
			'shape'         => 'rect',
			'bounds_mm'     => array(
				'w' => $w,
				'h' => $h,
			),
			'bleed_mm'      => 0,
			'safe_mm'       => 3,
			'target_dpi'    => \Visuaro\ProductDesigner\Admin\Settings\Settings::defaultDpi(),
			'mockup'        => array(
				'x' => $mx,
				'y' => $my,
				'w' => $mw,
				'h' => $mh,
			),
			'print_methods' => $methods,
		);
	}
}
