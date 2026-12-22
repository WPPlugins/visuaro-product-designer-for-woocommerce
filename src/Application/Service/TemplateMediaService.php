<?php
/**
 * Merchant template management: create from photos, views, images, colorways.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Application\Service;

use Visuaro\ProductDesigner\Database\Repositories\PrintAreaRepository;
use Visuaro\ProductDesigner\Database\Repositories\TemplateRepository;
use Visuaro\ProductDesigner\Domain\PrintArea\TemplatePresets;
use Visuaro\ProductDesigner\Infrastructure\Image\ImageProcessor;
use Visuaro\ProductDesigner\Infrastructure\Image\MetadataStripper;
use Visuaro\ProductDesigner\Infrastructure\Storage\StorageManager;
use Visuaro\ProductDesigner\Security\Audit\AuditLogger;
use Visuaro\ProductDesigner\Security\Sanitizer\FilenameSanitizer;
use Visuaro\ProductDesigner\Security\Sanitizer\SvgSanitizer;
use Visuaro\ProductDesigner\Security\Validator\MagicByteValidator;
use Visuaro\ProductDesigner\Support\Json;
use Visuaro\ProductDesigner\Support\Result;
use Visuaro\ProductDesigner\Support\Str;

defined( 'ABSPATH' ) || exit;

/**
 * A template is a manifest (views, layers, colorways, physical size) plus
 * print area rows. Merchants build one from their own product photos: one
 * photo per view, an optional colour mask, and the areas drawn on top.
 */
final class TemplateMediaService {

	private TemplateRepository $templates;
	private PrintAreaRepository $print_areas;
	private TemplateService $service;
	private StorageManager $storage;
	private MagicByteValidator $magic;
	private SvgSanitizer $svg;
	private AuditLogger $audit;
	private ImageProcessor $images;
	private const ROLES = array( 'base', 'colorable', 'shadow', 'highlight', 'texture', 'occlusion' );

	public function __construct( TemplateRepository $templates, PrintAreaRepository $print_areas, TemplateService $service, StorageManager $storage, MagicByteValidator $magic, SvgSanitizer $svg, AuditLogger $audit, ?ImageProcessor $images = null ) {
		$images          ??= new ImageProcessor();
		$this->templates   = $templates;
		$this->print_areas = $print_areas;
		$this->service     = $service;
		$this->storage     = $storage;
		$this->magic       = $magic;
		$this->svg         = $svg;
		$this->audit       = $audit;
		$this->images      = $images;
	}

	/**
	 * Create a template from a preset plus uploaded photos.
	 *
	 * @param array<string, array{path: string, mime: string}> $images  View id => validated upload (base photo).
	 * @param array<string, array{path: string, mime: string}> $masks   View id => validated upload (white silhouette mask).
	 * @param list<array{id: string, name: string}>            $views   Views; empty means the preset's views.
	 * @param list<array{name: string, hex: string}>           $colors  Colorways.
	 * @return Result<int>
	 */
	public function create( string $name, string $preset_id, string $category, array $views, array $images, array $masks, array $colors ): Result {
		$preset = TemplatePresets::get( $preset_id ) ?? TemplatePresets::get( 'custom' );
		$name   = sanitize_text_field( $name );
		if ( '' === $name ) {
			return Result::fail( 'invalid_name', __( 'Give the template a name.', 'visuaro-product-designer-for-woocommerce' ), array( 'status' => 422 ) );
		}
		$views    = $this->cleanViews( $views ) ?: (array) $preset['views'];
		$view_ids = array_column( $views, 'id' );
		$layers   = array();
		foreach ( $images as $view => $file ) {
			$key = in_array( $view, $view_ids, true ) ? $this->storeFile( $file['path'], $file['mime'] ) : null;
			if ( null !== $key ) {
				$layers[] = array(
					'role' => 'base',
					'src'  => $key,
					'view' => $view,
				);
			} elseif ( '' !== $this->store_error ) {
				return Result::fail( 'image_rejected', $this->store_error, array( 'status' => 422 ) );
			}
		}
		foreach ( $masks as $view => $file ) {
			$key = in_array( $view, $view_ids, true ) ? $this->storeFile( $file['path'], $file['mime'] ) : null;
			if ( null === $key && '' !== $this->store_error ) {
				return Result::fail( 'image_rejected', $this->store_error, array( 'status' => 422 ) );
			}
			if ( null !== $key ) {
				$layers[] = array(
					'role'      => 'colorable',
					'src'       => $key,
					'view'      => $view,
					'tint_mode' => 'multiply',
				);
			}
		}
		$areas = array();
		foreach ( (array) $preset['print_areas'] as $area ) {
			if ( in_array( $area['view'], $view_ids, true ) ) {
				$areas[] = $area;
			}
		}
		foreach ( $view_ids as $view ) {
			if ( ! in_array( $view, array_column( $areas, 'view' ), true ) ) {
				$areas[] = array(
					'id'            => $view . '-area',
					'view'          => $view,
					'name'          => __( 'Print area', 'visuaro-product-designer-for-woocommerce' ),
					'shape'         => 'rect',
					'bounds_mm'     => array(
						'w' => 200,
						'h' => 250,
					),
					'bleed_mm'      => 0,
					'safe_mm'       => 3,
					'target_dpi'    => \Visuaro\ProductDesigner\Admin\Settings\Settings::defaultDpi(),
					'mockup'        => array(
						'x' => 0.3,
						'y' => 0.3,
						'w' => 0.4,
						'h' => 0.4,
					),
					'print_methods' => array(),
				);
			}
		}
		$manifest = array(
			'id'          => 'custom-' . Str::slug( $name, 40 ) . '-' . wp_generate_password( 5, false ),
			'name'        => $name,
			'category'    => sanitize_text_field( $category ) ?: (string) $preset['category'],
			'preset'      => $preset_id,
			'physical'    => $preset['physical'],
			'views'       => $views,
			'layers'      => $layers,
			'print_areas' => $areas,
			'colorways'   => $this->cleanColors( $colors ) ?: (array) $preset['colorways'],
		);
		$result   = $this->service->saveManifest( $manifest, 'custom' );
		if ( $result->isOk() ) {
			$this->audit->record( 'template.created', 'template', (int) $result->value() );
		}
		return $result;
	}

