<?php
/**
 * Product configuration resolver.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Application\Service;

use Visuaro\ProductDesigner\Domain\Design\DesignDocument;
use Visuaro\ProductDesigner\Admin\Settings\Settings;
use Visuaro\ProductDesigner\Database\Repositories\PrintAreaRepository;
use Visuaro\ProductDesigner\Database\Repositories\ProductConfigRepository;
use Visuaro\ProductDesigner\Database\Repositories\TemplateRepository;
use Visuaro\ProductDesigner\Domain\PrintArea\PrintArea;
use Visuaro\ProductDesigner\Domain\PrintMethod\PrintMethod;
use Visuaro\ProductDesigner\Domain\PrintMethod\PrintMethodProfile;
use Visuaro\ProductDesigner\Infrastructure\Storage\StorageManager;

defined( 'ABSPATH' ) || exit;

/**
 * Turns the stored product configuration plus its template into the data the
 * editor, the pricing engine and the preflight engine need.
 */
final class ProductConfigService {

	private ProductConfigRepository $configs;
	private TemplateRepository $templates;
	private PrintAreaRepository $print_areas;
	private StorageManager $storage;
	private Settings $settings;
	public function __construct( ProductConfigRepository $configs, TemplateRepository $templates, PrintAreaRepository $print_areas, StorageManager $storage, Settings $settings ) {
		$this->configs     = $configs;
		$this->templates   = $templates;
		$this->print_areas = $print_areas;
		$this->storage     = $storage;
		$this->settings    = $settings;
	}

	public function isEnabled( int $product_id, int $variation_id = 0 ): bool {
		$config = $this->configs->findForProduct( $product_id, $variation_id );
		return null !== $config && (int) $config['enabled'] === 1;
	}

	/**
	 * Whether the visitor may see a product: published ones (including ones
	 * hidden from the shop listing and only reached by a direct link), or
	 * unpublished ones the visitor may read. A variation has to belong to it.
	 */
	public static function viewable( int $product_id, int $variation_id = 0 ): bool {
		$parent  = (int) wp_get_post_parent_id( $product_id );
		$post_id = $parent > 0 ? $parent : $product_id;
		if ( $variation_id > 0 && $variation_id !== $product_id && (int) wp_get_post_parent_id( $variation_id ) !== $post_id ) {
			return false;
		}
		if ( 'publish' === get_post_status( $post_id ) && ! post_password_required( $post_id ) ) {
			return true;
		}
		return current_user_can( 'read_post', $post_id );
	}

