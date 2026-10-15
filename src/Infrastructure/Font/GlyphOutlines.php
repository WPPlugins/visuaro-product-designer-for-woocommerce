<?php
/**
 * TrueType glyph outline extraction.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Font;

defined( 'ABSPATH' ) || exit;

/**
 * Converts glyf table glyphs (simple and composite) to SVG path data in
 * font units, with quadratic curves. Used to outline text for cut files,
 * EPS and embroidery, where live text is not an option.
 */
final class GlyphOutlines {

	private TtfParser $font;
	/** @var array<int, string> */
	private array $cache = array();

	private int $glyf = 0;

	private int $loca = 0;

	private bool $long = false;

	private int $count = 0;

	public function __construct( TtfParser $font ) {
		$this->font = $font;
		$tables     = $font->tables();
		if ( isset( $tables['glyf'], $tables['loca'], $tables['head'], $tables['maxp'] ) ) {
			$this->glyf  = $tables['glyf']['offset'];
			$this->loca  = $tables['loca']['offset'];
			$this->long  = 1 === $font->readS16( $tables['head']['offset'] + 50 );
			$this->count = $font->readU16( $tables['maxp']['offset'] + 4 );
		}
	}

	public function available(): bool {
		return $this->count > 0;
	}

	/**
	 * Path for a glyph in font units, y up. Empty string for blank glyphs.
	 */
	public function path( int $gid, int $depth = 0 ): string {
		if ( isset( $this->cache[ $gid ] ) ) {
			return $this->cache[ $gid ];
		}
		if ( $gid < 0 || $gid >= $this->count || $depth > 5 ) {
			return '';
		}
		$start  = $this->offset( $gid );
		$length = $this->offset( $gid + 1 ) - $start;
		if ( $length < 10 ) {
			return $this->cache[ $gid ] = '';
		}
		$base                       = $this->glyf + $start;
		$contours                   = $this->font->readS16( $base );
		$path                       = $contours >= 0 ? $this->simple( $base, $contours ) : $this->composite( $base, $depth );
		return $this->cache[ $gid ] = $path;
	}

	private function offset( int $gid ): int {
		return $this->long ? $this->font->readU32( $this->loca + $gid * 4 ) : $this->font->readU16( $this->loca + $gid * 2 ) * 2;
	}

	private function simple( int $base, int $contours ): string {
		$pos  = $base + 10;
		$ends = array();
		for ( $i = 0; $i < $contours; $i++ ) {
			$ends[] = $this->font->readU16( $pos );
			$pos   += 2;
		}
		$points = ( $ends[ $contours - 1 ] ?? -1 ) + 1;
		$pos   += 2 + $this->font->readU16( $pos );
		$flags  = array();
		while ( count( $flags ) < $points ) {
			$flag    = ord( $this->font->raw()[ $pos++ ] );
			$flags[] = $flag;
			if ( $flag & 0x08 ) {
				$repeat = ord( $this->font->raw()[ $pos++ ] );
				for ( $r = 0; $r < $repeat; $r++ ) {
					$flags[] = $flag;
				}
			}
		}
		$xs = array();
		$x  = 0;
		foreach ( $flags as $flag ) {
			if ( $flag & 0x02 ) {
				$dx = ord( $this->font->raw()[ $pos++ ] );
				$x += ( $flag & 0x10 ) ? $dx : -$dx;
			} elseif ( ! ( $flag & 0x10 ) ) {
				$x   += $this->font->readS16( $pos );
				$pos += 2;
			}
			$xs[] = $x;
		}
		$ys = array();
		$y  = 0;
		foreach ( $flags as $flag ) {
			if ( $flag & 0x04 ) {
				$dy = ord( $this->font->raw()[ $pos++ ] );
				$y += ( $flag & 0x20 ) ? $dy : -$dy;
			} elseif ( ! ( $flag & 0x20 ) ) {
				$y   += $this->font->readS16( $pos );
				$pos += 2;
			}
			$ys[] = $y;
		}
		$d     = '';
		$start = 0;
		foreach ( $ends as $end ) {
			$d    .= $this->contour( array_slice( $xs, $start, $end - $start + 1 ), array_slice( $ys, $start, $end - $start + 1 ), array_slice( $flags, $start, $end - $start + 1 ) );
			$start = $end + 1;
		}
		return $d;
	}

