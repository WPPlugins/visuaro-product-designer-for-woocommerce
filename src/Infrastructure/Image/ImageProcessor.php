<?php
/**
 * Image processing facade over Imagick and GD.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Image;

use Visuaro\ProductDesigner\Support\LocalFile;
use Imagick;

defined( 'ABSPATH' ) || exit;

/**
 * Prefers Imagick (Lanczos resampling, 16 bit aware, ICC aware) and falls
 * back to GD so shared hosting still works.
 */
final class ImageProcessor {

	public function hasImagick(): bool {
		return class_exists( Imagick::class );
	}

	/** Raster formats browsers display without help; SVG is handled separately. */
	public const WEB_DISPLAY = array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif' );

	/**
	 * Raster formats this server can decode (for previews and print files). JPEG and PNG
	 * always work; WebP, AVIF, GIF, TIFF and HEIC depend on the PHP build (GD or Imagick).
	 *
	 * @return list<string>
	 */
	public function decodableMimes(): array {
		$gd  = array(
			'image/jpeg' => 'imagecreatefromjpeg',
			'image/png'  => 'imagecreatefrompng',
			'image/gif'  => 'imagecreatefromgif',
			'image/webp' => 'imagecreatefromwebp',
			'image/avif' => 'imagecreatefromavif',
		);
		$out = array();
		foreach ( $gd as $mime => $fn ) {
			if ( function_exists( $fn ) ) {
				$out[] = $mime;
			}
		}
		if ( $this->hasImagick() ) {
			try {
				$formats = array_map( 'strtoupper', Imagick::queryFormats() );
				foreach ( array(
					'WEBP' => 'image/webp',
					'AVIF' => 'image/avif',
					'GIF'  => 'image/gif',
					'TIFF' => 'image/tiff',
					'HEIC' => 'image/heic',
				) as $format => $mime ) {
					if ( in_array( $format, $formats, true ) ) {
						$out[] = $mime;
					}
				}
			} catch ( \Throwable $exception ) {
				// Keep the GD list.
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Lossless PNG copy of an image the server can decode (first frame for animations), or null.
	 */
	public function toPng( string $path, string $mime ): ?string {
		if ( $this->hasImagick() ) {
			try {
				$image = new Imagick( $path );
				$image->setIteratorIndex( 0 );
				$image->autoOrient();
				$image->setImageFormat( 'png' );
				$bytes = $image->getImageBlob();
				$image->clear();
				return '' === $bytes ? null : $bytes;
			} catch ( \Throwable $exception ) {
				return null;
			}
		}
		$image = $this->gdLoad( $path, $mime );
		if ( null === $image ) {
			return null;
		}
		imagealphablending( $image, false );
		imagesavealpha( $image, true );
		ob_start();
		imagepng( $image, null, 6 );
		\Visuaro\ProductDesigner\Support\Gd::destroy( $image );
		$bytes = (string) ob_get_clean();
		return '' === $bytes ? null : $bytes;
	}

	/**
	 * Physical resolution stored in the file, in DPI, or 72 when absent.
	 */
	public function readDpi( string $path, string $mime ): float {
		if ( 'image/jpeg' === $mime ) {
			$dpi = $this->jpegDpi( $path );
			if ( null !== $dpi ) {
				return $dpi;
			}
		}
		if ( 'image/png' === $mime ) {
			$dpi = $this->pngDpi( $path );
			if ( null !== $dpi ) {
				return $dpi;
			}
		}
		if ( $this->hasImagick() ) {
			try {
				$image = new Imagick( $path );
				$res   = $image->getImageResolution();
				$units = $image->getImageUnits();
				$image->clear();
				$x = (float) ( $res['x'] ?? 0 );
				if ( $x > 0 ) {
					return Imagick::RESOLUTION_PIXELSPERCENTIMETER === $units ? $x * 2.54 : $x;
				}
			} catch ( \Throwable $exception ) {
				return 72.0;
			}
		}
		return 72.0;
	}

	/**
	 * Creates a thumbnail whose longest side is at most $max pixels, as PNG (alpha kept) or JPEG.
	 *
	 * @return string|null Encoded bytes.
	 */
	public function thumbnail( string $path, int $max, string $mime ): ?string {
		$want_png = in_array( $mime, array( 'image/png', 'image/gif', 'image/webp', 'image/svg+xml', 'image/avif' ), true );
		if ( $this->hasImagick() ) {
			try {
				$image = new Imagick();
				if ( 'image/svg+xml' === $mime ) {
					$image->setBackgroundColor( new \ImagickPixel( 'transparent' ) );
					$image->setResolution( 144, 144 );
				}
				$image->readImage( $path );
				$image->setIteratorIndex( 0 );
				$image = $image->coalesceImages()->current();
				$image->autoOrient();
				$image->thumbnailImage( $max, $max, true );
				$image->setImageFormat( $want_png ? 'png' : 'jpeg' );
				$image->setImageCompressionQuality( 88 );
				$image->stripImage();
				$bytes = $image->getImagesBlob();
				$image->clear();
				return $bytes;
			} catch ( \Throwable $exception ) {
				return null;
			}
		}
		$source = $this->gdLoad( $path, $mime );
		if ( null === $source ) {
			return null;
		}
		$w      = imagesx( $source );
		$h      = imagesy( $source );
		$scale  = min( 1.0, $max / max( $w, $h ) );
		$tw     = max( 1, (int) round( $w * $scale ) );
		$th     = max( 1, (int) round( $h * $scale ) );
		$target = imagecreatetruecolor( $tw, $th );
		imagealphablending( $target, false );
		imagesavealpha( $target, true );
		imagefill( $target, 0, 0, imagecolorallocatealpha( $target, 0, 0, 0, 127 ) );
		imagecopyresampled( $target, $source, 0, 0, 0, 0, $tw, $th, $w, $h );
		ob_start();
		if ( $want_png ) {
			imagepng( $target, null, 6 );
		} else {
			imagejpeg( $target, null, 88 );
		}
		$bytes = (string) ob_get_clean();
		\Visuaro\ProductDesigner\Support\Gd::destroy( $source );
		\Visuaro\ProductDesigner\Support\Gd::destroy( $target );
		return $bytes;
	}

	public function gdLoad( string $path, string $mime ) {
		switch ( $mime ) {
			case 'image/jpeg':
				$image = @imagecreatefromjpeg( $path );
				break;
			case 'image/png':
				$image = @imagecreatefrompng( $path );
				break;
			case 'image/gif':
				$image = @imagecreatefromgif( $path );
				break;
			case 'image/webp':
				$image = function_exists( 'imagecreatefromwebp' ) ? @imagecreatefromwebp( $path ) : false;
				break;
			case 'image/avif':
				$image = function_exists( 'imagecreatefromavif' ) ? @imagecreatefromavif( $path ) : false;
				break;
			default:
				$image = false;
				break;
		}
		if ( false === $image ) {
			return null;
		}
		imagepalettetotruecolor( $image );
		imagealphablending( $image, true );
		imagesavealpha( $image, true );
		return $image;
	}

	private function jpegDpi( string $path ): ?float {
		$head = LocalFile::head( $path, 64 );
		if ( null === $head ) {
			return null;
		}
		$pos = strpos( $head, "JFIF\x00" );
		if ( false === $pos || strlen( $head ) < $pos + 12 ) {
			return null;
		}
		$units = ord( $head[ $pos + 7 ] );
		$x     = unpack( 'n', (string) substr( $head, $pos + 8, 2 ) )[1];
		if ( 1 === $units && $x > 0 ) {
			return (float) $x;
		}
		if ( 2 === $units && $x > 0 ) {
			return $x * 2.54;
		}
		return null;
	}

	private function pngDpi( string $path ): ?float {
		$head = LocalFile::head( $path, 4096 );
		if ( null === $head ) {
			return null;
		}
		$pos = strpos( $head, 'pHYs' );
		if ( false === $pos || strlen( $head ) < $pos + 13 ) {
			return null;
		}
		$x    = unpack( 'N', (string) substr( $head, $pos + 4, 4 ) )[1];
		$unit = ord( $head[ $pos + 12 ] );
		return 1 === $unit && $x > 0 ? round( $x * 0.0254, 2 ) : null;
	}
}
