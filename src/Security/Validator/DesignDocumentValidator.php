<?php
/**
 * Design document validator.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Security\Validator;

use Visuaro\ProductDesigner\Support\Arr;
use Visuaro\ProductDesigner\Domain\Design\BlendMode;
use Visuaro\ProductDesigner\Domain\Design\LayerType;
use Visuaro\ProductDesigner\Support\Result;

defined( 'ABSPATH' ) || exit;

/**
 * Hand written mirror of assets/shared/design-schema/design-schema.json.
 *
 * It does more than a generic JSON Schema validator: unknown keys are dropped
 * (never stored), numbers are clamped to finite ranges, colors are normalised
 * and the output is a clean array safe to persist and render. Any structural
 * violation fails the whole document rather than being silently repaired.
 */
final class DesignDocumentValidator {

	public const MAX_LAYERS_PER_VIEW = 2000;
	public const MAX_VIEWS           = 32;
	public const MAX_TEXT            = 5000;
	public const MAX_PATH            = 200000;
	public const MAX_DEPTH           = 8;

	/** @var list<string> */
	private array $errors = array();

	/** @var array<string, bool> */
	private array $seen_ids = array();

	/**
	 * @param array<string, mixed> $input Raw decoded document.
	 * @return Result<array<string, mixed>> Clean document on success.
	 */
	public function validate( array $input ): Result {
		$this->errors   = array();
		$this->seen_ids = array();

		$clean = array(
			'schemaVersion' => 1,
			'id'            => $this->string( $input['id'] ?? '', 64 ),
			'name'          => $this->string( $input['name'] ?? '', 190 ),
			'productId'     => max( 0, (int) ( $input['productId'] ?? 0 ) ),
			'variationId'   => max( 0, (int) ( $input['variationId'] ?? 0 ) ),
			'templateId'    => max( 0, (int) ( $input['templateId'] ?? 0 ) ),
			'dpi'           => (int) $this->number( $input['dpi'] ?? 300, 36, 2400, 300 ),
			'colorSpace'    => $this->enum( $input['colorSpace'] ?? 'srgb', array( 'srgb', 'adobe-rgb', 'display-p3' ), 'srgb' ),
			'printMethod'   => $this->string( $input['printMethod'] ?? '', 32 ),
			'colorway'      => $this->string( $input['colorway'] ?? '', 32 ),
			'views'         => array(),
		);
		if ( isset( $input['meta'] ) && is_array( $input['meta'] ) ) {
			$clean['meta'] = $this->meta( $input['meta'] );
		}
		if ( 1 !== (int) ( $input['schemaVersion'] ?? 1 ) ) {
			$this->errors[] = 'Unsupported schemaVersion.';
		}
		$views               = $input['views'] ?? null;
		if ( ! is_array( $views ) || ! Arr::isList( $views ) ) {
			$this->errors[] = 'views must be a list.';
		} elseif ( count( $views ) > self::MAX_VIEWS ) {
			$this->errors[] = 'Too many views.';
		} else {
			foreach ( $views as $view ) {
				if ( ! is_array( $view ) ) {
					$this->errors[] = 'Invalid view.';
					continue;
				}
				$clean['views'][] = $this->view( $view );
			}
		}
		return array() === $this->errors ? Result::ok( $clean ) : Result::fail(
			'invalid_document',
			implode( ' ', array_slice( $this->errors, 0, 5 ) ),
			array(
				'status' => 422,
				'errors' => $this->errors,
			)
		);
	}

	/**
	 * Clean a single layer with the same rules as a full document (used for
	 * layers that arrive outside a document, such as co-editing operations).
	 *
	 * @param array<string, mixed> $layer Raw layer.
	 * @return array<string, mixed>|null Clean layer, null when it is invalid.
	 */
	public function cleanLayer( array $layer ): ?array {
		$this->errors   = array();
		$this->seen_ids = array();
		$clean          = $this->layer( $layer, 0 );
		return array() === $this->errors ? $clean : null;
	}

