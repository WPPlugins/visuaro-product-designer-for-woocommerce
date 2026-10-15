<?php
/**
 * SVG path data parser and flattener.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Domain\Transform;

defined( 'ABSPATH' ) || exit;

/**
 * Parses SVG "d" attributes into absolute segments of only four kinds
 * (move, line, cubic, close). Quadratics are elevated to cubics and arcs
 * are converted to cubics, so every consumer (PDF writer, GD flattener)
 * handles one tiny instruction set.
 */
final class PathData {

	/** @var list<array{0:string,1:list<float>}> */
	private array $segments = array();

	/** @return list<array{0:string,1:list<float>}> Segments as [command, numbers]. */
	public function segments(): array {
		return $this->segments;
	}

	public static function parse( string $d ): self {
		$path   = new self();
		$tokens = array();
		preg_match_all( '/[MmLlHhVvCcSsQqTtAaZz]|-?(?:\d+\.?\d*|\.\d+)(?:[eE][-+]?\d+)?/', $d, $tokens );
		$tokens    = $tokens[0];
		$index     = 0;
		$count     = count( $tokens );
		$cmd       = '';
		$cx        = $cy = $sx = $sy = 0.0;
		$lastCtrlX = $lastCtrlY = null;
		$lastCmd   = '';

		$num = static function () use ( &$index, $tokens, $count ): ?float {
			if ( $index >= $count || preg_match( '/^[A-Za-z]$/', $tokens[ $index ] ) ) {
				return null;
			}
			return (float) $tokens[ $index++ ];
		};

		while ( $index < $count ) {
			$token = $tokens[ $index ];
			if ( preg_match( '/^[A-Za-z]$/', $token ) ) {
				$cmd = $token;
				++$index;
			} elseif ( '' === $cmd ) {
				++$index;
				continue;
			} elseif ( 'M' === $cmd ) {
				$cmd = 'L';
			} elseif ( 'm' === $cmd ) {
				$cmd = 'l';
			}
			$rel = ctype_lower( $cmd );
			switch ( strtoupper( $cmd ) ) {
				case 'M':
					$x = $num();
					$y = $num();
					if ( null === $x || null === $y ) {
						break 2;
					}
					$cx               = $rel ? $cx + $x : $x;
					$cy               = $rel ? $cy + $y : $y;
					$sx               = $cx;
					$sy               = $cy;
					$path->segments[] = array( 'M', array( $cx, $cy ) );
					$lastCtrlX        = null;
					break;
				case 'L':
					$x = $num();
					$y = $num();
					if ( null === $x || null === $y ) {
						break 2;
					}
					$cx               = $rel ? $cx + $x : $x;
					$cy               = $rel ? $cy + $y : $y;
					$path->segments[] = array( 'L', array( $cx, $cy ) );
					$lastCtrlX        = null;
					break;
				case 'H':
					$x = $num();
					if ( null === $x ) {
						break 2;
					}
					$cx               = $rel ? $cx + $x : $x;
					$path->segments[] = array( 'L', array( $cx, $cy ) );
					$lastCtrlX        = null;
					break;
				case 'V':
					$y = $num();
					if ( null === $y ) {
						break 2;
					}
					$cy               = $rel ? $cy + $y : $y;
					$path->segments[] = array( 'L', array( $cx, $cy ) );
					$lastCtrlX        = null;
					break;
				case 'C':
					$v = array( $num(), $num(), $num(), $num(), $num(), $num() );
					if ( in_array( null, $v, true ) ) {
						break 2;
					}
					if ( $rel ) {
						$v = array( $cx + $v[0], $cy + $v[1], $cx + $v[2], $cy + $v[3], $cx + $v[4], $cy + $v[5] );
					}
					$path->segments[] = array( 'C', $v );
					$lastCtrlX        = $v[2];
					$lastCtrlY        = $v[3];
					$cx               = $v[4];
					$cy               = $v[5];
					break;
				case 'S':
					$v = array( $num(), $num(), $num(), $num() );
					if ( in_array( null, $v, true ) ) {
						break 2;
					}
					if ( $rel ) {
						$v = array( $cx + $v[0], $cy + $v[1], $cx + $v[2], $cy + $v[3] );
					}
					$c1x              = ( null !== $lastCtrlX && in_array( strtoupper( $lastCmd ), array( 'C', 'S' ), true ) ) ? 2 * $cx - $lastCtrlX : $cx;
					$c1y              = ( null !== $lastCtrlX && in_array( strtoupper( $lastCmd ), array( 'C', 'S' ), true ) ) ? 2 * $cy - $lastCtrlY : $cy;
					$path->segments[] = array( 'C', array( $c1x, $c1y, $v[0], $v[1], $v[2], $v[3] ) );
					$lastCtrlX        = $v[0];
					$lastCtrlY        = $v[1];
					$cx               = $v[2];
					$cy               = $v[3];
					break;
				case 'Q':
					$v = array( $num(), $num(), $num(), $num() );
					if ( in_array( null, $v, true ) ) {
						break 2;
					}
					if ( $rel ) {
						$v = array( $cx + $v[0], $cy + $v[1], $cx + $v[2], $cy + $v[3] );
					}
					$path->segments[] = self::quadToCubic( $cx, $cy, $v[0], $v[1], $v[2], $v[3] );
					$lastCtrlX        = $v[0];
					$lastCtrlY        = $v[1];
					$cx               = $v[2];
					$cy               = $v[3];
					break;
				case 'T':
					$x = $num();
					$y = $num();
					if ( null === $x || null === $y ) {
						break 2;
					}
					if ( $rel ) {
						$x += $cx;
						$y += $cy;
					}
					$qx               = ( null !== $lastCtrlX && in_array( strtoupper( $lastCmd ), array( 'Q', 'T' ), true ) ) ? 2 * $cx - $lastCtrlX : $cx;
					$qy               = ( null !== $lastCtrlX && in_array( strtoupper( $lastCmd ), array( 'Q', 'T' ), true ) ) ? 2 * $cy - $lastCtrlY : $cy;
					$path->segments[] = self::quadToCubic( $cx, $cy, $qx, $qy, $x, $y );
					$lastCtrlX        = $qx;
					$lastCtrlY        = $qy;
					$cx               = $x;
					$cy               = $y;
					break;
				case 'A':
					$v = array( $num(), $num(), $num(), $num(), $num(), $num(), $num() );
					if ( in_array( null, $v, true ) ) {
						break 2;
					}
					$ex = $rel ? $cx + $v[5] : $v[5];
					$ey = $rel ? $cy + $v[6] : $v[6];
					foreach ( self::arcToCubics( $cx, $cy, $v[0], $v[1], $v[2], (bool) $v[3], (bool) $v[4], $ex, $ey ) as $seg ) {
						$path->segments[] = $seg;
					}
					$cx        = $ex;
					$cy        = $ey;
					$lastCtrlX = null;
					break;
				case 'Z':
					$path->segments[] = array( 'Z', array() );
					$cx               = $sx;
					$cy               = $sy;
					$lastCtrlX        = null;
					break;
				default:
					break 2;
			}
			$lastCmd = $cmd;
		}
		return $path;
	}

