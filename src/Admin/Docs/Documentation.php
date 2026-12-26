<?php
/**
 * Built in documentation.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Admin\Docs;

defined( 'ABSPATH' ) || exit;

/**
 * Topics shown under Visuaro, Help and docs. Each topic is a title and a
 * list of blocks: paragraphs (p), ordered steps (steps), bullet lists (list)
 * and definition lists (terms, label => explanation). The settings reference
 * is generated from SettingsSchema, so every option is documented.
 */
final class Documentation {

	/**
	 * @return list<array{id: string, title: string, blocks: list<array<string, mixed>>}>
	 */
	public static function topics(): array {
		$topics = array(
			array(
				'id'     => 'getting-started',
				'title'  => __( 'Getting started', 'visuaro-product-designer-for-woocommerce' ),
				'blocks' => array(
					array( 'p' => __( 'Visuaro adds a product designer to WooCommerce. Shoppers personalise a product in the browser, and when the order is paid you receive print ready files at the right size and resolution.', 'visuaro-product-designer-for-woocommerce' ) ),
					array(
						'steps' => array(
							__( 'Open Visuaro, Templates and click "New template from my photos". Pick the product type, upload a photo of each side (front, back...) and the colours shoppers may choose.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'In the template editor, drag the print area box onto the printable part of the photo and enter its real size (in the unit chosen under Settings, General). Save.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'Edit a WooCommerce product, open its Designer tab, tick "Enable designer" and choose the template.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'View the product: the Customize button opens the designer. Add text or an image and add it to the cart.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'When the order is paid, print files appear in Visuaro, Production queue and on the order item, and the store receives the "Print files ready" email.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'Review Visuaro, Settings: output formats, pricing, upload rules and fonts. Every option has a "Learn more" link to this page.', 'visuaro-product-designer-for-woocommerce' ),
						),
					),
					array( 'p' => __( 'To try the designer first, open Visuaro, Dashboard and click "Create sample products". It adds five private products with a photo, a price and the designer switched on. Only store staff can see them. Edit and publish the ones you like, or remove them all with one click; a sample you published stays.', 'visuaro-product-designer-for-woocommerce' ) ),
					array( 'p' => __( 'Bundled templates (t-shirt, hoodie, mug, tote, poster and more) can be installed from Visuaro, Status and tools, "Install bundled templates", if you want to try the designer before taking your own photos.', 'visuaro-product-designer-for-woocommerce' ) ),
				),
			),
			array(
				'id'     => 'templates',
				'title'  => __( 'Templates and print areas', 'visuaro-product-designer-for-woocommerce' ),
				'blocks' => array(
					array( 'p' => __( 'A template is the product as shoppers see it: one photo per view, the colours they may pick, and one or more print areas at their real size. Many products can share one template.', 'visuaro-product-designer-for-woocommerce' ) ),
					array(
						'terms' => array(
							__( 'Product type', 'visuaro-product-designer-for-woocommerce' )   => __( 'A starting point with sensible views and print areas (t-shirt front and back, mug wrap, phone case and more). Everything can be changed afterwards.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'Views', 'visuaro-product-designer-for-woocommerce' )          => __( 'Each side of the product (Front, Back, Sleeve...). Each view has its own photo and print areas. Add views with "+ Add view".', 'visuaro-product-designer-for-woocommerce' ),
							__( 'Product photo', 'visuaro-product-designer-for-woocommerce' )  => __( 'Any image type works (JPEG, PNG, WebP, AVIF, GIF, SVG). Use a sharp photo at least 1500 pixels wide on a plain background for the best recolouring.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'Colour mask', 'visuaro-product-designer-for-woocommerce' )    => __( 'Optional white silhouette of the product. Without it, the designer finds the product in the photo automatically when a shopper picks another colour. "Detect garment" builds the mask for you; check each colour on the product page afterwards.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'Shading and front overlays', 'visuaro-product-designer-for-woocommerce' ) => __( 'Optional images drawn over the design: shading makes artwork follow folds, a front overlay hides artwork under a pocket or a handle.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'Colours customers can choose', 'visuaro-product-designer-for-woocommerce' ) => __( 'Each colour has a name and a value. The product photo is recoloured live in the designer, keeping folds and shading.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'Print area', 'visuaro-product-designer-for-woocommerce' )     => __( 'The printable region. Drag the box on the photo, then enter the true width and height in the store\'s measurement unit (millimetres, centimetres or inches). The area keeps these proportions inside the box; when the box shape differs, a notice offers "Fit box to size".', 'visuaro-product-designer-for-woocommerce' ),
							__( 'Shape', 'visuaro-product-designer-for-woocommerce' )          => __( 'Rectangle, rounded, ellipse, polygon, curved band (for chest prints and mug wraps), free drawing or pasted SVG path. Artwork is clipped to the shape in the designer and in every print file.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'Bleed', 'visuaro-product-designer-for-woocommerce' )          => __( 'Extra artwork beyond the edge that is trimmed away, so cuts never show a white line. 2 to 3 mm is typical for printed paper; 0 for garments.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'Safe zone', 'visuaro-product-designer-for-woocommerce' )      => __( 'Distance from the edge that important text should keep. Shown as a dashed line and checked by the print check.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'Target DPI', 'visuaro-product-designer-for-woocommerce' )     => __( 'Resolution of raster print files for this area and the minimum the print check expects from images.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'Clipart', 'visuaro-product-designer-for-woocommerce' ) => __( 'Visuaro, Clipart holds the artwork shoppers add from the designer\'s Clipart panel. Upload many PNG, JPG, WebP or SVG files at once; every file is checked by its content, SVG files are cleaned of scripts and links, and metadata is removed. Give each item a name and a category, create, rename or delete categories, and move or remove items in bulk. Removing an item only takes it out of the library: designs and orders that already use it keep printing it. A starter pack of 30 original vector shapes and icons is installed once and can be removed item by item or brought back with Install starter clipart. In the designer, clipart is grouped by category with filters and a search box.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'Allowed print methods', 'visuaro-product-designer-for-woocommerce' ) => __( 'Optional. Limits which print methods may use this area; leave all unticked to allow any.', 'visuaro-product-designer-for-woocommerce' ),
						),
					),
				),
			),
			array(
				'id'     => 'product',
				'title'  => __( 'Product Designer tab', 'visuaro-product-designer-for-woocommerce' ),
				'blocks' => array(
					array( 'p' => __( 'Every WooCommerce product has a Designer tab in its Product data box. These options apply to that product only.', 'visuaro-product-designer-for-woocommerce' ) ),
					array(
						'terms' => array(
							__( 'Enable designer', 'visuaro-product-designer-for-woocommerce' ) => __( 'Shows the Customize button on this product, also on the shop page and in other product lists, where it leads to the designer instead of adding the product without a design. Change that under Settings, General, Shop page button.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'Mockup template', 'visuaro-product-designer-for-woocommerce' ) => __( 'The template with the product photos, colours and print areas. Choose "None" to give shoppers a blank print area of the size below.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'Print method', 'visuaro-product-designer-for-woocommerce' )    => __( 'How this product is printed. It sets the print check rules and output details; leave it on the default to use Settings, Print output.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'Button text', 'visuaro-product-designer-for-woocommerce' )     => __( 'Overrides the global button label for this product.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'Blank print area', 'visuaro-product-designer-for-woocommerce' ) => __( 'Size, bleed, safe zone and DPI used only when no template is selected (for example business cards or stickers).', 'visuaro-product-designer-for-woocommerce' ),
							__( 'Customer tools', 'visuaro-product-designer-for-woocommerce' )  => __( 'Which tools shoppers get: text, image uploads, shapes (including the pen and brush), clipart and stickers, and QR codes or barcodes. Tools you switch off are hidden in the designer, and a design that contains them is refused at the cart. "Require a design before adding to cart" stops the product being bought without a design.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'Max objects', 'visuaro-product-designer-for-woocommerce' )     => __( 'The most elements one view of a design may contain on this product. The designer stops adding more, and larger designs are refused at the cart.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'Pricing overrides', 'visuaro-product-designer-for-woocommerce' ) => __( 'Customisation charges for this product only. Leave a field blank to use the global value from Settings, Pricing.', 'visuaro-product-designer-for-woocommerce' ),
						),
					),
				),
			),
			array(
				'id'     => 'designer',
				'title'  => __( 'The designer', 'visuaro-product-designer-for-woocommerce' ),
				'blocks' => array(
					array( 'p' => __( 'Shoppers get a full design workspace that works with mouse, touch and keyboard on desktop, tablet and phone.', 'visuaro-product-designer-for-woocommerce' ) ),
					array(
						'list' => array(
							__( 'Text with fonts, sizes, weights, colours, outlines, shadows, letter spacing, alignment and curved text.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'Image uploads (any common type) with crop, filters, masks and borders, plus a resolution warning when an image is too small to print sharply.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'Shapes, a shape library, 66 vector stickers, your own clipart, QR codes and Code 128, EAN-13, UPC-A and Code 39 barcodes (the same in the preview and in print files). Layers a template marks as locked, not removable or not editable cannot be changed by customers.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'Layers with grouping, locking, hiding and reordering; undo and redo with full history; smart guides, rulers in millimetres, centimetres or inches, and snapping.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'Product colour picker, live price with the customisation charges, the print check panel and autosave.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'Saved designs under My account, editing from the cart, and templates (starter designs) shoppers can adapt.', 'visuaro-product-designer-for-woocommerce' ),
						),
					),
				),
			),
			array(
				'id'     => 'production',
				'title'  => __( 'Orders, print files and production', 'visuaro-product-designer-for-woocommerce' ),
				'blocks' => array(
					array(
						'steps' => array(
							__( 'When an order reaches a status listed in Settings, Print output (Processing and Completed by default), Visuaro makes the print files in the background.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'Files are listed in Visuaro, Production queue and in the Visuaro panel under each order item. Download links are signed and only work for staff who can view orders.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'The store receives the "Print files ready" email with secure links (WooCommerce, Settings, Emails, to change the recipient or switch it off).', 'visuaro-product-designer-for-woocommerce' ),
							__( 'Click Generate (or Regenerate) to make files by hand, for example for an on hold order, or tick several rows and click "Generate print files for selected".', 'visuaro-product-designer-for-woocommerce' ),
							__( 'Set each row\'s production status (Pending, Ready, In production, Completed, On hold, Cancelled) to track work. Changes are recorded in the audit log.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'Click "Export to CSV" to download the queue as a spreadsheet (order, date, customer, product, quantity, design, production status and print files). When a status filter is selected, only those rows are exported.', 'visuaro-product-designer-for-woocommerce' ),
						),
					),
					array( 'p' => __( 'Each file is made at the print area\'s true size: PDF with live text and embedded fonts, SVG for vector work and a transparent PNG at the target DPI. Direct to Film files are mirrored automatically.', 'visuaro-product-designer-for-woocommerce' ) ),
				),
			),
			array(
				'id'     => 'fonts',
				'title'  => __( 'Fonts', 'visuaro-product-designer-for-woocommerce' ),
				'blocks' => array(
					array(
						'terms' => array(
							__( 'Add Google Fonts', 'visuaro-product-designer-for-woocommerce' ) => __( 'Visuaro, Fonts: type family names (for example Montserrat, Pacifico), pick weights and click "Add fonts". The files are downloaded once and served from your site.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'Upload a font', 'visuaro-product-designer-for-woocommerce' )    => __( 'TTF, OTF and WOFF files work in the designer and in print files; WOFF2 works in the designer only (print files use the fallback font, so upload a TTF or OTF next to it). Bold text without an uploaded bold font prints in a bold fallback. Check that the font licence allows embedding in print files.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'System fonts', 'visuaro-product-designer-for-woocommerce' )     => __( 'Listed in Settings, Fonts. They use the shopper\'s own device fonts and print with a fallback unless you upload the same family.', 'visuaro-product-designer-for-woocommerce' ),
						),
					),
				),
			),
			array(
				'id'     => 'privacy',
				'title'  => __( 'Privacy, security and data', 'visuaro-product-designer-for-woocommerce' ),
				'blocks' => array(
					array(
						'list' => array(
							__( 'Designs, uploads and print files are stored in wp-content/uploads/visuaro-product-designer-for-woocommerce. Private files are never linked directly; they are served through signed, expiring links after a permission check.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'Uploads are identified by their content, size limited, rate limited and stripped of location metadata; SVG files are rebuilt from a strict allow list.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'Every admin action checks a nonce and a Visuaro capability; every database query uses prepared statements.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'Designs (also deleted and abandoned ones), their versions, uploaded and AI images and the audit log entries are included in WordPress personal data export and erasure (Tools, Export and Erase Personal Data). Images used by ordered designs are kept.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'On nginx the .htaccess file of the private folder is not read. Add "location ~* ^/wp-content/uploads/visuaro-product-designer-for-woocommerce(-pro)?(/sites/[0-9]+)?/private/ { deny all; return 404; }" to the server block, reload nginx and check that a private file URL answers 403 or 404.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'Behind a proxy or CDN, define VISUARO_TRUSTED_PROXIES (comma separated addresses or ranges) in wp-config.php so rate limits see the visitor\'s address. If you ever change the WordPress salts, define VISUARO_ENCRYPTION_KEY first so saved API keys stay readable; Status and tools tells you when they are not.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'Designer statistics are anonymous and stay in your database.', 'visuaro-product-designer-for-woocommerce' ),
						),
					),
				),
			),
			array(
				'id'     => 'external-services',
				'title'  => __( 'External services', 'visuaro-product-designer-for-woocommerce' ),
				'blocks' => array(
					array( 'p' => __( 'Visuaro works without any external service. One optional feature contacts a third party, and only when you use it:', 'visuaro-product-designer-for-woocommerce' ) ),
					array(
						'terms' => array(
							__( 'Google Fonts', 'visuaro-product-designer-for-woocommerce' ) => __( 'When you add Google Fonts (Visuaro, Fonts or Settings, Fonts), your server downloads the font files from fonts.googleapis.com and fonts.gstatic.com once. No visitor data is sent; visitors load the fonts from your site. Terms: https://developers.google.com/terms, privacy: https://policies.google.com/privacy.', 'visuaro-product-designer-for-woocommerce' ),
						),
					),
				),
			),
			array(
				'id'     => 'troubleshooting',
				'title'  => __( 'Troubleshooting', 'visuaro-product-designer-for-woocommerce' ),
				'blocks' => array(
					array(
						'terms' => array(
							__( 'The Customize button does not appear', 'visuaro-product-designer-for-woocommerce' ) => __( 'Tick "Enable designer" in the product\'s Designer tab and choose a template. Visuaro, Status and tools shows whether everything required is in place.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'No print files on an order', 'visuaro-product-designer-for-woocommerce' ) => __( 'Files are made when the order reaches a status listed in Settings, Print output. For other orders click Generate in Visuaro, Production queue.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'A row shows a memory note', 'visuaro-product-designer-for-woocommerce' ) => __( 'Very large print areas at high DPI need server memory. Raise WP_MAX_MEMORY_LIMIT (512M is comfortable) or lower the area\'s DPI, then click Generate.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'Text prints in a different font', 'visuaro-product-designer-for-woocommerce' ) => __( 'The font has no TrueType file on the server. Add it under Visuaro, Fonts (Google Fonts or upload a TTF with the same family name).', 'visuaro-product-designer-for-woocommerce' ),
							__( 'Uploads are rejected', 'visuaro-product-designer-for-woocommerce' ) => __( 'Check Settings, Uploads and privacy for the allowed types and size. Renamed files are refused on purpose because the type is read from the content.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'The print area does not sit where I drew it', 'visuaro-product-designer-for-woocommerce' ) => __( 'Check which template the product uses. In the template, use "Fit box to size" when the box shape differs from the print area\'s width and height, then save.', 'visuaro-product-designer-for-woocommerce' ),
							__( 'A cached page shows an old design', 'visuaro-product-designer-for-woocommerce' ) => __( 'Turn on Settings, Advanced, Page cache exclusions, or exclude URLs containing visuaro_ from your page cache.', 'visuaro-product-designer-for-woocommerce' ),
						),
					),
				),
			),
			array(
				'id'     => 'developers',
				'title'  => __( 'Developers', 'visuaro-product-designer-for-woocommerce' ),
				'blocks' => array(
					array( 'p' => __( 'Visuaro exposes actions and filters prefixed visuaro/ (for example visuaro/render/print_files_generated, visuaro/pricing/breakdown, visuaro/render/writers and visuaro/settings/sections), a REST API under visuaro/v1 and WP-CLI commands under "wp visuaro" (doctor, migrate, cache, template, render, purge).', 'visuaro-product-designer-for-woocommerce' ) ),
				),
			),
		);
		/**
		 * Filter the documentation topics. Add-ons append their own topics.
		 *
		 * @since 1.0.0
		 * @param list<array<string, mixed>> $topics Topics.
		 */
		return (array) apply_filters( 'visuaro/docs/topics', $topics );
	}
}
