<?php
/**
 * Starter clipart pack manifest.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Domain\Clipart;

defined( 'ABSPATH' ) || exit;

/**
 * Reads library/clipart/manifest.json: a version, the pack's categories and
 * one entry per SVG file. Anything malformed is skipped, so a damaged
 * manifest installs nothing rather than something unexpected.
 */
final class ClipartManifest {

	/**
	 * @return array{version: string, categories: array<string, string>, items: list<array{id: string, name: string, category: string, file: string}>}
	 */
	public static function parse( string $json ): array {
		$data = json_decode( $json, true );
		$out  = array(
			'version'    => '0',
			'categories' => array(),
			'items'      => array(),
		);
		if ( ! is_array( $data ) ) {
			return $out;
		}
		if ( is_string( $data['version'] ?? null ) && 1 === preg_match( '/^\d+(\.\d+){0,3}$/', $data['version'] ) ) {
			$out['version'] = $data['version'];
		}
		foreach ( is_array( $data['categories'] ?? null ) ? $data['categories'] : array() as $category ) {
			$id   = is_array( $category ) && is_string( $category['id'] ?? null ) ? $category['id'] : '';
			$name = is_array( $category ) && is_string( $category['name'] ?? null ) ? ClipartCategories::sanitizeName( $category['name'] ) : '';
			if ( 1 === preg_match( '/^[a-z0-9-]{1,40}$/', $id ) && '' !== $name && ! isset( $out['categories'][ $id ] ) ) {
				$out['categories'][ $id ] = $name;
			}
		}
		$seen = array();
		foreach ( is_array( $data['items'] ?? null ) ? $data['items'] : array() as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$id       = is_string( $item['id'] ?? null ) ? $item['id'] : '';
			$file     = is_string( $item['file'] ?? null ) ? $item['file'] : '';
			$name     = is_string( $item['name'] ?? null ) ? ClipartCategories::sanitizeName( $item['name'] ) : '';
			$category = is_string( $item['category'] ?? null ) ? $item['category'] : '';
			if ( 1 !== preg_match( '/^[a-z0-9-]{1,40}$/', $id ) || isset( $seen[ $id ] ) || 1 !== preg_match( '/^[a-z0-9-]{1,60}\.svg$/', $file ) ) {
				continue;
			}
			$seen[ $id ]      = true;
			$out['items'][] = array(
				'id'       => $id,
				'name'     => '' !== $name ? $name : $id,
				'category' => isset( $out['categories'][ $category ] ) ? $category : '',
				'file'     => $file,
			);
		}
		return $out;
	}
}
