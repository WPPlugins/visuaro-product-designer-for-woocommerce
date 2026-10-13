<?php
/**
 * Google Fonts importer.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Font;

use Visuaro\ProductDesigner\Database\Repositories\FontRepository;
use Visuaro\ProductDesigner\Infrastructure\Storage\StorageManager;
use Visuaro\ProductDesigner\Support\Json;
use Visuaro\ProductDesigner\Support\Result;

defined( 'ABSPATH' ) || exit;

/**
 * Downloads a Google Fonts family once and stores its TrueType files like an
 * uploaded font. The editor then loads the font from this site (visitors
 * never contact Google) and the PDF writer can embed it, so print files use
 * the same typeface the customer saw. Only fonts.googleapis.com and
 * fonts.gstatic.com are contacted, over HTTPS, without redirects.
 */
final class GoogleFontImporter {

	private FontRepository $fonts;
	private StorageManager $storage;
	private const CSS_URL    = 'https://fonts.googleapis.com/css2';
	private const HOSTS      = array( 'fonts.googleapis.com', 'fonts.gstatic.com' );
	private const MAX_BYTES  = 8 * 1024 * 1024;
	private const USER_AGENT = 'Visuaro Product Designer';
	public const LICENSE     = 'SIL Open Font License (Google Fonts)';

	public function __construct( FontRepository $fonts, StorageManager $storage ) {
		$this->fonts   = $fonts;
		$this->storage = $storage;
	}

	/**
	 * @param list<int> $weights Weights to fetch (families without a weight simply skip it).
	 * @return Result<array{family: string, added: int, existing: int}>
	 */
	public function import( string $family, array $weights = array( 400, 700 ), bool $italic = true ): Result {
		$family = trim( (string) preg_replace( '/\s+/', ' ', sanitize_text_field( $family ) ) );
		if ( 1 !== preg_match( '/^[A-Za-z0-9 ]{2,60}$/', $family ) ) {
			return Result::fail( 'invalid_family', __( 'Enter a Google Fonts family name, for example Roboto.', 'visuaro-product-designer-for-woocommerce' ) );
		}
		$weights = array_values( array_unique( array_filter( array_map( 'intval', $weights ), static fn( int $w ): bool => $w >= 100 && $w <= 900 && 0 === $w % 100 ) ) );
		sort( $weights );
		$have     = $this->existing( $family );
		$added    = 0;
		$existing = 0;
		foreach ( $italic ? array( 0, 1 ) : array( 0 ) as $ital ) {
			foreach ( $weights ?: array( 400 ) as $weight ) {
				$style = 1 === $ital ? 'italic' : 'normal';
				if ( isset( $have[ $weight . $style ] ) ) {
					++$existing;
					continue;
				}
				$css  = $this->fetch( self::CSS_URL . '?family=' . str_replace( '%20', '+', rawurlencode( $family ) ) . ':ital,wght@' . $ital . ',' . $weight );
				$face = null === $css ? null : ( self::faces( $css )[0] ?? null );
				$ttf  = null === $face ? null : $this->fetch( $face['url'] );
				if ( null === $ttf || null === TtfParser::parse( $ttf ) ) {
					continue;
				}
				$key = $this->storage->newKey( 'private', 'ttf', 'fonts' );
				if ( ! $this->storage->driver()->put( $key, $ttf ) ) {
					return Result::fail( 'storage_failed', __( 'The font file could not be stored.', 'visuaro-product-designer-for-woocommerce' ) );
				}
				$this->fonts->insert(
					array(
						'family'      => $family,
						'style'       => $style,
						'weight'      => $weight,
						'files'       => Json::encode( array( 'ttf' => $key ) ),
						'license'     => self::LICENSE,
						'subsettable' => 1,
						'scripts'     => Json::encode( array( 'latin' ) ),
						'source'      => 'google',
						'active'      => 1,
						'created_at'  => $this->fonts->now(),
					)
				);
				$have[ $weight . $style ] = true;
				++$added;
			}
		}
		$this->fonts->flushCache();
		if ( 0 === $added + $existing ) {
			/* translators: %s: font family */
			return Result::fail( 'not_found', sprintf( __( 'Google Fonts has no family called "%s", or it could not be reached.', 'visuaro-product-designer-for-woocommerce' ), $family ) );
		}
		return Result::ok(
			array(
				'family'   => $family,
				'added'    => $added,
				'existing' => $existing,
			)
		);
	}

	/**
	 * Font faces in a Google Fonts stylesheet, the Latin (or only) subset first.
	 *
	 * @return list<array{url: string, weight: int, style: string}>
	 */
	public static function faces( string $css ): array {
		preg_match_all( '/(\/\*\s*([a-z-]+)\s*\*\/\s*)?@font-face\s*\{([^}]*)\}/i', $css, $blocks, PREG_SET_ORDER );
		$faces = array();
		foreach ( $blocks as $block ) {
			if ( ! preg_match( '/src:\s*url\((https:\/\/fonts\.gstatic\.com\/[^)\s\'"]+)\)/i', $block[3], $url ) ) {
				continue;
			}
			preg_match( '/font-weight:\s*(\d{3})/i', $block[3], $weight );
			$subset = strtolower( (string) ( $block[2] ?? '' ) );
			$face   = array(
				'url'    => $url[1],
				'weight' => (int) ( $weight[1] ?? 400 ),
				'style'  => preg_match( '/font-style:\s*italic/i', $block[3] ) ? 'italic' : 'normal',
			);
			if ( '' === $subset || 'latin' === $subset ) {
				array_unshift( $faces, $face );
			} else {
				$faces[] = $face;
			}
		}
		return $faces;
	}

	/** @return array<string, true> Weight and style keys already stored for the family. */
	private function existing( string $family ): array {
		$have = array();
		foreach ( $this->fonts->listAll() as $row ) {
			if ( 0 === strcasecmp( (string) $row['family'], $family ) ) {
				$have[ (int) $row['weight'] . (string) $row['style'] ] = true;
			}
		}
		return $have;
	}

	private function fetch( string $url ): ?string {
		if ( strncmp( $url, 'https://', strlen( 'https://' ) ) !== 0 || ! in_array( wp_parse_url( $url, PHP_URL_HOST ), self::HOSTS, true ) ) {
			return null;
		}
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 20,
				'redirection'         => 0,
				'user-agent'          => self::USER_AGENT,
				'limit_response_size' => self::MAX_BYTES,
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}
		$body = (string) wp_remote_retrieve_body( $response );
		return '' === $body ? null : $body;
	}
}
