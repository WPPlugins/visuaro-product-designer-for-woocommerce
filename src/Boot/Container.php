<?php
/**
 * Lightweight dependency injection container.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Boot;

use Closure;
use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * PSR-11 shaped container without the interface dependency, so the plugin
 * has no Composer requirement at runtime.
 *
 * Services are lazily constructed on first access and shared afterwards.
 */
final class Container {

	/** @var array<string, Closure(Container): mixed> */
	private array $factories = array();

	/** @var array<string, mixed> */
	private array $instances = array();

	/** @var array<string, string> */
	private array $aliases = array();

	/**
	 * Register a shared service factory.
	 *
	 * @param string                   $id      Service id, usually the class name.
	 * @param Closure(Container):mixed $factory Builds the service.
	 */
	public function singleton( string $id, Closure $factory ): void {
		$this->factories[ $id ] = $factory;
		unset( $this->instances[ $id ] );
	}

	/**
	 * Register an already built instance.
	 * @param mixed $service
	 */
	public function instance( string $id, $service ): void {
		$this->instances[ $id ] = $service;
	}

	/**
	 * Point an interface or short name at a concrete id.
	 */
	public function alias( string $alias, string $id ): void {
		$this->aliases[ $alias ] = $id;
	}

	public function has( string $id ): bool {
		$id = $this->aliases[ $id ] ?? $id;
		return isset( $this->instances[ $id ] ) || isset( $this->factories[ $id ] );
	}

	/**
	 * Resolve a service, building it on first use.
	 *
	 * @template T of object
	 * @param class-string<T>|string $id Service id.
	 * @return T|mixed
	 */
	public function get( string $id ) {
		$id = $this->aliases[ $id ] ?? $id;
		if ( array_key_exists( $id, $this->instances ) ) {
			return $this->instances[ $id ];
		}
		if ( ! isset( $this->factories[ $id ] ) ) {
			if ( class_exists( $id ) ) {
				$this->instances[ $id ] = new $id();
				return $this->instances[ $id ];
			}
			throw new RuntimeException( esc_html( sprintf( 'Visuaro container has no service "%s".', $id ) ) );
		}
		$this->instances[ $id ] = ( $this->factories[ $id ] )( $this );
		return $this->instances[ $id ];
	}

	/**
	 * Extend an existing binding, wrapping or replacing the built service.
	 *
	 * @param Closure(mixed, Container):mixed $extender Receives the original service.
	 */
	public function extend( string $id, Closure $extender ): void {
		$id                     = $this->aliases[ $id ] ?? $id;
		$original               = $this->factories[ $id ] ?? null;
		$this->factories[ $id ] = static function ( Container $container ) use ( $original, $extender, $id ) {
			$service = $original ? $original( $container ) : ( $container->instances[ $id ] ?? null );
			return $extender( $service, $container );
		};
		unset( $this->instances[ $id ] );
	}
}