	/**
	 * @param array<string, mixed> $view View.
	 * @return array<string, mixed>
	 */
	private function view( array $view ): array {
		$id = $this->string( $view['id'] ?? '', 64 );
		if ( '' === $id ) {
			$this->errors[] = 'A view is missing its id.';
		}
		$clean = array(
			'id'          => $id,
			'printAreaId' => $this->string( $view['printAreaId'] ?? $id, 64 ),
			'width'       => $this->number( $view['width'] ?? 0, 0, 100000, 0 ),
			'height'      => $this->number( $view['height'] ?? 0, 0, 100000, 0 ),
			'layers'      => array(),
		);
		if ( isset( $view['background'] ) ) {
			$clean['background'] = $this->color( $view['background'] ) ?? 'transparent';
		}
		$layers              = $view['layers'] ?? array();
		if ( ! is_array( $layers ) || ! Arr::isList( $layers ) ) {
			$this->errors[] = 'layers must be a list.';
			return $clean;
		}
		if ( count( $layers ) > self::MAX_LAYERS_PER_VIEW ) {
			$this->errors[] = 'Too many layers in one view.';
			return $clean;
		}
		foreach ( $layers as $layer ) {
			if ( ! is_array( $layer ) ) {
				$this->errors[] = 'Invalid layer.';
				continue;
			}
			$clean_layer = $this->layer( $layer, 0 );
			if ( null !== $clean_layer ) {
				$clean['layers'][] = $clean_layer;
			}
		}
		return $clean;
	}

