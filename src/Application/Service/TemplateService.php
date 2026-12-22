<?php
/**
 * Template service.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Application\Service;

use Visuaro\ProductDesigner\Database\Repositories\PrintAreaRepository;
use Visuaro\ProductDesigner\Database\Repositories\TemplateRepository;
use Visuaro\ProductDesigner\Infrastructure\Image\MetadataStripper;
use Visuaro\ProductDesigner\Infrastructure\Storage\StorageManager;
use Visuaro\ProductDesigner\Security\Audit\AuditLogger;
use Visuaro\ProductDesigner\Security\Sanitizer\SvgSanitizer;
use Visuaro\ProductDesigner\Security\Sanitizer\ZipInspector;
use Visuaro\ProductDesigner\Security\Validator\MagicByteValidator;
use Visuaro\ProductDesigner\Support\Json;
use Visuaro\ProductDesigner\Support\Result;
use Visuaro\ProductDesigner\Support\Str;
use Visuaro\ProductDesigner\Support\Uuid;
use ZipArchive;
use Visuaro\ProductDesigner\Support\TempFile;

defined( 'ABSPATH' ) || exit;

/**
 * Installs the bundled mockup library, imports merchant ZIP templates and
 * persists print areas drawn in the admin editor.
 */
final class TemplateService {

	private TemplateRepository $templates;
	private PrintAreaRepository $print_areas;
	private StorageManager $storage;
	private ZipInspector $zip_inspector;
	private MagicByteValidator $magic;
	private SvgSanitizer $svg;
	private AuditLogger $audit;
	public function __construct( TemplateRepository $templates, PrintAreaRepository $print_areas, StorageManager $storage, ZipInspector $zip_inspector, MagicByteValidator $magic, SvgSanitizer $svg, AuditLogger $audit ) {
		$this->templates     = $templates;
		$this->print_areas   = $print_areas;
		$this->storage       = $storage;
		$this->zip_inspector = $zip_inspector;
		$this->magic         = $magic;
		$this->svg           = $svg;
		$this->audit         = $audit;
	}

	/**
	 * Registers every manifest under library/mockups as a bundled template.
	 * Runs on activation and from Tools; existing slugs are updated in place.
	 *
	 * @param bool $only_new Leave templates that are already in the library as they are.
	 * @return int Number of templates installed or refreshed.
	 */
	public function installBundled( bool $only_new = false ): int {
		$count = 0;
		foreach ( glob( VISUARO_PATH . 'library/mockups/*/manifest.json' ) ?: array() as $file ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$manifest = Json::decode( (string) file_get_contents( $file ) );
			if ( null === $manifest || empty( $manifest['id'] ) ) {
				continue;
			}
			if ( $only_new && null !== $this->templates->findBySlugIncludingDeleted( Str::slug( (string) $manifest['id'], 190 ) ) ) {
				continue;
			}
			$dir    = 'library/mockups/' . basename( dirname( $file ) ) . '/';
			$layers = is_array( $manifest['layers'] ?? null ) ? $manifest['layers'] : array();
			foreach ( $layers as $index => $layer ) {
				if ( is_array( $layer ) && ! empty( $layer['src'] ) && strpos( (string) $layer['src'], '/' ) === false ) {
					$layers[ $index ]['src'] = $dir . $layer['src'];
				}
			}
			$manifest['layers'] = $layers;
			if ( $this->saveManifest( $manifest, 'bundled' )->isOk() ) {
				++$count;
			}
		}
		return $count;
	}

