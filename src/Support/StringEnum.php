<?php
/**
 * String backed enumeration for PHP 7.4.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Support;

defined( 'ABSPATH' ) || exit;

/**
 * A small stand in for PHP 8.1 backed enums. Each case is one shared
 * instance, so cases compare with === like native enum cases do. Subclasses
 * list their cases in the CASES constant (name => value) and are used as
 * Example::Name(), Example::from( 'value' ), Example::tryFrom( 'value' ),
 * Example::cases() and $case->value.
 */
abstract class StringEnum {

	/** @var array<string, string> Case name => value. */
	protected const CASES = array();

	/** @var array<string, array<string, static>> Shared instances per class, keyed by value. */
	private static $instances = array();

	/** @var string */
	public $name;

	/** @var string */
	public $value;

	final private function __construct( string $name, string $value ) {
		$this->name  = $name;
		$this->value = $value;
	}

	/**
	 * @return array<string, static>
	 */
	private static function registry(): array {
		$class = static::class;
		if ( ! isset( self::$instances[ $class ] ) ) {
			self::$instances[ $class ] = array();
			foreach ( static::CASES as $name => $value ) {
				self::$instances[ $class ][ $value ] = new static( $name, $value );
			}
		}
		return self::$instances[ $class ];
	}

	/**
	 * @return list<static>
	 */
	public static function cases(): array {
		return array_values( self::registry() );
	}

	/**
	 * @return static|null
	 */
	public static function tryFrom( string $value ) {
		return self::registry()[ $value ] ?? null;
	}

	/**
	 * @return static
	 */
	public static function from( string $value ) {
		$case = self::tryFrom( $value );
		if ( null === $case ) {
			throw new \InvalidArgumentException( esc_html( sprintf( '"%s" is not a valid %s value.', $value, static::class ) ) );
		}
		return $case;
	}

	/** @return list<string> */
	public static function values(): array {
		return array_values( static::CASES );
	}

	/**
	 * Case access by name, for example PrintMethod::Dtg().
	 *
	 * @param string       $name      Case name.
	 * @param array<mixed> $arguments Unused.
	 * @return static
	 */
	public static function __callStatic( string $name, array $arguments ) {
		if ( ! isset( static::CASES[ $name ] ) ) {
			throw new \BadMethodCallException( esc_html( sprintf( '%s has no case %s.', static::class, $name ) ) );
		}
		return self::registry()[ static::CASES[ $name ] ];
	}
}
