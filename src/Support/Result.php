<?php
/**
 * Explicit success or failure return type.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Used instead of exceptions for expected failures (validation, policy denial),
 * so callers must handle both branches explicitly.
 *
 * @template T
 */
final class Result {

	private bool $ok;
	/**
	 * @var T|null
	 */
	private $value;
	/**
	 * @var string|null
	 */
	private ?string $code;
	/**
	 * @var string|null
	 */
	private ?string $message;
	/**
	 * @var array<string, mixed>
	 */
	private array $data;
	/**
	 * @param mixed $value Payload on success.
	 * @param string|null         $code   Machine readable error code on failure.
	 * @param string|null         $message Human readable error on failure.
	 * @param array<string,mixed> $data   Extra failure data (for example the HTTP status).
	 */
	private function __construct( bool $ok, $value, ?string $code, ?string $message, array $data ) {
		$this->ok      = $ok;
		$this->value   = $value;
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	/**
	 * @template V
	 * @param mixed $value Value.
	 * @return Result<V>
	 */
	public static function ok( $value = null ): self {
		return new self( true, $value, null, null, array() );
	}

	/**
	 * @param array<string,mixed> $data Data.
	 * @return Result<mixed>
	 */
	public static function fail( string $code, string $message, array $data = array() ): self {
		return new self( false, null, $code, $message, $data );
	}

	public function isOk(): bool {
		return $this->ok;
	}

	public function isFail(): bool {
		return ! $this->ok;
	}

	/** @return T|null */
	public function value() {
		return $this->value;
	}

	public function code(): string {
		return $this->code ?? '';
	}

	public function message(): string {
		return $this->message ?? '';
	}

	/** @return array<string,mixed> */
	public function data(): array {
		return $this->data;
	}

	public function status(): int {
		$status = $this->data['status'] ?? 400;
		return is_int( $status ) ? $status : 400;
	}
}
