<?php
/**
 * Asset service.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Application\Service;

use Visuaro\ProductDesigner\Admin\Settings\Settings;
use Visuaro\ProductDesigner\Database\Repositories\AssetRepository;
use Visuaro\ProductDesigner\Infrastructure\Image\ImageProcessor;
use Visuaro\ProductDesigner\Infrastructure\Image\MetadataStripper;
use Visuaro\ProductDesigner\Infrastructure\Storage\SignedUrlGenerator;
use Visuaro\ProductDesigner\Infrastructure\Storage\StorageManager;
use Visuaro\ProductDesigner\Security\Policy\DesignPolicy;
use Visuaro\ProductDesigner\Security\Sanitizer\FilenameSanitizer;
use Visuaro\ProductDesigner\Security\Sanitizer\SvgSanitizer;
use Visuaro\ProductDesigner\Security\Validator\PixelGuard;
use Visuaro\ProductDesigner\Security\Validator\UploadValidator;
use Visuaro\ProductDesigner\Support\Json;
use Visuaro\ProductDesigner\Support\Result;
use Visuaro\ProductDesigner\Support\TempFile;
use Visuaro\ProductDesigner\Support\Uuid;

defined( 'ABSPATH' ) || exit;

/**
 * Upload pipeline: validate, sanitize or strip, store privately, build a
 * public preview, record the asset. Originals are never re-encoded.
 */
final class AssetService {

	private AssetRepository $assets;
	private UploadValidator $validator;
	private SvgSanitizer $svg;
	private MetadataStripper $stripper;
	private ImageProcessor $images;
	private StorageManager $storage;
	private SignedUrlGenerator $urls;
	private DesignPolicy $policy;
	private Settings $settings;
	public function __construct( AssetRepository $assets, UploadValidator $validator, SvgSanitizer $svg, MetadataStripper $stripper, ImageProcessor $images, StorageManager $storage, SignedUrlGenerator $urls, DesignPolicy $policy, Settings $settings ) {
		$this->assets    = $assets;
		$this->validator = $validator;
		$this->svg       = $svg;
		$this->stripper  = $stripper;
		$this->images    = $images;
		$this->storage   = $storage;
		$this->urls      = $urls;
		$this->policy    = $policy;
		$this->settings  = $settings;
	}

	/**
	 * Store a server generated file (AI output, imports) through the same sanitizing pipeline.
	 *
	 * @return Result<array<string, mixed>>
	 */
	public function uploadFromPath( string $path, string $mime, string $name, string $kind = 'upload', bool $system = false ): Result {
		if ( ! $system && ! $this->guestsMayUpload() ) {
			return $this->loginRequired();
		}
		$checked = $this->validator->validateLocal( $path, $name );
		if ( $checked->isFail() ) {
			return $checked;
		}
		return $this->store( (array) $checked->value(), $kind, $system );
	}

	/**
	 * @param array<string, mixed> $file One $_FILES entry.
	 * @return Result<array<string, mixed>> Asset payload for the editor.
	 */
	public function upload( array $file, string $kind = 'upload' ): Result {
		// Refuse before anything is stored or a guest cookie is issued.
		if ( ! $this->guestsMayUpload() ) {
			return $this->loginRequired();
		}
		$checked = $this->validator->validate( $file, 'image' );
		if ( $checked->isFail() ) {
			return $checked;
		}
		return $this->store( (array) $checked->value(), $kind );
	}

	/**
	 * A merchant clipart file (PNG, JPEG, WebP or SVG) through the same validation,
	 * sanitizing and storage. It becomes a shared library file: no owner, and the
	 * shopper upload type list does not apply. The caller checks the capability.
	 *
	 * @param array<string, mixed> $file One $_FILES entry.
	 * @return Result<array<string, mixed>> Asset payload.
	 */
	public function uploadClipart( array $file ): Result {
		$checked = $this->validator->validate( $file, 'clipart' );
		if ( $checked->isFail() ) {
			return $checked;
		}
		return $this->store( (array) $checked->value(), 'clipart', true );
	}

