<?php
/**
 * Migrates guest designs to the account on login or registration.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Integrations\WooCommerce;

use Visuaro\ProductDesigner\Database\Repositories\AssetRepository;
use Visuaro\ProductDesigner\Database\Repositories\DesignRepository;
use Visuaro\ProductDesigner\Security\Policy\GuestIdentity;

defined( 'ABSPATH' ) || exit;

final class GuestClaim {

	private DesignRepository $designs;
	private AssetRepository $assets;
	private GuestIdentity $guest;
	public function __construct( DesignRepository $designs, AssetRepository $assets, GuestIdentity $guest ) {
		$this->designs = $designs;
		$this->assets  = $assets;
		$this->guest   = $guest;
	}

	public function register(): void {
		add_action( 'wp_login', array( $this, 'claim' ), 10, 2 );
		add_action( 'user_register', array( $this, 'claimById' ) );
		add_action( 'woocommerce_created_customer', array( $this, 'claimById' ) );
	}

	public function claim( string $login, \WP_User $user ): void {
		$this->claimById( (int) $user->ID );
	}

	public function claimById( int $user_id ): void {
		$token = $this->guest->current();
		if ( null === $token || $user_id <= 0 ) {
			return;
		}
		$this->designs->claimGuestDesigns( $token, $user_id );
		$this->assets->claimGuestAssets( $token, $user_id );
	}
}
