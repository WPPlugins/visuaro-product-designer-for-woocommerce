<?php
/**
 * Sample products for trying the designer.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Admin;

use Visuaro\ProductDesigner\Application\Service\TemplateService;
use Visuaro\ProductDesigner\Database\Repositories\ProductConfigRepository;
use Visuaro\ProductDesigner\Database\Repositories\TemplateRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Creates private products with the designer switched on, from the photo
 * templates of the bundled library, and removes them again. Only products
 * created here carry the marker, and only those are ever removed.
 */
final class SampleProducts {

	public const META = '_visuaro_sample';

	private TemplateService $service;
	private TemplateRepository $templates;
	private ProductConfigRepository $configs;

	public function __construct( TemplateService $service, TemplateRepository $templates, ProductConfigRepository $configs ) {
		$this->service   = $service;
		$this->templates = $templates;
		$this->configs   = $configs;
	}

	/**
	 * @return array<string, array{name: string, price: string, image: string}> Samples by template slug.
	 */
	private static function samples(): array {
		return array(
			'photo-tshirt'   => array(
				'name'  => __( 'Sample T-Shirt', 'visuaro-product-designer-for-woocommerce' ),
				'price' => '20',
				'image' => 'front.webp',
			),
			'photo-hoodie'   => array(
				'name'  => __( 'Sample Hoodie', 'visuaro-product-designer-for-woocommerce' ),
				'price' => '45',
				'image' => 'front.webp',
			),
			'photo-mug-11oz' => array(
				'name'  => __( 'Sample Mug', 'visuaro-product-designer-for-woocommerce' ),
				'price' => '12',
				'image' => 'handle-right.webp',
			),
			'photo-tote-bag' => array(
				'name'  => __( 'Sample Tote Bag', 'visuaro-product-designer-for-woocommerce' ),
				'price' => '15',
				'image' => 'front.webp',
			),
			'photo-cap'      => array(
				'name'  => __( 'Sample Cap', 'visuaro-product-designer-for-woocommerce' ),
				'price' => '18',
				'image' => 'front.webp',
			),
		);
	}

	/**
	 * Sample products that exist now.
	 *
	 * @return array<string, int> Product id by template slug.
	 */
	public function existing(): array {
		$out = array();
		// A published sample is a product of the store now: it is neither listed nor removed here.
		foreach ( $this->marked( 'product', array( 'private', 'draft', 'pending' ) ) as $id ) {
			$out[ (string) get_post_meta( $id, self::META, true ) ] = $id;
		}
		return $out;
	}

	/** Creates the samples that do not exist yet. Returns how many were created. */
	public function create(): int {
		$existing = $this->existing();
		$missing  = array_diff_key( self::samples(), $existing );
		if ( array() === $missing ) {
			return 0;
		}
		$this->service->installBundled( true );
		$count = 0;
		foreach ( $missing as $slug => $sample ) {
			$template = $this->templates->findBySlugIncludingDeleted( $slug );
			if ( null === $template || ! empty( $template['deleted_at'] ) ) {
				continue;
			}
			$product = new \WC_Product_Simple();
			$product->set_name( $sample['name'] );
			$product->set_status( 'private' );
			$product->set_regular_price( $sample['price'] );
			$product->set_short_description( __( 'A sample product to try the designer. Only store staff can see it until you publish it.', 'visuaro-product-designer-for-woocommerce' ) );
			$product->set_image_id( $this->image( $slug, $sample['image'], $sample['name'] ) );
			$product->update_meta_data( self::META, $slug );
			$id = (int) $product->save();
			if ( $id <= 0 ) {
				continue;
			}
			$this->configs->upsert(
				$id,
				0,
				(int) $template['id'],
				true,
				array(
					'allow_uploads' => true,
					'allow_text'    => true,
					'allow_shapes'  => true,
					'allow_clipart' => true,
					'allow_qr'      => true,
					'max_layers'    => 200,
				)
			);
			++$count;
		}
		return $count;
	}

	/** Moves the samples to the trash. Returns how many were moved. */
	public function remove(): int {
		$count = 0;
		foreach ( $this->existing() as $id ) {
			if ( current_user_can( 'delete_post', $id ) && wp_trash_post( $id ) ) {
				++$count;
			}
		}
		return $count;
	}

	/** The template's photo in the media library, used again when the samples are created a second time. */
	private function image( string $slug, string $file, string $title ): int {
		foreach ( $this->marked( 'attachment', array( 'inherit' ), $slug ) as $id ) {
			return $id;
		}
		$path = VISUARO_PATH . 'library/mockups/' . $slug . '/' . $file;
		if ( ! is_readable( $path ) ) {
			return 0;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- File of the plugin itself.
		$saved = wp_upload_bits( 'visuaro-sample-' . $slug . '.webp', null, (string) file_get_contents( $path ) );
		if ( ! empty( $saved['error'] ) || empty( $saved['file'] ) ) {
			return 0;
		}
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$id = wp_insert_attachment(
			array(
				'post_title'     => $title,
				'post_mime_type' => 'image/webp',
				'post_status'    => 'inherit',
			),
			$saved['file']
		);
		if ( ! is_int( $id ) || $id <= 0 ) {
			return 0;
		}
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $saved['file'] ) );
		update_post_meta( $id, self::META, $slug );
		return $id;
	}

	/**
	 * @param list<string> $statuses Post statuses.
	 * @return list<int>
	 */
	private function marked( string $type, array $statuses, string $slug = '' ): array {
		$meta = array(
			'key'     => self::META,
			'compare' => 'EXISTS',
		);
		if ( '' !== $slug ) {
			$meta = array(
				'key'   => self::META,
				'value' => $slug,
			);
		}
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => $type,
					'post_status'    => $statuses,
					'posts_per_page' => 50,
					'fields'         => 'ids',
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'meta_query'     => array( $meta ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Dashboard only, a handful of rows.
				)
			)
		);
	}
}
