<?php
/**
 * Local filesystem storage driver.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Storage;

defined( 'ABSPATH' ) || exit;

/**
 * Stores under wp-content/uploads/visuaro-product-designer-for-woocommerce/,
 * the folder named after the plugin slug. The "private" tree is denied to web
 * clients by .htaccess, web.config and an index.php; script execution is
 * disabled in the whole tree. Multisite sites get their own subtree.
 *
 * Versions before 1.1.0 used uploads/visuaro/. That folder is moved to the new
 * name on first use, so existing designs, uploads and print files stay in place.
 */
final class LocalDriver implements StorageDriver {

	/**
	 * Uploads folder, named after the plugin slug. Shared by the free and Pro
	 * editions (double quoted so the Pro build keeps the same folder name).
	 */
	public const FOLDER = "visuaro-product-designer-for-woocommerce"; // phpcs:ignore Squiz.Strings.DoubleQuoteUsage.NotRequired

	/** Folder used before 1.1.0, moved to FOLDER on first use. */
	public const LEGACY_FOLDER = 'visuaro';

	public function name(): string {
		return 'local';
	}

	public static function baseDir(): string {
		$upload = wp_get_upload_dir();
		return trailingslashit( $upload['basedir'] ) . self::folder() . self::siteSuffix();
	}

