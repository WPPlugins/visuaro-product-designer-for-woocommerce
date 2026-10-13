<?php
/**
 * Base admin screen.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Admin\Screens;

use Visuaro\ProductDesigner\Boot\Container;
use Visuaro\ProductDesigner\Security\Policy\CapabilityMap;

defined( 'ABSPATH' ) || exit;

abstract class AbstractScreen {

	protected Container $container;
	public function __construct( Container $container ) {
		$this->container = $container;
	}

	abstract public function slug(): string;

	abstract public function title(): string;

	public function menuLabel(): string {
		return $this->title();
	}

	public function capability(): string {
		return CapabilityMap::MANAGE_SETTINGS;
	}

	/**
	 * Process POST actions before any output. Redirect afterwards.
	 */
	public function handle(): void {}

	abstract public function render(): void;

	protected function nonceField( string $action ): void {
		wp_nonce_field( $action, '_dsgn_nonce' );
	}

	/**
	 * @return never
	 */
	protected function redirect( string $notice = '', string $type = 'success' ) {
		$url = admin_url( 'admin.php?page=' . $this->slug() );
		if ( '' !== $notice ) {
			set_transient(
				'visuaro_t_notice_' . get_current_user_id(),
				array(
					'message' => $notice,
					'type'    => $type,
				),
				60
			);
		}
		wp_safe_redirect( $url );
		exit;
	}

	protected function printNotice(): void {
		$notice = get_transient( 'visuaro_t_notice_' . get_current_user_id() );
		if ( is_array( $notice ) ) {
			delete_transient( 'visuaro_t_notice_' . get_current_user_id() );
			printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( (string) $notice['type'] ), esc_html( (string) $notice['message'] ) );
		}
	}

	/**
	 * @param array<string, mixed> $vars Variables.
	 */
	protected function view( string $file, array $vars = array() ): void {
		$path = VISUARO_PATH . 'templates/admin/' . $file;
		if ( ! is_file( $path ) ) {
			return;
		}
		foreach ( $vars as $name => $value ) {
			${$name} = $value;
		}
		include $path;
	}

	protected function header( string $subtitle = '' ): void {
		echo '<div class="wrap dsgn-admin"><h1 class="wp-heading-inline">' . esc_html( $this->title() ) . '</h1>';
		if ( '' !== $subtitle ) {
			echo ' <span class="dsgn-admin__subtitle">' . esc_html( $subtitle ) . '</span>';
		}
		echo '<hr class="wp-header-end">';
		$this->printNotice();
	}

	protected function footer(): void {
		echo '</div>';
	}
}
