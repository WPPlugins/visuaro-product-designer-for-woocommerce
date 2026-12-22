<?php
/**
 * Role and capability installer.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Security\Policy;

defined( 'ABSPATH' ) || exit;

final class RoleInstaller {

	/** Permissions handed out so far. */
	private const OPTION = 'visuaro_granted_caps';

	/**
	 * Give the roles their permissions. An update only adds permissions that
	 * are new in it, so one the store owner took away stays away; activating
	 * the plugin sets everything up again.
	 */
	public function install( bool $restore = true ): void {
		$granted = $restore ? array() : array_map( 'strval', (array) get_option( self::OPTION, array() ) );
		foreach ( array( 'administrator', 'shop_manager' ) as $role_name ) {
			$role = get_role( $role_name );
			if ( null === $role ) {
				continue;
			}
			foreach ( array_diff( CapabilityMap::all(), $granted ) as $cap ) {
				$role->add_cap( $cap );
			}
		}
		foreach ( CapabilityMap::roles() as $slug => $definition ) {
			$caps         = array_fill_keys( $definition['caps'], true );
			$caps['read'] = true;
			if ( null === get_role( $slug ) ) {
				add_role( $slug, $definition['name'], $caps );
			} else {
				$role = get_role( $slug );
				foreach ( array_diff( array_keys( $caps ), $granted ) as $cap ) {
					( $nullsafeVariable1 = $role ) ? $nullsafeVariable1->add_cap( $cap ) : null;
				}
			}
		}
		update_option( self::OPTION, array_values( CapabilityMap::all() ), false );
	}

	public function remove(): void {
		delete_option( self::OPTION );
		foreach ( array_keys( CapabilityMap::roles() ) as $slug ) {
			remove_role( $slug );
		}
		foreach ( array( 'administrator', 'shop_manager' ) as $role_name ) {
			$role = get_role( $role_name );
			if ( null === $role ) {
				continue;
			}
			foreach ( CapabilityMap::all() as $cap ) {
				$role->remove_cap( $cap );
			}
		}
	}
}
