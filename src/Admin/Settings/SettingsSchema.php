<?php
/**
 * Declarative description of every setting.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Admin\Settings;

use Visuaro\ProductDesigner\Domain\PrintMethod\PrintMethod;

defined( 'ABSPATH' ) || exit;

/**
 * One list drives the settings screen, sanitising and the built in
 * documentation, so every option is explained in the same words everywhere.
 *
 * Field keys: key, type, label, description (one line under the control),
 * help (the full explanation in Visuaro, Help and docs), options, min, max,
 * step, suffix, placeholder, keep_extra (multicheck: keep stored choices that are
 * not offered, for example Pro formats while Pro is inactive).
 *
 * Types: text, textarea, number, money, checkbox, select, multicheck, color,
 * list (comma separated), secret (stored encrypted, never shown again) and
 * custom (rendered and sanitised by the extension that added it).
 */
final class SettingsSchema {

	/**
	 * @return list<array{id: string, title: string, intro: string, fields: list<array<string, mixed>>}>
	 */
	public static function sections(): array {
		$sections = array(
			array(
				'id'     => 'general',
				'title'  => __( 'General', 'visuaro-product-designer-for-woocommerce' ),
				'intro'  => __( 'How the designer appears on product pages and how designs are kept.', 'visuaro-product-designer-for-woocommerce' ),
				'fields' => array(
					array(
						'key'         => 'button_text',
						'type'        => 'text',
						'label'       => __( 'Button text', 'visuaro-product-designer-for-woocommerce' ),
						'description' => __( 'Label of the button that opens the designer on a product page.', 'visuaro-product-designer-for-woocommerce' ),
						'help'        => __( 'Shown on every product that has the designer switched on. A product can use its own label in its Designer tab; leave that empty to use this one. Keep it short and active, for example "Customize" or "Design yours".', 'visuaro-product-designer-for-woocommerce' ),
					),
					array(
						'key'         => 'button_position',
						'type'        => 'select',
						'label'       => __( 'Button position', 'visuaro-product-designer-for-woocommerce' ),
						'description' => __( 'Where the button sits on the product page.', 'visuaro-product-designer-for-woocommerce' ),
						'help'        => __( 'Before add to cart puts the designer first, which suits products that must be personalised. After add to cart suits products that can also be bought plain.', 'visuaro-product-designer-for-woocommerce' ),
						'options'     => array(
							'before_add_to_cart' => __( 'Before add to cart', 'visuaro-product-designer-for-woocommerce' ),
							'after_add_to_cart'  => __( 'After add to cart', 'visuaro-product-designer-for-woocommerce' ),
						),
					),
					array(
						'key'         => 'shop_button',
						'type'        => 'select',
						'label'       => __( 'Shop page button', 'visuaro-product-designer-for-woocommerce' ),
						'description' => __( 'What the button of designer products does on the shop page and in other product lists.', 'visuaro-product-designer-for-woocommerce' ),
						'help'        => __( 'Open the designer shows your button text and takes shoppers straight to the designer, or to the product page first when the product has options such as a size. Add to cart keeps the usual WooCommerce button, for products that are often bought plain. Products that require a design always open the designer.', 'visuaro-product-designer-for-woocommerce' ),
						'options'     => array(
							'customize' => __( 'Open the designer', 'visuaro-product-designer-for-woocommerce' ),
							'default'   => __( 'Add to cart', 'visuaro-product-designer-for-woocommerce' ),
						),
					),
					array(
						'key'         => 'editor_mode',
						'type'        => 'select',
						'label'       => __( 'Editor mode', 'visuaro-product-designer-for-woocommerce' ),
						'description' => __( 'How the designer opens.', 'visuaro-product-designer-for-woocommerce' ),
						'help'        => __( 'Modal overlay opens the designer above the product page and is the best default. Full page opens a dedicated page with a strict Content Security Policy, useful when a theme or other plugin styles clash with the designer. Inline embeds the designer in the product page itself.', 'visuaro-product-designer-for-woocommerce' ),
						'options'     => array(
							'modal'    => __( 'Modal overlay', 'visuaro-product-designer-for-woocommerce' ),
							'fullpage' => __( 'Full page (strict CSP)', 'visuaro-product-designer-for-woocommerce' ),
							'inline'   => __( 'Inline on the product page', 'visuaro-product-designer-for-woocommerce' ),
						),
					),
					array(
						'key'         => 'theme',
						'type'        => 'select',
						'label'       => __( 'Editor theme', 'visuaro-product-designer-for-woocommerce' ),
						'description' => __( 'Colour scheme of the designer.', 'visuaro-product-designer-for-woocommerce' ),
						'help'        => __( 'Dark puts the focus on the product and the artwork, like professional design tools. Light matches bright store themes. Follow device uses the shopper\'s system setting.', 'visuaro-product-designer-for-woocommerce' ),
						'options'     => array(
							'dark'  => __( 'Dark', 'visuaro-product-designer-for-woocommerce' ),
							'light' => __( 'Light', 'visuaro-product-designer-for-woocommerce' ),
							'auto'  => __( 'Follow device', 'visuaro-product-designer-for-woocommerce' ),
						),
					),
					array(
						'key'         => 'measurement_unit',
						'type'        => 'select',
						'label'       => __( 'Measurement unit', 'visuaro-product-designer-for-woocommerce' ),
						'description' => __( 'Unit for sizes in the designer, the Designer tab and the template editor.', 'visuaro-product-designer-for-woocommerce' ),
						'help'        => __( 'Customers see print area sizes, rulers and object sizes in this unit, and you enter print area sizes in it. Sizes are stored exactly, so you can switch at any time without changing products, templates, designs or print files. Prices per square centimetre stay per square centimetre.', 'visuaro-product-designer-for-woocommerce' ),
						'options'     => array(
							'mm' => __( 'Millimetres (mm)', 'visuaro-product-designer-for-woocommerce' ),
							'cm' => __( 'Centimetres (cm)', 'visuaro-product-designer-for-woocommerce' ),
							'in' => __( 'Inches (in)', 'visuaro-product-designer-for-woocommerce' ),
						),
					),
					array(
						'key'         => 'editor_start',
						'type'        => 'select',
						'label'       => __( 'Designer opens with', 'visuaro-product-designer-for-woocommerce' ),
						'description' => __( 'What customers see first when they open the designer on a blank design.', 'visuaro-product-designer-for-woocommerce' ),
						'help'        => __( 'The start card offers four ways to begin: add text, upload an image, pick a template or add a shape. Choose Templates panel to open the list of templates straight away, which suits stores that sell mostly ready-made layouts. A design that already has content always opens as it is.', 'visuaro-product-designer-for-woocommerce' ),
						'options'     => array(
							'start'     => __( 'Start card', 'visuaro-product-designer-for-woocommerce' ),
							'templates' => __( 'Templates panel', 'visuaro-product-designer-for-woocommerce' ),
						),
					),
					array(
						'key'         => 'editor_layout',
						'type'        => 'select',
						'label'       => __( 'Customer layout', 'visuaro-product-designer-for-woocommerce' ),
						'description' => __( 'The full design studio, or a simple layout for personalising ready-made designs.', 'visuaro-product-designer-for-woocommerce' ),
						'help'        => __( 'The simple layout shows the design, a Personalise panel with its text fields and photo frames, and buttons for text, uploads and the other tools the product allows. Menus, rulers, the tool palette and the options bar are hidden. It suits cards, gifts and other products sold with a ready-made design. Each product can override this in its Designer tab. Store staff editing a ready-made design always get the full studio.', 'visuaro-product-designer-for-woocommerce' ),
						'options'     => array(
							'studio' => __( 'Full studio', 'visuaro-product-designer-for-woocommerce' ),
							'simple' => __( 'Simple', 'visuaro-product-designer-for-woocommerce' ),
						),
					),
					array(
						'key'         => 'starter_layouts',
						'type'        => 'checkbox',
						'label'       => __( 'Built-in layouts', 'visuaro-product-designer-for-woocommerce' ),
						'description' => __( 'Show the example layouts included with Visuaro (such as Good vibes and Adventure club) in the Templates panel.', 'visuaro-product-designer-for-woocommerce' ),
						'help'        => __( 'Turn this off to offer only your own ready-made designs, which you create with Visuaro Pro. When there is nothing to offer, the Templates panel and its buttons are hidden.', 'visuaro-product-designer-for-woocommerce' ),
					),
					array(
						'key'         => 'realistic_print',
						'type'        => 'checkbox',
						'label'       => __( 'Realistic print', 'visuaro-product-designer-for-woocommerce' ),
						'description' => __( 'Let the folds, light and shade of the product photo show through the design in the designer and in previews.', 'visuaro-product-designer-for-woocommerce' ),
						'help'        => __( 'Works with product photos; drawn mockups look the same either way. Print files are never affected: they always contain the flat design in its exact colours. Turn this off when customers should see flat colours on the photo as well.', 'visuaro-product-designer-for-woocommerce' ),
					),
					array(
						'key'         => 'primary_color',
						'type'        => 'color',
						'label'       => __( 'Accent colour', 'visuaro-product-designer-for-woocommerce' ),
						'description' => __( 'Buttons, selection handles and highlights in the designer.', 'visuaro-product-designer-for-woocommerce' ),
						'help'        => __( 'Use your brand colour. The designer keeps text on this colour readable automatically.', 'visuaro-product-designer-for-woocommerce' ),
					),
					array(
						'key'         => 'allow_guest_designs',
						'type'        => 'checkbox',
						'label'       => __( 'Guest designs', 'visuaro-product-designer-for-woocommerce' ),
						'description' => __( 'Let shoppers who are not logged in design and order.', 'visuaro-product-designer-for-woocommerce' ),
						'help'        => __( 'Guests get a private, signed cookie that identifies their designs. When they log in or register, their designs move to the account. Turn this off to ask shoppers to log in before they can save.', 'visuaro-product-designer-for-woocommerce' ),
					),
					array(
						'key'         => 'autosave_seconds',
						'type'        => 'number',
						'label'       => __( 'Autosave', 'visuaro-product-designer-for-woocommerce' ),
						'description' => __( 'Seconds of inactivity before the design is saved as a draft (0 turns autosave off).', 'visuaro-product-designer-for-woocommerce' ),
						'help'        => __( 'Autosave protects shoppers from losing work. Drafts appear under My account, Saved designs. Ten seconds is a good balance between safety and server load.', 'visuaro-product-designer-for-woocommerce' ),
						'min'         => 0,
						'max'         => 600,
						'suffix'      => __( 'seconds', 'visuaro-product-designer-for-woocommerce' ),
					),
					array(
						'key'         => 'versions_to_keep',
						'type'        => 'number',
						'label'       => __( 'Versions per design', 'visuaro-product-designer-for-woocommerce' ),
						'description' => __( 'How many saved versions of each design are kept.', 'visuaro-product-designer-for-woocommerce' ),
						'help'        => __( 'Older versions are removed automatically, except versions that belong to an order, which are never deleted. At least three are always kept.', 'visuaro-product-designer-for-woocommerce' ),
						'min'         => 3,
						'max'         => 500,
					),
					array(
						'key'         => 'show_branding',
						'type'        => 'checkbox',
						'label'       => __( 'Branding', 'visuaro-product-designer-for-woocommerce' ),
						'description' => __( 'Show a small "Powered by Visuaro" note in the designer footer.', 'visuaro-product-designer-for-woocommerce' ),
						'help'        => __( 'Off by default. When you turn it on, the note links to propluginslab.io. It has no effect on any feature.', 'visuaro-product-designer-for-woocommerce' ),
					),
					array(
						'key'         => 'analytics_enabled',
						'type'        => 'checkbox',
						'label'       => __( 'Designer statistics', 'visuaro-product-designer-for-woocommerce' ),
						'description' => __( 'Count designer opens, saves and add to cart events on this site.', 'visuaro-product-designer-for-woocommerce' ),
						'help'        => __( 'Feeds the Dashboard funnel. Events are stored in your own database with a hashed, anonymous session id; nothing is sent anywhere and no personal data is kept.', 'visuaro-product-designer-for-woocommerce' ),
					),
				),
			),
			array(
				'id'     => 'output',
				'title'  => __( 'Print output', 'visuaro-product-designer-for-woocommerce' ),
				'intro'  => __( 'Which print files are made for each order and when.', 'visuaro-product-designer-for-woocommerce' ),
				'fields' => array(
					array(
						'key'         => 'default_dpi',
						'type'        => 'number',
						'label'       => __( 'Default DPI', 'visuaro-product-designer-for-woocommerce' ),
						'description' => __( 'Resolution of new print areas and of products that leave Target DPI empty.', 'visuaro-product-designer-for-woocommerce' ),
						'help'        => __( 'Dots per inch of raster print files and the target used by the print check. 300 suits most printing; large format work often uses 150. Each print area can override it in the template editor.', 'visuaro-product-designer-for-woocommerce' ),
						'min'         => 36,
						'max'         => 2400,
						'suffix'      => __( 'DPI', 'visuaro-product-designer-for-woocommerce' ),
					),
					array(
						'key'         => 'default_print_method',
						'type'        => 'select',
						'label'       => __( 'Default print method', 'visuaro-product-designer-for-woocommerce' ),
						'description' => __( 'Used by products whose Designer tab is set to "Store default".', 'visuaro-product-designer-for-woocommerce' ),
						'help'        => __( 'The print method sets the print check rules (minimum resolution, smallest readable text, thinnest printable line, colour limits) and whether files are mirrored. Direct to Garment and Direct to Film produce a transparent PNG at the print resolution; Direct to Film is mirrored for transfer.', 'visuaro-product-designer-for-woocommerce' ),
						'options'     => self::printMethods(),
					),
					array(
						'key'         => 'print_file_formats',
						'type'        => 'multicheck',
						'label'       => __( 'Print file formats', 'visuaro-product-designer-for-woocommerce' ),
						'description' => __( 'Files made for every printed view of an order.', 'visuaro-product-designer-for-woocommerce' ),
						'help'        => __( 'PDF keeps vector shapes and live text with the fonts embedded, which printers prefer. SVG is a vector file for cutters, lasers and design tools. PNG is a transparent raster image at the print resolution for DTF, DTG and sublimation. Files appear as download buttons in Visuaro, Production queue and on the order item.', 'visuaro-product-designer-for-woocommerce' ),
						'options'     => self::formatLabels(),
						// Formats offered only by an extension (for example Pro) stay selected while it is inactive.
						'keep_extra'  => true,
					),
					array(
						'key'         => 'generate_on_status',
						'type'        => 'multicheck',
						'label'       => __( 'Generate when the order becomes', 'visuaro-product-designer-for-woocommerce' ),
						'description' => __( 'Order statuses that start print file generation.', 'visuaro-product-designer-for-woocommerce' ),
						'help'        => __( 'Files are made in the background once an order reaches one of these statuses, normally when it is paid (Processing). On hold orders, such as bank transfers, wait until you mark them paid. You can always generate files by hand with the Generate button in the production queue.', 'visuaro-product-designer-for-woocommerce' ),
						'options'     => self::orderStatuses(),
					),
					array(
						'key'         => 'require_preflight_pass',
						'type'        => 'checkbox',
						'label'       => __( 'Print check', 'visuaro-product-designer-for-woocommerce' ),
						'description' => __( 'Block add to cart while a design has blocking print problems.', 'visuaro-product-designer-for-woocommerce' ),
						'help'        => __( 'The print check flags images too low in resolution, artwork outside the printable area, missing images and text too small to print. Blocking problems stop the order until fixed; warnings only inform. Turn this off to let shoppers order anyway.', 'visuaro-product-designer-for-woocommerce' ),
					),
					array(
						'key'         => 'attach_print_files_email',
						'type'        => 'checkbox',
						'label'       => __( 'Attach files to the "Print files ready" email', 'visuaro-product-designer-for-woocommerce' ),
						'description' => __( 'Attach the files instead of secure download links.', 'visuaro-product-designer-for-woocommerce' ),
						'help'        => __( 'When print files for an order are ready, the store receives the "Print files ready" email (WooCommerce, Settings, Emails). It contains secure download links valid for seven days. Tick this to attach the files as well; large files may exceed your mail server\'s attachment limit.', 'visuaro-product-designer-for-woocommerce' ),
					),
				),
			),
			array(
				'id'     => 'pricing',
				'title'  => __( 'Pricing', 'visuaro-product-designer-for-woocommerce' ),
				'intro'  => __( 'Customisation charges added to the product price. A product can set its own values in its Designer tab.', 'visuaro-product-designer-for-woocommerce' ),
				'fields' => self::pricingFields(),
			),
			array(
				'id'     => 'uploads',
				'title'  => __( 'Uploads and privacy', 'visuaro-product-designer-for-woocommerce' ),
				'intro'  => __( 'What shoppers may upload and how long data is kept.', 'visuaro-product-designer-for-woocommerce' ),
				'fields' => array(
					array(
						'key'         => 'max_upload_mb',
						'type'        => 'number',
						'label'       => __( 'Maximum upload size', 'visuaro-product-designer-for-woocommerce' ),
						'description' => __( 'Largest image a shopper may upload.', 'visuaro-product-designer-for-woocommerce' ),
						'help'        => __( 'The server limit also applies; it is shown on the System status screen. Print quality depends on pixel size, not file size, so 20 MB is plenty for most photos.', 'visuaro-product-designer-for-woocommerce' ),
						'min'         => 1,
						'max'         => 512,
						'suffix'      => 'MB',
					),
					array(
						'key'         => 'max_uploads_per_hour',
						'type'        => 'number',
						'label'       => __( 'Uploads per hour', 'visuaro-product-designer-for-woocommerce' ),
						'description' => __( 'Per visitor, to stop abuse.', 'visuaro-product-designer-for-woocommerce' ),
						'help'        => __( 'Counted per logged in user, or per guest session and IP address. Shoppers who reach the limit see a friendly message and can continue an hour later.', 'visuaro-product-designer-for-woocommerce' ),
						'min'         => 1,
						'max'         => 10000,
					),
					array(
						'key'         => 'allowed_upload_types',
						'type'        => 'multicheck',
						'label'       => __( 'Allowed image types', 'visuaro-product-designer-for-woocommerce' ),
						'description' => __( 'Types are checked by file content, never by name.', 'visuaro-product-designer-for-woocommerce' ),
						'help'        => __( 'Every file is inspected byte by byte; a renamed file is rejected. SVG files are rebuilt from a strict allow list, so scripts and external links never survive. Formats this server cannot read are converted to PNG in the shopper\'s browser before upload.', 'visuaro-product-designer-for-woocommerce' ),
						'options'     => array(
							'jpeg' => 'JPEG',
							'png'  => 'PNG',
							'webp' => 'WebP',
							'svg'  => 'SVG',
							'gif'  => 'GIF',
							'avif' => 'AVIF',
							'tif'  => 'TIFF',
							'heic' => 'HEIC',
						),
					),
					array(
						'key'         => 'strip_metadata',
						'type'        => 'checkbox',
						'label'       => __( 'Remove photo metadata', 'visuaro-product-designer-for-woocommerce' ),
						'description' => __( 'Strip EXIF, GPS location, XMP and IPTC data from uploads.', 'visuaro-product-designer-for-woocommerce' ),
						'help'        => __( 'Phone photos often carry the location where they were taken. Removing it protects shoppers and never changes the image itself.', 'visuaro-product-designer-for-woocommerce' ),
					),
					array(
						'key'         => 'keep_icc',
						'type'        => 'checkbox',
						'label'       => __( 'Keep colour profiles', 'visuaro-product-designer-for-woocommerce' ),
						'description' => __( 'Keep the embedded ICC colour profile when metadata is removed.', 'visuaro-product-designer-for-woocommerce' ),
						'help'        => __( 'The colour profile tells printers how the colours were meant to look. Keep it on unless your print shop asks otherwise.', 'visuaro-product-designer-for-woocommerce' ),
					),
					array(
						'key'         => 'abandoned_days',
						'type'        => 'number',
						'label'       => __( 'Abandoned drafts', 'visuaro-product-designer-for-woocommerce' ),
						'description' => __( 'Days after which unsaved drafts are cleaned up.', 'visuaro-product-designer-for-woocommerce' ),
						'help'        => __( 'Drafts that were never saved by name, added to the cart or ordered are removed with their uploads after this many days. Ordered designs are never removed.', 'visuaro-product-designer-for-woocommerce' ),
						'min'         => 1,
						'max'         => 3650,
						'suffix'      => __( 'days', 'visuaro-product-designer-for-woocommerce' ),
					),
					array(
						'key'         => 'audit_retention_days',
						'type'        => 'number',
						'label'       => __( 'Audit log', 'visuaro-product-designer-for-woocommerce' ),
						'description' => __( 'Days to keep the audit log of admin changes.', 'visuaro-product-designer-for-woocommerce' ),
						'help'        => __( 'The audit log records who changed settings, templates and production statuses, shown on the System status screen.', 'visuaro-product-designer-for-woocommerce' ),
						'min'         => 7,
						'max'         => 3650,
						'suffix'      => __( 'days', 'visuaro-product-designer-for-woocommerce' ),
					),
				),
			),
			array(
				'id'     => 'fonts',
				'title'  => __( 'Fonts', 'visuaro-product-designer-for-woocommerce' ),
				'intro'  => __( 'Fonts offered in the designer. Upload or add Google Fonts under Visuaro, Fonts.', 'visuaro-product-designer-for-woocommerce' ),
				'fields' => array(
					array(
						'key'         => 'system_fonts',
						'type'        => 'list',
						'label'       => __( 'System fonts', 'visuaro-product-designer-for-woocommerce' ),
						'description' => __( 'Comma separated. Shown using the shopper\'s device fonts.', 'visuaro-product-designer-for-woocommerce' ),
						'help'        => __( 'System fonts cost nothing to load but can look slightly different on each device, and print files use a fallback unless you upload the same font as a TrueType file under Visuaro, Fonts.', 'visuaro-product-designer-for-woocommerce' ),
					),
					array(
						'key'         => 'google_fonts',
						'type'        => 'text',
						'label'       => __( 'Google Fonts', 'visuaro-product-designer-for-woocommerce' ),
						'description' => __( 'Comma separated families, downloaded to your site when you save.', 'visuaro-product-designer-for-woocommerce' ),
						'help'        => __( 'Each family is downloaded once from Google Fonts and then served from your own site, so visitors never contact Google and print files embed the exact typeface. Google Fonts are open source (SIL Open Font License) and may be used on printed products.', 'visuaro-product-designer-for-woocommerce' ),
						'placeholder' => 'Montserrat, Pacifico',
					),
				),
			),
			array(
				'id'     => 'advanced',
				'title'  => __( 'Advanced', 'visuaro-product-designer-for-woocommerce' ),
				'intro'  => __( 'Performance, caching, access and removal.', 'visuaro-product-designer-for-woocommerce' ),
				'fields' => array(
					array(
						'key'         => 'renderer_backend',
						'type'        => 'select',
						'label'       => __( 'Canvas renderer', 'visuaro-product-designer-for-woocommerce' ),
						'description' => __( 'Drawing engine used by the designer.', 'visuaro-product-designer-for-woocommerce' ),
						'help'        => __( 'Automatic picks WebGPU or WebGL2 where the browser supports them and falls back to Canvas 2D. Choose Canvas 2D only if a shopper\'s graphics driver shows glitches. Print files are never affected.', 'visuaro-product-designer-for-woocommerce' ),
						'options'     => array(
							'auto'     => __( 'Automatic', 'visuaro-product-designer-for-woocommerce' ),
							'webgpu'   => 'WebGPU',
							'webgl2'   => 'WebGL2',
							'canvas2d' => __( 'Canvas 2D only', 'visuaro-product-designer-for-woocommerce' ),
						),
					),
					array(
						'key'         => 'cache_exclusions',
						'type'        => 'checkbox',
						'label'       => __( 'Page cache exclusions', 'visuaro-product-designer-for-woocommerce' ),
						'description' => __( 'Keep personal designer pages out of page caches.', 'visuaro-product-designer-for-woocommerce' ),
						'help'        => __( 'Registers exclusions with WP Rocket, LiteSpeed Cache, W3 Total Cache and WP Super Cache, and sends "do not cache" signals to other caches, so one shopper never sees another shopper\'s design.', 'visuaro-product-designer-for-woocommerce' ),
					),
					array(
						'key'         => 'admin_ip_allowlist',
						'type'        => 'text',
						'label'       => __( 'Admin IP allow list', 'visuaro-product-designer-for-woocommerce' ),
						'description' => __( 'Comma separated IP addresses or ranges allowed to open Visuaro admin screens. Empty allows all.', 'visuaro-product-designer-for-woocommerce' ),
						'help'        => __( 'An extra lock for stores with a fixed office address. Accepts single addresses (203.0.113.5) and CIDR ranges (198.51.100.0/24). Make sure your own address is included before saving.', 'visuaro-product-designer-for-woocommerce' ),
						'placeholder' => '203.0.113.5, 198.51.100.0/24',
					),
					array(
						'key'         => 'remove_data_on_uninstall',
						'type'        => 'checkbox',
						'label'       => __( 'Remove data on uninstall', 'visuaro-product-designer-for-woocommerce' ),
						'description' => __( 'Delete all Visuaro tables, settings and files when the plugin is deleted.', 'visuaro-product-designer-for-woocommerce' ),
						'help'        => __( 'Off by default so a reinstall keeps everything. When ticked, deleting the plugin from the Plugins screen removes designs, templates, uploads and print files permanently. Data is always kept while the other Visuaro edition is still installed.', 'visuaro-product-designer-for-woocommerce' ),
					),
				),
			),
		);
		/**
		 * Filter the settings sections and fields. Add-ons append sections or
		 * fields; every field is rendered, sanitised and documented automatically.
		 *
		 * @since 1.0.0
		 * @param list<array<string, mixed>> $sections Sections.
		 */
		return (array) apply_filters( 'visuaro/settings/sections', $sections );
	}

