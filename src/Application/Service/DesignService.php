<?php
/**
 * Design service.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Application\Service;

use Visuaro\ProductDesigner\Admin\Settings\Settings;
use Visuaro\ProductDesigner\Database\Repositories\DesignRepository;
use Visuaro\ProductDesigner\Database\Repositories\DesignVersionRepository;
use Visuaro\ProductDesigner\Domain\Design\ContentHash;
use Visuaro\ProductDesigner\Domain\Design\DesignDocument;
use Visuaro\ProductDesigner\Infrastructure\Storage\StorageManager;
use Visuaro\ProductDesigner\Security\Audit\AuditLogger;
use Visuaro\ProductDesigner\Security\Policy\DesignPolicy;
use Visuaro\ProductDesigner\Security\Validator\DesignDocumentValidator;
use Visuaro\ProductDesigner\Security\Validator\PixelGuard;
use Visuaro\ProductDesigner\Support\Json;
use Visuaro\ProductDesigner\Support\Result;
use Visuaro\ProductDesigner\Support\Str;
use Visuaro\ProductDesigner\Support\Uuid;

defined( 'ABSPATH' ) || exit;

/**
 * Save, load, list, duplicate and delete designs with full ownership checks.
 * Every save creates an immutable version; the design row points at the
 * current one and carries its content hash for the cart to verify.
 */
final class DesignService {

	private DesignRepository $designs;
	private DesignVersionRepository $versions;
	private DesignDocumentValidator $validator;
	private DesignPolicy $policy;
	private StorageManager $storage;
	private AuditLogger $audit;
	private Settings $settings;
	private ImageSources $sources;
	public function __construct( DesignRepository $designs, DesignVersionRepository $versions, DesignDocumentValidator $validator, DesignPolicy $policy, StorageManager $storage, AuditLogger $audit, Settings $settings, ImageSources $sources ) {
		$this->designs   = $designs;
		$this->versions  = $versions;
		$this->validator = $validator;
		$this->policy    = $policy;
		$this->storage   = $storage;
		$this->audit     = $audit;
		$this->settings  = $settings;
		$this->sources   = $sources;
	}

	/**
	 * @param array<string, mixed> $document  Raw document from the client.
	 * @param string|null          $uuid      Existing design to update, null to create.
	 * @param string|null          $thumbnail Data URL (PNG or JPEG) rendered by the editor.
	 * @return Result<array<string, mixed>>
	 */
	public function save( array $document, int $product_id, int $variation_id, ?string $uuid, ?string $thumbnail, string $name = '', string $status = 'draft' ): Result {
		$validated = $this->validator->validate( $document );
		if ( $validated->isFail() ) {
			return $validated;
		}
		$clean                = (array) $validated->value();
		$clean['productId']   = $product_id;
		$clean['variationId'] = $variation_id;
		$hash                 = ContentHash::of( $clean );

		$existing = null;
		if ( null !== $uuid && '' !== $uuid ) {
			$existing = $this->designs->findByUuid( $uuid );
			if ( null === $existing || ! $this->policy->canEdit( $existing ) ) {
				return Result::fail( 'not_found', __( 'Design not found.', 'visuaro-product-designer-for-woocommerce' ), array( 'status' => 404 ) );
			}
			// An ordered design never changes, and a design stays with its product: its price and print areas belong to it.
			if ( 'ordered' === $existing['status'] || (int) $existing['product_id'] !== $product_id ) {
				$existing = null;
				$uuid     = null;
			}
		}
		// Check the guest setting before a guest cookie is issued.
		if ( ! is_user_logged_in() && ! $this->settings->bool( 'allow_guest_designs' ) ) {
			return Result::fail( 'login_required', __( 'Please log in to save your design.', 'visuaro-product-designer-for-woocommerce' ), array( 'status' => 401 ) );
		}
		$actor = $this->policy->actor( true );
		$now = $this->designs->now();
		if ( null === $existing ) {
			$uuid = Uuid::v4();
			$id   = $this->designs->insert(
				array(
					'uuid'         => $uuid,
					'user_id'      => $actor['user_id'],
					'guest_token'  => $actor['guest_token'],
					'product_id'   => $product_id,
					'variation_id' => $variation_id,
					'template_id'  => (int) ( $clean['templateId'] ?? 0 ) ?: null,
					'status'       => $status,
					'name'         => Str::limit( sanitize_text_field( $name ), 190 ),
					'content_hash' => $hash,
					'created_at'   => $now,
					'updated_at'   => $now,
				)
			);
			if ( $id <= 0 ) {
				return Result::fail( 'save_failed', __( 'The design could not be saved.', 'visuaro-product-designer-for-woocommerce' ), array( 'status' => 500 ) );
			}
		} else {
			$id     = (int) $existing['id'];
			$status = self::nextStatus( (string) $existing['status'], $status );
			if ( $existing['content_hash'] === $hash && null === $thumbnail && '' === $name ) {
				// Nothing new to store, but an explicit save still keeps the design out of the abandoned draft purge.
				if ( $status !== $existing['status'] ) {
					$this->designs->update(
						$id,
						array(
							'status'     => $status,
							'updated_at' => $now,
						)
					);
					$existing = $this->designs->find( $id ) ?? $existing;
				}
				return Result::ok( $this->present( $existing, $clean ) );
			}
		}
		$version_number = $this->versions->nextVersionNumber( $id );
		$version_id     = $this->versions->insert(
			array(
				'design_id'    => $id,
				'version'      => $version_number,
				'document'     => Json::pack( Json::encode( $clean ) ),
				'content_hash' => $hash,
				'author_id'    => $actor['user_id'],
				'note'         => '',
				'created_at'   => $now,
			)
		);
		$update         = array(
			'content_hash'       => $hash,
			'current_version_id' => $version_id,
			'variation_id'       => $variation_id,
			'updated_at'         => $now,
			'status'             => $status,
		);
		if ( '' !== $name ) {
			$update['name'] = Str::limit( sanitize_text_field( $name ), 190 );
		}
		$thumbnail_key = $this->storeThumbnail( $thumbnail, $existing['thumbnail_path'] ?? null );
		if ( null !== $thumbnail_key ) {
			$update['thumbnail_path'] = $thumbnail_key;
		}
		$this->designs->update( $id, $update );
		$this->versions->pruneOlderThan( $id, max( 3, $this->settings->int( 'versions_to_keep' ) ) );
		$row = $this->designs->find( $id ) ?? array();
		$this->audit->record( null === $existing ? 'design.created' : 'design.saved', 'design', $uuid );

		/**
		 * Fires after a design version is saved.
		 *
		 * @since 1.0.0
		 * @param array<string, mixed> $row      Design row.
		 * @param DesignDocument       $document Document.
		 * @param int                  $version  Version number.
		 */
		do_action( 'visuaro/design/saved', $row, new DesignDocument( $clean ), $version_number );
		return Result::ok( $this->present( $row, $clean ) );
	}

