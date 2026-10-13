<?php
/**
 * Files produced for one view of an order design.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Application\Service;

use Visuaro\ProductDesigner\Domain\Design\DesignDocument;
use Visuaro\ProductDesigner\Domain\PrintArea\PrintArea;
use Visuaro\ProductDesigner\Domain\PrintMethod\PrintMethod;
use Visuaro\ProductDesigner\Domain\PrintMethod\PrintMethodProfile;

defined( 'ABSPATH' ) || exit;

/**
 * Handed to the visuaro/render/view_output action after the print files of
 * one view are rendered, so extensions can add derived files (for example a
 * white underbase) next to them. Added files are stored privately and listed
 * on the order like the others.
 */
final class PrintViewOutput {

	/** @var DesignDocument */
	public $document;

	/** @var string */
	public $viewId;

	/** @var PrintArea */
	public $area;

	/** @var PrintMethod */
	public $method;

	/** @var PrintMethodProfile */
	public $profile;

	/** @var int */
	public $orderId;

	/** @var array<string, array<string, mixed>> Asset rows keyed by uuid. */
	public $assets;

	/** @var array<string, string> Rendered bytes keyed by format. */
	public $rendered;

	/** @var array<string, mixed> Attributes shared by every file of this view. */
	public $base;

	/** @var list<array<string, mixed>> */
	private $files = array();

	/** @var list<string> */
	private $errors = array();

	/** @var callable(string, string, int, array<string, mixed>): ?array<string, mixed> */
	private $store;

	/**
	 * @param array<string, array<string, mixed>> $assets   Assets.
	 * @param array<string, string>               $rendered Rendered bytes by format.
	 * @param array<string, mixed>                $base     Base attributes.
	 * @param callable                            $store    Stores bytes and returns the file entry.
	 */
	public function __construct( DesignDocument $document, string $view_id, PrintArea $area, PrintMethod $method, PrintMethodProfile $profile, int $order_id, array $assets, array $rendered, array $base, callable $store ) {
		$this->document = $document;
		$this->viewId   = $view_id;
		$this->area     = $area;
		$this->method   = $method;
		$this->profile  = $profile;
		$this->orderId  = $order_id;
		$this->assets   = $assets;
		$this->rendered = $rendered;
		$this->base     = $base;
		$this->store    = $store;
	}

	/**
	 * Store an extra file for this view.
	 *
	 * @param array<string, mixed> $attributes Role, meta and any other attributes.
	 */
	public function add( string $bytes, string $format, array $attributes ): bool {
		$file = ( $this->store )( $bytes, $format, $this->orderId, $this->base + $attributes + array( 'format' => $format ) );
		if ( null === $file ) {
			$this->errors[] = sprintf( '%s/%s: %s', $this->viewId, $format, PrintFileService::notSavedMessage() );
			return false;
		}
		$this->files[] = $file;
		return true;
	}

	public function error( string $message ): void {
		$this->errors[] = $message;
	}

	/** @return list<array<string, mixed>> */
	public function files(): array {
		return $this->files;
	}

	/** @return list<string> */
	public function errors(): array {
		return $this->errors;
	}
}
