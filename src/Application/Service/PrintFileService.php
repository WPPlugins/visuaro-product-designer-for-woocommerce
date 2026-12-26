<?php
/**
 * Print file generation for ordered designs.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Application\Service;

use Visuaro\ProductDesigner\Admin\Settings\Settings;
use Visuaro\ProductDesigner\Database\Repositories\AssetRepository;
use Visuaro\ProductDesigner\Database\Repositories\OrderDesignRepository;
use Visuaro\ProductDesigner\Domain\Design\DesignDocument;
use Visuaro\ProductDesigner\Domain\PrintMethod\PrintMethod;
use Visuaro\ProductDesigner\Domain\PrintMethod\PrintMethodProfile;
use Visuaro\ProductDesigner\Infrastructure\Render\RenderManager;
use Visuaro\ProductDesigner\Infrastructure\Storage\SignedUrlGenerator;
use Visuaro\ProductDesigner\Infrastructure\Storage\StorageManager;
use Visuaro\ProductDesigner\Security\Policy\CapabilityMap;
use Visuaro\ProductDesigner\Support\Json;
use Visuaro\ProductDesigner\Support\Result;

defined( 'ABSPATH' ) || exit;

/**
 * Renders every used view of an order design in every configured format,
 * adds method specific extras (white underbase for DTF and DTG, plates for
 * screen printing, stitch metadata for embroidery) and stores the files
 * privately. Idempotent: rerunning replaces the file set.
 */
final class PrintFileService {

	private OrderDesignRepository $order_designs;
	private DesignService $designs;
	private ProductConfigService $configs;
	private AssetRepository $assets;
	private RenderManager $renderer;
	private StorageManager $storage;
	private SignedUrlGenerator $urls;
	private Settings $settings;
	private StickerLibrary $stickers;
	public function __construct( OrderDesignRepository $order_designs, DesignService $designs, ProductConfigService $configs, AssetRepository $assets, RenderManager $renderer, StorageManager $storage, SignedUrlGenerator $urls, Settings $settings, StickerLibrary $stickers ) {
		$this->order_designs = $order_designs;
		$this->designs       = $designs;
		$this->configs       = $configs;
		$this->assets        = $assets;
		$this->renderer      = $renderer;
		$this->storage       = $storage;
		$this->urls          = $urls;
		$this->settings      = $settings;
		$this->stickers      = $stickers;
	}

	/**
	 * @return Result<list<array<string, mixed>>>
	 */
	public function generate( int $order_design_id ): Result {
		$order_design = $this->order_designs->find( $order_design_id );
		if ( null === $order_design ) {
			return Result::fail( 'not_found', 'Order design not found.' );
		}
		$document = $this->designs->document( (int) $order_design['design_id'], (int) $order_design['version_id'] );
		if ( null === $document ) {
			return Result::fail( 'not_found', 'Design version not found.' );
		}
		$this->cleanupPrevious( $order_design );
		$outcome = $this->renderDocument( self::asOrdered( $document, $order_design ), (int) $order_design['order_id'], array() );
		$files   = $outcome['files'];
		$errors  = $outcome['errors'];
		if ( array() === $files && array() === $errors ) {
			$errors[] = __( 'Nothing to print: none of the design\'s views has a print area on this product.', 'visuaro-product-designer-for-woocommerce' );
		}
		$status  = array() === $files ? 'failed' : ( array() === $errors ? 'ready' : 'partial' );
		$this->order_designs->update(
			$order_design_id,
			array(
				'print_files'       => Json::encode( $files ),
				'production_status' => $status,
				'notes'             => array() === $errors ? null : implode( "\n", $errors ),
				'updated_at'        => $this->order_designs->now(),
			)
		);

		/**
		 * Fires after print files were generated for an order design.
		 *
		 * @since 1.0.0
		 * @param int                        $order_design_id Row id.
		 * @param list<array<string, mixed>> $files           Files.
		 * @param int                        $order_id        Order id.
		 * @param string                     $status          New production status (ready, partial or failed).
		 * @param array<string, mixed>       $order_design    Order design row as it was before generation.
		 */
		do_action( 'visuaro/render/print_files_generated', $order_design_id, $files, (int) $order_design['order_id'], $status, $order_design );
		return array() === $files ? Result::fail( 'render_failed', implode( '; ', $errors ) ) : Result::ok( $files );
	}

