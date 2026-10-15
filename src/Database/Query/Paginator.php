<?php
/**
 * Pagination value object.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Database\Query;

defined( 'ABSPATH' ) || exit;

final class Paginator {

	/**
	 * @readonly
	 */
	public int $page;
	/**
	 * @readonly
	 */
	public int $per_page;
	/**
	 * @readonly
	 */
	public int $total;
	public function __construct( int $page, int $per_page, int $total ) {
		$this->page     = $page;
		$this->per_page = $per_page;
		$this->total    = $total;
	}

	public static function fromRequest( int $page, int $per_page, int $total, int $max_per_page = 100 ): self {
		return new self( max( 1, $page ), max( 1, min( $per_page, $max_per_page ) ), max( 0, $total ) );
	}

	public function offset(): int {
		return ( $this->page - 1 ) * $this->per_page;
	}

	public function pages(): int {
		return (int) ceil( $this->total / $this->per_page );
	}
}