	/**
	 * Add or replace the image for one role of one view.
	 *
	 * @return Result<array{url: string, role: string, view: string}>
	 */
	public function setViewImage( int $template_id, string $view, string $role, string $path, string $mime ): Result {
		$row = $this->templates->find( $template_id );
		if ( null === $row || ! in_array( $role, self::ROLES, true ) ) {
			return Result::fail( 'not_found', __( 'Template not found.', 'visuaro-product-designer-for-woocommerce' ), array( 'status' => 404 ) );
		}
		$key = $this->storeFile( $path, $mime );
		if ( null === $key ) {
			return Result::fail( 'store_failed', '' !== $this->store_error ? $this->store_error : __( 'The image could not be stored.', 'visuaro-product-designer-for-woocommerce' ), array( 'status' => 422 ) );
		}
		$manifest = $this->templates->manifest( $row );
		$layers   = array();
		$unused   = array();
		foreach ( $manifest['layers'] ?? array() as $layer ) {
			if ( is_array( $layer ) && ( $layer['role'] ?? '' ) === $role && ( $layer['view'] ?? '*' ) === $view ) {
				$unused[] = (string) ( $layer['src'] ?? '' );
				continue;
			}
			if ( 'base' === $role && is_array( $layer ) && 'overprint' === ( $layer['role'] ?? '' ) && ( $layer['view'] ?? '*' ) === $view ) {
				// Marks parts of the old photo (such as drawstrings), so it cannot fit the new one.
				$unused[] = (string) ( $layer['src'] ?? '' );
				continue;
			}
			$layers[] = $layer;
		}
		$entry = array(
			'role' => $role,
			'src'  => $key,
			'view' => $view,
		);
		if ( 'colorable' === $role ) {
			$entry['tint_mode'] = 'multiply';
		}
		if ( 'shadow' === $role ) {
			$entry['blend'] = 'multiply';
		}
		$layers[]           = $entry;
		$manifest['layers'] = $layers;
		$this->templates->update(
			$template_id,
			array(
				'manifest'   => Json::encode( $manifest ),
				'updated_at' => $this->templates->now(),
			)
		);
		$this->forget( $unused );
		wp_cache_flush_group( 'visuaro' );
		$this->audit->record(
			'template.image_set',
			'template',
			$template_id,
			null,
			array(
				'view' => $view,
				'role' => $role,
			)
		);
		return Result::ok(
			array(
				'url'  => (string) $this->storage->driver()->publicUrl( $key ),
				'role' => $role,
				'view' => $view,
			)
		);
	}