	/**
	 * @param array<string, mixed> $layer Layer.
	 * @return array<string, mixed>|null
	 */
	private function layer( array $layer, int $depth ): ?array {
		if ( $depth > self::MAX_DEPTH ) {
			$this->errors[] = 'Groups nested too deeply.';
			return null;
		}
		$id = (string) ( $layer['id'] ?? '' );
		if ( ! preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $id ) ) {
			$this->errors[] = 'Layer id is invalid.';
			return null;
		}
		if ( isset( $this->seen_ids[ $id ] ) ) {
			$this->errors[] = 'Duplicate layer id ' . $id . '.';
			return null;
		}
		$this->seen_ids[ $id ] = true;
		$type                  = (string) ( $layer['type'] ?? '' );
		if ( ! in_array( $type, LayerType::values(), true ) ) {
			$this->errors[] = 'Unknown layer type.';
			return null;
		}
		$clean = array(
			'id'          => $id,
			'type'        => $type,
			'name'        => $this->string( $layer['name'] ?? '', 120 ),
			'x'           => $this->number( $layer['x'] ?? 0, -100000, 100000, 0 ),
			'y'           => $this->number( $layer['y'] ?? 0, -100000, 100000, 0 ),
			'width'       => $this->number( $layer['width'] ?? 0, 0, 100000, 0 ),
			'height'      => $this->number( $layer['height'] ?? 0, 0, 100000, 0 ),
			'rotation'    => $this->number( $layer['rotation'] ?? 0, -360, 360, 0 ),
			'scaleX'      => $this->number( $layer['scaleX'] ?? 1, -100, 100, 1 ),
			'scaleY'      => $this->number( $layer['scaleY'] ?? 1, -100, 100, 1 ),
			'opacity'     => $this->number( $layer['opacity'] ?? 1, 0, 1, 1 ),
			'blendMode'   => $this->enum( $layer['blendMode'] ?? 'normal', BlendMode::values(), 'normal' ),
			'visible'     => (bool) ( $layer['visible'] ?? true ),
			'locked'      => (bool) ( $layer['locked'] ?? false ),
			'editable'    => (bool) ( $layer['editable'] ?? true ),
			'removable'   => (bool) ( $layer['removable'] ?? true ),
			'flipX'       => (bool) ( $layer['flipX'] ?? false ),
			'flipY'       => (bool) ( $layer['flipY'] ?? false ),
			'strokeWidth' => $this->number( $layer['strokeWidth'] ?? 0, 0, 500, 0 ),
		);
		// Store set constraints (position and size fixed, style fixed), kept only when switched on.
		if ( ! empty( $layer['lockTransform'] ) ) {
			$clean['lockTransform'] = true;
		}
		if ( ! empty( $layer['styleLocked'] ) ) {
			$clean['styleLocked'] = true;
		}
		foreach ( array( 'fill', 'stroke' ) as $key ) {
			$color = isset( $layer[ $key ] ) ? $this->color( $layer[ $key ] ) : null;
			if ( null !== $color ) {
				$clean[ $key ] = $color;
			}
		}
		if ( isset( $layer['gradient'] ) && is_array( $layer['gradient'] ) ) {
			$gradient = $this->gradient( $layer['gradient'] );
			if ( null !== $gradient ) {
				$clean['gradient'] = $gradient;
			}
		}
		if ( isset( $layer['shadow'] ) && is_array( $layer['shadow'] ) ) {
			$clean['shadow'] = array(
				'color' => $this->color( $layer['shadow']['color'] ?? '#000000' ) ?? '#000000',
				'blur'  => $this->number( $layer['shadow']['blur'] ?? 0, 0, 200, 0 ),
				'x'     => $this->number( $layer['shadow']['x'] ?? 0, -500, 500, 0 ),
				'y'     => $this->number( $layer['shadow']['y'] ?? 0, -500, 500, 0 ),
			);
		}
		return $this->typed( $clean, $layer, $type, $depth );
	}

	/**
	 * @param array<string, mixed> $clean Base.
	 * @param array<string, mixed> $layer Raw.
	 * @return array<string, mixed>
	 */
	private function typed( array $clean, array $layer, string $type, int $depth ): array {
		switch ( (string) $type ) {
			case 'text':
				$clean['text']          = $this->string( $layer['text'] ?? '', self::MAX_TEXT, true );
				$clean['fontFamily']    = $this->string( $layer['fontFamily'] ?? 'sans-serif', 100 );
				$clean['fontSize']      = $this->number( $layer['fontSize'] ?? 24, 1, 2000, 24 );
				$clean['fontWeight']    = (int) $this->number( $layer['fontWeight'] ?? 400, 100, 900, 400 );
				$clean['fontStyle']     = $this->enum( $layer['fontStyle'] ?? 'normal', array( 'normal', 'italic' ), 'normal' );
				$clean['align']         = $this->enum( $layer['align'] ?? 'left', array( 'left', 'center', 'right', 'justify' ), 'left' );
				$clean['lineHeight']    = $this->number( $layer['lineHeight'] ?? 1.2, 0.5, 5, 1.2 );
				$clean['letterSpacing'] = $this->number( $layer['letterSpacing'] ?? 0, -50, 200, 0 );
				$clean['underline']     = (bool) ( $layer['underline'] ?? false );
				$clean['uppercase']     = (bool) ( $layer['uppercase'] ?? false );
				$clean['curve']         = $this->number( $layer['curve'] ?? 0, -360, 360, 0 );
				$clean['autoFit']       = (bool) ( $layer['autoFit'] ?? false );
				$clean['maxChars']      = (int) $this->number( $layer['maxChars'] ?? 0, 0, 5000, 0 );
				$clean['fill']          = $clean['fill'] ?? '#000000';
				// Field label shown to the customer above the text box (for example "Name").
				$label = $this->string( $layer['label'] ?? '', 60 );
				if ( '' !== $label ) {
					$clean['label'] = $label;
				}
				break;
			case 'image':
			case 'placeholder':
				$clean['assetId']         = $this->string( $layer['assetId'] ?? '', 64 );
				$clean['source']          = $this->enum( $layer['source'] ?? 'upload', array( 'upload', 'clipart', 'template', 'ai' ), 'upload' );
				$clean['format']          = $this->enum( $layer['format'] ?? 'raster', array( 'raster', 'svg' ), 'raster' );
				$clean['fit']             = $this->enum( $layer['fit'] ?? 'contain', array( 'cover', 'contain' ), 'contain' );
				$clean['label']           = $this->string( $layer['label'] ?? '', 120 );
				$clean['allowDistortion'] = (bool) ( $layer['allowDistortion'] ?? false );
				// Photo frame (store set): the customer's photo fills it and moves inside it through the crop.
				if ( 'image' === $type && ! empty( $layer['frame'] ) ) {
					$clean['frame'] = true;
				}
				if ( isset( $layer['crop'] ) && is_array( $layer['crop'] ) ) {
					$clean['crop'] = array(
						'x' => $this->number( $layer['crop']['x'] ?? 0, 0, 1, 0 ),
						'y' => $this->number( $layer['crop']['y'] ?? 0, 0, 1, 0 ),
						'w' => $this->number( $layer['crop']['w'] ?? 1, 0, 1, 1 ),
						'h' => $this->number( $layer['crop']['h'] ?? 1, 0, 1, 1 ),
					);
				}
				$clean['mask']         = $this->enum( $layer['mask'] ?? 'none', array( 'none', 'rect', 'ellipse', 'triangle', 'polygon', 'star', 'heart', 'arrow' ), 'none' );
				$clean['cornerRadius'] = $this->number( $layer['cornerRadius'] ?? 0, 0, 10000, 0 );
				if ( isset( $layer['filters'] ) && is_array( $layer['filters'] ) ) {
					$clean['filters'] = $this->filters( $layer['filters'] );
				}
				$tint = isset( $layer['tint'] ) ? $this->color( $layer['tint'] ) : null;
				if ( null !== $tint ) {
					$clean['tint'] = $tint;
				}
				break;
			case 'shape':
				$clean['shape']        = $this->enum( $layer['shape'] ?? 'rect', array( 'rect', 'ellipse', 'triangle', 'polygon', 'star', 'line', 'arrow', 'heart' ), 'rect' );
				$clean['cornerRadius'] = $this->number( $layer['cornerRadius'] ?? 0, 0, 10000, 0 );
				$clean['sides']        = (int) $this->number( $layer['sides'] ?? 5, 3, 64, 5 );
				$clean['innerRadius']  = $this->number( $layer['innerRadius'] ?? 0.5, 0, 1, 0.5 );
				$clean['fill']         = $clean['fill'] ?? '#000000';
				break;
			case 'path':
				$d = (string) ( $layer['d'] ?? '' );
				if ( strlen( $d ) > self::MAX_PATH || ! preg_match( '/^[MmLlHhVvCcSsQqTtAaZz0-9.,\s\-+eE]*$/', $d ) ) {
					$this->errors[] = 'Invalid path data.';
					$d              = '';
				}
				$clean['d']        = $d;
				$clean['fillRule'] = $this->enum( $layer['fillRule'] ?? 'nonzero', array( 'nonzero', 'evenodd' ), 'nonzero' );
				$vb                = $layer['viewBox'] ?? null;
				$clean['viewBox']  = is_array( $vb ) && 4 === count( $vb ) ? array_map( fn( $n ) => $this->number( $n, -100000, 100000, 0 ), array_values( $vb ) ) : array( 0, 0, $clean['width'], $clean['height'] );
				break;
			case 'group':
				$clean['children']   = array();
				$children            = $layer['children'] ?? array();
				if ( is_array( $children ) && Arr::isList( $children ) && count( $children ) <= 500 ) {
					foreach ( $children as $child ) {
						$clean_child = is_array( $child ) ? $this->layer( $child, $depth + 1 ) : null;
						if ( null !== $clean_child ) {
							$clean['children'][] = $clean_child;
						}
					}
				}
				break;
			case 'qrcode':
				$clean['data']       = $this->string( $layer['data'] ?? '', 1000, true );
				$clean['ecLevel']    = $this->enum( $layer['ecLevel'] ?? 'M', array( 'L', 'M', 'Q', 'H' ), 'M' );
				$clean['color']      = $this->color( $layer['color'] ?? '#000000' ) ?? '#000000';
				$clean['background'] = $this->color( $layer['background'] ?? 'transparent' ) ?? 'transparent';
				break;
			case 'barcode':
				$clean['data']      = $this->string( $layer['data'] ?? '', 200 );
				$clean['symbology'] = $this->enum( $layer['symbology'] ?? 'code128', array( 'code128', 'ean13', 'upca', 'code39' ), 'code128' );
				$clean['color']     = $this->color( $layer['color'] ?? '#000000' ) ?? '#000000';
				$clean['showText']  = (bool) ( $layer['showText'] ?? true );
				break;
			case 'field':
				$clean['key']        = $this->string( $layer['key'] ?? '', 64 );
				$clean['label']      = $this->string( $layer['label'] ?? '', 120 );
				$clean['value']      = $this->string( $layer['value'] ?? '', 500, true );
				$clean['fontFamily'] = $this->string( $layer['fontFamily'] ?? 'sans-serif', 100 );
				$clean['fontSize']   = $this->number( $layer['fontSize'] ?? 24, 1, 2000, 24 );
				$clean['fill']       = $clean['fill'] ?? '#000000';
				break;
		}
		return $clean;
	}

	/**
	 * @param array<string, mixed> $gradient Gradient.
	 * @return array<string, mixed>|null
	 */
	private function gradient( array $gradient ): ?array {
		$stops = $gradient['stops'] ?? null;
		if ( ! is_array( $stops ) || count( $stops ) < 2 || count( $stops ) > 16 ) {
			return null;
		}
		$clean_stops = array();
		foreach ( $stops as $stop ) {
			if ( ! is_array( $stop ) ) {
				return null;
			}
			$color = $this->color( $stop['color'] ?? '' );
			if ( null === $color ) {
				return null;
			}
			$clean_stops[] = array(
				'offset' => $this->number( $stop['offset'] ?? 0, 0, 1, 0 ),
				'color'  => $color,
			);
		}
		return array(
			'type'  => $this->enum( $gradient['type'] ?? 'linear', array( 'linear', 'radial' ), 'linear' ),
			'angle' => $this->number( $gradient['angle'] ?? 0, -360, 360, 0 ),
			'stops' => $clean_stops,
		);
	}

	/**
	 * @param array<string, mixed> $filters Filters.
	 * @return array<string, float>
	 */
	private function filters( array $filters ): array {
		$allowed = array( 'brightness', 'contrast', 'saturation', 'grayscale', 'sepia', 'blur', 'hue', 'invert', 'opacity' );
		$clean   = array();
		foreach ( $allowed as $key ) {
			if ( isset( $filters[ $key ] ) && is_numeric( $filters[ $key ] ) ) {
				$clean[ $key ] = $this->number( $filters[ $key ], -1000, 1000, 0 );
			}
		}
		return $clean;
	}

	/**
	 * @param array<string, mixed> $meta Meta.
	 * @return array<string, string|int|float|bool>
	 */
	private function meta( array $meta ): array {
		$clean = array();
		$count = 0;
		foreach ( $meta as $key => $value ) {
			if ( ++$count > 32 ) {
				break;
			}
			if ( ! is_string( $key ) || ! preg_match( '/^[A-Za-z0-9_.-]{1,64}$/', $key ) ) {
				continue;
			}
			if ( is_string( $value ) ) {
				$clean[ $key ] = $this->string( $value, 500 );
			} elseif ( is_int( $value ) || is_float( $value ) || is_bool( $value ) ) {
				$clean[ $key ] = $value;
			}
		}
		return $clean;
	}

	/**
	 * @param mixed $value
	 */
	private function string( $value, int $max, bool $multiline = false ): string {
		if ( ( ! is_string( $value ) && ! is_numeric( $value ) ) || ! mb_check_encoding( (string) $value, 'UTF-8' ) ) {
			return '';
		}
		$value = (string) $value;
		$value = $multiline ? (string) preg_replace( '/[^\P{C}\n\t]+/u', '', $value ) : (string) preg_replace( '/\p{C}+/u', '', $value );
		return mb_substr( $value, 0, $max );
	}

	/**
	 * @param mixed $value
	 */
	private function number( $value, float $min, float $max, float $default ): float {
		if ( ! is_numeric( $value ) ) {
			return $default;
		}
		$number = (float) $value;
		if ( ! is_finite( $number ) ) {
			return $default;
		}
		return round( max( $min, min( $max, $number ) ), 4 );
	}

	/**
	 * @param list<string> $allowed Allowed values.
	 * @param mixed $value
	 */
	private function enum( $value, array $allowed, string $default ): string {
		return is_string( $value ) && in_array( $value, $allowed, true ) ? $value : $default;
	}

	/**
	 * @param mixed $value
	 */
	private function color( $value ): ?string {
		if ( ! is_string( $value ) ) {
			return null;
		}
		$value = trim( $value );
		if ( 'transparent' === $value ) {
			return 'transparent';
		}
		if ( preg_match( '/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/', $value ) ) {
			if ( 4 === strlen( $value ) ) {
				$value = '#' . $value[1] . $value[1] . $value[2] . $value[2] . $value[3] . $value[3];
			}
			return strtolower( $value );
		}
		return null;
	}
}
