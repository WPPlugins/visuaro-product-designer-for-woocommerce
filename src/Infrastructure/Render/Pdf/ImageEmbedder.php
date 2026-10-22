<?php
/**
 * Raster image embedding for PDF.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Render\Pdf;

defined( 'ABSPATH' ) || exit;

/**
 * JPEG data is passed through untouched (DCTDecode), so the source is never
 * re-encoded. PNG and other formats are decoded once to raw RGB plus an alpha
 * soft mask and stored losslessly with FlateDecode.
 */
final class ImageEmbedder {

	private PdfObjectWriter $writer;
	/** @var array<string, array{id: int, key: string}> */
	private array $images = array();

	private int $counter = 0;

	public function __construct( PdfObjectWriter $writer ) {
		$this->writer = $writer;
	}

	/**
	 * @return string|null Resource name such as "Im1", or null when the image cannot be embedded.
	 */
	public function register( string $path, string $mime ): ?string {
		$cache = $path;
		if ( isset( $this->images[ $cache ] ) ) {
			return $this->images[ $cache ]['key'];
		}
		$id = 'image/jpeg' === $mime ? $this->embedJpeg( $path ) : $this->embedDecoded( $path, $mime );
		if ( null === $id ) {
			return null;
		}
		$key                    = 'Im' . ( ++$this->counter );
		$this->images[ $cache ] = array(
			'id'  => $id,
			'key' => $key,
		);
		return $key;
	}

	public function resources(): string {
		$entries = array();
		foreach ( $this->images as $image ) {
			$entries[ $image['key'] ] = $image['id'] . ' 0 R';
		}
		return $this->writer->dict( $entries );
	}

	private function embedJpeg( string $path ): ?int {
		$info = @getimagesize( $path );
		if ( false === $info ) {
			return null;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$data  = (string) file_get_contents( $path );
		$space = 4 === ( $info['channels'] ?? 3 ) ? '/DeviceCMYK' : ( 1 === ( $info['channels'] ?? 3 ) ? '/DeviceGray' : '/DeviceRGB' );
		$dict  = array(
			'Type'             => '/XObject',
			'Subtype'          => '/Image',
			'Width'            => (string) $info[0],
			'Height'           => (string) $info[1],
			'ColorSpace'       => $space,
			'BitsPerComponent' => '8',
			'Filter'           => '/DCTDecode',
		);
		if ( '/DeviceCMYK' === $space ) {
			$dict['Decode'] = '[1 0 1 0 1 0 1 0]';
		}
		return $this->writer->addStream( $data, $dict, false );
	}

	private function embedDecoded( string $path, string $mime ): ?int {
		switch ( $mime ) {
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
		$w         = imagesx( $image );
		$h         = imagesy( $image );
		$rgb       = '';
		$alpha     = '';
		$has_alpha = false;
		for ( $y = 0; $y < $h; $y++ ) {
			for ( $x = 0; $x < $w; $x++ ) {
				$pixel      = imagecolorat( $image, $x, $y );
				$a          = ( $pixel >> 24 ) & 0x7F;
				$rgb       .= chr( ( $pixel >> 16 ) & 0xFF ) . chr( ( $pixel >> 8 ) & 0xFF ) . chr( $pixel & 0xFF );
				$alpha_byte = 255 - (int) round( $a * 255 / 127 );
				if ( 255 !== $alpha_byte ) {
					$has_alpha = true;
				}
				$alpha .= chr( $alpha_byte );
			}
		}
		\Visuaro\ProductDesigner\Support\Gd::destroy( $image );
		$dict = array(
			'Type'             => '/XObject',
			'Subtype'          => '/Image',
			'Width'            => (string) $w,
			'Height'           => (string) $h,
			'ColorSpace'       => '/DeviceRGB',
			'BitsPerComponent' => '8',
		);
		if ( $has_alpha ) {
			$mask          = $this->writer->addStream(
				$alpha,
				array(
					'Type'             => '/XObject',
					'Subtype'          => '/Image',
					'Width'            => (string) $w,
					'Height'           => (string) $h,
					'ColorSpace'       => '/DeviceGray',
					'BitsPerComponent' => '8',
				)
			);
			$dict['SMask'] = $mask . ' 0 R';
		}
		return $this->writer->addStream( $rgb, $dict );
	}
}