	public function removeViewImage( int $template_id, string $view, string $role ): Result {
		$row = $this->templates->find( $template_id );
		if ( null === $row ) {
			return Result::fail( 'not_found', __( 'Template not found.', 'visuaro-product-designer-for-woocommerce' ), array( 'status' => 404 ) );
		}
		$manifest = $this->templates->manifest( $row );
		$layers   = array();
		$unused   = array();
		foreach ( $manifest['layers'] ?? array() as $layer ) {
			if ( is_array( $layer ) && ( $layer['role'] ?? '' ) === $role && ( $layer['view'] ?? '*' ) === $view ) {
				$unused[] = (string) ( $layer['src'] ?? '' );
				continue;
			}
			$layers[] = $layer;
		}
		$manifest['layers'] = array_values( $layers );
		$this->templates->update(
			$template_id,
			array(
				'manifest'   => Json::encode( $manifest ),
				'updated_at' => $this->templates->now(),
			)
		);
		$this->forget( $unused );
		wp_cache_flush_group( 'visuaro' );
		return Result::ok( true );
	}

	/**
	 * Update name, category, views, colorways and physical size. Views that
	 * disappear lose their images and print areas.
	 *
	 * @param array<string, mixed> $meta Fields.
	 * @return Result<array<string, mixed>> Updated manifest.
	 */
	public function updateMeta( int $template_id, array $meta ): Result {
		$row = $this->templates->find( $template_id );
		if ( null === $row ) {
			return Result::fail( 'not_found', __( 'Template not found.', 'visuaro-product-designer-for-woocommerce' ), array( 'status' => 404 ) );
		}
		$manifest = $this->templates->manifest( $row );
		$data     = array( 'updated_at' => $this->templates->now() );
		$unused   = array();
		if ( isset( $meta['name'] ) && '' !== sanitize_text_field( (string) $meta['name'] ) ) {
			$manifest['name'] = sanitize_text_field( (string) $meta['name'] );
			$data['name']     = $manifest['name'];
		}
		if ( isset( $meta['category'] ) ) {
			$manifest['category'] = sanitize_text_field( (string) $meta['category'] );
			$data['category']     = $manifest['category'];
		}
		if ( isset( $meta['colorways'] ) && is_array( $meta['colorways'] ) ) {
			$manifest['colorways'] = $this->cleanColors( $meta['colorways'] );
		}
		if ( isset( $meta['physical'] ) && is_array( $meta['physical'] ) ) {
			$manifest['physical'] = array(
				'width_mm'  => max( 0.0, (float) ( $meta['physical']['width_mm'] ?? 0 ) ),
				'height_mm' => max( 0.0, (float) ( $meta['physical']['height_mm'] ?? 0 ) ),
			);
		}
		if ( isset( $meta['views'] ) && is_array( $meta['views'] ) ) {
			$views = $this->cleanViews( $meta['views'] );
			if ( array() !== $views ) {
				$keep   = array_column( $views, 'id' );
				$layers = array();
				foreach ( $manifest['layers'] ?? array() as $layer ) {
					$view = (string) ( $layer['view'] ?? '*' );
					if ( '*' === $view || in_array( $view, $keep, true ) ) {
						$layers[] = $layer;
					} else {
						$unused[] = (string) ( $layer['src'] ?? '' );
					}
				}
				$manifest['layers'] = $layers;
				$manifest['views']  = $views;
				foreach ( $this->print_areas->listForTemplate( $template_id ) as $area ) {
					if ( ! in_array( (string) $area['view_id'], $keep, true ) ) {
						$this->print_areas->delete( (int) $area['id'] );
					}
				}
			}
		}
		$data['manifest'] = Json::encode( $manifest );
		$this->templates->update( $template_id, $data );
		$this->forget( $unused );
		wp_cache_flush_group( 'visuaro' );
		$this->audit->record( 'template.updated', 'template', $template_id );
		return Result::ok( $manifest );
	}

	/**
	 * @return Result<int> New template id.
	 */
	public function duplicate( int $template_id ): Result {
		$row = $this->templates->find( $template_id );
		if ( null === $row ) {
			return Result::fail( 'not_found', __( 'Template not found.', 'visuaro-product-designer-for-woocommerce' ), array( 'status' => 404 ) );
		}
		$manifest         = $this->templates->manifest( $row );
		$manifest['id']   = Str::slug( (string) $row['slug'], 50 ) . '-copy-' . wp_generate_password( 4, false );
		$manifest['name'] = sprintf( /* translators: %s: template name */ __( '%s (copy)', 'visuaro-product-designer-for-woocommerce' ), (string) $row['name'] );
		$areas            = array();
		foreach ( $this->print_areas->listForTemplate( $template_id ) as $area ) {
			$geometry = Json::decode( (string) $area['geometry'] ) ?? array();
			$areas[]  = array_merge(
				$geometry,
				array(
					'id'            => $area['area_key'],
					'view'          => $area['view_id'],
					'name'          => $area['name'],
					'bleed_mm'      => $area['bleed_mm'],
					'safe_mm'       => $area['safe_mm'],
					'target_dpi'    => $area['target_dpi'],
					'print_methods' => Json::decode( (string) $area['methods'] ) ?? array(),
				)
			);
		}
		$manifest['print_areas'] = $areas;
		return $this->service->saveManifest( $manifest, 'custom' );
	}

