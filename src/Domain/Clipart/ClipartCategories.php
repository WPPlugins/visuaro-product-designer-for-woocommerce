<?php
/**
 * Clipart categories.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Domain\Clipart;

use Visuaro\ProductDesigner\Support\Str;

defined( 'ABSPATH' ) || exit;

/**
 * The merchant's clipart categories: an ordered map of slug to display name,
 * stored in one option. Each clipart asset keeps the slug of its category in
 * its meta, so renaming a category never touches the assets.
 */
final class ClipartCategories {

	public const OPTION         = 'visuaro_clipart_categories';
	public const MAX_NAME       = 60;
	public const MAX_CATEGORIES = 100;

	/**
	 * Plain text name: no tags or control characters, single spaces, at most 60 characters.
	 */
	public static function sanitizeName( string $name ): string {
		$name = strip_tags( $name ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Pure helper, also used without WordPress.
		$name = (string) preg_replace( '/[\x00-\x1F\x7F]+/', ' ', $name );
		$name = preg_match( '//u', $name ) ? (string) preg_replace( '/\s+/u', ' ', $name ) : '';
		$name = trim( $name );
		return mb_strlen( $name ) > self::MAX_NAME ? rtrim( mb_substr( $name, 0, self::MAX_NAME ) ) : $name;
	}

	/**
	 * A stable slug for a name. Names without any latin letters or digits
	 * (for example only Cyrillic) get a short hash based slug.
	 */
	public static function slugFor( string $name ): string {
		$name = self::sanitizeName( $name );
		if ( '' === $name ) {
			return '';
		}
		$slug = Str::slug( $name, 40 );
		return '' !== $slug ? $slug : 'cat-' . substr( md5( mb_strtolower( $name ) ), 0, 8 );
	}

	/**
	 * Cleans a stored or submitted map: valid slugs, clean non empty names, at most 100 entries.
	 *
	 * @param mixed $raw Stored option value.
	 * @return array<string, string> Slug to name.
	 */
	public static function normalize( $raw ): array {
		$out = array();
		foreach ( is_array( $raw ) ? $raw : array() as $slug => $name ) {
			$slug = Str::slug( (string) $slug, 40 );
			$name = self::sanitizeName( is_string( $name ) ? $name : '' );
			if ( '' === $slug || '' === $name || isset( $out[ $slug ] ) ) {
				continue;
			}
			$out[ $slug ] = $name;
			if ( count( $out ) >= self::MAX_CATEGORIES ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * The slug for a category name or slug, adding the category when it is new.
	 * Matching is case insensitive on the name and exact on the slug.
	 *
	 * @param array<string, string> $categories Slug to name.
	 * @return array{0: array<string, string>, 1: string} Updated map and the slug ('' when the name is empty or the list is full).
	 */
	public static function ensure( array $categories, string $name ): array {
		$name = self::sanitizeName( $name );
		if ( '' === $name ) {
			return array( $categories, '' );
		}
		if ( isset( $categories[ $name ] ) ) {
			return array( $categories, $name );
		}
		foreach ( $categories as $slug => $existing ) {
			if ( mb_strtolower( $existing ) === mb_strtolower( $name ) ) {
				return array( $categories, (string) $slug );
			}
		}
		if ( count( $categories ) >= self::MAX_CATEGORIES ) {
			return array( $categories, '' );
		}
		$base = self::slugFor( $name );
		$slug = $base;
		for ( $i = 2; isset( $categories[ $slug ] ); $i++ ) {
			$slug = $base . '-' . $i;
		}
		$categories[ $slug ] = $name;
		return array( $categories, $slug );
	}
}
