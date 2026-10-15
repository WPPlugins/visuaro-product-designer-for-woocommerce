<?php
/**
 * Base REST controller.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Rest;

use Visuaro\ProductDesigner\Boot\Container;
use Visuaro\ProductDesigner\Security\Policy\CapabilityMap;
use Visuaro\ProductDesigner\Security\RateLimiter\RateLimiter;
use Visuaro\ProductDesigner\Support\Result;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Every route declares an explicit permission callback. Editor routes accept
 * guests but require the editor nonce header, which defeats cross site
 * requests against the guest cookie.
 */
abstract class AbstractController {

	protected Container $container;
	public const NAMESPACE = 'visuaro/v1';

	public const NONCE_ACTION = 'visuaro_editor';

	public const NONCE_HEADER = 'X-Visuaro-Nonce';

	public function __construct( Container $container ) {
		$this->container = $container;
	}

	abstract public function registerRoutes(): void;

	/**
	 * @param array<string, mixed> $args Route args.
	 */
	protected function route( string $path, string $method, callable $callback, callable $permission, array $args = array() ): void {
		register_rest_route(
			self::NAMESPACE,
			$path,
			array(
				'methods'             => $method,
				'callback'            => $callback,
				'permission_callback' => $permission,
				'args'                => $args,
			)
		);
	}

	/**
	 * Permission: any visitor carrying a valid editor nonce (guest or user).
	 * @return bool|\WP_Error
	 */
	public function editorPermission( WP_REST_Request $request ) {
		$nonce = (string) $request->get_header( self::NONCE_HEADER );
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return new WP_Error( 'visuaro_bad_nonce', __( 'Your session expired. Reload the page and try again.', 'visuaro-product-designer-for-woocommerce' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Permission: read only public data (no nonce required, safe to cache).
	 */
	public function publicPermission(): bool {
		return true;
	}

	/**
	 * Permission: manage the production queue (print files, statuses, jobs).
	 *
	 * @return bool|\WP_Error
	 */
	public function canManageProduction( WP_REST_Request $request ) {
		if ( ! current_user_can( CapabilityMap::MANAGE_PRODUCTION ) ) {
			return $this->forbidden();
		}
		return $this->dashboardSession( $request );
	}

	/**
	 * Permission: read the analytics summary.
	 *
	 * @return bool|\WP_Error
	 */
	public function canViewAnalytics( WP_REST_Request $request ) {
		if ( ! current_user_can( CapabilityMap::VIEW_ANALYTICS ) ) {
			return $this->forbidden();
		}
		return $this->dashboardSession( $request );
	}

	/**
	 * Permission: manage the shared clipart library.
	 *
	 * @return bool|\WP_Error
	 */
	public function canManageAssets( WP_REST_Request $request ) {
		if ( ! current_user_can( CapabilityMap::MANAGE_ASSETS ) ) {
			return $this->forbidden();
		}
		return $this->dashboardSession( $request );
	}

	/**
	 * Permission: create, edit and delete templates.
	 *
	 * @return bool|\WP_Error
	 */
	public function canManageTemplates( WP_REST_Request $request ) {
		if ( ! current_user_can( CapabilityMap::MANAGE_TEMPLATES ) ) {
			return $this->forbidden();
		}
		return $this->dashboardSession( $request );
	}

	/**
	 * Permission: list templates while setting up a product.
	 *
	 * @return bool|\WP_Error
	 */
	public function canManageProducts( WP_REST_Request $request ) {
		if ( ! current_user_can( CapabilityMap::MANAGE_PRODUCTS ) ) {
			return $this->forbidden();
		}
		return $this->dashboardSession( $request );
	}

	/**
	 * No remote administration: requests that change data are accepted only from
	 * a logged in dashboard session carrying a valid REST nonce. Application
	 * passwords and other header based logins may read but never change data.
	 *
	 * @return bool|\WP_Error
	 */
	protected function dashboardSession( WP_REST_Request $request ) {
		if ( in_array( $request->get_method(), array( 'GET', 'HEAD', 'OPTIONS' ), true ) ) {
			return true;
		}
		$app_password = function_exists( 'rest_get_authenticated_app_password' ) ? rest_get_authenticated_app_password() : null;
		$nonce        = (string) $request->get_header( 'X-WP-Nonce' );
		if ( null !== $app_password || '' === $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new WP_Error( 'visuaro_dashboard_only', __( 'Changes are only accepted from the WordPress dashboard. Reload the page and try again.', 'visuaro-product-designer-for-woocommerce' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * The standard refusal for a missing capability.
	 */
	private function forbidden(): WP_Error {
		return new WP_Error( 'visuaro_forbidden', __( 'You are not allowed to do that.', 'visuaro-product-designer-for-woocommerce' ), array( 'status' => 403 ) );
	}

	protected function rateLimit( string $bucket, int $limit, int $window ): ?WP_REST_Response {
		/** @var RateLimiter $limiter */
		$limiter = $this->container->get( RateLimiter::class );
		$result  = $limiter->hit( $bucket, $limit, $window );
		if ( $result->isOk() ) {
			return null;
		}
		$response = $this->fromResult( $result );
		$response->header( 'Retry-After', (string) ( $result->data()['retry_after'] ?? 60 ) );
		return $response;
	}

	/**
	 * @param Result<mixed> $result Result.
	 */
	protected function fromResult( Result $result, int $success_status = 200 ): WP_REST_Response {
		if ( $result->isOk() ) {
			return new WP_REST_Response( $result->value(), $success_status );
		}
		$data = $result->data();
		unset( $data['status'] );
		return new WP_REST_Response(
			array(
				'code'    => $result->code(),
				'message' => $result->message(),
				'data'    => $data,
			),
			$result->status()
		);
	}

	protected function error( string $code, string $message, int $status = 400 ): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'code'    => $code,
				'message' => $message,
			),
			$status
		);
	}

	/**
	 * @return array<string, mixed>|null
	 */
	protected function documentParam( WP_REST_Request $request ): ?array {
		$document = $request->get_param( 'document' );
		if ( is_string( $document ) ) {
			$document = json_decode( $document, true );
		}
		return is_array( $document ) ? $document : null;
	}

	/**
	 * Standard numeric id argument definitions.
	 *
	 * @return array<string, mixed>
	 */
	protected function intArg( bool $required = true, int $min = 0 ): array {
		return array(
			'required'          => $required,
			'type'              => 'integer',
			'minimum'           => $min,
			'sanitize_callback' => 'absint',
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	protected function uuidArg(): array {
		return array(
			'required'          => true,
			'type'              => 'string',
			'pattern'           => '^[0-9a-fA-F-]{36}$',
			'sanitize_callback' => 'sanitize_text_field',
		);
	}
}