	/**
	 * The folder in use: the slug folder, after moving the pre 1.1.0 folder
	 * there when needed. Stays on the old folder only when it cannot be moved.
	 */
	private static function folder(): string {
		$root   = trailingslashit( wp_get_upload_dir()['basedir'] );
		$site   = self::siteSuffix();
		$target = $root . self::FOLDER . $site;
		$legacy = $root . self::LEGACY_FOLDER . $site;
		if ( is_dir( $target ) || ! is_dir( $legacy ) ) {
			return self::FOLDER;
		}
		if ( wp_mkdir_p( dirname( $target ) ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename, WordPress.PHP.NoSilencedErrors.Discouraged -- Moves the plugin's own folder inside uploads; a parallel request may have moved it already, checked below.
			@rename( $legacy, $target );
		}
		if ( is_dir( $target ) ) {
			if ( is_multisite() && is_dir( $root . self::LEGACY_FOLDER . '/sites' ) ) {
				self::removeIfEmpty( $root . self::LEGACY_FOLDER . '/sites' );
				self::removeIfEmpty( $root . self::LEGACY_FOLDER );
			}
			return self::FOLDER;
		}
		return self::LEGACY_FOLDER;
	}

	private static function removeIfEmpty( string $dir ): void {
		$entries = scandir( $dir );
		if ( is_array( $entries ) && array() === array_diff( $entries, array( '.', '..' ) ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.PHP.NoSilencedErrors.Discouraged -- Removes an empty folder the plugin created.
			@rmdir( $dir );
		}
	}

	private static function siteSuffix(): string {
		return is_multisite() ? '/sites/' . get_current_blog_id() : '';
	}

	/**
	 * A stored URL to a public file, pointed at the current folder. Cart
	 * sessions created before 1.1.0 still carry the old uploads/visuaro URL.
	 */
	public static function currentUrl( string $url ): string {
		$legacy = trailingslashit( wp_get_upload_dir()['baseurl'] ) . self::LEGACY_FOLDER . self::siteSuffix() . '/';
		if ( strncmp( $url, $legacy, strlen( $legacy ) ) === 0 ) {
			return self::baseUrl() . '/' . substr( $url, strlen( $legacy ) );
		}
		return $url;
	}

	/**
	 * Storage key for a file exported by a WP-CLI command: always inside the
	 * protected private/exports folder of the Visuaro uploads directory, whatever
	 * name was asked for.
	 */
	public static function exportKey( string $file_name ): string {
		$name = sanitize_file_name( basename( str_replace( '\\', '/', $file_name ) ) );
		return 'private/exports/' . ( '' !== $name ? $name : 'export-' . gmdate( 'Ymd-His' ) );
	}

	public static function baseUrl(): string {
		$upload = wp_get_upload_dir();
		return trailingslashit( $upload['baseurl'] ) . self::folder() . self::siteSuffix();
	}

	public static function ensureDirectories(): void {
		$base = self::baseDir();
		foreach ( array( $base, $base . '/public', $base . '/private', $base . '/private/fonts', $base . '/private/print', $base . '/public/previews', $base . '/public/mockups' ) as $dir ) {
			if ( ! is_dir( $dir ) ) {
				wp_mkdir_p( $dir );
			}
		}
		$root_htaccess    = "# Visuaro: never execute anything in this tree\n<FilesMatch \"\\.(php|phtml|php[0-9]|phar|pl|py|cgi|sh|asp|aspx|jsp|htaccess)$\">\n  Require all denied\n</FilesMatch>\nOptions -ExecCGI -Indexes\nRemoveHandler .php .phtml .php3 .php4 .php5 .php7 .phar .pl .py .cgi\nRemoveType .php .phtml .php3 .php4 .php5 .php7 .phar\n<IfModule mod_php.c>\n  php_flag engine off\n</IfModule>\n<IfModule mod_headers.c>\n  Header set X-Content-Type-Options \"nosniff\"\n</IfModule>\n";
		$private_htaccess = "# Visuaro private storage: served only through signed URLs\nRequire all denied\n";
		$web_config       = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><handlers accessPolicy=\"Read\" /><security><requestFiltering><fileExtensions><add fileExtension=\".php\" allowed=\"false\" /></fileExtensions></requestFiltering></security></system.webServer></configuration>\n";
		self::writeIfMissing( $base . '/.htaccess', $root_htaccess );
		self::writeIfMissing( $base . '/private/.htaccess', $private_htaccess );
		self::writeIfMissing( $base . '/web.config', $web_config );
		self::writeIfMissing( $base . '/index.php', "<?php\n// Silence is golden.\n" );
		self::writeIfMissing( $base . '/private/index.php', "<?php\n// Silence is golden.\n" );
		self::writeIfMissing( $base . '/public/index.php', "<?php\n// Silence is golden.\n" );
	}

	private static function writeIfMissing( string $path, string $contents ): void {
		if ( ! file_exists( $path ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.PHP.NoSilencedErrors.Discouraged -- Protection files; an unwritable folder is reported on the Status screen.
			@file_put_contents( $path, $contents );
		}
	}

	private function absolute( string $key ): ?string {
		$key = ltrim( str_replace( '\\', '/', $key ), '/' );
		if ( '' === $key || strpos( $key, '..' ) !== false || strpos( $key, "\0" ) !== false ) {
			return null;
		}
		if ( ! preg_match( '#^(public|private)/[A-Za-z0-9_./-]+\z#', $key ) ) {
			return null;
		}
		// The files that protect the folders (.htaccess, index.php) and anything a server could run are out of reach.
		if ( strpos( $key, '/.' ) !== false || preg_match( '#\.(?:php\d?|phtml|phar|pht|cgi|pl|py|sh|aspx?|jsp)(?:\.|\z)#i', $key ) ) {
			return null;
		}
		return self::baseDir() . '/' . $key;
	}

	public function put( string $key, string $contents ): bool {
		$path = $this->absolute( $key );
		if ( null === $path ) {
			return false;
		}
		if ( ! $this->writableDir( dirname( $path ) ) ) {
			return false;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$written = file_put_contents( $path, $contents, LOCK_EX );
		return false !== $written;
	}

	public function putFile( string $key, string $local_path ): bool {
		$path = $this->absolute( $key );
		if ( null === $path || ! is_readable( $local_path ) ) {
			return false;
		}
		if ( ! $this->writableDir( dirname( $path ) ) ) {
			return false;
		}
		// The upload was validated by its content before it gets here; PHP removes the temporary file after the request.
		return copy( $local_path, $path );
	}

	/** Creates the folder when needed; false when it cannot be written (the caller reports the failure). */
	private function writableDir( string $dir ): bool {
		return wp_mkdir_p( $dir ) && wp_is_writable( $dir );
	}

	public function get( string $key ): ?string {
		$path = $this->absolute( $key );
		if ( null === $path || ! is_file( $path ) ) {
			return null;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$contents = file_get_contents( $path );
		return false === $contents ? null : $contents;
	}

	public function exists( string $key ): bool {
		$path = $this->absolute( $key );
		return null !== $path && is_file( $path );
	}

	public function delete( string $key ): bool {
		$path = $this->absolute( $key );
		if ( null === $path || ! is_file( $path ) ) {
			return false;
		}
		wp_delete_file( $path );
		return ! file_exists( $path );
	}

	public function size( string $key ): int {
		$path = $this->absolute( $key );
		return null !== $path && is_file( $path ) ? (int) filesize( $path ) : 0;
	}

	public function localPath( string $key ): ?string {
		$path = $this->absolute( $key );
		return null !== $path && is_file( $path ) ? $path : null;
	}

	public function publicUrl( string $key ): ?string {
		if ( strncmp( $key, 'public/', strlen( 'public/' ) ) !== 0 || null === $this->absolute( $key ) ) {
			return null;
		}
		return self::baseUrl() . '/' . $key;
	}
}
