<?php
/**
 * The pictures of a design, one for each side that is used.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the previews column of a design row and prints the pictures the same
 * way on order screens, in My Account and in emails.
 */
final class SidePictures {

	/** More sides than any product has. */
	public const MAX = 12;

	/**
	 * @param array<string, mixed> $row Design row.
	 * @return list<array{view: string, name: string, path: string, w: int, h: int}>
	 */
	public static function stored( array $row ): array {
		$list = json_decode( (string) ( $row['previews'] ?? '' ), true );
		$out  = array();
		foreach ( is_array( $list ) ? $list : array() as $entry ) {
			if ( is_array( $entry ) && is_string( $entry['path'] ?? null ) && '' !== $entry['path'] ) {
				$out[] = array(
					'view' => (string) ( $entry['view'] ?? '' ),
					'name' => (string) ( $entry['name'] ?? '' ),
					'path' => $entry['path'],
					'w'    => max( 0, (int) ( $entry['w'] ?? 0 ) ),
					'h'    => max( 0, (int) ( $entry['h'] ?? 0 ) ),
				);
			}
		}
		if ( array() === $out && ! empty( $row['thumbnail_path'] ) ) {
			$out[] = array(
				'view' => '',
				'name' => '',
				'path' => (string) $row['thumbnail_path'],
				'w'    => 0,
				'h'    => 0,
			);
		}
		return $out;
	}

	/**
	 * Every stored picture file of a design.
	 *
	 * @param array<string, mixed> $row Design row.
	 * @return list<string>
	 */
	public static function paths( array $row ): array {
		$paths = array_column( self::stored( $row ), 'path' );
		if ( ! empty( $row['thumbnail_path'] ) ) {
			$paths[] = (string) $row['thumbnail_path'];
		}
		return array_values( array_unique( $paths ) );
	}

	/**
	 * Escaped HTML with the pictures next to each other. It is a table so
	 * that email programs show it correctly too.
	 *
	 * @param list<array{view: string, name: string, url: string, w: int, h: int}> $sides Pictures.
	 * @param int                                                                  $box   Largest width and height in pixels.
	 */
	public static function html( array $sides, int $box ): string {
		$many = count( $sides ) > 1;
		$html = '';
		foreach ( array_chunk( $sides, 3 ) as $line ) {
			$html .= '<tr>';
			foreach ( $line as $side ) {
				if ( '' === $side['url'] ) {
					continue;
				}
				list( $width, $height ) = self::fit( $side['w'], $side['h'], $box );
				$label                  = '' !== $side['name'] ? $side['name'] : __( 'Your design', 'visuaro-product-designer-for-woocommerce' );

				$html .= '<td style="padding:0 8px 8px 0;border:0;background:none;vertical-align:bottom;text-align:center">';
				$html .= sprintf( '<a href="%1$s" target="_blank" rel="noopener"><img src="%1$s" alt="%2$s" width="%3$d" height="%4$d" style="width:%3$dpx;height:%4$dpx;max-width:none;object-fit:contain;background:#fff;border:1px solid #e5e7eb;border-radius:6px" /></a>', esc_url( $side['url'] ), esc_attr( $label ), $width, $height );
				if ( $many && '' !== $side['name'] ) {
					$html .= '<br /><small>' . esc_html( $side['name'] ) . '</small>';
				}
				$html .= '</td>';
			}
			$html .= '</tr>';
		}
		return '' === $html ? '' : '<table class="dsgn-order-preview" role="presentation" border="0" cellpadding="0" cellspacing="0" style="width:auto;margin:0;border:0;border-collapse:collapse;background:none">' . $html . '</table>';
	}

	/**
	 * @return array{0: int, 1: int}
	 */
	private static function fit( int $width, int $height, int $box ): array {
		if ( $width < 1 || $height < 1 ) {
			return array( $box, $box );
		}
		$scale = $box / max( $width, $height );
		return array( max( 1, (int) round( $width * $scale ) ), max( 1, (int) round( $height * $scale ) ) );
	}
}
