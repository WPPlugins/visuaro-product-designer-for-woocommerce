<?php
/**
 * QR module placement, masking and format information.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Domain\Generator;

defined( 'ABSPATH' ) || exit;

final class QrMatrix {

	/**
	 * @param list<int> $codewords Interleaved data and EC codewords.
	 * @param list<int> $align     Alignment centres.
	 * @return list<list<bool>>
	 */
	public static function build( int $version, int $ec, array $codewords, array $align ): array {
		$size     = 17 + 4 * $version;
		$matrix   = array_fill( 0, $size, array_fill( 0, $size, false ) );
		$reserved = array_fill( 0, $size, array_fill( 0, $size, false ) );

		$finder = static function ( int $r, int $c ) use ( &$matrix, &$reserved, $size ): void {
			for ( $dr = -1; $dr <= 7; $dr++ ) {
				for ( $dc = -1; $dc <= 7; $dc++ ) {
					$rr = $r + $dr;
					$cc = $c + $dc;
					if ( $rr < 0 || $cc < 0 || $rr >= $size || $cc >= $size ) {
						continue;
					}
					$on                     = ( $dr >= 0 && $dr <= 6 && ( 0 === $dc || 6 === $dc ) ) || ( $dc >= 0 && $dc <= 6 && ( 0 === $dr || 6 === $dr ) ) || ( $dr >= 2 && $dr <= 4 && $dc >= 2 && $dc <= 4 );
					$matrix[ $rr ][ $cc ]   = $on;
					$reserved[ $rr ][ $cc ] = true;
				}
			}
		};
		$finder( 0, 0 );
		$finder( 0, $size - 7 );
		$finder( $size - 7, 0 );

		foreach ( $align as $r ) {
			foreach ( $align as $c ) {
				if ( $reserved[ $r ][ $c ] ) {
					continue;
				}
				for ( $dr = -2; $dr <= 2; $dr++ ) {
					for ( $dc = -2; $dc <= 2; $dc++ ) {
						$matrix[ $r + $dr ][ $c + $dc ]   = 2 === max( abs( $dr ), abs( $dc ) ) || ( 0 === $dr && 0 === $dc );
						$reserved[ $r + $dr ][ $c + $dc ] = true;
					}
				}
			}
		}
		for ( $i = 8; $i < $size - 8; $i++ ) {
			$matrix[6][ $i ]   = 0 === $i % 2;
			$matrix[ $i ][6]   = 0 === $i % 2;
			$reserved[6][ $i ] = true;
			$reserved[ $i ][6] = true;
		}
		for ( $i = 0; $i < 9; $i++ ) {
			$reserved[8][ $i ] = true;
			$reserved[ $i ][8] = true;
			if ( $i < 8 ) {
				$reserved[8][ $size - 1 - $i ] = true;
				$reserved[ $size - 1 - $i ][8] = true;
			}
		}
		$matrix[ $size - 8 ][8]   = true;
		$reserved[ $size - 8 ][8] = true;

		$bits = '';
		foreach ( $codewords as $cw ) {
			$bits .= str_pad( decbin( $cw ), 8, '0', STR_PAD_LEFT );
		}
		$index = 0;
		$up    = true;
		for ( $col = $size - 1; $col > 0; $col -= 2 ) {
			if ( 6 === $col ) {
				--$col;
			}
			for ( $k = 0; $k < $size; $k++ ) {
				$row = $up ? $size - 1 - $k : $k;
				foreach ( array( $col, $col - 1 ) as $c ) {
					if ( $reserved[ $row ][ $c ] ) {
						continue;
					}
					$matrix[ $row ][ $c ] = '1' === ( $bits[ $index ] ?? '0' );
					++$index;
				}
			}
			$up = ! $up;
		}

		$best_mask  = 0;
		$best_score = PHP_INT_MAX;
		$best       = $matrix;
		for ( $mask = 0; $mask < 8; $mask++ ) {
			$candidate = self::applyMask( $matrix, $reserved, $mask, $size );
			self::writeFormat( $candidate, $size, $ec, $mask );
			$score = self::penalty( $candidate, $size );
			if ( $score < $best_score ) {
				$best_score = $score;
				$best_mask  = $mask;
				$best       = $candidate;
			}
		}
		unset( $best_mask );
		return $best;
	}

	/**
	 * @param list<list<bool>> $matrix   Matrix.
	 * @param list<list<bool>> $reserved Reserved.
	 * @return list<list<bool>>
	 */
	private static function applyMask( array $matrix, array $reserved, int $mask, int $size ): array {
		for ( $r = 0; $r < $size; $r++ ) {
			for ( $c = 0; $c < $size; $c++ ) {
				if ( $reserved[ $r ][ $c ] ) {
					continue;
				}
				switch ( $mask ) {
					case 0:
						$flip = 0 === ( $r + $c ) % 2;
						break;
					case 1:
						$flip = 0 === $r % 2;
						break;
					case 2:
						$flip = 0 === $c % 3;
						break;
					case 3:
						$flip = 0 === ( $r + $c ) % 3;
						break;
					case 4:
						$flip = 0 === ( intdiv( $r, 2 ) + intdiv( $c, 3 ) ) % 2;
						break;
					case 5:
						$flip = 0 === ( $r * $c ) % 2 + ( $r * $c ) % 3;
						break;
					case 6:
						$flip = 0 === ( ( $r * $c ) % 2 + ( $r * $c ) % 3 ) % 2;
						break;
					default:
						$flip = 0 === ( ( $r + $c ) % 2 + ( $r * $c ) % 3 ) % 2;
						break;
				}
				if ( $flip ) {
					$matrix[ $r ][ $c ] = ! $matrix[ $r ][ $c ];
				}
			}
		}
		return $matrix;
	}

	/**
	 * @param list<list<bool>> $matrix Matrix by reference.
	 */
	private static function writeFormat( array &$matrix, int $size, int $ec, int $mask ): void {
		$ec_bits = array( 1, 0, 3, 2 )[ $ec ];
		$data    = ( $ec_bits << 3 ) | $mask;
		$rem     = $data << 10;
		$gen     = 0x537;
		for ( $i = 14; $i >= 10; $i-- ) {
			if ( $rem & ( 1 << $i ) ) {
				$rem ^= $gen << ( $i - 10 );
			}
		}
		$format = ( ( $data << 10 ) | $rem ) ^ 0x5412;
		for ( $i = 0; $i < 15; $i++ ) {
			$bit = (bool) ( ( $format >> $i ) & 1 );
			if ( $i < 6 ) {
				$matrix[ $i ][8] = $bit;
			} elseif ( $i < 8 ) {
				$matrix[ $i + 1 ][8] = $bit;
			} else {
				$matrix[8][ 14 - $i ] = $bit;
			}
			if ( $i < 8 ) {
				$matrix[8][ $size - 1 - $i ] = $bit;
			} else {
				$matrix[ $size - 15 + $i ][8] = $bit;
			}
		}
	}

	/**
	 * @param list<list<bool>> $m Matrix.
	 */
	private static function penalty( array $m, int $size ): int {
		$score = 0;
		for ( $r = 0; $r < $size; $r++ ) {
			$run_r = 1;
			$run_c = 1;
			for ( $c = 1; $c < $size; $c++ ) {
				$run_r = $m[ $r ][ $c ] === $m[ $r ][ $c - 1 ] ? $run_r + 1 : 1;
				$run_c = $m[ $c ][ $r ] === $m[ $c - 1 ][ $r ] ? $run_c + 1 : 1;
				if ( 5 === $run_r ) {
					$score += 3;
				} elseif ( $run_r > 5 ) {
					++$score;
				}
				if ( 5 === $run_c ) {
					$score += 3;
				} elseif ( $run_c > 5 ) {
					++$score;
				}
			}
		}
		$dark = 0;
		for ( $r = 0; $r < $size - 1; $r++ ) {
			for ( $c = 0; $c < $size - 1; $c++ ) {
				$v = $m[ $r ][ $c ];
				if ( $v === $m[ $r ][ $c + 1 ] && $v === $m[ $r + 1 ][ $c ] && $v === $m[ $r + 1 ][ $c + 1 ] ) {
					$score += 3;
				}
			}
		}
		foreach ( $m as $row ) {
			$dark += count( array_filter( $row ) );
		}
		$ratio  = $dark * 100 / ( $size * $size );
		$score += (int) ( abs( $ratio - 50 ) / 5 ) * 10;
		return $score;
	}
}
