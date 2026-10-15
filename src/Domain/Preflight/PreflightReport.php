<?php
/**
 * Preflight report.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Domain\Preflight;

defined( 'ABSPATH' ) || exit;

final class PreflightReport {

	/** @var list<Finding> */
	private array $findings = array();

	public function add( Finding $finding ): void {
		$this->findings[] = $finding;
	}

	/** @return list<Finding> */
	public function findings(): array {
		return $this->findings;
	}

	public function hasBlockers(): bool {
		foreach ( $this->findings as $finding ) {
			if ( Severity::Blocker() === $finding->severity ) {
				return true;
			}
		}
		return false;
	}

	public function count( Severity $severity ): int {
		return count( array_filter( $this->findings, static fn( Finding $f ): bool => $f->severity === $severity ) );
	}

	/** @return array<string, mixed> */
	public function toArray(): array {
		return array(
			'passed'   => ! $this->hasBlockers(),
			'blockers' => $this->count( Severity::Blocker() ),
			'warnings' => $this->count( Severity::Warning() ),
			'infos'    => $this->count( Severity::Info() ),
			'findings' => array_map( static fn( Finding $f ): array => $f->toArray(), $this->findings ),
		);
	}
}