	/** Why the last storeFile() call failed, for the admin. */
	private string $store_error = '';

	/**
	 * Store an uploaded photo or SVG as a public mockup layer; returns the storage key.
	 * Mockups are drawn by the browser, so formats browsers cannot show (TIFF, HEIC)
	 * are converted to PNG when this server can read them.
	 */
	private function storeFile( string $path, string $mime ): ?string {
		$this->store_error = '';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$bytes = (string) file_get_contents( $path );
		if ( $this->magic->detect( $path ) !== $mime ) {
			$this->store_error = __( 'The file content does not match an image type.', 'visuaro-product-designer-for-woocommerce' );
			return null;
		}
		if ( 'image/svg+xml' === $mime ) {
			$clean = $this->svg->sanitize( $bytes );
			if ( $clean->isFail() ) {
				$this->store_error = $clean->message();
				return null;
			}
			$bytes = (string) $clean->value();
		} elseif ( ! in_array( $mime, ImageProcessor::WEB_DISPLAY, true ) ) {
			$png = in_array( $mime, $this->images->decodableMimes(), true ) ? $this->images->toPng( $path, $mime ) : null;
			if ( null === $png ) {
				/* translators: %s: file format such as TIFF */
				$this->store_error = sprintf( __( 'Browsers cannot show %s product photos and this server cannot convert them. Save the photo as JPEG, PNG or WebP and upload it again.', 'visuaro-product-designer-for-woocommerce' ), strtoupper( FilenameSanitizer::extensionFor( $mime ) ) );
				return null;
			}
			$bytes = $png;
			$mime  = 'image/png';
		} else {
			// Public files: drop EXIF, GPS and text metadata and anything after the image data.
			$stripped = ( new MetadataStripper() )->strip( $bytes, $mime );
			if ( null === $stripped ) {
				$this->store_error = __( 'The image file is corrupt or contains unexpected data.', 'visuaro-product-designer-for-woocommerce' );
				return null;
			}
			$bytes = $stripped;
		}
		$key = $this->storage->newKey( 'public', FilenameSanitizer::extensionFor( $mime ), 'mockups' );
		if ( ! $this->storage->driver()->put( $key, $bytes ) ) {
			$this->store_error = __( 'The image could not be stored.', 'visuaro-product-designer-for-woocommerce' );
			return null;
		}
		return $key;
	}

	/**
	 * Delete images a template no longer uses. Files outside the mockup folder
	 * are never touched, and an image a copy of the template still shows stays.
	 *
	 * @param list<string> $keys Storage keys.
	 */
	private function forget( array $keys ): void {
		foreach ( array_unique( $keys ) as $key ) {
			if ( TemplateService::isMockupFile( $key ) && ! $this->templates->usesFile( $key ) ) {
				$this->storage->driver()->delete( $key );
			}
		}
	}

	/**
	 * @param list<mixed> $views Raw views.
	 * @return list<array{id: string, name: string}>
	 */
	private function cleanViews( array $views ): array {
		$out  = array();
		$seen = array();
		foreach ( $views as $view ) {
			$id   = Str::slug( (string) ( is_array( $view ) ? ( $view['id'] ?? $view['name'] ?? '' ) : $view ), 40 );
			$name = sanitize_text_field( (string) ( is_array( $view ) ? ( $view['name'] ?? $id ) : $view ) );
			if ( '' === $id || isset( $seen[ $id ] ) ) {
				continue;
			}
			$seen[ $id ] = true;
			$out[]       = array(
				'id'   => $id,
				'name' => $name ?: ucfirst( $id ),
			);
		}
		return array_slice( $out, 0, 12 );
	}

	/**
	 * @param list<mixed> $colors Raw colorways.
	 * @return list<array{name: string, hex: string}>
	 */
	private function cleanColors( array $colors ): array {
		$out = array();
		foreach ( $colors as $color ) {
			$hex = sanitize_hex_color( (string) ( is_array( $color ) ? ( $color['hex'] ?? '' ) : $color ) );
			if ( ! $hex ) {
				continue;
			}
			$out[] = array(
				'name' => sanitize_text_field( (string) ( is_array( $color ) ? ( $color['name'] ?? $hex ) : $hex ) ) ?: $hex,
				'hex'  => $hex,
			);
		}
		return array_slice( $out, 0, 40 );
	}
}
