<?php
/**
 * Render manager.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Infrastructure\Render;

use Visuaro\ProductDesigner\Domain\Design\DesignDocument;
use Visuaro\ProductDesigner\Domain\PrintArea\PrintArea;
use Visuaro\ProductDesigner\Infrastructure\Font\FontManager;
use Visuaro\ProductDesigner\Infrastructure\Image\ImageProcessor;
use Visuaro\ProductDesigner\Infrastructure\Render\Pdf\PdfWriter;
use Visuaro\ProductDesigner\Infrastructure\Render\Raster\GdRenderer;
use Visuaro\ProductDesigner\Infrastructure\Render\Vector\SvgWriter;
use Visuaro\ProductDesigner\Infrastructure\Storage\StorageManager;
use Visuaro\ProductDesigner\Support\Result;

defined( 'ABSPATH' ) || exit;

/**
 * Routes a render request to the writer registered for its format (PDF, SVG
 * and PNG are built in; the visuaro/render/writers filter adds more) and
 * exposes a filter so a sidecar (Skia, Chromium) can take over any format.
 */
final class RenderManager {

	private StorageManager $storage;
	private FontManager $fonts;
	private ImageProcessor $images;
	/** Built in formats. */
	public const FORMATS = array( 'pdf', 'svg', 'png' );

	/** @var array<string, mixed> Metadata produced by the last render (stitch counts, threads). */
	private array $last_meta = array();

	public function __construct( StorageManager $storage, FontManager $fonts, ImageProcessor $images ) {
		$this->storage = $storage;
		$this->fonts   = $fonts;
		$this->images  = $images;
	}

	/**
	 * @param array<string, array<string, mixed>> $assets  Asset rows keyed by uuid.
	 * @param array<string, mixed>                $options mirror (bool), dpi (int), icc_path, icc_name, title.
	 * @return Result<string> File bytes.
	 */
	public function render( DesignDocument $document, string $view_id, PrintArea $area, string $format, array $assets, array $options = array() ): Result {
		$format = strtolower( $format );
		if ( ! isset( self::writers()[ $format ] ) ) {
			return Result::fail( 'unsupported_format', 'Unsupported print file format.' );
		}
		/**
		 * Short circuit rendering with an external engine. Return file bytes to skip the built in writers.
		 *
		 * @since 1.0.0
		 * @param string|null          $bytes    Rendered bytes or null.
		 * @param DesignDocument       $document Document.
		 * @param string               $view_id  View.
		 * @param PrintArea            $area     Print area.
		 * @param string               $format   Format.
		 * @param array<string, mixed> $options  Options.
		 */
		$external = apply_filters( 'visuaro/render/external', null, $document, $view_id, $area, $format, $options );
		if ( is_string( $external ) && '' !== $external ) {
			return Result::ok( $external );
		}

		$writer = self::writers()[ $format ] ?? null;
		if ( null === $writer ) {
			return Result::fail( 'unsupported_format', 'Unsupported print file format.' );
		}
		$context         = new RenderContext( $document, $view_id, $area, new AssetResolver( $this->storage, $assets ), fn( string $family, int $weight, string $style ): ?string => $this->fonts->serverFontPath( $family, $weight, $style ), $this->images, $options );
		$this->last_meta = array();
		try {
			$bytes           = $writer( $context );
			$this->last_meta = $context->meta;
		} catch ( \Throwable $e ) {
			return Result::fail( 'render_failed', $e->getMessage() );
		}
		if ( null === $bytes || '' === $bytes ) {
			return Result::fail( 'render_failed', 'The renderer produced no output.' );
		}
		/**
		 * Filter rendered print file bytes before they are stored.
		 *
		 * @since 1.0.0
		 * @param string $bytes  Bytes.
		 * @param string $format Format.
		 * @param string $view_id View id.
		 */
		return Result::ok( (string) apply_filters( 'visuaro/render/output', $bytes, $format, $view_id ) );
	}

	/**
	 * Writers by format. Each receives a RenderContext and returns file bytes
	 * (or null). Extensions add formats or replace a writer with the
	 * visuaro/render/writers filter.
	 *
	 * @return array<string, callable(RenderContext): ?string>
	 */
	public static function writers(): array {
		$writers = array(
			'pdf' => static fn( RenderContext $c ): ?string => ( new PdfWriter( $c->assets, $c->fontResolver, $c->mirror(), static fn( array $layer, float $dpi ) => ( new GdRenderer( $c->assets, $c->images, $c->fontResolver ) )->rasterizeLayer( $layer, $dpi ), (array) ( $c->options['pdf'] ?? array() ) ) )->write( $c->document, $c->viewId, $c->area, $c->title() ),
			'svg' => static fn( RenderContext $c ): ?string => ( new SvgWriter( $c->assets, $c->mirror(), $c->fontResolver ) )->write( $c->document, $c->viewId, $c->area ),
			'png' => static fn( RenderContext $c ): ?string => ( new GdRenderer( $c->assets, $c->images, $c->fontResolver ) )->render( $c->document, $c->viewId, $c->area, $c->dpi(), $c->mirror() ),
		);
		/**
		 * Filter the print file writers, keyed by lowercase file extension.
		 *
		 * @since 1.0.0
		 * @param array<string, callable(RenderContext): ?string> $writers Writers.
		 */
		$filtered = (array) apply_filters( 'visuaro/render/writers', $writers );
		return array_filter( $filtered, 'is_callable' );
	}

	/**
	 * Formats that can be rendered (built in plus registered).
	 *
	 * @return list<string>
	 */
	public static function formats(): array {
		return array_keys( self::writers() );
	}

	/** @return array<string, mixed> Metadata from the most recent render call. */
	public function lastMeta(): array {
		return $this->last_meta;
	}

	/**
	 * Low resolution PNG preview for admin screens and emails.
	 *
	 * @param array<string, array<string, mixed>> $assets Asset rows keyed by uuid.
	 */
	public function preview( DesignDocument $document, string $view_id, PrintArea $area, array $assets, int $max_px = 800 ): ?string {
		$dpi    = max( 36, (int) floor( $max_px / max( $area->widthPt(), $area->heightPt() ) * 72 ) );
		$result = $this->render( $document, $view_id, $area, 'png', $assets, array( 'dpi' => $dpi ) );
		return $result->isOk() ? (string) $result->value() : null;
	}
}
