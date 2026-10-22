<?php
/**
 * GD image checks that work on every supported PHP version.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Support;

defined( 'ABSPATH' ) || exit;

/**
 * PHP 7.4 returns GD images as resources and PHP 8 as \GdImage objects, so
 * image handles are passed untyped and checked here.
 */
final class Gd {

	/**
	 * Whether a value is a usable GD image.
	 *
	 * @param mixed $value Value returned by an image* function.
	 */
	/**
	 * Frees an image on PHP 7.4. Since PHP 8.0 images are objects freed
	 * automatically, and PHP 8.5 deprecates imagedestroy(), so it is not called there.
	 *
	 * @param mixed $image GD image.
	 */
	public static function destroy( $image ): void {
		if ( PHP_VERSION_ID < 80000 && self::isImage( $image ) ) {
			// phpcs:ignore PHPCompatibility.FunctionUse.RemovedFunctions.imagedestroyDeprecated -- Only reached on PHP 7.4.
			imagedestroy( $image );
		}
	}

	public static function isImage( $value ): bool {
		if ( class_exists( '\GdImage', false ) && ( is_resource( $value ) || $value instanceof \GdImage ) ) {
			return true;
		}
		return is_resource( $value ) && 'gd' === get_resource_type( $value );
	}

	/**
	 * Filled polygon on every PHP version. PHP 7.4 requires the point count,
	 * PHP 8.1 deprecates passing it.
	 *
	 * @param resource|\GdImage $image  Image.
	 * @param list<float|int>    $points Flat x, y list.
	 */
	public static function filledPolygon( $image, array $points, int $color ): bool {
		$points = array_map( 'intval', array_map( 'round', $points ) );
		if ( count( $points ) < 6 ) {
			return false;
		}
		return PHP_VERSION_ID >= 80000 ? imagefilledpolygon( $image, $points, $color ) : imagefilledpolygon( $image, $points, intdiv( count( $points ), 2 ), $color );
	}

	/**
	 * Polygon outline on every PHP version (see filledPolygon()).
	 *
	 * @param resource|\GdImage $image  Image.
	 * @param list<float|int>    $points Flat x, y list.
	 */
	public static function polygon( $image, array $points, int $color ): bool {
		$points = array_map( 'intval', array_map( 'round', $points ) );
		if ( count( $points ) < 6 ) {
			return false;
		}
		return PHP_VERSION_ID >= 80000 ? imagepolygon( $image, $points, $color ) : imagepolygon( $image, $points, intdiv( count( $points ), 2 ), $color );
	}
}
