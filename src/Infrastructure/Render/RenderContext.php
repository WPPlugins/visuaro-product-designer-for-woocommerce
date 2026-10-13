<?php
/**
 * Everything a print file writer needs for one view.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Render;

use Visuaro\ProductDesigner\Domain\Design\DesignDocument;
use Visuaro\ProductDesigner\Domain\PrintArea\PrintArea;
use Visuaro\ProductDesigner\Infrastructure\Image\ImageProcessor;

defined( 'ABSPATH' ) || exit;

/**
 * Passed to every registered writer (see RenderManager::writers()). Writers
 * may record metadata for the stored file (stitch counts, thread lists) in
 * $meta.
 */
final class RenderContext {

	/** @var DesignDocument */
	public $document;

	/** @var string */
	public $viewId;

	/** @var PrintArea */
	public $area;

	/** @var AssetResolver */
	public $assets;

	/** @var callable(string, int, string): ?string Family, weight, style to a TTF path. */
	public $fontResolver;

	/** @var ImageProcessor */
	public $images;

	/** @var array<string, mixed> mirror, dpi, title and any extension options. */
	public $options;

	/** @var array<string, mixed> */
	public $meta = array();

	/**
	 * @param callable(string, int, string): ?string $font_resolver Font resolver.
	 * @param array<string, mixed>                   $options       Options.
	 */
	public function __construct( DesignDocument $document, string $view_id, PrintArea $area, AssetResolver $assets, callable $font_resolver, ImageProcessor $images, array $options ) {
		$this->document     = $document;
		$this->viewId       = $view_id;
		$this->area         = $area;
		$this->assets       = $assets;
		$this->fontResolver = $font_resolver;
		$this->images       = $images;
		$this->options      = $options;
	}

	public function title(): string {
		return (string) ( $this->options['title'] ?? 'Design' );
	}

	public function mirror(): bool {
		return ! empty( $this->options['mirror'] );
	}

	public function dpi(): int {
		return (int) ( $this->options['dpi'] ?? $this->area->targetDpi );
	}
}