	/** @return array{0:string,1:list<float>} */
	private static function quadToCubic( float $x0, float $y0, float $qx, float $qy, float $x1, float $y1 ): array {
		return array(
			'C',
			array(
				$x0 + 2 / 3 * ( $qx - $x0 ),
				$y0 + 2 / 3 * ( $qy - $y0 ),
				$x1 + 2 / 3 * ( $qx - $x1 ),
				$y1 + 2 / 3 * ( $qy - $y1 ),
				$x1,
				$y1,
			),
		);
	}

	/**
	 * SVG arc to cubic beziers (implementation of the SVG spec appendix F.6).
	 *
	 * @return list<array{0:string,1:list<float>}>
	 */
	private static function arcToCubics( float $x1, float $y1, float $rx, float $ry, float $phi, bool $large, bool $sweep, float $x2, float $y2 ): array {
		if ( 0.0 === $rx || 0.0 === $ry ) {
			return array( array( 'L', array( $x2, $y2 ) ) );
		}
		$rx     = abs( $rx );
		$ry     = abs( $ry );
		$rad    = deg2rad( $phi );
		$cos    = cos( $rad );
		$sin    = sin( $rad );
		$dx     = ( $x1 - $x2 ) / 2;
		$dy     = ( $y1 - $y2 ) / 2;
		$x1p    = $cos * $dx + $sin * $dy;
		$y1p    = -$sin * $dx + $cos * $dy;
		$lambda = ( $x1p * $x1p ) / ( $rx * $rx ) + ( $y1p * $y1p ) / ( $ry * $ry );
		if ( $lambda > 1 ) {
			$rx *= sqrt( $lambda );
			$ry *= sqrt( $lambda );
		}
		$num    = $rx * $rx * $ry * $ry - $rx * $rx * $y1p * $y1p - $ry * $ry * $x1p * $x1p;
		$den    = $rx * $rx * $y1p * $y1p + $ry * $ry * $x1p * $x1p;
		$coef   = ( $large === $sweep ? -1 : 1 ) * sqrt( max( 0.0, $den > 0 ? $num / $den : 0.0 ) );
		$cxp    = $coef * ( $rx * $y1p / $ry );
		$cyp    = $coef * -( $ry * $x1p / $rx );
		$cx     = $cos * $cxp - $sin * $cyp + ( $x1 + $x2 ) / 2;
		$cy     = $sin * $cxp + $cos * $cyp + ( $y1 + $y2 ) / 2;
		$angle  = static fn( float $ux, float $uy, float $vx, float $vy ): float => ( ( $ux * $vy - $uy * $vx ) < 0 ? -1 : 1 ) * acos( max( -1.0, min( 1.0, ( $ux * $vx + $uy * $vy ) / ( sqrt( $ux * $ux + $uy * $uy ) * sqrt( $vx * $vx + $vy * $vy ) ) ) ) );
		$theta1 = $angle( 1, 0, ( $x1p - $cxp ) / $rx, ( $y1p - $cyp ) / $ry );
		$delta  = $angle( ( $x1p - $cxp ) / $rx, ( $y1p - $cyp ) / $ry, ( -$x1p - $cxp ) / $rx, ( -$y1p - $cyp ) / $ry );
		if ( ! $sweep && $delta > 0 ) {
			$delta -= 2 * M_PI;
		} elseif ( $sweep && $delta < 0 ) {
			$delta += 2 * M_PI;
		}
		$segments = (int) ceil( abs( $delta ) / ( M_PI / 2 ) );
		$step     = $delta / $segments;
		$out      = array();
		$t        = 4 / 3 * tan( $step / 4 );
		for ( $i = 0; $i < $segments; $i++ ) {
			$a1    = $theta1 + $i * $step;
			$a2    = $a1 + $step;
			$p1    = array( cos( $a1 ), sin( $a1 ) );
			$p2    = array( cos( $a2 ), sin( $a2 ) );
			$c1    = array( $p1[0] - $t * $p1[1], $p1[1] + $t * $p1[0] );
			$c2    = array( $p2[0] + $t * $p2[1], $p2[1] - $t * $p2[0] );
			$map   = static fn( array $p ) => array( $cos * $rx * $p[0] - $sin * $ry * $p[1] + $cx, $sin * $rx * $p[0] + $cos * $ry * $p[1] + $cy );
			$c1    = $map( $c1 );
			$c2    = $map( $c2 );
			$e     = $map( $p2 );
			$out[] = array( 'C', array( $c1[0], $c1[1], $c2[0], $c2[1], $e[0], $e[1] ) );
		}
		return $out;
	}

