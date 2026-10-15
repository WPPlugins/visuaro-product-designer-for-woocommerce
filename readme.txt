=== Visuaro - Product Designer for WooCommerce ===
Contributors: propluginslab, heyvicky, codewoogeek
Tags: product designer, customizer, personalization, print on demand, t-shirt designer
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Let customers design t-shirts, mugs, posters, stickers and any custom product in the browser, then get print ready PDF, SVG and PNG files.

== Description ==

Visuaro turns any WooCommerce product into a customizable one. Customers add text, upload images, pick shapes, clipart and stickers, add QR codes and barcodes, and see their design on a realistic product mockup. When they order, Visuaro produces print ready files at the real size and resolution for your printer.

* **Live demo:** [Free version](https://demo.propluginslab.io/visuaro-product-designer-for-woocommerce-free) | [Pro version](https://demo.propluginslab.io/visuaro-product-designer-for-woocommerce)
* **Documentation:** [Free version](https://docs.propluginslab.io/visuaro-product-designer-for-woocommerce-free) | [Pro version](https://docs.propluginslab.io/visuaro-product-designer-for-woocommerce)
* **Support:** [propluginslab.io/support](https://propluginslab.io/support)

Everything is explained inside the plugin: every setting has a short description and a "Learn more" link to the built in Help and docs screen.

= For customers =

* Visuaro Studio: a full design workspace with menus, an options bar, select, pen, brush, shape, type and eyedropper tools, rulers and guides, layers with groups, history, a colour panel and keyboard shortcuts.
* Works on desktops, tablets and phones, with bottom sheets and large touch targets on small screens.
* Live preview on product mockups, with product colour options.
* Text with fonts, curves, outlines, shadows, glows, gradients and ready made styles.
* Image uploads (JPEG, PNG, WebP, GIF, SVG and more) with a live print quality (DPI) indicator, crop, shape masks, borders and adjustments.
* Shapes, clipart, vector stickers, QR codes and Code 128 barcodes.
* Smart guides, grid snapping, align and distribute.
* A print check that explains problems in plain language and fixes most of them in one click.
* A live price that updates as the design changes.
* Designs saved to the account (guest designs move to the account on login) and editable again from the cart.

= For store owners =

* Templates from your own product photos with front, back and any other views, and print areas in real millimetres with bleed, safe zone and any shape (rectangle, ellipse, curved band, free form).
* A bundled mockup library covering apparel, headwear, drinkware, home, print, stickers, packaging, tech, bags, signage, gifts, pets, sport and engraving.
* Vector PDF print files with live text and embedded TrueType fonts, plus SVG and transparent PNG at the target DPI.
* Print method profiles (DTG, DTF, sublimation, screen print, vinyl, embroidery, UV, laser, CNC, offset, wide format, digital) that drive the print check.
* Design surcharges: a customization fee, and charges per print area, text, image, upload or square centimetre, each with free allowances, set store wide or per product.
* A production queue with previews, downloads, status tracking, bulk generation, regeneration and CSV export.
* A "Print files ready" WooCommerce email with signed download links, and optional attachments.
* Print files are only served through signed, expiring links; no private file has a guessable URL.
* Fonts: upload TrueType fonts or import Google Fonts once; they are then served from your own site.
* A REST API, WP-CLI commands (doctor, migrate, cache, template, render, purge) and actions and filters for developers.
* Audit log, personal data export and erasure, HPOS and Cart and Checkout block support.
* Works with WPML, Polylang and TranslatePress, the major page cache plugins, Elementor and Bricks.

= Security =

Uploads are checked by their content, never by file extension. SVG files are rebuilt from a strict allow list so scripts, external references and entity attacks are removed. Photo metadata (EXIF, GPS) is stripped. Every REST route has a permission check, every state changing request is nonce protected and rate limited, every database query is prepared, and every design and upload is checked against its owner.

= External services =

Visuaro works without any external service. One optional feature contacts a third party, only when you use it:

* **Google Fonts.** When you add Google Fonts under Visuaro, Fonts or Settings, Fonts, your server downloads the font files once from fonts.googleapis.com and fonts.gstatic.com. Only the font family names you entered are sent. The fonts are then served from your own site, so your visitors' browsers never contact Google. [Google APIs Terms of Service](https://developers.google.com/terms), [Google Privacy Policy](https://policies.google.com/privacy).

= Source code =

The designer and admin scripts are written in TypeScript. The readable sources are included in the plugin under assets/editor/src and assets/admin/src, together with package.json, tsconfig.json and vite.config.ts. To rebuild assets/dist run `npm ci` and `npm run build`.

= Pro version =

[Visuaro Pro](https://propluginslab.io/shop/plugins/pro-plugins/visuaro-product-designer-for-woocommerce/) is a separate plugin from ProPluginsLab for print shops that need more. It includes everything in this free plugin and adds:

* AI image tools: background removal, upscaling, vectorizing and colour ideas, with built in tools that need no API key, plus optional OpenAI, Anthropic, Stability and Replicate
* Live co-editing with comments, review and approval, and share links with view, comment or edit access
* ICC colour profiles with soft proofing, gamut warnings and CMYK PDF output intents
* Rule based pricing on any design measure, for example text count, colours or printed area
* DTF gang sheets, white underbase, highlight white and screen print colour separations
* Embroidery files (DST, PES, JEF, EXP) and cutter files (EPS, DXF)
* Print vendor dispatch to Printful, Printify, Gelato, Prodigi, email, SFTP or any webhook
* Design changes by the customer after ordering, within a time window you set
* Variable data printing from a CSV file, for names and numbers
* Cloud storage on Amazon S3, Cloudflare R2, Google Cloud Storage or Azure, webhooks and analytics events

This free plugin is complete on its own. Nothing here is limited, locked or time restricted, and installing Pro is never required for any feature listed above to work.

== More plugins from ProPluginsLab ==

Free on WordPress.org:

* [Back In Stock Notifier for WooCommerce](https://wordpress.org/plugins/back-in-stock-notifier-for-woocommerce/) - Waitlist and restock email alerts for out of stock products.
* [Recovero - Cart Recovery for WooCommerce](https://wordpress.org/plugins/recovero-cart-recovery-for-woocommerce/) - Recover abandoned carts with automated emails.
* [Anticipo - Pre-Orders for WooCommerce](https://wordpress.org/plugins/anticipo-pre-orders-for-woocommerce/) - Take pre-orders before a product launches.
* [Affireo - Affiliates for WooCommerce](https://wordpress.org/plugins/affireo-affiliates-for-woocommerce/) - Run an affiliate and referral program.
* [Storefold - Multivendor Marketplace for WooCommerce](https://wordpress.org/plugins/storefold-multivendor-for-woocommerce/) - Turn your store into a multivendor marketplace.
* [Dispatchio - Shipment Tracking for WooCommerce](https://wordpress.org/plugins/dispatchio-shipment-tracking-for-woocommerce/) - Add tracking numbers and shipment updates to orders.
* [Presentero - Gift Cards for WooCommerce](https://wordpress.org/plugins/presentero-gift-cards-for-woocommerce/) - Sell and redeem digital gift cards.
* [Kitero - Product Configurator for WooCommerce](https://wordpress.org/plugins/kitero-product-configurator-for-woocommerce/) - Build composite products and kits.
* [Plusero - Extra Fees for WooCommerce](https://wordpress.org/plugins/plusero-extra-fees-for-woocommerce/) - Add conditional checkout fees and surcharges.
* [Inputo - Name Your Price for WooCommerce](https://wordpress.org/plugins/inputo-name-your-price-for-woocommerce/) - Let customers choose what they pay.
* [Mercenza - B2B for WooCommerce](https://wordpress.org/plugins/mercenza-b2b-for-woocommerce/) - Sell wholesale with customer groups, wholesale prices and trade accounts.
* [Christmas Snow - Festive Snowfall Effect](https://wordpress.org/plugins/christmas-snow-festive-snowfall-effect/) - Add a lightweight snowfall effect to any site.

Pro plugins at [propluginslab.io](https://propluginslab.io/product-category/pro-plugins/):

* [Recovero Pro](https://propluginslab.io/shop/plugins/pro-plugins/recovero-cart-recovery-for-woocommerce/)
* [Anticipo Pro](https://propluginslab.io/shop/plugins/pro-plugins/anticipo-pre-orders-for-woocommerce/)
* [Affireo Pro](https://propluginslab.io/shop/plugins/pro-plugins/affireo-affiliates-for-woocommerce/)
* [Storefold Pro](https://propluginslab.io/shop/plugins/pro-plugins/storefold-multivendor-for-woocommerce/)
* [Dispatchio Pro](https://propluginslab.io/shop/plugins/pro-plugins/dispatchio-advanced-shipment-tracking-for-woocommerce/)
* [Presentero Pro](https://propluginslab.io/shop/plugins/pro-plugins/presentero-gift-cards-for-woocommerce/)
* [Kitero Pro](https://propluginslab.io/shop/plugins/pro-plugins/kitero-product-configurator-for-woocommerce/)
* [Plusero Pro](https://propluginslab.io/shop/plugins/pro-plugins/plusero-extra-fees-for-woocommerce/)
* [Inputo Pro](https://propluginslab.io/shop/plugins/pro-plugins/inputo-name-your-price-for-woocommerce/)
* [Mercenza Pro](https://propluginslab.io/shop/plugins/pro-plugins/mercenza-b2b-for-woocommerce/)
* [Visuaro Pro](https://propluginslab.io/shop/plugins/pro-plugins/visuaro-product-designer-for-woocommerce/)
* [Back In Stock Notifier Add-ons](https://propluginslab.io/product-category/back-in-stock-notifier/) - 26 add-ons incl. Mailchimp, Klaviyo, Twilio SMS, WPML, or all of them in the [Bundle](https://propluginslab.io/shop/add-ons/back-in-stock-notifier/bundle-add-ons/).

== Installation ==

1. Install the plugin from Plugins, Add New, or upload the ZIP. WooCommerce 8.5 or newer must be active.
2. Activate it.
3. Go to Visuaro, Templates and install a mockup from the bundled library, or create a template from your own product photo.
4. Edit a product, open the Designer tab, tick "Enable designer" and choose the template.
5. Optional: add fonts under Visuaro, Fonts so PDF print files embed live text.

Visuaro, Help and docs walks through every step and explains each setting.

== Frequently Asked Questions ==

= Does it work with variable products? =

Yes. The Customize button appears on simple and variable products. The chosen variation is passed to the designer and stored with the design.

= Which print file formats are produced? =

PDF (vector, live text, embedded fonts, TrimBox and BleedBox), SVG (vector, for cutters and lasers) and PNG (transparent raster at the print area's target DPI). Choose them under Settings, Print output.

= When are print files created? =

Automatically when an order reaches one of the statuses chosen in Settings, Print output (Processing and Completed by default). You can also generate them for one or many orders from Visuaro, Production queue.

= Do I need Imagick? =

No. GD is enough. Imagick is used automatically when present for sharper previews of SVG uploads.

= Do product photos have to be transparent PNGs? =

No. A plain JPEG works. Product colours recolour the photo itself while keeping its shading, so one photo serves every colour.

= Are guest designs supported? =

Yes, through a signed cookie. When the guest logs in or registers, their designs and uploads move to the account.

= Does it send data to third parties? =

No, unless you add Google Fonts, which your server downloads once (see External services).

= Does it work with page caching? =

Yes. Pages that show a personal design are excluded from WP Rocket, LiteSpeed Cache, W3 Total Cache and WP Super Cache automatically, and other caches receive "do not cache" headers.

== Screenshots ==

1. Settings, General: button text and position, editor mode, theme, accent colour, guest designs and autosave, with a description and help link for every option.
2. Settings, Print output: file formats, default print method and DPI, and the order statuses that create print files.
3. Settings, Pricing: a customization fee and charges per print area, text, image, upload or square centimetre, with free allowances.
4. Settings, Uploads and privacy: upload size and rate limits, allowed image types checked by content, photo metadata removal and data retention.
5. Settings, Fonts: the fonts customers can use, and Google Fonts served from your own site.
6. Settings, Advanced: canvas renderer, page cache exclusions, admin IP allow list and data removal on uninstall.
7. Built in Help and docs, with search, explaining every screen and setting.
8. The Visuaro dashboard: designer opens, saved designs, add to cart rate and print file status for the last 30 days, a getting started list and background jobs.
9. Templates: the bundled mockup library and your own product photos with views and print areas.
10. Production queue with previews, print file downloads, status tracking and bulk generation.
11. The Designer tab on a product: template, print method, print area, customer tools and pricing overrides.
12. The Customize button on the product page.
13. Visuaro Studio opening on a product, with a start card for text, uploads, ready made templates and shapes.
14. Visuaro Studio with a design on the bundled t-shirt mockup, the product colours, the live price and the print ready check.
15. Visuaro, Status and tools: environment checks and maintenance tools.
16. The print check explaining problems in plain language, with one click fixes.

== Changelog ==

= 1.1.0 - 2026-10-15 =
* New: Export the production queue to CSV (Visuaro, Production queue, "Export to CSV"). The file lists order, date, customer, product, quantity, design, production status and print files, and follows the status filter you have selected.
* Security hardening: changes through the REST API to templates, clipart and the production queue are accepted only from a logged in dashboard session; every route checks its capability in a named permission method.
* Security hardening: uploaded file names must carry an allowed extension, product photos and imported template images have their metadata removed, and template ZIP imports read only the files that passed the size check.
* Change: files are now stored in wp-content/uploads/visuaro-product-designer-for-woocommerce. The previous uploads/visuaro folder is moved there automatically on first use, so existing designs, uploads and print files keep working.
* Improvement: every PHP file refuses direct access, and the upgrade notice is shown only to users who can manage plugins.
* Tested with WordPress 7.1.3 and WooCommerce 11.2.1.

= 1.0.0 - 2026-10-13 =
* First release.
* Tested with WordPress 7.1 and WooCommerce 11.2.1.

== Upgrade Notice ==

= 1.1.0 =
Adds a CSV export of the production queue and security hardening. The uploads folder moves to uploads/visuaro-product-designer-for-woocommerce automatically.

= 1.0.0 =
First release.
