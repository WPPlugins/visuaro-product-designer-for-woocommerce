<?php
/**
 * Pixel limits checked before an image is decoded.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Security\Validator;

use Visuaro\ProductDesigner\Support\Result;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the dimensions from the image header (getimagesizefromstring, which
 * does not decode pixels) and refuses images that are too large to decode
 * safely, before imagecreatefromstring() or Imagick touch them. Also checks
 * the decoded size against the PHP memory still available, so a large but
 * legal image cannot exhaust memory and leave half written files behind.
 */
final class PixelGuard {

	/** Default cap for decoding, in pixels. */
	public const MAX_PIXELS = 60_000_000;

	/** Default cap for one side, in pixels. */
	public const MAX_SIDE = 12000;

	/** Bytes GD needs per pixel for a truecolor image, with headroom. */
	public const GD_BYTES_PER_PIXEL = 5;

	/**
	 * Check an image held in memory.
	 *
	 * @param int $max_pixels      Largest width times height allowed.
	 * @param int $bytes_per_pixel Working memory the caller needs per pixel (0 skips the memory check).
	 * @return Result<array{width: int, height: int, mime: string}>
	 */
	public static function checkBytes( string $bytes, int $max_pixels = self::MAX_PIXELS, int $bytes_per_pixel = self::GD_BYTES_PER_PIXEL ): Result {
		if ( '' === $bytes ) {
			return Result::fail( 'unreadable_image', 'The image is empty.' );
		}
		$info = @getimagesizefromstring( $bytes );
		return self::evaluate( false === $info ? null : $info, $max_pixels, $bytes_per_pixel );
	}

	/**
	 * Check an image file.
	 *
	 * @return Result<array{width: int, height: int, mime: string}>
	 */
	public static function checkFile( string $path, int $max_pixels = self::MAX_PIXELS, int $bytes_per_pixel = self::GD_BYTES_PER_PIXEL ): Result {
		$info = '' !== $path && is_file( $path ) ? @getimagesize( $path ) : false;
		return self::evaluate( false === $info ? null : $info, $max_pixels, $bytes_per_pixel );
	}

	/**
	 * True when an image of this size can be decoded within the memory still available.
	 */
	public static function fitsInMemory( int $width, int $height, int $bytes_per_pixel = self::GD_BYTES_PER_PIXEL ): bool {
		$available = self::availableMemory();
		if ( null === $available ) {
			return true;
		}
		return $width * $height * max( 1, $bytes_per_pixel ) <= $available;
	}

	/**
	 * @param array<int|string, mixed>|null $info getimagesize() result.
	 * @return Result<array{width: int, height: int, mime: string}>
	 */
	private static function evaluate( ?array $info, int $max_pixels, int $bytes_per_pixel ): Result {
		if ( null === $info ) {
			return Result::fail( 'unreadable_image', 'The image dimensions could not be read.' );
		}
		$width  = (int) ( $info[0] ?? 0 );
		$height = (int) ( $info[1] ?? 0 );
		if ( $width < 1 || $height < 1 ) {
			return Result::fail( 'unreadable_image', 'The image has no size.' );
		}
		if ( $width > self::MAX_SIDE || $height > self::MAX_SIDE || $width * $height > $max_pixels ) {
			return Result::fail( 'image_too_large', sprintf( 'The image is too large to process (%1$d x %2$d pixels, at most %3$d megapixels).', $width, $height, max( 1, (int) floor( $max_pixels / 1_000_000 ) ) ), array( 'status' => 413 ) );
		}
		if ( $bytes_per_pixel > 0 && ! self::fitsInMemory( $width, $height, $bytes_per_pixel ) ) {
			return Result::fail( 'image_too_large', 'The image is too large for the memory available on this server.', array( 'status' => 413 ) );
		}
		return Result::ok(
			array(
				'width'  => $width,
				'height' => $height,
				'mime'   => (string) ( $info['mime'] ?? '' ),
			)
		);
	}

	/**
	 * Bytes left under memory_limit, keeping a quarter in reserve. Null when unlimited.
	 */
	private static function availableMemory(): ?int {
		$limit = self::toBytes( (string) ini_get( 'memory_limit' ) );
		if ( $limit <= 0 ) {
			return null;
		}
		return max( 0, (int) ( ( $limit - memory_get_usage( true ) ) * 0.75 ) );
	}

	private static function toBytes( string $value ): int {
		$value = trim( $value );
		if ( '' === $value || '-1' === $value ) {
			return -1;
		}
		$number = (int) $value;
		switch ( strtolower( substr( $value, -1 ) ) ) {
			case 'g':
				return $number * 1024 * 1024 * 1024;
			case 'm':
				return $number * 1024 * 1024;
			case 'k':
				return $number * 1024;
			default:
				return $number;
		}
	}
}