	/**
	 * The status after a save. An autosave (draft) never turns a saved or
	 * in-cart design back into a draft, so the abandoned draft purge cannot
	 * remove it, and a design in the cart stays in the cart.
	 */
	public static function nextStatus( string $current, string $requested ): string {
		if ( 'in_cart' === $current ) {
			return 'in_cart';
		}
		if ( 'draft' === $requested && in_array( $current, array( 'saved', 'approved', 'changes_requested' ), true ) ) {
			return $current;
		}
		return $requested;
	}

	/**
	 * @param array<string, mixed> $document Raw document.
	 * @return Result<array<string, mixed>> The cleaned document.
	 */
	public function validate( array $document ): Result {
		return $this->validator->validate( $document );
	}

	/**
	 * @return Result<array<string, mixed>>
	 */
	public function get( string $uuid, ?int $version_id = null ): Result {
		$row = $this->designs->findByUuid( $uuid );
		if ( null === $row || ! $this->policy->canView( $row ) ) {
			return Result::fail( 'not_found', __( 'Design not found.', 'visuaro-product-designer-for-woocommerce' ), array( 'status' => 404 ) );
		}
		$document = $this->versions->document( $version_id ?? (int) $row['current_version_id'] );
		if ( null === $document ) {
			return Result::fail( 'not_found', __( 'Design version not found.', 'visuaro-product-designer-for-woocommerce' ), array( 'status' => 404 ) );
		}
		return Result::ok( $this->present( $row, $document ) );
	}

	/**
	 * Load a design as a domain document without presenting it, for server side use.
	 */
	public function document( int $design_id, ?int $version_id = null ): ?DesignDocument {
		$row = $this->designs->find( $design_id );
		if ( null === $row ) {
			return null;
		}
		$data = $this->versions->document( $version_id ?? (int) $row['current_version_id'] );
		return null === $data ? null : $this->sources->trusted( new DesignDocument( $data ) );
	}

	/** The design with the real origin of every picture (see ImageSources). */
	public function trusted( DesignDocument $document ): DesignDocument {
		return $this->sources->trusted( $document );
	}

