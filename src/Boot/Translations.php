<?php
/**
 * Bundled translations.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Boot;

defined( 'ABSPATH' ) || exit;

/**
 * Loads the translation shipped in the plugin's languages folder when
 * WordPress has none of its own for the current language.
 *
 * Language packs from translate.wordpress.org live in wp-content/languages/plugins
 * and always win: the bundled file is only a fallback until a pack exists (and
 * the only source for editions that are not hosted on WordPress.org). Other
 * variants of a language fall back to its main locale, so French (Canada) or
 * French (Belgium) use the French file when there is no file of their own.
 */
final class Translations {

	private const DOMAIN = 'visuaro-product-designer-for-woocommerce';

	public static function load(): void {
		if ( is_textdomain_loaded( self::DOMAIN ) ) {
			return;
		}
		$locale = determine_locale();
		// Locale codes only (fr_FR, fr_CA, de_DE_formal, pt_BR); anything else never reaches a file path.
		if ( 1 !== preg_match( '/^[a-z]{2,3}(?:_[A-Z]{2})?(?:_[a-z0-9]+)?$/', $locale ) || 0 === strpos( $locale, 'en_' ) ) {
			return;
		}
		$pack = WP_LANG_DIR . '/plugins/' . self::DOMAIN . '-' . $locale;
		if ( is_readable( $pack . '.mo' ) || is_readable( $pack . '.l10n.php' ) ) {
			return;
		}
		foreach ( self::candidates( $locale ) as $candidate ) {
			$file = VISUARO_PATH . 'languages/' . self::DOMAIN . '-' . $candidate . '.mo';
			if ( is_readable( $file ) ) {
				load_textdomain( self::DOMAIN, $file, $locale );
				return;
			}
		}
	}

	/**
	 * The locale itself, then the main locale of its language (fr_CA to fr_FR).
	 *
	 * @return list<string>
	 */
	public static function candidates( string $locale ): array {
		$language = (string) strtok( $locale, '_' );
		$main     = $language . '_' . strtoupper( $language );
		return array_values( array_unique( array( $locale, $main ) ) );
	}
}
