<?php
/**
 * Custom table definitions.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Database\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Single source of truth for every table. dbDelta parses these strings, so
 * the formatting (two spaces before PRIMARY KEY, KEY names) is deliberate.
 */
final class SchemaDefinition {

	/** @var list<string> */
	public const TABLES = array(
		'designs',
		'design_versions',
		'design_assets',
		'assets',
		'templates',
		'print_areas',
		'product_config',
		'order_designs',
		'jobs',
		'fonts',
		'audit_log',
		'events',
	);

	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'visuaro_' . $name;
	}

	/** @return list<string> */
	public static function tableNames(): array {
		return array_map( array( self::class, 'table' ), self::TABLES );
	}

	/**
	 * @return array<string, string> Table name to CREATE statement.
	 */
	public static function statements(): array {
		global $wpdb;
		$charset = $wpdb->get_charset_collate();
		$p       = $wpdb->prefix . 'visuaro_';
		$dates   = "created_at datetime NOT NULL,\n  updated_at datetime NOT NULL,\n  deleted_at datetime NULL DEFAULT NULL,";

		return array(
			$p . 'designs'         => "CREATE TABLE {$p}designs (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  uuid char(36) NOT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  guest_token char(64) NULL DEFAULT NULL,
  product_id bigint(20) unsigned NOT NULL DEFAULT 0,
  variation_id bigint(20) unsigned NOT NULL DEFAULT 0,
  template_id bigint(20) unsigned NULL DEFAULT NULL,
  status varchar(20) NOT NULL DEFAULT 'draft',
  name varchar(190) NOT NULL DEFAULT '',
  content_hash char(64) NOT NULL DEFAULT '',
  current_version_id bigint(20) unsigned NULL DEFAULT NULL,
  thumbnail_path varchar(255) NULL DEFAULT NULL,
  previews text NULL,
  {$dates}
  PRIMARY KEY  (id),
  UNIQUE KEY uuid (uuid),
  KEY user_id (user_id, status),
  KEY guest_token (guest_token),
  KEY product_id (product_id),
  KEY content_hash (content_hash),
  KEY updated_at (updated_at)
) {$charset};",
			$p . 'design_versions' => "CREATE TABLE {$p}design_versions (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  design_id bigint(20) unsigned NOT NULL,
  version int(10) unsigned NOT NULL DEFAULT 1,
  document longtext NOT NULL,
  content_hash char(64) NOT NULL DEFAULT '',
  author_id bigint(20) unsigned NOT NULL DEFAULT 0,
  note varchar(255) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  pinned_until datetime NULL DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY design_version (design_id, version)
) {$charset};",
			$p . 'design_assets'   => "CREATE TABLE {$p}design_assets (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  design_id bigint(20) unsigned NOT NULL,
  asset_id bigint(20) unsigned NOT NULL,
  role varchar(32) NOT NULL DEFAULT 'image',
  PRIMARY KEY  (id),
  UNIQUE KEY design_asset (design_id, asset_id),
  KEY asset_id (asset_id)
) {$charset};",
			$p . 'assets'          => "CREATE TABLE {$p}assets (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  uuid char(36) NOT NULL,
  owner_id bigint(20) unsigned NOT NULL DEFAULT 0,
  guest_token char(64) NULL DEFAULT NULL,
  kind varchar(20) NOT NULL DEFAULT 'upload',
  storage_driver varchar(20) NOT NULL DEFAULT 'local',
  path varchar(255) NOT NULL,
  preview_path varchar(255) NULL DEFAULT NULL,
  mime varchar(80) NOT NULL,
  bytes bigint(20) unsigned NOT NULL DEFAULT 0,
  width int(10) unsigned NOT NULL DEFAULT 0,
  height int(10) unsigned NOT NULL DEFAULT 0,
  dpi decimal(8,2) NOT NULL DEFAULT 72,
  color_space varchar(20) NOT NULL DEFAULT 'srgb',
  checksum char(64) NOT NULL DEFAULT '',
  sanitized tinyint(1) NOT NULL DEFAULT 0,
  meta longtext NULL,
  {$dates}
  PRIMARY KEY  (id),
  UNIQUE KEY uuid (uuid),
  KEY owner (owner_id, kind),
  KEY guest_token (guest_token),
  KEY checksum (checksum)
) {$charset};",
			$p . 'templates'       => "CREATE TABLE {$p}templates (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  uuid char(36) NOT NULL,
  type varchar(20) NOT NULL DEFAULT 'mockup',
  category varchar(100) NOT NULL DEFAULT '',
  name varchar(190) NOT NULL,
  slug varchar(190) NOT NULL,
  manifest longtext NOT NULL,
  version varchar(20) NOT NULL DEFAULT '1.0.0',
  author_id bigint(20) unsigned NOT NULL DEFAULT 0,
  license varchar(100) NOT NULL DEFAULT '',
  status varchar(20) NOT NULL DEFAULT 'published',
  source varchar(20) NOT NULL DEFAULT 'custom',
  {$dates}
  PRIMARY KEY  (id),
  UNIQUE KEY uuid (uuid),
  UNIQUE KEY slug (slug),
  KEY type_status (type, status),
  KEY category (category)
) {$charset};",
			$p . 'print_areas'     => "CREATE TABLE {$p}print_areas (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  template_id bigint(20) unsigned NOT NULL,
  view_id varchar(64) NOT NULL DEFAULT 'front',
  area_key varchar(64) NOT NULL DEFAULT 'main',
  name varchar(190) NOT NULL,
  geometry longtext NOT NULL,
  bleed_mm decimal(8,2) NOT NULL DEFAULT 0,
  safe_mm decimal(8,2) NOT NULL DEFAULT 3,
  target_dpi int(10) unsigned NOT NULL DEFAULT 300,
  methods text NULL,
  sort_order int(10) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY template_view (template_id, view_id)
) {$charset};",
			$p . 'product_config'  => "CREATE TABLE {$p}product_config (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  product_id bigint(20) unsigned NOT NULL,
  variation_id bigint(20) unsigned NOT NULL DEFAULT 0,
  template_id bigint(20) unsigned NULL DEFAULT NULL,
  enabled tinyint(1) NOT NULL DEFAULT 1,
  settings longtext NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY product_variation (product_id, variation_id),
  KEY template_id (template_id)
) {$charset};",
			$p . 'order_designs'   => "CREATE TABLE {$p}order_designs (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  order_id bigint(20) unsigned NOT NULL,
  order_item_id bigint(20) unsigned NOT NULL,
  design_id bigint(20) unsigned NOT NULL,
  version_id bigint(20) unsigned NOT NULL,
  print_files longtext NULL,
  production_status varchar(20) NOT NULL DEFAULT 'pending',
  vendor_id bigint(20) unsigned NULL DEFAULT NULL,
  notes text NULL,
  {$dates}
  PRIMARY KEY  (id),
  UNIQUE KEY order_item (order_item_id),
  KEY order_id (order_id),
  KEY design_id (design_id),
  KEY production (production_status, vendor_id)
) {$charset};",
			$p . 'jobs'            => "CREATE TABLE {$p}jobs (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  type varchar(64) NOT NULL,
  payload longtext NULL,
  status varchar(20) NOT NULL DEFAULT 'queued',
  attempts int(10) unsigned NOT NULL DEFAULT 0,
  last_error text NULL,
  scheduled_at datetime NULL DEFAULT NULL,
  completed_at datetime NULL DEFAULT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY status_type (status, type),
  KEY scheduled_at (scheduled_at)
) {$charset};",
			$p . 'fonts'           => "CREATE TABLE {$p}fonts (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  family varchar(190) NOT NULL,
  style varchar(40) NOT NULL DEFAULT 'normal',
  weight smallint(5) unsigned NOT NULL DEFAULT 400,
  files longtext NOT NULL,
  license varchar(190) NOT NULL DEFAULT '',
  subsettable tinyint(1) NOT NULL DEFAULT 1,
  scripts text NULL,
  source varchar(20) NOT NULL DEFAULT 'upload',
  active tinyint(1) NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY family (family, style, weight)
) {$charset};",
			$p . 'audit_log'       => "CREATE TABLE {$p}audit_log (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  actor_id bigint(20) unsigned NOT NULL DEFAULT 0,
  action varchar(64) NOT NULL,
  subject_type varchar(40) NOT NULL,
  subject_id varchar(64) NOT NULL DEFAULT '',
  diff longtext NULL,
  ip varchar(45) NOT NULL DEFAULT '',
  user_agent varchar(255) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY subject (subject_type, subject_id),
  KEY actor (actor_id),
  KEY created_at (created_at)
) {$charset};",
			$p . 'events'          => "CREATE TABLE {$p}events (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  event varchar(64) NOT NULL,
  product_id bigint(20) unsigned NOT NULL DEFAULT 0,
  design_id bigint(20) unsigned NOT NULL DEFAULT 0,
  session_hash char(64) NOT NULL DEFAULT '',
  meta text NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY event_date (event, created_at),
  KEY product_id (product_id)
) {$charset};",
		);
	}
}
