<?php
/**
 * Storage drivers that can hand out direct, expiring download links.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Storage;

defined( 'ABSPATH' ) || exit;

/**
 * Implemented by object storage drivers (S3, R2, GCS, Azure) so a signed
 * plugin link can redirect the browser to the bucket instead of streaming
 * the file through PHP. Null means "serve it through PHP".
 */
interface PresignedUrlDriver {

	/**
	 * @param string $key      Storage key.
	 * @param int    $ttl      Seconds the link stays valid.
	 * @param string $filename Download name.
	 * @param string $mime     Content type to answer with.
	 * @param bool   $inline   Show in the browser instead of downloading.
	 */
	public function presignedUrl( string $key, int $ttl, string $filename, string $mime, bool $inline = false ): ?string;
}