	/**
	 * @param array{path: string, mime: string, size: int, width: int, height: int, name: string} $info Validated file.
	 * @param bool                                                                                $system Shared library file: no owner and no store type allowlist.
	 * @return Result<array<string, mixed>>
	 */
	private function store( array $info, string $kind, bool $system = false ): Result {
		$mime      = (string) $info['mime'];
		$extension = FilenameSanitizer::extensionFor( $mime );
		$allowed   = $this->settings->list( 'allowed_upload_types' );
		if ( ! $system && array() !== $allowed && ! in_array( 'jpg' === $extension ? 'jpeg' : $extension, $allowed, true ) ) {
			return Result::fail( 'file_type_not_allowed', __( 'This file type is not allowed by the store.', 'visuaro-product-designer-for-woocommerce' ) );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$bytes  = (string) file_get_contents( (string) $info['path'] );
		$width  = (int) $info['width'];
		$height = (int) $info['height'];
		if ( 'image/svg+xml' !== $mime ) {
			// Print files and previews need pixels this server can read; browsers normally convert other formats before uploading.
			if ( ! in_array( $mime, $this->images->decodableMimes(), true ) ) {
				/* translators: %s: file format such as WEBP */
				return Result::fail( 'unsupported_on_server', sprintf( __( 'This store cannot process %s images. Save the image as PNG or JPEG and upload it again.', 'visuaro-product-designer-for-woocommerce' ), strtoupper( $extension ) ), array( 'status' => 415 ) );
			}
			if ( ! in_array( $mime, ImageProcessor::WEB_DISPLAY, true ) ) {
				$png = $this->images->toPng( (string) $info['path'], $mime );
				if ( null === $png ) {
					return Result::fail( 'corrupt_image', __( 'The image file is corrupt or contains unexpected data.', 'visuaro-product-designer-for-woocommerce' ) );
				}
				$bytes     = $png;
				$mime      = 'image/png';
				$extension = 'png';
			}
		}
		if ( 'image/svg+xml' === $mime ) {
			$clean = $this->svg->sanitize( $bytes );
			if ( $clean->isFail() ) {
				return $clean;
			}
			$bytes                  = (string) $clean->value();
			list( $width, $height ) = $this->svgSize( $bytes );
		} elseif ( $this->settings->bool( 'strip_metadata' ) ) {
			$stripped = $this->stripper->strip( $bytes, $mime, $this->settings->bool( 'keep_icc' ) );
			if ( null === $stripped ) {
				return Result::fail( 'corrupt_image', __( 'The image file is corrupt or contains unexpected data.', 'visuaro-product-designer-for-woocommerce' ) );
			}
			$bytes = $stripped;
		}
		// The preview and the DPI are read from a temporary copy before anything is
		// stored, so a decoder failure (or a fatal error) cannot leave an orphan file.
		$temp = TempFile::create( 'visuaro-asset' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $temp, $bytes );
		$preview = $this->safeThumbnail( $temp, $mime, $width, $height );
		$dpi     = 'image/svg+xml' === $mime ? 0 : $this->images->readDpi( $temp, $mime );
		wp_delete_file( $temp );

		$driver = $this->storage->driver();
		$key    = $this->storage->newKey( 'private', $extension, 'uploads' );
		if ( ! $driver->put( $key, $bytes ) ) {
			return Result::fail( 'storage_failed', __( 'The file could not be stored.', 'visuaro-product-designer-for-woocommerce' ), array( 'status' => 500 ) );
		}
		$preview_key = null;
		if ( null !== $preview ) {
			$preview_key = $this->storage->newKey( 'public', 'image/svg+xml' === $mime || 'image/png' === $mime || 'image/webp' === $mime || 'image/gif' === $mime ? 'png' : 'jpg', 'previews' );
			if ( ! $driver->put( $preview_key, $preview ) ) {
				$preview_key = null;
			}
		}
		// Shared library files (bundled stickers) belong to no customer.
		$actor = $system ? array(
			'user_id'     => 0,
			'guest_token' => null,
		) : $this->policy->actor( true );
		$uuid  = Uuid::v4();
		$id    = $this->assets->insert(
			array(
				'uuid'           => $uuid,
				'owner_id'       => $actor['user_id'],
				'guest_token'    => $actor['guest_token'],
				'kind'           => $kind,
				'storage_driver' => $driver->name(),
				'path'           => $key,
				'preview_path'   => $preview_key,
				'mime'           => $mime,
				'bytes'          => strlen( $bytes ),
				'width'          => $width,
				'height'         => $height,
				'dpi'            => $dpi,
				'color_space'    => 'srgb',
				'checksum'       => hash( 'sha256', $bytes ),
				'sanitized'      => 1,
				'meta'           => Json::encode( array( 'name' => FilenameSanitizer::displayName( (string) $info['name'] ) ) ),
				'created_at'     => $this->assets->now(),
				'updated_at'     => $this->assets->now(),
			)
		);
		if ( $id <= 0 ) {
			$driver->delete( $key );
			if ( null !== $preview_key ) {
				$driver->delete( $preview_key );
			}
			return Result::fail( 'storage_failed', __( 'The asset record could not be created.', 'visuaro-product-designer-for-woocommerce' ), array( 'status' => 500 ) );
		}
		$row = $this->assets->find( $id ) ?? array();

		/**
		 * Fires after an asset has been uploaded and stored.
		 *
		 * @since 1.0.0
		 * @param array<string, mixed> $row Asset row.
		 */
		do_action( 'visuaro/asset/uploaded', $row );
		return Result::ok( $this->present( $row ) );
	}

	/**
	 * @param array<string, mixed> $row Asset row.
	 * @return array<string, mixed>
	 */
	public function present( array $row ): array {
		$driver  = $this->storage->driver( (string) ( $row['storage_driver'] ?? 'local' ) );
		$preview = ! empty( $row['preview_path'] ) ? $driver->publicUrl( (string) $row['preview_path'] ) : null;
		$meta    = Json::decode( (string) ( $row['meta'] ?? '' ) ) ?? array();
		return array(
			'id'      => (string) $row['uuid'],
			'name'    => (string) ( $meta['name'] ?? '' ),
			'mime'    => (string) $row['mime'],
			'format'  => 'image/svg+xml' === $row['mime'] ? 'svg' : 'raster',
			'width'   => (int) $row['width'],
			'height'  => (int) $row['height'],
			'dpi'     => (float) $row['dpi'],
			'bytes'   => (int) $row['bytes'],
			'preview' => $preview,
			'url'     => $this->urls->url( (string) $row['path'], (string) ( $meta['name'] ?? 'image' ), 12 * HOUR_IN_SECONDS, '', true ),
			'kind'    => (string) $row['kind'],
		);
	}

	/**
	 * Builds the preview only when decoding fits the pixel and memory limits.
	 * Imagick rasterises SVG at 144 DPI (twice the nominal size).
	 */
	private function safeThumbnail( string $path, string $mime, int $width, int $height ): ?string {
		if ( 'image/svg+xml' === $mime ) {
			$pixels = ( 2 * max( 1, $width ) ) * ( 2 * max( 1, $height ) );
			if ( $pixels > PixelGuard::MAX_PIXELS || ! PixelGuard::fitsInMemory( 2 * max( 1, $width ), 2 * max( 1, $height ), 8 ) ) {
				return null;
			}
		} else {
			// GD keeps the full image plus the copy in memory; Imagick works in its own resource limits.
			$check = PixelGuard::checkFile( $path, PixelGuard::MAX_PIXELS, $this->images->hasImagick() ? 0 : PixelGuard::GD_BYTES_PER_PIXEL );
			if ( $check->isFail() ) {
				return null;
			}
		}
		return $this->images->thumbnail( $path, 512, $mime );
	}

	private function guestsMayUpload(): bool {
		return get_current_user_id() > 0 || $this->settings->bool( 'allow_guest_designs' );
	}

	/**
	 * @return Result<mixed>
	 */
	private function loginRequired(): Result {
		return Result::fail( 'login_required', __( 'Please log in to upload images.', 'visuaro-product-designer-for-woocommerce' ), array( 'status' => 401 ) );
	}

	/**
	 * @return array{0:int,1:int}
	 */
	private function svgSize( string $svg ): array {
		if ( preg_match( '/viewBox="([^"]+)"/i', $svg, $m ) ) {
			$parts = preg_split( '/[\s,]+/', trim( $m[1] ) ) ?: array();
			if ( 4 === count( $parts ) ) {
				return array( max( 1, (int) round( (float) $parts[2] ) ), max( 1, (int) round( (float) $parts[3] ) ) );
			}
		}
		$w = preg_match( '/<svg[^>]*\swidth="([\d.]+)/i', $svg, $mw ) ? (int) round( (float) $mw[1] ) : 1000;
		$h = preg_match( '/<svg[^>]*\sheight="([\d.]+)/i', $svg, $mh ) ? (int) round( (float) $mh[1] ) : 1000;
		return array( max( 1, $w ), max( 1, $h ) );
	}
}
