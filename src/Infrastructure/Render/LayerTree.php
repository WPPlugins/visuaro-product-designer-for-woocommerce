<?php
/**
 * Group handling shared by the print writers.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Render;

defined( 'ABSPATH' ) || exit;

/**
 * The editor paints a group by multiplying its opacity into every child and
 * applying its blend mode, with no transform of its own (children are stored
 * in document space and moving a group moves the children). See paintLayer()
 * in core/render/LayerPainter.ts. Every writer resolves groups through this
 * class so PDF, PNG and SVG agree with the canvas.
 */
final class LayerTree {

	/**
	 * Children of a group with the group's opacity and blend mode folded in.
	 *
	 * @param array<string, mixed> $group Group layer.
	 * @return list<array<string, mixed>>
	 */
	public static function children( array $group ): array {
		$opacity = (float) ( $group['opacity'] ?? 1 );
		$blend   = (string) ( $group['blendMode'] ?? 'normal' );
		$out     = array();
		foreach ( (array) ( $group['children'] ?? array() ) as $child ) {
			if ( ! is_array( $child ) ) {
				continue;
			}
			$child['opacity'] = (float) ( $child['opacity'] ?? 1 ) * $opacity;
			if ( 'normal' !== $blend && 'normal' === (string) ( $child['blendMode'] ?? 'normal' ) ) {
				$child['blendMode'] = $blend;
			}
			$out[] = $child;
		}
		return $out;
	}
}
