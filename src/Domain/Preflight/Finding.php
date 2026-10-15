<?php
/**
 * A single preflight finding.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Domain\Preflight;

defined( 'ABSPATH' ) || exit;

final class Finding {

	/**
	 * @readonly
	 */
	public string $code;
	/**
	 * @readonly
	 */
	public Severity $severity;
	/**
	 * @readonly
	 */
	public string $message;
	public string $viewId = '';
	/**
	 * @var list<string>
	 */
	public array $layerIds = array();
	/**
	 * @var array<string, mixed>|null
	 */
	public ?array $autoFix = null;
	/**
	 * @param list<string>              $layerIds Affected layer ids.
	 * @param array<string, mixed>|null $autoFix  Machine applicable fix description, null when not safe.
	 */
	public function __construct( string $code, Severity $severity, string $message, string $viewId = '', array $layerIds = array(), ?array $autoFix = null ) {
		$this->code     = $code;
		$this->severity = $severity;
		$this->message  = $message;
		$this->viewId   = $viewId;
		$this->layerIds = $layerIds;
		$this->autoFix  = $autoFix;
	}

	/** @return array<string, mixed> */
	public function toArray(): array {
		return array(
			'code'     => $this->code,
			'severity' => $this->severity->value,
			'message'  => $this->message,
			'viewId'   => $this->viewId,
			'layerIds' => $this->layerIds,
			'autoFix'  => $this->autoFix,
		);
	}
}