	/**
	 * Whether a design matches the print areas of a variation. A design saved
	 * for the same variation always does; otherwise every view it uses must
	 * have the size of that variation's print area (within 1%).
	 */
	public function fits( DesignDocument $document, int $product_id, int $variation_id ): bool {
		if ( ! $this->sizeAllowed( $document, $product_id, $variation_id ) ) {
			return false;
		}
		if ( (int) ( $document->toArray()['variationId'] ?? 0 ) === $variation_id ) {
			return true;
		}
		$areas = $this->designAreas( $document, $product_id, $variation_id );
		$used  = $document->usedViewIds();
		foreach ( $document->views() as $view ) {
			$id = (string) ( $view['id'] ?? '' );
			$w  = (float) ( $view['width'] ?? 0 );
			$h  = (float) ( $view['height'] ?? 0 );
			if ( ! isset( $areas[ $id ] ) || $w <= 0 || $h <= 0 ) {
				if ( in_array( $id, $used, true ) ) {
					return false;
				}
				continue;
			}
			if ( abs( $areas[ $id ]->widthPt() - $w ) > $w * 0.01 || abs( $areas[ $id ]->heightPt() - $h ) > $h * 0.01 ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether the size a design was made at may be ordered. Always true for
	 * products with a fixed size, whose print area never depends on the design.
	 */
	public function sizeAllowed( DesignDocument $document, int $product_id, int $variation_id ): bool {
		/**
		 * Filter whether the size of a design is allowed on a product, for
		 * products whose shoppers choose the size themselves.
		 *
		 * @since 1.7.0
		 * @param bool           $allowed      Allowed.
		 * @param DesignDocument $document     Design.
		 * @param int            $product_id   Product.
		 * @param int            $variation_id Variation.
		 */
		return (bool) apply_filters( 'visuaro/design/size_allowed', true, $document, $product_id, $variation_id );
	}

	/**
	 * Full resolved configuration.
	 *
	 * @return array<string, mixed>|null Null when the product has no designer.
	 */
	public function resolve( int $product_id, int $variation_id = 0 ): ?array {
		$config = $this->configs->findForProduct( $product_id, $variation_id );
		if ( null === $config || 1 !== (int) $config['enabled'] ) {
			return null;
		}
		$settings = is_array( $config['settings'] ) ? $config['settings'] : array();
		$template = ! empty( $config['template_id'] ) ? $this->templates->find( (int) $config['template_id'] ) : null;
		$manifest = null !== $template ? $this->templates->manifest( $template ) : array();
		$areas    = $this->printAreas( $template, $manifest, $settings );
		$chosen   = (string) ( $settings['print_method'] ?? '' );
		$method   = PrintMethod::tryFrom( '' !== $chosen ? $chosen : $this->settings->string( 'default_print_method' ) ) ?? PrintMethod::Dtg();

		$resolved = array(
			'product_id'   => $product_id,
			'variation_id' => $variation_id,
			'template'     => null !== $template ? $this->templateForEditor( $template, $manifest ) : null,
			'print_areas'  => array_map( static fn( PrintArea $a ): array => $a->toArray(), $areas ),
			'print_method' => $method->value,
			'profile'      => $this->profile( $method )->toArray(),
			'settings'     => array_merge(
				array(
					'allow_uploads'   => true,
					'allow_text'      => true,
					'allow_shapes'    => true,
					'allow_clipart'   => true,
					'allow_qr'        => true,
					'max_layers'      => 200,
					'require_design'  => false,
				),
				$settings
			),
		);

		/**
		 * Filter the resolved product designer configuration.
		 *
		 * @since 1.0.0
		 * @param array<string, mixed> $resolved     Configuration.
		 * @param int                  $product_id   Product id.
		 * @param int                  $variation_id Variation id.
		 */
		return (array) apply_filters( 'visuaro/product/config', $resolved, $product_id, $variation_id );
	}

	/**
	 * @return array<string, PrintArea> Keyed by view id.
	 */
	public function printAreasByView( int $product_id, int $variation_id = 0 ): array {
		return self::areasByView( $this->resolve( $product_id, $variation_id )['print_areas'] ?? array() );
	}

	/**
	 * Print areas a design is checked and printed with. They are the product's
	 * own, unless the product lets shoppers choose the size.
	 *
	 * @return array<string, PrintArea> Keyed by view id.
	 */
	public function designAreas( DesignDocument $document, int $product_id, int $variation_id = 0 ): array {
		$areas = $this->resolve( $product_id, $variation_id )['print_areas'] ?? array();
		/**
		 * Filter the print areas (as returned by PrintArea::toArray()) used for one design.
		 *
		 * @since 1.7.0
		 * @param list<array<string, mixed>> $areas        Print areas of the product.
		 * @param DesignDocument             $document     Design.
		 * @param int                        $product_id   Product.
		 * @param int                        $variation_id Variation.
		 */
		return self::areasByView( (array) apply_filters( 'visuaro/design/areas', $areas, $document, $product_id, $variation_id ) );
	}

	/**
	 * @param array<int|string, mixed> $areas Print areas as arrays.
	 * @return array<string, PrintArea> Keyed by view id.
	 */
	private static function areasByView( array $areas ): array {
		$out = array();
		foreach ( $areas as $area ) {
			if ( ! is_array( $area ) ) {
				continue;
			}
			$object                 = PrintArea::fromArray(
				array(
					'area_key'   => $area['key'],
					'view_id'    => $area['viewId'],
					'name'       => $area['name'],
					'bleed_mm'   => $area['bleedMm'],
					'safe_mm'    => $area['safeMm'],
					'target_dpi' => $area['targetDpi'],
					'methods'    => $area['methods'],
					'geometry'   => array(
						'shape'     => $area['shape'],
						'bounds_mm' => array(
							'w' => $area['widthMm'],
							'h' => $area['heightMm'],
						),
						'mockup'    => $area['mockup'],
						'path'      => $area['path'],
						'params'    => $area['params'],
					),
				)
			);
			$out[ $object->viewId ] = $object;
		}
		return $out;
	}

	public function profile( PrintMethod $method ): PrintMethodProfile {
		$profile = PrintMethodProfile::for( $method );
		/**
		 * Filter the constraints applied for a print method.
		 *
		 * @since 1.0.0
		 * @param PrintMethodProfile $profile Profile.
		 * @param PrintMethod        $method  Method.
		 */
		$filtered = apply_filters( 'visuaro/print_method/profile', $profile, $method );
		return $filtered instanceof PrintMethodProfile ? $filtered : $profile;
	}

	/**
	 * @param array<string, mixed>|null $template Template row.
	 * @param array<string, mixed>      $manifest Manifest.
	 * @param array<string, mixed>      $settings Product settings.
	 * @return list<PrintArea>
	 */
	private function printAreas( ?array $template, array $manifest, array $settings ): array {
		$areas = array();
		if ( null !== $template ) {
			foreach ( $this->print_areas->listForTemplate( (int) $template['id'] ) as $row ) {
				$areas[] = PrintArea::fromArray( $row );
			}
			if ( array() === $areas ) {
				foreach ( $manifest['print_areas'] ?? array() as $entry ) {
					if ( is_array( $entry ) ) {
						$areas[] = PrintArea::fromArray( $entry );
					}
				}
			}
		}
		if ( array() === $areas ) {
			$areas[] = PrintArea::fromArray(
				array(
					'area_key'   => 'main',
					'view_id'    => 'front',
					'name'       => __( 'Print area', 'visuaro-product-designer-for-woocommerce' ),
					'bleed_mm'   => (float) ( $settings['bleed_mm'] ?? 0 ),
					'safe_mm'    => (float) ( $settings['safe_mm'] ?? 3 ),
					'target_dpi' => ! empty( $settings['target_dpi'] ) ? (int) $settings['target_dpi'] : $this->settings->int( 'default_dpi' ),
					'geometry'   => array(
						'shape'     => 'rect',
						'bounds_mm' => array(
							'w' => (float) ( $settings['width_mm'] ?? 200 ),
							'h' => (float) ( $settings['height_mm'] ?? 250 ),
						),
					),
				)
			);
		}
		// Developer only option with no admin field: a list of view ids stored in the
		// product's designer settings (for example written with ProductConfigRepository)
		// limits the template's views on that product. Empty or missing means all views.
		$allowed = $settings['allowed_views'] ?? array();
		if ( is_array( $allowed ) && array() !== $allowed ) {
			$areas = array_values( array_filter( $areas, static fn( PrintArea $a ): bool => in_array( $a->viewId, $allowed, true ) ) );
		}
		return $areas;
	}

	/**
	 * @param array<string, mixed> $template Row.
	 * @param array<string, mixed> $manifest Manifest.
	 * @return array<string, mixed>
	 */
	private function templateForEditor( array $template, array $manifest ): array {
		$layers = array();
		foreach ( $manifest['layers'] ?? array() as $layer ) {
			if ( ! is_array( $layer ) || empty( $layer['src'] ) ) {
				continue;
			}
			$src = (string) $layer['src'];
			$url = strncmp( $src, 'http', strlen( 'http' ) ) === 0 ? $src : $this->storage->driver()->publicUrl( $src );
			if ( null === $url && strncmp( $src, 'library/', strlen( 'library/' ) ) === 0 ) {
				$url = VISUARO_URL . $src;
			}
			$layers[] = array(
				'role'    => (string) ( $layer['role'] ?? 'base' ),
				'view'    => (string) ( $layer['view'] ?? '*' ),
				'url'     => $url,
				'blend'   => (string) ( $layer['blend'] ?? 'normal' ),
				'opacity' => (float) ( $layer['opacity'] ?? 1 ),
			);
		}
		return array(
			'id'        => (int) $template['id'],
			'name'      => (string) $template['name'],
			'category'  => (string) ( $template['category'] ?? '' ),
			'physical'  => $manifest['physical'] ?? array(),
			'layers'    => $layers,
			'colorways' => array_values( array_filter( $manifest['colorways'] ?? array(), 'is_array' ) ),
			'views'     => array_values(
				array_filter(
					$manifest['views'] ?? array(
						array(
							'id'   => 'front',
							'name' => 'Front',
						),
					),
					'is_array'
				)
			),
		);
	}
}