	/**
	 * Remove the print files of an ordered design whose design changed, so the
	 * earlier version cannot be printed by mistake.
	 */
	public function discard( int $order_design_id ): void {
		$row = $this->order_designs->find( $order_design_id );
		if ( null === $row ) {
			return;
		}
		$this->cleanupPrevious( $row );
		$this->order_designs->update(
			$order_design_id,
			array(
				'print_files' => Json::encode( array() ),
				'updated_at'  => $this->order_designs->now(),
			)
		);
	}

	/**
	 * The design with the product and variation of its order item, so the print
	 * areas are always those of the product that was paid for.
	 *
	 * @param array<string, mixed> $order_design Order design row.
	 */
	public static function asOrdered( DesignDocument $document, array $order_design ): DesignDocument {
		$item = (int) ( $order_design['order_item_id'] ?? 0 ) > 0 ? \WC_Order_Factory::get_order_item( (int) $order_design['order_item_id'] ) : false;
		if ( ! $item instanceof \WC_Order_Item_Product || (int) $item->get_product_id() <= 0 ) {
			return $document;
		}
		$data                = $document->toArray();
		$data['productId']   = (int) $item->get_product_id();
		$data['variationId'] = (int) $item->get_variation_id();
		return new DesignDocument( $data );
	}

	/**
	 * @param array<string, mixed> $extra Extra file attributes (variant number, label).
	 * @return array{files: list<array<string, mixed>>, errors: list<string>}
	 */
	public function renderDocument( DesignDocument $document, int $order_id, array $extra = array() ): array {
		$document     = $this->stickers->upgradeDocument( $document );
		$product_id   = (int) $document->toArray()['productId'];
		$variation_id = (int) $document->toArray()['variationId'];
		$config       = $this->configs->resolve( $product_id, $variation_id );
		$areas        = $this->configs->designAreas( $document, $product_id, $variation_id );
		$method       = PrintMethod::tryFrom( (string) ( $config['print_method'] ?? 'dtg' ) ) ?? PrintMethod::Dtg();
		$profile      = $this->configs->profile( $method );
		$formats      = $this->formatsFor( $profile, $product_id );
		$assets       = $this->assets->findManyByUuid( $document->assetIds() );
		$files        = array();
		$errors       = array();
		foreach ( $document->usedViewIds() as $view_id ) {
			$area = $areas[ $view_id ] ?? null;
			if ( null === $area ) {
				continue;
			}
			$base    = array(
				'view'       => $view_id,
				'area'       => $area->name,
				'width_mm'   => $area->widthMm + 2 * $area->bleedMm,
				'height_mm'  => $area->heightMm + 2 * $area->bleedMm,
				'dpi'        => $area->targetDpi,
				'method'     => $method->value,
				'created_at' => gmdate( 'c' ),
			) + $extra;
			$options = array(
				'mirror' => $profile->mirrorExport,
				'dpi'    => $area->targetDpi,
				'title'  => sprintf( 'Order %d %s', $order_id, $area->name ),
			);
			/**
			 * Filter the render options of one view (mirror, dpi, title, and
			 * writer specific keys such as "pdf" hooks).
			 *
			 * @since 1.0.0
			 * @param array<string, mixed> $options Options.
			 * @param PrintMethod          $method  Print method.
			 * @param \Visuaro\ProductDesigner\Domain\PrintArea\PrintArea $area Print area.
			 * @param string               $view_id View id.
			 */
			$options = (array) apply_filters( 'visuaro/render/options', $options, $method, $area, $view_id );
			$rendered = array();
			foreach ( $formats as $format ) {
				$result = $this->renderer->render( $document, $view_id, $area, (string) $format, $assets, $options );
				if ( $result->isFail() ) {
					$errors[] = sprintf( '%s/%s: %s', $view_id, $format, $result->message() );
					continue;
				}
				$file = $this->store(
					(string) $result->value(),
					(string) $format,
					$order_id,
					$base + array(
						'format' => (string) $format,
						'role'   => 'artwork',
						'meta'   => $this->renderer->lastMeta(),
					)
				);
				if ( null === $file ) {
					$errors[] = sprintf( '%s/%s: %s', $view_id, $format, self::notSavedMessage() );
					continue;
				}
				$files[]                      = $file;
				$rendered[ (string) $format ] = (string) $result->value();
			}
			$output = new PrintViewOutput( $document, $view_id, $area, $method, $profile, $order_id, $assets, $rendered, $base, array( $this, 'store' ) );
			/**
			 * Fires after the print files of one view are rendered. Extensions
			 * can add derived files with $output->add().
			 *
			 * @since 1.0.0
			 * @param PrintViewOutput $output Output of this view.
			 */
			do_action( 'visuaro/render/view_output', $output );
			$files  = array_merge( $files, $output->files() );
			$errors = array_merge( $errors, $output->errors() );
		}
		return array(
			'files'  => $files,
			'errors' => $errors,
		);
	}

