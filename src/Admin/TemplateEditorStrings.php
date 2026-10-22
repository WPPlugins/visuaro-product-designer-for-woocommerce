<?php
/**
 * Template editor strings (print areas, views, photos and the new template wizard).
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Merged into the admin script strings (window.VisuaroAdmin.i18n). Keys match
 * the str() and fmt() calls in assets/admin/src/template; the English text
 * there is only the fallback.
 */
final class TemplateEditorStrings {

	/** @return array<string, string> */
	public static function strings(): array {
		// phpcs:disable WordPress.Arrays.MultipleStatementAlignment
		return array(
			'teRoleBase' => __( 'Product photo', 'visuaro-product-designer-for-woocommerce' ),
			'teRoleColorable' => __( 'Colour mask (optional; marks the garment to recolour)', 'visuaro-product-designer-for-woocommerce' ),
			'teRoleShadow' => __( 'Shading overlay (optional)', 'visuaro-product-designer-for-woocommerce' ),
			'teRoleOcclusion' => __( 'Overlay in front (optional)', 'visuaro-product-designer-for-woocommerce' ),
			'teTemplateName' => __( 'Template name', 'visuaro-product-designer-for-woocommerce' ),
			'teCategory' => __( 'Category (apparel/t-shirts)', 'visuaro-product-designer-for-woocommerce' ),
			'teDetailsSaved' => __( 'Template details saved.', 'visuaro-product-designer-for-woocommerce' ),
			'teColorways' => __( 'Colours customers can choose', 'visuaro-product-designer-for-woocommerce' ),
			'teRemoveColour' => __( 'Remove colour', 'visuaro-product-designer-for-woocommerce' ),
			'teAddColour' => __( '+ Colour', 'visuaro-product-designer-for-woocommerce' ),
			'teNewColour' => __( 'New colour', 'visuaro-product-designer-for-woocommerce' ),
			'teAddView' => __( '+ Add view', 'visuaro-product-designer-for-woocommerce' ),
			'teViewPrompt' => __( 'Name of the new view (for example Back, Left sleeve, Lid)', 'visuaro-product-designer-for-woocommerce' ),
			'teViewExists' => __( 'A view with that name exists.', 'visuaro-product-designer-for-woocommerce' ),
			'teRemoveView' => __( 'Remove this view', 'visuaro-product-designer-for-woocommerce' ),
			/* translators: %s: view id */
			'teRemoveViewConfirm' => __( 'Remove the "%s" view, its photo and its print areas?', 'visuaro-product-designer-for-woocommerce' ),
			'teReplace' => __( 'Replace', 'visuaro-product-designer-for-woocommerce' ),
			'teUpload' => __( 'Upload', 'visuaro-product-designer-for-woocommerce' ),
			'teImageSaved' => __( 'Image saved.', 'visuaro-product-designer-for-woocommerce' ),
			'teDetect' => __( 'Detect garment', 'visuaro-product-designer-for-woocommerce' ),
			'teDetectHint' => __( 'Builds the mask from the product photo, starting from the print area on the garment.', 'visuaro-product-designer-for-woocommerce' ),
			'teDetecting' => __( 'Detecting...', 'visuaro-product-designer-for-woocommerce' ),
			'teMaskSaved' => __( 'Garment mask saved. Check it on the product page with each colour.', 'visuaro-product-designer-for-woocommerce' ),
			'teNeedPhoto' => __( 'Upload the product photo for this view first.', 'visuaro-product-designer-for-woocommerce' ),
			'teNeedArea' => __( 'Add a print area on the garment first; detection starts from it.', 'visuaro-product-designer-for-woocommerce' ),
			'teNoGarment' => __( 'No garment found around the print area. Move the area onto the garment or upload a mask.', 'visuaro-product-designer-for-woocommerce' ),
			'teEncodeFailed' => __( 'Could not encode the mask.', 'visuaro-product-designer-for-woocommerce' ),
			'teFit' => __( 'Fit', 'visuaro-product-designer-for-woocommerce' ),
			'teStageHint' => __( 'Drag the box to place the area. Corners resize at the real aspect ratio, hold Shift to change the size in mm. The handle above rotates.', 'visuaro-product-designer-for-woocommerce' ),
			'teKindRect' => __( 'Rectangle', 'visuaro-product-designer-for-woocommerce' ),
			'teKindRectHint' => __( 'Classic box', 'visuaro-product-designer-for-woocommerce' ),
			'teKindRounded' => __( 'Rounded', 'visuaro-product-designer-for-woocommerce' ),
			'teKindRoundedHint' => __( 'Rounded corners', 'visuaro-product-designer-for-woocommerce' ),
			'teKindEllipse' => __( 'Ellipse', 'visuaro-product-designer-for-woocommerce' ),
			'teKindEllipseHint' => __( 'Oval or circle', 'visuaro-product-designer-for-woocommerce' ),
			'teKindPolygon' => __( 'Polygon', 'visuaro-product-designer-for-woocommerce' ),
			'teKindPolygonHint' => __( 'Hexagon, octagon...', 'visuaro-product-designer-for-woocommerce' ),
			'teKindArc' => __( 'Curved band', 'visuaro-product-designer-for-woocommerce' ),
			'teKindArcHint' => __( 'Arched chest or mug wrap', 'visuaro-product-designer-for-woocommerce' ),
			'teKindPen' => __( 'Draw', 'visuaro-product-designer-for-woocommerce' ),
			'teKindPenHint' => __( 'Click points on the photo', 'visuaro-product-designer-for-woocommerce' ),
			'teKindSvg' => __( 'SVG path', 'visuaro-product-designer-for-woocommerce' ),
			'teKindSvgHint' => __( 'Paste path data', 'visuaro-product-designer-for-woocommerce' ),
			/* translators: %d: print area number */
			'teAreaNumbered' => __( 'Print area %d', 'visuaro-product-designer-for-woocommerce' ),
			'teArea' => __( 'Print area', 'visuaro-product-designer-for-woocommerce' ),
			'tePrintAreas' => __( 'Print areas', 'visuaro-product-designer-for-woocommerce' ),
			'teSaveAreas' => __( 'Save print areas', 'visuaro-product-designer-for-woocommerce' ),
			'teSaving' => __( 'Saving...', 'visuaro-product-designer-for-woocommerce' ),
			'teAreasSaved' => __( 'Saved. Customers see the new areas immediately.', 'visuaro-product-designer-for-woocommerce' ),
			'teSaveFailed' => __( 'Could not save.', 'visuaro-product-designer-for-woocommerce' ),
			'teName' => __( 'Name', 'visuaro-product-designer-for-woocommerce' ),
			'teWidth' => __( 'Width', 'visuaro-product-designer-for-woocommerce' ),
			'teHeight' => __( 'Height', 'visuaro-product-designer-for-woocommerce' ),
			'teBleed' => __( 'Bleed', 'visuaro-product-designer-for-woocommerce' ),
			'teSafe' => __( 'Safe zone', 'visuaro-product-designer-for-woocommerce' ),
			'teDpi' => __( 'Target DPI', 'visuaro-product-designer-for-woocommerce' ),
			'teRotation' => __( 'Rotation', 'visuaro-product-designer-for-woocommerce' ),
			'teDeg' => __( 'deg', 'visuaro-product-designer-for-woocommerce' ),
			/* translators: 1: width, 2: height, 3: unit abbreviation (mm, cm or in) */
			'teBoxMismatchUnit' => __( 'The box on the photo is not shaped like %1$s x %2$s %3$s, so the print area is shown centred inside it (as customers see it).', 'visuaro-product-designer-for-woocommerce' ),
			'unitMm' => _x( 'mm', 'millimetres, unit abbreviation', 'visuaro-product-designer-for-woocommerce' ),
			'unitCm' => _x( 'cm', 'centimetres, unit abbreviation', 'visuaro-product-designer-for-woocommerce' ),
			'unitIn' => _x( 'in', 'inches, unit abbreviation', 'visuaro-product-designer-for-woocommerce' ),
			'teFitBox' => __( 'Fit box to size', 'visuaro-product-designer-for-woocommerce' ),
			'teShape' => __( 'Shape', 'visuaro-product-designer-for-woocommerce' ),
			'teCornerRadius' => __( 'Corner radius', 'visuaro-product-designer-for-woocommerce' ),
			'teSides' => __( 'Sides', 'visuaro-product-designer-for-woocommerce' ),
			'teCurve' => __( 'Curve', 'visuaro-product-designer-for-woocommerce' ),
			'teFinishDrawing' => __( 'Finish drawing', 'visuaro-product-designer-for-woocommerce' ),
			'teAddPoints' => __( 'Add points', 'visuaro-product-designer-for-woocommerce' ),
			'teSmooth' => __( 'Smooth curve', 'visuaro-product-designer-for-woocommerce' ),
			'teClearPoints' => __( 'Clear points', 'visuaro-product-designer-for-woocommerce' ),
			/* translators: %d: number of points */
			'tePointsHint' => __( '%d points. Click the photo to add, drag to move, double click to finish.', 'visuaro-product-designer-for-woocommerce' ),
			'teSvgPath' => __( 'SVG path data (M, L, C, Q, Z)', 'visuaro-product-designer-for-woocommerce' ),
			'teMethods' => __( 'Allowed print methods (none selected = all)', 'visuaro-product-designer-for-woocommerce' ),
			'teDuplicate' => __( 'Duplicate', 'visuaro-product-designer-for-woocommerce' ),
			/* translators: %s: print area name */
			'teCopyOf' => __( '%s copy', 'visuaro-product-designer-for-woocommerce' ),
			'teCopyTo' => __( 'Copy to view...', 'visuaro-product-designer-for-woocommerce' ),
			/* translators: 1: screen pixels per centimetre, 2: width in mm, 3: height in mm, 4: DPI, 5: width in pixels, 6: height in pixels */
			'teRuler' => __( '1 cm = %1$s px on screen. Area %2$s x %3$s mm at %4$s dpi = %5$s x %6$s px', 'visuaro-product-designer-for-woocommerce' ),
			'teViewName' => __( 'View name', 'visuaro-product-designer-for-woocommerce' ),
			'teWizPhoto' => __( 'Product photo (any image: JPG, PNG, WebP, AVIF, GIF, SVG and more)', 'visuaro-product-designer-for-woocommerce' ),
			'teWizMask' => __( 'Optional colour mask (white silhouette image or SVG)', 'visuaro-product-designer-for-woocommerce' ),
			'teWizAddView' => __( '+ Add another view', 'visuaro-product-designer-for-woocommerce' ),
			'teWizViewPrompt' => __( 'View name (Back, Sleeve, Lid...)', 'visuaro-product-designer-for-woocommerce' ),
			'teColour' => __( 'Colour', 'visuaro-product-designer-for-woocommerce' ),
			'teTemplate' => __( 'Template', 'visuaro-product-designer-for-woocommerce' ),
			'teWizCreating' => __( 'Creating template and uploading photos...', 'visuaro-product-designer-for-woocommerce' ),
			'teWizCreated' => __( 'Created. Opening the area editor...', 'visuaro-product-designer-for-woocommerce' ),
		);
		// phpcs:enable
	}
}
