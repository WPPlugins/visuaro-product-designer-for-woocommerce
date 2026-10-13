<?php
/**
 * Editor strings.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Every customer facing editor string, translatable through the plugin text domain.
 */
final class I18n {

	/** @return array<string, string> */
	public static function strings(): array {
		/**
		 * Filter the strings handed to the editor.
		 *
		 * @since 1.0.0
		 * @param array<string, string> $strings Strings keyed by id.
		 */
		return (array) apply_filters( 'visuaro/editor/strings', array_merge( StudioStrings::strings(), self::core() ) );
	}

	/** @return array<string, string> */
	private static function core(): array {
		return array(
			'customize'          => __( 'Customize', 'visuaro-product-designer-for-woocommerce' ),
			'addText'            => __( 'Text', 'visuaro-product-designer-for-woocommerce' ),
			'upload'             => __( 'Upload', 'visuaro-product-designer-for-woocommerce' ),
			'shapes'             => __( 'Shapes', 'visuaro-product-designer-for-woocommerce' ),
			'clipart'            => __( 'Clipart', 'visuaro-product-designer-for-woocommerce' ),
			'qrcode'             => __( 'QR code', 'visuaro-product-designer-for-woocommerce' ),
			'layers'             => __( 'Layers', 'visuaro-product-designer-for-woocommerce' ),
			'undo'               => __( 'Undo', 'visuaro-product-designer-for-woocommerce' ),
			'redo'               => __( 'Redo', 'visuaro-product-designer-for-woocommerce' ),
			'zoomIn'             => __( 'Zoom in', 'visuaro-product-designer-for-woocommerce' ),
			'zoomOut'            => __( 'Zoom out', 'visuaro-product-designer-for-woocommerce' ),
			'fit'                => __( 'Fit to screen', 'visuaro-product-designer-for-woocommerce' ),
			'save'               => __( 'Save', 'visuaro-product-designer-for-woocommerce' ),
			'saved'              => __( 'Saved', 'visuaro-product-designer-for-woocommerce' ),
			'saving'             => __( 'Saving', 'visuaro-product-designer-for-woocommerce' ),
			'unsaved'            => __( 'Unsaved changes', 'visuaro-product-designer-for-woocommerce' ),
			'addToCart'          => __( 'Add to cart', 'visuaro-product-designer-for-woocommerce' ),
			'updateCart'         => __( 'Update cart', 'visuaro-product-designer-for-woocommerce' ),
			'close'              => __( 'Close', 'visuaro-product-designer-for-woocommerce' ),
			'delete'             => __( 'Delete', 'visuaro-product-designer-for-woocommerce' ),
			'duplicate'          => __( 'Duplicate', 'visuaro-product-designer-for-woocommerce' ),
			'bringForward'       => __( 'Bring forward', 'visuaro-product-designer-for-woocommerce' ),
			'sendBackward'       => __( 'Send backward', 'visuaro-product-designer-for-woocommerce' ),
			'lock'               => __( 'Lock', 'visuaro-product-designer-for-woocommerce' ),
			'unlock'             => __( 'Unlock', 'visuaro-product-designer-for-woocommerce' ),
			'hide'               => __( 'Hide', 'visuaro-product-designer-for-woocommerce' ),
			'show'               => __( 'Show', 'visuaro-product-designer-for-woocommerce' ),
			'properties'         => __( 'Properties', 'visuaro-product-designer-for-woocommerce' ),
			'font'               => __( 'Font', 'visuaro-product-designer-for-woocommerce' ),
			'size'               => __( 'Size', 'visuaro-product-designer-for-woocommerce' ),
			'color'              => __( 'Color', 'visuaro-product-designer-for-woocommerce' ),
			'fill'               => __( 'Fill', 'visuaro-product-designer-for-woocommerce' ),
			'stroke'             => __( 'Outline', 'visuaro-product-designer-for-woocommerce' ),
			'opacity'            => __( 'Opacity', 'visuaro-product-designer-for-woocommerce' ),
			'rotation'           => __( 'Rotation', 'visuaro-product-designer-for-woocommerce' ),
			'align'              => __( 'Align', 'visuaro-product-designer-for-woocommerce' ),
			'curve'              => __( 'Curve', 'visuaro-product-designer-for-woocommerce' ),
			'spacing'            => __( 'Letter spacing', 'visuaro-product-designer-for-woocommerce' ),
			'lineHeight'         => __( 'Line height', 'visuaro-product-designer-for-woocommerce' ),
			'bold'               => __( 'Bold', 'visuaro-product-designer-for-woocommerce' ),
			'italic'             => __( 'Italic', 'visuaro-product-designer-for-woocommerce' ),
			'underline'          => __( 'Underline', 'visuaro-product-designer-for-woocommerce' ),
			'uppercase'          => __( 'Uppercase', 'visuaro-product-designer-for-woocommerce' ),
			'flipH'              => __( 'Flip horizontal', 'visuaro-product-designer-for-woocommerce' ),
			'flipV'              => __( 'Flip vertical', 'visuaro-product-designer-for-woocommerce' ),
			'centerH'            => __( 'Center horizontally', 'visuaro-product-designer-for-woocommerce' ),
			'centerV'            => __( 'Center vertically', 'visuaro-product-designer-for-woocommerce' ),
			'fitArea'            => __( 'Fit to print area', 'visuaro-product-designer-for-woocommerce' ),
			'preflight'          => __( 'Print check', 'visuaro-product-designer-for-woocommerce' ),
			'preflightOk'        => __( 'Ready to print', 'visuaro-product-designer-for-woocommerce' ),
			'preflightIssues'    => __( 'Issues found', 'visuaro-product-designer-for-woocommerce' ),
			'fix'                => __( 'Fix', 'visuaro-product-designer-for-woocommerce' ),
			'price'              => __( 'Price', 'visuaro-product-designer-for-woocommerce' ),
			'dropHere'           => __( 'Drop an image here or click to upload', 'visuaro-product-designer-for-woocommerce' ),
			'uploading'          => __( 'Uploading', 'visuaro-product-designer-for-woocommerce' ),
			'uploadFailed'       => __( 'Upload failed', 'visuaro-product-designer-for-woocommerce' ),
			'typeHere'           => __( 'Your text here', 'visuaro-product-designer-for-woocommerce' ),
			'qrData'             => __( 'URL or text', 'visuaro-product-designer-for-woocommerce' ),
			'views'              => __( 'Views', 'visuaro-product-designer-for-woocommerce' ),
			'colorway'           => __( 'Product color', 'visuaro-product-designer-for-woocommerce' ),
			'dpi'                => __( 'DPI', 'visuaro-product-designer-for-woocommerce' ),
			'dpiGood'            => __( 'Sharp print quality', 'visuaro-product-designer-for-woocommerce' ),
			'dpiWarn'            => __( 'May look soft when printed', 'visuaro-product-designer-for-woocommerce' ),
			'dpiBad'             => __( 'Too low for a good print', 'visuaro-product-designer-for-woocommerce' ),
			'loading'            => __( 'Loading designer', 'visuaro-product-designer-for-woocommerce' ),
			'error'              => __( 'Something went wrong. Please try again.', 'visuaro-product-designer-for-woocommerce' ),
			'loginToSave'        => __( 'Log in to save your design for later.', 'visuaro-product-designer-for-woocommerce' ),
			'empty'              => __( 'Start by adding text, an image or a shape.', 'visuaro-product-designer-for-woocommerce' ),
			'blockedCart'        => __( 'Fix the print check issues before adding to cart.', 'visuaro-product-designer-for-woocommerce' ),
			'notAllowedOnProduct' => __( 'This product does not allow that.', 'visuaro-product-designer-for-woocommerce' ),
			'objectLimitReached' => __( 'This design has reached the object limit for this product.', 'visuaro-product-designer-for-woocommerce' ),
			'keyboardHint'       => __( 'Tip: press Ctrl+K for the command palette.', 'visuaro-product-designer-for-woocommerce' ),
			'commandPalette'     => __( 'Command palette', 'visuaro-product-designer-for-woocommerce' ),
			'search'             => __( 'Search actions', 'visuaro-product-designer-for-woocommerce' ),
			'more'               => __( 'More', 'visuaro-product-designer-for-woocommerce' ),
			'canvasLabel'        => __( 'Design canvas. Use arrow keys to move the selected object.', 'visuaro-product-designer-for-woocommerce' ),
			'selected'           => __( 'selected', 'visuaro-product-designer-for-woocommerce' ),
			'printMethod'        => __( 'Print method', 'visuaro-product-designer-for-woocommerce' ),
			'palette'            => __( 'Palette', 'visuaro-product-designer-for-woocommerce' ),
			'gradient'           => __( 'Gradient', 'visuaro-product-designer-for-woocommerce' ),
			'linear'             => __( 'Linear', 'visuaro-product-designer-for-woocommerce' ),
			'radial'             => __( 'Radial', 'visuaro-product-designer-for-woocommerce' ),
			'angle'              => __( 'Angle', 'visuaro-product-designer-for-woocommerce' ),
			'addStop'            => __( 'Add colour', 'visuaro-product-designer-for-woocommerce' ),
			'remove'             => __( 'Remove', 'visuaro-product-designer-for-woocommerce' ),
			'shadow'             => __( 'Shadow', 'visuaro-product-designer-for-woocommerce' ),
			'glow'               => __( 'Glow', 'visuaro-product-designer-for-woocommerce' ),
			'lift'               => __( 'Lift', 'visuaro-product-designer-for-woocommerce' ),
			'blur'               => __( 'Blur', 'visuaro-product-designer-for-woocommerce' ),
			'offset'             => __( 'Offset', 'visuaro-product-designer-for-woocommerce' ),
			'blend'              => __( 'Blend mode', 'visuaro-product-designer-for-woocommerce' ),
			'crop'               => __( 'Crop', 'visuaro-product-designer-for-woocommerce' ),
			'left'               => __( 'Left', 'visuaro-product-designer-for-woocommerce' ),
			'right'              => __( 'Right', 'visuaro-product-designer-for-woocommerce' ),
			'top'                => __( 'Top', 'visuaro-product-designer-for-woocommerce' ),
			'bottom'             => __( 'Bottom', 'visuaro-product-designer-for-woocommerce' ),
			'reset'              => __( 'Reset', 'visuaro-product-designer-for-woocommerce' ),
			'mask'               => __( 'Shape mask', 'visuaro-product-designer-for-woocommerce' ),
			'corners'            => __( 'Rounded corners', 'visuaro-product-designer-for-woocommerce' ),
			'border'             => __( 'Border', 'visuaro-product-designer-for-woocommerce' ),
			'adjust'             => __( 'Adjustments', 'visuaro-product-designer-for-woocommerce' ),
			'brightness'         => __( 'Brightness', 'visuaro-product-designer-for-woocommerce' ),
			'contrast'           => __( 'Contrast', 'visuaro-product-designer-for-woocommerce' ),
			'saturation'         => __( 'Saturation', 'visuaro-product-designer-for-woocommerce' ),
			'hue'                => __( 'Hue', 'visuaro-product-designer-for-woocommerce' ),
			'grayscale'          => __( 'Black and white', 'visuaro-product-designer-for-woocommerce' ),
			'sepia'              => __( 'Sepia', 'visuaro-product-designer-for-woocommerce' ),
			'invert'             => __( 'Invert', 'visuaro-product-designer-for-woocommerce' ),
			'tint'               => __( 'Tint', 'visuaro-product-designer-for-woocommerce' ),
			'lockRatio'          => __( 'Keep proportions', 'visuaro-product-designer-for-woocommerce' ),
			'position'           => __( 'Position', 'visuaro-product-designer-for-woocommerce' ),
			'alignLeft'          => __( 'Align left', 'visuaro-product-designer-for-woocommerce' ),
			'alignRight'         => __( 'Align right', 'visuaro-product-designer-for-woocommerce' ),
			'alignTop'           => __( 'Align top', 'visuaro-product-designer-for-woocommerce' ),
			'alignBottom'        => __( 'Align bottom', 'visuaro-product-designer-for-woocommerce' ),
			'distributeH'        => __( 'Spread horizontally', 'visuaro-product-designer-for-woocommerce' ),
			'distributeV'        => __( 'Spread vertically', 'visuaro-product-designer-for-woocommerce' ),
			'alignSelection'     => __( 'Align selected layers', 'visuaro-product-designer-for-woocommerce' ),
			'alignToArea'        => __( 'Align to print area', 'visuaro-product-designer-for-woocommerce' ),
			'stickers'           => __( 'Stickers', 'visuaro-product-designer-for-woocommerce' ),
			'textStyles'         => __( 'Text styles', 'visuaro-product-designer-for-woocommerce' ),
			'smileys'            => __( 'Smileys', 'visuaro-product-designer-for-woocommerce' ),
			'hearts'             => __( 'Hearts and sparkle', 'visuaro-product-designer-for-woocommerce' ),
			'nature'             => __( 'Nature', 'visuaro-product-designer-for-woocommerce' ),
			'animals'            => __( 'Animals', 'visuaro-product-designer-for-woocommerce' ),
			'food'               => __( 'Food and drink', 'visuaro-product-designer-for-woocommerce' ),
			'fun'                => __( 'Fun', 'visuaro-product-designer-for-woocommerce' ),
			'stickersHint'       => __( 'Stickers are vector artwork, so they print sharp at any size.', 'visuaro-product-designer-for-woocommerce' ),
			'grid'               => __( 'Toggle grid (5 mm) and snapping', 'visuaro-product-designer-for-woocommerce' ),
			'poweredBy'          => __( 'Powered by Visuaro', 'visuaro-product-designer-for-woocommerce' ),
		);
	}
}
