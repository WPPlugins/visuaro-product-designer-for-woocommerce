<?php
/**
 * CIEDE2000 color difference.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Domain\Color;

defined( 'ABSPATH' ) || exit;

/**
 * Implementation of Sharma, Wu and Dalal (2005). A value under 1 is
 * imperceptible, 2 to 3 is visible side by side, above 5 is obviously different.
 */
final class DeltaE {

	public static function ciede2000( Lab $lab1, Lab $lab2 ): float {
		$kL   = $kC = $kH = 1.0;
		$c1   = sqrt( $lab1->a ** 2 + $lab1->b ** 2 );
		$c2   = sqrt( $lab2->a ** 2 + $lab2->b ** 2 );
		$cAvg = ( $c1 + $c2 ) / 2;
		$g    = 0.5 * ( 1 - sqrt( $cAvg ** 7 / ( $cAvg ** 7 + 25 ** 7 ) ) );
		$a1p  = ( 1 + $g ) * $lab1->a;
		$a2p  = ( 1 + $g ) * $lab2->a;
		$c1p  = sqrt( $a1p ** 2 + $lab1->b ** 2 );
		$c2p  = sqrt( $a2p ** 2 + $lab2->b ** 2 );
		$h1p  = self::hue( $lab1->b, $a1p );
		$h2p  = self::hue( $lab2->b, $a2p );
		$dLp  = $lab2->l - $lab1->l;
		$dCp  = $c2p - $c1p;
		if ( 0.0 === $c1p * $c2p ) {
			$dhp = 0.0;
		} elseif ( abs( $h2p - $h1p ) <= 180 ) {
			$dhp = $h2p - $h1p;
		} elseif ( $h2p - $h1p > 180 ) {
			$dhp = $h2p - $h1p - 360;
		} else {
			$dhp = $h2p - $h1p + 360;
		}
		$dHp   = 2 * sqrt( $c1p * $c2p ) * sin( deg2rad( $dhp / 2 ) );
		$lAvg  = ( $lab1->l + $lab2->l ) / 2;
		$cpAvg = ( $c1p + $c2p ) / 2;
		if ( 0.0 === $c1p * $c2p ) {
			$hAvg = $h1p + $h2p;
		} elseif ( abs( $h1p - $h2p ) <= 180 ) {
			$hAvg = ( $h1p + $h2p ) / 2;
		} elseif ( $h1p + $h2p < 360 ) {
			$hAvg = ( $h1p + $h2p + 360 ) / 2;
		} else {
			$hAvg = ( $h1p + $h2p - 360 ) / 2;
		}
		$t      = 1 - 0.17 * cos( deg2rad( $hAvg - 30 ) ) + 0.24 * cos( deg2rad( 2 * $hAvg ) ) + 0.32 * cos( deg2rad( 3 * $hAvg + 6 ) ) - 0.20 * cos( deg2rad( 4 * $hAvg - 63 ) );
		$dTheta = 30 * exp( -( ( ( $hAvg - 275 ) / 25 ) ** 2 ) );
		$rc     = 2 * sqrt( $cpAvg ** 7 / ( $cpAvg ** 7 + 25 ** 7 ) );
		$sl     = 1 + ( 0.015 * ( $lAvg - 50 ) ** 2 ) / sqrt( 20 + ( $lAvg - 50 ) ** 2 );
		$sc     = 1 + 0.045 * $cpAvg;
		$sh     = 1 + 0.015 * $cpAvg * $t;
		$rt     = -sin( deg2rad( 2 * $dTheta ) ) * $rc;
		return sqrt(
			( $dLp / ( $kL * $sl ) ) ** 2 + ( $dCp / ( $kC * $sc ) ) ** 2 + ( $dHp / ( $kH * $sh ) ) ** 2 + $rt * ( $dCp / ( $kC * $sc ) ) * ( $dHp / ( $kH * $sh ) )
		);
	}

	private static function hue( float $b, float $a ): float {
		if ( 0.0 === $a && 0.0 === $b ) {
			return 0.0;
		}
		$h = rad2deg( atan2( $b, $a ) );
		return $h < 0 ? $h + 360 : $h;
	}
}
