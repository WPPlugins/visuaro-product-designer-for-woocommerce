<?php
/**
 * Price breakdown result.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Domain\Pricing;

defined( 'ABSPATH' ) || exit;

final class PriceBreakdown {

	/**
	 * @readonly
	 */
	public float $basePrice;
	/**
	 * @readonly
	 */
	public int $quantity;
	/** @var list<array{label: string, amount: float, per_unit: bool, rule_id: int}> */
	private array $lines = array();

	public function __construct( float $basePrice, int $quantity ) {
		$this->basePrice = $basePrice;
		$this->quantity  = $quantity;
	}

	public function addLine( string $label, float $amount, bool $per_unit = true, int $rule_id = 0 ): void {
		if ( abs( $amount ) < 0.00001 ) {
			return;
		}
		$this->lines[] = array(
			'label'    => $label,
			'amount'   => round( $amount, 4 ),
			'per_unit' => $per_unit,
			'rule_id'  => $rule_id,
		);
	}

	/** @return list<array{label: string, amount: float, per_unit: bool, rule_id: int}> */
	public function lines(): array {
		return $this->lines;
	}

	/** Surcharge per unit, excluding one time fees. */
	public function unitSurcharge(): float {
		$sum = 0.0;
		foreach ( $this->lines as $line ) {
			if ( $line['per_unit'] ) {
				$sum += $line['amount'];
			}
		}
		return max( 0.0, round( $sum, 4 ) );
	}

	/** One time fees spread over the quantity so WooCommerce line pricing stays per unit. */
	public function setupFees(): float {
		$sum = 0.0;
		foreach ( $this->lines as $line ) {
			if ( ! $line['per_unit'] ) {
				$sum += $line['amount'];
			}
		}
		return max( 0.0, round( $sum, 4 ) );
	}

	public function unitPrice(): float {
		return round( $this->basePrice + $this->unitSurcharge() + $this->setupFees() / max( 1, $this->quantity ), 4 );
	}

	public function total(): float {
		return round( $this->unitPrice() * $this->quantity, 4 );
	}

	/** @return array<string, mixed> */
	public function toArray(): array {
		return array(
			'base_price'     => $this->basePrice,
			'quantity'       => $this->quantity,
			'lines'          => $this->lines,
			'unit_surcharge' => $this->unitSurcharge(),
			'setup_fees'     => $this->setupFees(),
			'unit_price'     => $this->unitPrice(),
			'total'          => $this->total(),
		);
	}
}