	/**
	 * The document a cart item was added with. The version is pinned so the
	 * pruning keeps it while the cart is in use. When the version is gone (a
	 * cart older than the pin), the current version is used only if its
	 * content is the same; otherwise null, and the cart drops the item.
	 */
	public function cartDocument( int $design_id, int $version_id, string $hash ): ?DesignDocument {
		$version = $this->versions->find( $version_id );
		if ( null !== $version && (int) $version['design_id'] === $design_id ) {
			$this->versions->renewPin( $version );
			$data = Json::decode( Json::unpack( (string) $version['document'] ) );
			return null === $data ? null : $this->sources->trusted( new DesignDocument( $data ) );
		}
		$row = $this->designs->find( $design_id );
		if ( null === $row || '' === $hash || ! hash_equals( (string) $row['content_hash'], $hash ) ) {
			return null;
		}
		return $this->document( $design_id );
	}

	/**
	 * Keep a version safe from pruning while a cart uses it.
	 */
	public function pinVersion( int $version_id ): void {
		$this->versions->pin( $version_id );
	}

	/**
	 * @return Result<array<string, mixed>>
	 */
	public function duplicate( string $uuid ): Result {
		$loaded = $this->get( $uuid );
		if ( $loaded->isFail() ) {
			return $loaded;
		}
		$data = (array) $loaded->value();
		return $this->save( (array) $data['document'], (int) $data['product_id'], (int) $data['variation_id'], null, null, sprintf( /* translators: %s: design name */ __( '%s (copy)', 'visuaro-product-designer-for-woocommerce' ), (string) $data['name'] ), 'saved' );
	}

	/**
	 * @return Result<bool>
	 */
	public function delete( string $uuid ): Result {
		$row = $this->designs->findByUuid( $uuid );
		if ( null === $row || ! $this->policy->canDelete( $row ) ) {
			return Result::fail( 'not_found', __( 'Design not found.', 'visuaro-product-designer-for-woocommerce' ), array( 'status' => 404 ) );
		}
		if ( 'ordered' === $row['status'] ) {
			return Result::fail( 'locked', __( 'Ordered designs cannot be deleted.', 'visuaro-product-designer-for-woocommerce' ), array( 'status' => 409 ) );
		}
		$this->designs->softDelete( (int) $row['id'] );
		$this->audit->record( 'design.deleted', 'design', $uuid );
		return Result::ok( true );
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	public function listMine( int $limit = 50, int $offset = 0 ): array {
		$user_id = get_current_user_id();
		if ( $user_id <= 0 ) {
			return array();
		}
		return array_map( fn( array $row ): array => $this->present( $row, null ), $this->designs->listForUser( $user_id, $limit, $offset ) );
	}

	public function thumbnailUrl( array $row ): ?string {
		return ! empty( $row['thumbnail_path'] ) ? $this->storage->driver()->publicUrl( (string) $row['thumbnail_path'] ) : null;
	}

	/**
	 * @param array<string, mixed>      $row      Design row.
	 * @param array<string, mixed>|null $document Document.
	 * @return array<string, mixed>
	 */
	public function present( array $row, ?array $document ): array {
		return array(
			'id'           => (string) $row['uuid'],
			'name'         => (string) $row['name'],
			'status'       => (string) $row['status'],
			'product_id'   => (int) $row['product_id'],
			'variation_id' => (int) $row['variation_id'],
			'hash'         => (string) $row['content_hash'],
			'version_id'   => (int) $row['current_version_id'],
			'thumbnail'    => $this->thumbnailUrl( $row ),
			'updated_at'   => (string) $row['updated_at'],
			'document'     => $document,
		);
	}

	/**
	 * Stores a PNG thumbnail from a data URL, replacing the previous one. Returns the storage key or null.
	 */
	public function storeThumbnail( ?string $data_url, ?string $previous ): ?string {
		if ( null === $data_url || ! preg_match( '#^data:image/(png|jpeg);base64,([A-Za-z0-9+/=]+)$#', $data_url, $m ) || strlen( $data_url ) > 1_500_000 ) {
			return null;
		}
		$bytes = base64_decode( $m[2], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decodes the PNG thumbnail data URL sent by the designer.
		// The editor sends at most 480 px thumbnails: refuse anything big before decoding it (decompression bombs).
		if ( false === $bytes || PixelGuard::checkBytes( $bytes, 4000000 )->isFail() ) {
			return null;
		}
		$image = @imagecreatefromstring( $bytes );
		if ( false === $image ) {
			return null;
		}
		imagesavealpha( $image, true );
		ob_start();
		imagepng( $image, null, 6 );
		$png = (string) ob_get_clean();
		\Visuaro\ProductDesigner\Support\Gd::destroy( $image );
		$driver = $this->storage->driver();
		$key    = $this->storage->newKey( 'public', 'png', 'previews' );
		if ( ! $driver->put( $key, $png ) ) {
			return null;
		}
		if ( null !== $previous && '' !== $previous ) {
			$driver->delete( $previous );
		}
		return $key;
	}
}