	/** @return list<string> */
	private function formatsFor( PrintMethodProfile $profile, int $product_id ): array {
		$formats = array_values( array_intersect( $this->settings->list( 'print_file_formats' ), RenderManager::formats() ) );
		if ( array() === $formats ) {
			$formats = in_array( $profile->preferredFormat, RenderManager::formats(), true ) ? array( $profile->preferredFormat ) : array( 'pdf' );
		}
		/**
		 * Filter the formats generated for an order design.
		 *
		 * @since 1.0.0
		 * @param list<string> $formats    Formats.
		 * @param PrintMethod  $method     Method.
		 * @param int          $product_id Product.
		 */
		return array_values( array_filter( (array) apply_filters( 'visuaro/render/formats', $formats, $profile->method, $product_id ), 'is_string' ) );
	}

	/**
	 * @param array<string, mixed> $attributes File attributes.
	 * @return array<string, mixed>|null
	 */
	public function store( string $bytes, string $format, int $order_id, array $attributes ): ?array {
		$key = $this->storage->newKey( 'private', $format, 'print/' . $order_id );
		if ( ! $this->storage->driver()->put( $key, $bytes ) ) {
			return null;
		}
		return $attributes + array(
			'path'  => $key,
			'bytes' => strlen( $bytes ),
		);
	}

	/** Shown when a rendered print file cannot be written to storage. */
	public static function notSavedMessage(): string {
		return __( 'The file could not be saved. Check that the uploads folder (wp-content/uploads/visuaro-product-designer-for-woocommerce) is writable by the web server.', 'visuaro-product-designer-for-woocommerce' );
	}

	/**
	 * @param array<string, mixed> $file File entry.
	 */
	public function downloadUrl( array $file, int $ttl = HOUR_IN_SECONDS, bool $require_capability = true ): string {
		$role = (string) ( $file['role'] ?? 'artwork' );
		$name = sprintf( 'print-%s-%s%s%s.%s', sanitize_title( (string) $file['area'] ), (string) $file['view'], 'artwork' === $role ? '' : '-' . $role, ! empty( $file['variant'] ) ? '-v' . (int) $file['variant'] : '', (string) $file['format'] );
		return $this->urls->url( (string) $file['path'], $name, $ttl, $require_capability ? CapabilityMap::VIEW_ORDERS : '' );
	}

	/**
	 * @param array<string, mixed> $order_design Row.
	 * @return list<array<string, mixed>>
	 */
	public function files( array $order_design ): array {
		$files = Json::decode( (string) ( $order_design['print_files'] ?? '' ) ) ?? array();
		return array_values( array_filter( $files, 'is_array' ) );
	}

	/**
	 * @param array<string, mixed> $order_design Row.
	 */
	private function cleanupPrevious( array $order_design ): void {
		foreach ( $this->files( $order_design ) as $file ) {
			if ( ! empty( $file['path'] ) ) {
				$this->storage->driver()->delete( (string) $file['path'] );
			}
		}
	}
}