	/**
	 * Every field keyed by setting key.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function fields(): array {
		$out = array();
		foreach ( self::sections() as $section ) {
			foreach ( (array) ( $section['fields'] ?? array() ) as $field ) {
				if ( is_array( $field ) && ! empty( $field['key'] ) ) {
					$out[ (string) $field['key'] ] = $field + array( 'section' => (string) $section['id'] );
				}
			}
		}
		return $out;
	}

	/** @return array<string, string> */
	public static function printMethods(): array {
		$out = array();
		foreach ( PrintMethod::cases() as $method ) {
			$out[ $method->value ] = $method->label();
		}
		return $out;
	}

	/** @return array<string, string> */
	public static function formatLabels(): array {
		$labels = array(
			'pdf' => __( 'PDF: vector, live text, embedded fonts', 'visuaro-product-designer-for-woocommerce' ),
			'svg' => __( 'SVG: vector, for cutters and lasers', 'visuaro-product-designer-for-woocommerce' ),
			'png' => __( 'PNG: transparent raster at the print resolution', 'visuaro-product-designer-for-woocommerce' ),
		);
		/**
		 * Filter the print file formats offered in settings (extension => label).
		 *
		 * @since 1.0.0
		 * @param array<string, string> $labels Labels.
		 */
		return (array) apply_filters( 'visuaro/settings/format_labels', $labels );
	}

