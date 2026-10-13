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
 * Stores under wp-content/uploads/visuaro/. The "private" tree is denied
 * to web clients by .htaccess, web.config and an index.php; script execution
 * is disabled in the whole tree. Multisite sites get their own subtree.
 */
final class LocalDriver implements StorageDriver {

	public function name(): string {
		return 'local';
	}

	public static function baseDir(): string {
		$upload = wp_get_upload_dir();
		$site   = is_multisite() ? '/sites/' . get_current_blog_id() : '';
		return trailingslashit( $upload['basedir'] ) . 'visuaro' . $site;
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
		$site   = is_multisite() ? '/sites/' . get_current_blog_id() : '';
		return trailingslashit( $upload['baseurl'] ) . 'visuaro' . $site;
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
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			@file_put_contents( $path, $contents );
		}
	}

	private function absolute( string $key ): ?string {
		$key = ltrim( str_replace( '\\', '/', $key ), '/' );
		if ( '' === $key || strpos( $key, '..' ) !== false || strpos( $key, "\0" ) !== false ) {
			return null;
		}
		if ( ! preg_match( '#^(public|private)/[A-Za-z0-9_./-]+$#', $key ) ) {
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
