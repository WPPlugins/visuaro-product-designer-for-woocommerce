<?php
/**
 * Capability definitions.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Security\Policy;

defined( 'ABSPATH' ) || exit;

/**
 * Every admin and REST action checks one of these. Administrators and shop
 * managers receive all of them; the custom roles receive a subset.
 */
final class CapabilityMap {

	public const MANAGE_SETTINGS   = 'visuaro_manage_settings';
	public const MANAGE_TEMPLATES  = 'visuaro_manage_templates';
	public const MANAGE_PRICING    = 'visuaro_manage_pricing';
	public const MANAGE_FONTS      = 'visuaro_manage_fonts';
	public const MANAGE_PRODUCTS   = 'visuaro_manage_products';
	public const VIEW_ORDERS       = 'visuaro_view_orders';
	public const MANAGE_PRODUCTION = 'visuaro_manage_production';
	public const VIEW_ANALYTICS    = 'visuaro_view_analytics';
	public const VIEW_AUDIT_LOG    = 'visuaro_view_audit_log';
	public const MANAGE_ASSETS     = 'visuaro_manage_assets';

	/** @return list<string> */
	public static function all(): array {
		return array(
			self::MANAGE_SETTINGS,
			self::MANAGE_TEMPLATES,
			self::MANAGE_PRICING,
			self::MANAGE_FONTS,
			self::MANAGE_PRODUCTS,
			self::VIEW_ORDERS,
			self::MANAGE_PRODUCTION,
			self::VIEW_ANALYTICS,
			self::VIEW_AUDIT_LOG,
			self::MANAGE_ASSETS,
		);
	}

	/**
	 * @return array<string, array{name: string, caps: list<string>}>
	 */
	public static function roles(): array {
		return array(
			'visuaro_admin'    => array(
				'name' => 'Designer Admin',
				'caps' => self::all(),
			),
			'visuaro_author'   => array(
				'name' => 'Template Author',
				'caps' => array( self::MANAGE_TEMPLATES, self::MANAGE_FONTS, self::MANAGE_ASSETS ),
			),
			'visuaro_operator' => array(
				'name' => 'Production Operator',
				'caps' => array( self::VIEW_ORDERS, self::MANAGE_PRODUCTION ),
			),
			'visuaro_viewer'   => array(
				'name' => 'Designer Viewer',
				'caps' => array( self::VIEW_ORDERS, self::VIEW_ANALYTICS ),
			),
		);
	}
}