	/** @return array<string, string> */
	private static function orderStatuses(): array {
		$out = array();
		if ( function_exists( 'wc_get_order_statuses' ) ) {
			foreach ( wc_get_order_statuses() as $key => $label ) {
				$out[ str_replace( 'wc-', '', (string) $key ) ] = (string) $label;
			}
		}
		return $out;
	}

	/** @return list<array<string, mixed>> */
	private static function pricingFields(): array {
		$fields = array(
			array(
				'key'         => 'pricing_base',
				'type'        => 'money',
				'label'       => __( 'Customisation fee', 'visuaro-product-designer-for-woocommerce' ),
				'description' => __( 'Added once per unit to every customised product.', 'visuaro-product-designer-for-woocommerce' ),
				'help'        => __( 'A flat charge for personalisation, for example to cover setup. Leave at 0 to charge only for what the design uses.', 'visuaro-product-designer-for-woocommerce' ),
			),
		);
		$charges = array(
			'per_print_area' => array( __( 'Per print area', 'visuaro-product-designer-for-woocommerce' ), __( 'For each print area that has artwork, for example front and back.', 'visuaro-product-designer-for-woocommerce' ), __( 'Charge for the second side by keeping one area free.', 'visuaro-product-designer-for-woocommerce' ) ),
			'per_text'       => array( __( 'Per text', 'visuaro-product-designer-for-woocommerce' ), __( 'For each text element in the design.', 'visuaro-product-designer-for-woocommerce' ), __( 'Useful for engraving or embroidery, where each line costs time.', 'visuaro-product-designer-for-woocommerce' ) ),
			'per_image'      => array( __( 'Per image', 'visuaro-product-designer-for-woocommerce' ), __( 'For each image, sticker or clipart element.', 'visuaro-product-designer-for-woocommerce' ), __( 'Counts every picture on the design.', 'visuaro-product-designer-for-woocommerce' ) ),
			'per_upload'     => array( __( 'Per uploaded file', 'visuaro-product-designer-for-woocommerce' ), __( 'For each image the shopper uploaded.', 'visuaro-product-designer-for-woocommerce' ), __( 'Stickers and clipart are not counted as uploads.', 'visuaro-product-designer-for-woocommerce' ) ),
		);
		foreach ( $charges as $key => list( $label, $description, $extra ) ) {
			$fields[] = array(
				'key'         => 'pricing_' . $key,
				'type'        => 'money',
				'label'       => $label,
				'description' => $description,
				'help'        => $description . ' ' . $extra . ' ' . __( 'Set the free allowance below to include some at no charge.', 'visuaro-product-designer-for-woocommerce' ),
			);
			$fields[] = array(
				'key'         => 'pricing_' . $key . '_free',
				'type'        => 'number',
				'label'       => sprintf( /* translators: %s: charge name */ __( '%s: free allowance', 'visuaro-product-designer-for-woocommerce' ), $label ),
				'description' => __( 'How many are included before the charge applies.', 'visuaro-product-designer-for-woocommerce' ),
				'help'        => __( 'For example a free allowance of 1 on print areas charges only for the second and further areas.', 'visuaro-product-designer-for-woocommerce' ),
				'min'         => 0,
				'max'         => 100,
			);
		}
		$fields[] = array(
			'key'         => 'pricing_per_cm2',
			'type'        => 'money',
			'label'       => __( 'Per square centimetre', 'visuaro-product-designer-for-woocommerce' ),
			'description' => __( 'By the area the artwork covers.', 'visuaro-product-designer-for-woocommerce' ),
			'help'        => __( 'Measured from the bounding box of all artwork in each print area. Suits DTF and large format, where ink and film use grow with size.', 'visuaro-product-designer-for-woocommerce' ),
		);
		return $fields;
	}
}