	/** Bundled templates this store has never installed, for example after a plugin update. */
	public function countNewBundled(): int {
		$count = 0;
		foreach ( glob( VISUARO_PATH . 'library/mockups/*/manifest.json' ) ?: array() as $file ) {
			if ( null === $this->templates->findBySlugIncludingDeleted( Str::slug( basename( dirname( $file ) ), 190 ) ) ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * @param array<string, mixed> $manifest Manifest.
	 * @return Result<int> Template id.
	 */
	public function saveManifest( array $manifest, string $source = 'custom', ?int $author_id = null ): Result {
		$slug = Str::slug( (string) ( $manifest['id'] ?? '' ), 190 );
		$name = sanitize_text_field( (string) ( $manifest['name'] ?? $slug ) );
		if ( '' === $slug || '' === $name ) {
			return Result::fail( 'invalid_manifest', __( 'The manifest needs an id and a name.', 'visuaro-product-designer-for-woocommerce' ) );
		}
		$manifest['layers'] = self::cleanLayers( $manifest['layers'] ?? array() );
		$existing           = $this->templates->findBySlugIncludingDeleted( $slug );
		$restored           = false;
		if ( null !== $existing && ! empty( $existing['deleted_at'] ) ) {
			if ( 'bundled' === $source ) {
				// The store deleted this bundled template; installing the library again keeps it removed.
				return Result::ok( (int) $existing['id'] );
			}
			// Importing a template whose slug belongs to a deleted one brings that record back.
			$restored = true;
		}
		$now      = $this->templates->now();
		$data     = array(
			'type'       => 'design' === ( $manifest['type'] ?? '' ) ? 'design' : 'mockup',
			'category'   => sanitize_text_field( (string) ( $manifest['category'] ?? '' ) ),
			'name'       => $name,
			'slug'       => $slug,
			'manifest'   => Json::encode( $manifest ),
			'version'    => sanitize_text_field( (string) ( $manifest['version'] ?? '1.0.0' ) ),
			'license'    => sanitize_text_field( (string) ( $manifest['license'] ?? '' ) ),
			'status'     => 'published',
			'source'     => $source,
			'updated_at' => $now,
		);
		if ( null !== $existing ) {
			$id = (int) $existing['id'];
			if ( $restored ) {
				$data['deleted_at'] = null;
			}
			$this->templates->update( $id, $data );
		} else {
			$data['uuid']       = Uuid::v4();
			$data['author_id']  = $author_id ?? get_current_user_id();
			$data['created_at'] = $now;
			$id                 = $this->templates->insert( $data );
		}
		if ( $id <= 0 ) {
			return Result::fail( 'save_failed', __( 'The template could not be saved.', 'visuaro-product-designer-for-woocommerce' ), array( 'status' => 500 ) );
		}
		if ( null === $existing || $restored || 'bundled' === $source ) {
			$this->savePrintAreas( $id, array_values( array_filter( $manifest['print_areas'] ?? array(), 'is_array' ) ) );
		}
		wp_cache_flush_group( 'visuaro' );
		self::saved( $id );
		return Result::ok( $id );
	}

	/**
	 * Only images a template may use: files of the bundled library, files in
	 * the public mockup folder and web addresses. Anything else (for example
	 * the key of a private file) is dropped.
	 *
	 * @param mixed $layers Manifest layers.
	 * @return list<array<string, mixed>>
	 */
	public static function cleanLayers( $layers ): array {
		$out = array();
		foreach ( is_array( $layers ) ? $layers : array() as $layer ) {
			if ( ! is_array( $layer ) ) {
				continue;
			}
			$src = is_string( $layer['src'] ?? null ) ? $layer['src'] : '';
			if ( '' === $src || preg_match( '#^https?://#i', $src ) || self::isLibraryFile( $src ) || self::isMockupFile( $src ) ) {
				$out[] = $layer;
			}
		}
		return $out;
	}

	private static function isLibraryFile( string $src ): bool {
		return 1 === preg_match( '#^library/mockups/[A-Za-z0-9_-]+/[A-Za-z0-9_][A-Za-z0-9_.-]*\z#', $src ) && strpos( $src, '..' ) === false;
	}

	/** A template image in the public mockup folder. Only these are ever deleted with a template. */
	public static function isMockupFile( string $src ): bool {
		return 1 === preg_match( '#^public/mockups/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]+\.[A-Za-z0-9]{2,5}\z#', $src );
	}

	/**
	 * Replace the print areas of a template.
	 *
	 * @param list<array<string, mixed>> $areas Manifest style entries.
	 */
	public function savePrintAreas( int $template_id, array $areas ): void {
		$this->print_areas->deleteForTemplate( $template_id );
		foreach ( $areas as $index => $area ) {
			$bounds = is_array( $area['bounds_mm'] ?? null ) ? $area['bounds_mm'] : array();
			$this->print_areas->insert(
				array(
					'template_id' => $template_id,
					'view_id'     => Str::slug( (string) ( $area['view'] ?? 'front' ) ),
					'area_key'    => Str::slug( (string) ( $area['id'] ?? 'area-' . $index ) ),
					'name'        => sanitize_text_field( (string) ( $area['name'] ?? 'Print area' ) ),
					'geometry'    => Json::encode(
						array(
							'shape'     => in_array( $area['shape'] ?? 'rect', array( 'rect', 'ellipse', 'path' ), true ) ? $area['shape'] : 'rect',
							'bounds_mm' => array(
								'w' => max( 1, (float) ( $bounds['w'] ?? 100 ) ),
								'h' => max( 1, (float) ( $bounds['h'] ?? 100 ) ),
							),
							'mockup'    => is_array( $area['mockup'] ?? null ) ? array_map( 'floatval', array_intersect_key( $area['mockup'], array_flip( array( 'x', 'y', 'w', 'h', 'rotation' ) ) ) ) : array(),
							'path'      => isset( $area['path'] ) && is_string( $area['path'] ) && preg_match( '/^[MLCQZmlcqz0-9.,\s-]+$/', $area['path'] ) ? substr( $area['path'], 0, 20000 ) : null,
							'params'    => is_array( $area['params'] ?? null ) ? array_slice( array_filter( $area['params'], static fn( $v ): bool => is_scalar( $v ) || is_array( $v ) ), 0, 12, true ) : array(),
						)
					),
					'bleed_mm'    => max( 0, (float) ( $area['bleed_mm'] ?? 0 ) ),
					'safe_mm'     => max( 0, (float) ( $area['safe_mm'] ?? 3 ) ),
					'target_dpi'  => max( 36, (int) ( $area['target_dpi'] ?? \Visuaro\ProductDesigner\Admin\Settings\Settings::defaultDpi() ) ),
					'methods'     => Json::encode( array_values( array_map( 'sanitize_key', (array) ( $area['print_methods'] ?? array() ) ) ) ),
					'sort_order'  => (int) $index,
				)
			);
		}
		$this->audit->record( 'template.print_areas_saved', 'template', $template_id );
		wp_cache_flush_group( 'visuaro' );
		self::saved( $template_id );
	}

	/**
	 * Tell page caches and CDNs that a template changed (product pages show its mockup and print areas).
	 */
	public static function saved( int $template_id ): void {
		/**
		 * Fires after a product template or its print areas were saved, imported or deleted.
		 * Page caches and Cloudflare are purged on this action.
		 *
		 * @since 1.0.0
		 * @param int $template_id Template id.
		 */
		do_action( 'visuaro/template/saved', $template_id );
	}

	/**
	 * Import a ZIP containing manifest.json plus layer images.
	 *
	 * @return Result<int> Template id.
	 */
	public function importZip( string $zip_path ): Result {
		$inspected = $this->zip_inspector->inspect( $zip_path );
		if ( $inspected->isFail() ) {
			return $inspected;
		}
		$zip = new ZipArchive();
		$zip->open( $zip_path, ZipArchive::RDONLY );
		$manifest_raw = $zip->getFromName( 'manifest.json' );
		if ( false === $manifest_raw ) {
			$zip->close();
			return Result::fail( 'missing_manifest', __( 'The archive has no manifest.json at its root.', 'visuaro-product-designer-for-woocommerce' ) );
		}
		$manifest = Json::decode( $manifest_raw );
		if ( null === $manifest ) {
			$zip->close();
			return Result::fail( 'invalid_manifest', __( 'manifest.json is not valid JSON.', 'visuaro-product-designer-for-woocommerce' ) );
		}
		$driver   = $this->storage->driver();
		$stripper = new MetadataStripper();
		// Only entries the inspector checked (allowed type, counted in the size limit) are read.
		$checked = array_flip( (array) $inspected->value() );
		$layers  = is_array( $manifest['layers'] ?? null ) ? $manifest['layers'] : array();
		foreach ( $layers as $index => $layer ) {
			if ( ! is_array( $layer ) || empty( $layer['src'] ) ) {
				continue;
			}
			$entry = (string) $layer['src'];
			if ( self::isLibraryFile( $entry ) || preg_match( '#^https?://#i', $entry ) ) {
				continue;
			}
			// Set again only when the archive really contains the image.
			unset( $layers[ $index ] );
			if ( ! isset( $checked[ $entry ] ) ) {
				continue;
			}
			$bytes = $zip->getFromName( $entry );
			if ( false === $bytes ) {
				continue;
			}
			$temp = TempFile::create( 'visuaro-layer' );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $temp, $bytes );
			$mime = $this->magic->detect( $temp );
			wp_delete_file( $temp );
			if ( 'image/svg+xml' === $mime ) {
				$clean = $this->svg->sanitize( $bytes );
				if ( $clean->isFail() ) {
					continue;
				}
				$bytes = (string) $clean->value();
			} elseif ( ! in_array( $mime, array( 'image/png', 'image/jpeg', 'image/webp' ), true ) ) {
				continue;
			} else {
				// Public files: drop EXIF, GPS and text metadata and anything after the image data.
				$bytes = $stripper->strip( $bytes, (string) $mime );
				if ( null === $bytes ) {
					continue;
				}
			}
			$key = $this->storage->newKey( 'public', \Visuaro\ProductDesigner\Security\Sanitizer\FilenameSanitizer::extensionFor( (string) $mime ), 'mockups' );
			if ( $driver->put( $key, $bytes ) ) {
				$layers[ $index ] = array_merge( $layer, array( 'src' => $key ) );
			}
		}
		ksort( $layers );
		$manifest['layers'] = array_values( $layers );
		$zip->close();
		$result = $this->saveManifest( $manifest, 'import' );
		if ( $result->isOk() ) {
			$this->audit->record( 'template.imported', 'template', (int) $result->value() );
		}
		return $result;
	}
}
