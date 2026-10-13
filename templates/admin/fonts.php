<?php
/**
 * Font manager view.
 *
 * @var list<array<string, mixed>> $fonts
 * @var string                     $nonce
 * @package Visuaro\ProductDesigner
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variables are local to the method that includes this file.
?>
<div class="dsgn-panel">
	<h2><?php esc_html_e( 'Add Google Fonts', 'visuaro-product-designer-for-woocommerce' ); ?></h2>
	<p class="description"><?php esc_html_e( 'The font files are downloaded once and served from your site, so visitors never contact Google and print files embed the exact typeface. Google Fonts are open source (SIL Open Font License) and may be used in printed products.', 'visuaro-product-designer-for-woocommerce' ); ?></p>
	<form method="post" class="dsgn-inline-form">
		<input type="hidden" name="_dsgn_nonce" value="<?php echo esc_attr( $nonce ); ?>"><input type="hidden" name="dsgn_action" value="google">
		<input type="text" name="google_family" list="dsgn-google-popular" class="regular-text" placeholder="<?php esc_attr_e( 'Families, separated by commas (e.g. Montserrat, Pacifico)', 'visuaro-product-designer-for-woocommerce' ); ?>" required>
		<datalist id="dsgn-google-popular">
		<?php
		foreach ( array( 'Roboto', 'Open Sans', 'Montserrat', 'Lato', 'Poppins', 'Oswald', 'Raleway', 'Playfair Display', 'Merriweather', 'Bebas Neue', 'Anton', 'Lobster', 'Pacifico', 'Dancing Script', 'Permanent Marker', 'Great Vibes', 'Righteous', 'Abril Fatface', 'Caveat', 'Satisfy', 'Kaushan Script', 'Russo One', 'Black Ops One', 'Bangers', 'Fredoka', 'Nunito', 'Rubik', 'Archivo Black', 'Alfa Slab One', 'Shadows Into Light' ) as $popular ) :
			?>
			<option value="<?php echo esc_attr( $popular ); ?>"></option><?php endforeach; ?></datalist>
		<?php
		foreach ( array( 300, 400, 500, 600, 700, 800, 900 ) as $w ) :
			?>
			<label style="margin-right:6px"><input type="checkbox" name="google_weights[]" value="<?php echo esc_attr( (string) $w ); ?>" <?php checked( in_array( $w, array( 400, 700 ), true ) ); ?>> <?php echo esc_html( (string) $w ); ?></label><?php endforeach; ?>
		<label><input type="checkbox" name="google_italic" value="1" checked> <?php esc_html_e( 'Italics', 'visuaro-product-designer-for-woocommerce' ); ?></label>
		<button class="button button-primary"><?php esc_html_e( 'Add fonts', 'visuaro-product-designer-for-woocommerce' ); ?></button>
	</form>
</div>
<div class="dsgn-panel">
	<h2><?php esc_html_e( 'Upload a font', 'visuaro-product-designer-for-woocommerce' ); ?></h2>
	<p class="description"><?php esc_html_e( 'TTF and OTF fonts are used both in the browser and when generating print files. WOFF and WOFF2 work in the browser only. Make sure your font license allows embedding in print files.', 'visuaro-product-designer-for-woocommerce' ); ?></p>
	<form method="post" enctype="multipart/form-data" class="dsgn-inline-form">
		<input type="hidden" name="_dsgn_nonce" value="<?php echo esc_attr( $nonce ); ?>"><input type="hidden" name="dsgn_action" value="upload">
		<input type="file" name="font_file" accept=".ttf,.otf,.woff,.woff2" required>
		<input type="text" name="family" placeholder="<?php esc_attr_e( 'Family name (auto detected)', 'visuaro-product-designer-for-woocommerce' ); ?>">
		<select name="weight">
		<?php
		foreach ( array( 300, 400, 500, 600, 700, 800, 900 ) as $w ) :
			?>
			<option value="<?php echo esc_attr( (string) $w ); ?>" <?php selected( 400, $w ); ?>><?php echo esc_html( (string) $w ); ?></option><?php endforeach; ?></select>
		<select name="style"><option value="normal"><?php esc_html_e( 'Normal', 'visuaro-product-designer-for-woocommerce' ); ?></option><option value="italic"><?php esc_html_e( 'Italic', 'visuaro-product-designer-for-woocommerce' ); ?></option></select>
		<input type="text" name="license" placeholder="<?php esc_attr_e( 'License (e.g. OFL)', 'visuaro-product-designer-for-woocommerce' ); ?>">
		<button class="button button-primary"><?php esc_html_e( 'Upload', 'visuaro-product-designer-for-woocommerce' ); ?></button>
	</form>
</div>
<table class="widefat striped dsgn-table">
	<thead><tr><th><?php esc_html_e( 'Family', 'visuaro-product-designer-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Weight', 'visuaro-product-designer-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Style', 'visuaro-product-designer-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Files', 'visuaro-product-designer-for-woocommerce' ); ?></th><th><?php esc_html_e( 'License', 'visuaro-product-designer-for-woocommerce' ); ?></th><th></th></tr></thead>
	<tbody>
	<?php
	if ( array() === $fonts ) :
		?>
		<tr><td colspan="6"><?php esc_html_e( 'No uploaded fonts. The editor offers common system fonts (configurable under Settings) until you add your own.', 'visuaro-product-designer-for-woocommerce' ); ?></td></tr><?php endif; ?>
	<?php foreach ( $fonts as $font ) : ?>
		<tr>
			<td><strong><?php echo esc_html( (string) $font['family'] ); ?></strong></td>
			<td><?php echo esc_html( (string) $font['weight'] ); ?></td>
			<td><?php echo esc_html( (string) $font['style'] ); ?></td>
			<td><?php echo esc_html( implode( ', ', array_keys( json_decode( (string) $font['files'], true ) ?: array() ) ) ); ?></td>
			<td><?php echo esc_html( (string) $font['license'] ); ?></td>
			<td><form method="post" data-dsgn-confirm="<?php esc_attr_e( 'Remove this font?', 'visuaro-product-designer-for-woocommerce' ); ?>"><input type="hidden" name="_dsgn_nonce" value="<?php echo esc_attr( $nonce ); ?>"><input type="hidden" name="dsgn_action" value="delete"><input type="hidden" name="font_id" value="<?php echo esc_attr( (string) $font['id'] ); ?>"><button class="button-link-delete"><?php esc_html_e( 'Remove', 'visuaro-product-designer-for-woocommerce' ); ?></button></form></td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
