<?php
/**
 * Image dimension guard.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Security\Validator;

use Visuaro\ProductDesigner\Support\Result;

defined( 'ABSPATH' ) || exit;

/**
 * Rejects decompression bombs before any decoder touches the file.
 */
final class DimensionValidator {

	private int $max_side   = 12000;
	private int $max_pixels = 60_000_000;
	public function __construct( int $max_side = 12000, int $max_pixels = 60_000_000 ) {
		$this->max_side   = $max_side;
		$this->max_pixels = $max_pixels;
	}

	/**
	 * @return Result<array{width: int, height: int}>
	 */
	public function check( string $path ): Result {
		$info = @getimagesize( $path );
		if ( false === $info ) {
			return Result::fail( 'unreadable_image', 'The image dimensions could not be read.' );
		}
		$width  = (int) $info[0];
		$height = (int) $info[1];
		if ( $width < 1 || $height < 1 ) {
			return Result::fail( 'unreadable_image', 'The image has no size.' );
		}
		if ( $width > $this->max_side || $height > $this->max_side || $width * $height > $this->max_pixels ) {
			return Result::fail( 'image_too_large', sprintf( 'Images may be at most %d pixels on a side and %d megapixels.', $this->max_side, (int) ( $this->max_pixels / 1_000_000 ) ) );
		}
		return Result::ok(
			array(
				'width'  => $width,
				'height' => $height,
			)
		);
	}
}
