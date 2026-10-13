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

	public function install(): void {
		foreach ( array( 'administrator', 'shop_manager' ) as $role_name ) {
			$role = get_role( $role_name );
			if ( null === $role ) {
				continue;
			}
			foreach ( CapabilityMap::all() as $cap ) {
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
				foreach ( array_keys( $caps ) as $cap ) {
					( $nullsafeVariable1 = $role ) ? $nullsafeVariable1->add_cap( $cap ) : null;
				}
			}
		}
	}

	public function remove(): void {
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