	/**
	 * @param list<int> $xs    X coordinates.
	 * @param list<int> $ys    Y coordinates.
	 * @param list<int> $flags Flags (bit 0 = on curve).
	 */
	private function contour( array $xs, array $ys, array $flags ): string {
		$n = count( $xs );
		if ( 0 === $n ) {
			return '';
		}
		$on       = array_map( static fn( int $f ): bool => (bool) ( $f & 0x01 ), $flags );
		$first_on = array_search( true, $on, true );
		if ( false === $first_on ) {
			$sx       = ( $xs[0] + $xs[ 1 % $n ] ) / 2;
			$sy       = ( $ys[0] + $ys[ 1 % $n ] ) / 2;
			$first_on = 0;
			$xs       = array_merge( array( (int) $sx ), $xs );
			$ys       = array_merge( array( (int) $sy ), $ys );
			$on       = array_merge( array( true ), $on );
			++$n;
		}
		$order = array();
		for ( $i = 0; $i < $n; $i++ ) {
			$order[] = ( $first_on + $i ) % $n;
		}
		$d    = sprintf( 'M%d %d', $xs[ $order[0] ], $ys[ $order[0] ] );
		$ctrl = null;
		for ( $k = 1; $k <= $n; $k++ ) {
			$i  = $order[ $k % $n ];
			$px = $xs[ $i ];
			$py = $ys[ $i ];
			if ( $on[ $i ] ) {
				$d   .= null === $ctrl ? sprintf( ' L%d %d', $px, $py ) : sprintf( ' Q%d %d %d %d', $ctrl[0], $ctrl[1], $px, $py );
				$ctrl = null;
			} elseif ( null === $ctrl ) {
				$ctrl = array( $px, $py );
			} else {
				$mx   = ( $ctrl[0] + $px ) / 2;
				$my   = ( $ctrl[1] + $py ) / 2;
				$d   .= sprintf( ' Q%d %d %s %s', $ctrl[0], $ctrl[1], $mx, $my );
				$ctrl = array( $px, $py );
			}
		}
		return $d . ' Z ';
	}

	private function composite( int $base, int $depth ): string {
		$pos = $base + 10;
		$d   = '';
		do {
			$flags = $this->font->readU16( $pos );
			$gid   = $this->font->readU16( $pos + 2 );
			$pos  += 4;
			if ( $flags & 0x0001 ) {
				$dx   = $this->font->readS16( $pos );
				$dy   = $this->font->readS16( $pos + 2 );
				$pos += 4;
			} else {
				$dx   = ( ord( $this->font->raw()[ $pos ] ) << 24 ) >> 24;
				$dy   = ( ord( $this->font->raw()[ $pos + 1 ] ) << 24 ) >> 24;
				$pos += 2;
			}
			$a = 1.0;
			$b = 0.0;
			$c = 0.0;
			$e = 1.0;
			if ( $flags & 0x0008 ) {
				$a    = $e = $this->f2dot14( $pos );
				$pos += 2;
			} elseif ( $flags & 0x0040 ) {
				$a    = $this->f2dot14( $pos );
				$e    = $this->f2dot14( $pos + 2 );
				$pos += 4;
			} elseif ( $flags & 0x0080 ) {
				$a    = $this->f2dot14( $pos );
				$b    = $this->f2dot14( $pos + 2 );
				$c    = $this->f2dot14( $pos + 4 );
				$e    = $this->f2dot14( $pos + 6 );
				$pos += 8;
			}
			$sub = $this->path( $gid, $depth + 1 );
			if ( '' !== $sub ) {
				$d .= $this->transform( $sub, $a, $b, $c, $e, (float) $dx, (float) $dy );
			}
		} while ( $flags & 0x0020 );
		return $d;
	}

	private function f2dot14( int $pos ): float {
		return $this->font->readS16( $pos ) / 16384;
	}

	private function transform( string $d, float $a, float $b, float $c, float $e, float $dx, float $dy ): string {
		return (string) preg_replace_callback(
			'/([MLQ])\s*([-\d.\s]+)/',
			static function ( array $m ) use ( $a, $b, $c, $e, $dx, $dy ): string {
				$nums = array_map( 'floatval', preg_split( '/\s+/', trim( $m[2] ) ) ?: array() );
				$out  = array();
				for ( $i = 0; $i + 1 < count( $nums ); $i += 2 ) {
					$out[] = round( $a * $nums[ $i ] + $c * $nums[ $i + 1 ] + $dx, 1 );
					$out[] = round( $b * $nums[ $i ] + $e * $nums[ $i + 1 ] + $dy, 1 );
				}
				return $m[1] . implode( ' ', $out );
			},
			$d
		);
	}
}