	/**
	 * Flatten to polylines (one per subpath) for rasterisers without bezier support.
	 *
	 * @return list<list<array{0:float,1:float}>>
	 */
	public function flatten( int $steps = 12 ): array {
		$polys   = array();
		$current = array();
		$cx      = $cy = 0.0;
		foreach ( $this->segments as list( $cmd, $v ) ) {
			if ( 'M' === $cmd ) {
				if ( count( $current ) > 1 ) {
					$polys[] = $current;
				}
				$current = array( array( $v[0], $v[1] ) );
				$cx      = $v[0];
				$cy      = $v[1];
			} elseif ( 'L' === $cmd ) {
				$current[] = array( $v[0], $v[1] );
				$cx        = $v[0];
				$cy        = $v[1];
			} elseif ( 'C' === $cmd ) {
				for ( $i = 1; $i <= $steps; $i++ ) {
					$t         = $i / $steps;
					$mt        = 1 - $t;
					$current[] = array(
						$mt * $mt * $mt * $cx + 3 * $mt * $mt * $t * $v[0] + 3 * $mt * $t * $t * $v[2] + $t * $t * $t * $v[4],
						$mt * $mt * $mt * $cy + 3 * $mt * $mt * $t * $v[1] + 3 * $mt * $t * $t * $v[3] + $t * $t * $t * $v[5],
					);
				}
				$cx = $v[4];
				$cy = $v[5];
			} elseif ( 'Z' === $cmd && count( $current ) > 1 ) {
				$polys[] = $current;
				$current = array( $current[0] );
				$cx      = $current[0][0];
				$cy      = $current[0][1];
			}
		}
		if ( count( $current ) > 1 ) {
			$polys[] = $current;
		}
		return $polys;
	}

	/**
	 * Flattened subpaths with a flag telling whether each was closed with Z,
	 * so strokes of open paths (pen and brush strokes) are not closed.
	 *
	 * @return list<array{points: list<array{0:float,1:float}>, closed: bool}>
	 */
	public function subpaths( int $steps = 12 ): array {
		$out     = array();
		$polys   = $this->flatten( $steps );
		$closers = 0;
		$index   = 0;
		$closed  = array();
		foreach ( $this->segments as list( $cmd ) ) {
			if ( 'M' === $cmd ) {
				$index            = count( $closed );
				$closed[ $index ] = false;
			} elseif ( 'Z' === $cmd && array() !== $closed ) {
				$closed[ count( $closed ) - 1 ] = true;
				++$closers;
			}
		}
		foreach ( $polys as $i => $poly ) {
			$out[] = array(
				'points' => $poly,
				'closed' => (bool) ( $closed[ $i ] ?? false ),
			);
		}
		unset( $closers, $index );
		return $out;
	}

	/**
	 * Axis aligned bounds of the flattened path.
	 *
	 * @return array{0:float,1:float,2:float,3:float}|null [minX, minY, maxX, maxY]
	 */
	public function bounds(): ?array {
		$minX = $minY = INF;
		$maxX = $maxY = -INF;
		foreach ( $this->flatten( 8 ) as $poly ) {
			foreach ( $poly as list( $x, $y ) ) {
				$minX = min( $minX, $x );
				$minY = min( $minY, $y );
				$maxX = max( $maxX, $x );
				$maxY = max( $maxY, $y );
			}
		}
		return is_finite( $minX ) ? array( $minX, $minY, $maxX, $maxY ) : null;
	}
}
