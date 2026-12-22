<?php
/**
 * Template library.
 *
 * @var list<array<string, mixed>>        $templates
 * @var int                               $new_count Bundled templates not installed yet.
 * @var string                            $nonce
 * @var array<string, array<string, mixed>> $presets
 * @package Visuaro\ProductDesigner
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variables are local to the method that includes this file.
$thumb_for = static function ( array $template ): string {
	$manifest = json_decode( (string) $template['manifest'], true );
	foreach ( is_array( $manifest ) ? ( $manifest['layers'] ?? array() ) : array() as $layer ) {
		if ( is_array( $layer ) && 'base' === ( $layer['role'] ?? '' ) && ! empty( $layer['src'] ) ) {
			return strncmp( (string) $layer['src'], 'library/', strlen( 'library/' ) ) === 0 ? VISUARO_URL . $layer['src'] : (string) \Visuaro\ProductDesigner\Infrastructure\Storage\LocalDriver::baseUrl() . '/' . $layer['src'];
		}
	}
	return '';
};
?>
<div class="dsgn-library" data-dsgn-template-wizard data-presets="<?php echo esc_attr( (string) wp_json_encode( $presets ) ); ?>">
	<div class="dsgn-library__bar">
		<div>
			<h2><?php esc_html_e( 'Product templates', 'visuaro-product-designer-for-woocommerce' ); ?></h2>
			<p class="description"><?php esc_html_e( 'A template is the product photo customers design on, the colours they can pick and the printable areas at their real size. Use your own photos, install the bundled mockups, or import a ZIP.', 'visuaro-product-designer-for-woocommerce' ); ?></p>
		</div>
		<div class="dsgn-library__actions">
			<button type="button" class="button button-primary button-hero" data-dsgn-wizard-open><?php esc_html_e( 'New template from my photos', 'visuaro-product-designer-for-woocommerce' ); ?></button>
			<form method="post" style="display:inline"><input type="hidden" name="_dsgn_nonce" value="<?php echo esc_attr( $nonce ); ?>"><input type="hidden" name="dsgn_action" value="install_bundled"><button class="button"><?php esc_html_e( 'Install bundled mockups', 'visuaro-product-designer-for-woocommerce' ); ?></button></form>
			<details class="dsgn-library__more"><summary class="button"><?php esc_html_e( 'Import ZIP', 'visuaro-product-designer-for-woocommerce' ); ?></summary>
				<form method="post" enctype="multipart/form-data" class="dsgn-inline-form"><input type="hidden" name="_dsgn_nonce" value="<?php echo esc_attr( $nonce ); ?>"><input type="hidden" name="dsgn_action" value="import_zip"><input type="file" name="template_zip" accept=".zip" required> <button class="button"><?php esc_html_e( 'Import', 'visuaro-product-designer-for-woocommerce' ); ?></button><p class="description"><?php esc_html_e( 'manifest.json plus PNG or SVG layers.', 'visuaro-product-designer-for-woocommerce' ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=visuaro-docs#templates' ) ); ?>"><?php esc_html_e( 'Learn more', 'visuaro-product-designer-for-woocommerce' ); ?></a></p></form>
			</details>
		</div>
	</div>
	<?php if ( $new_count > 0 ) : ?>
		<div class="notice notice-info inline">
			<form method="post"><p><?php echo esc_html( sprintf( /* translators: %d: number of templates */ _n( '%d new product template comes with this version.', '%d new product templates come with this version.', $new_count, 'visuaro-product-designer-for-woocommerce' ), $new_count ) ); ?> <?php esc_html_e( 'Adding them leaves your existing templates as they are.', 'visuaro-product-designer-for-woocommerce' ); ?>
			<input type="hidden" name="_dsgn_nonce" value="<?php echo esc_attr( $nonce ); ?>"><input type="hidden" name="dsgn_action" value="install_new"> <button class="button button-primary"><?php esc_html_e( 'Add new templates', 'visuaro-product-designer-for-woocommerce' ); ?></button></p></form>
		</div>
	<?php endif; ?>
	<dialog class="dsgn-wizard">
		<form method="dialog" class="dsgn-wizard__form">
			<h2><?php esc_html_e( 'New template', 'visuaro-product-designer-for-woocommerce' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Pick the product type, upload one photo per view (front, back, ...), and adjust the print areas on the next screen. Photos can be plain JPEGs; the editor recolours the product automatically when customers pick another colour.', 'visuaro-product-designer-for-woocommerce' ); ?></p>
			<div class="dsgn-wizard__grid">
				<label><?php esc_html_e( 'Product type', 'visuaro-product-designer-for-woocommerce' ); ?><select name="preset">
				<?php
				foreach ( $presets as $id => $preset ) :
					?>
					<option value="<?php echo esc_attr( (string) $id ); ?>"><?php echo esc_html( (string) $preset['name'] ); ?></option><?php endforeach; ?></select></label>
				<label><?php esc_html_e( 'Template name', 'visuaro-product-designer-for-woocommerce' ); ?><input type="text" name="name" placeholder="<?php esc_attr_e( 'Premium Cotton Tee', 'visuaro-product-designer-for-woocommerce' ); ?>"></label>
				<label><?php esc_html_e( 'Category', 'visuaro-product-designer-for-woocommerce' ); ?><input type="text" name="category" placeholder="apparel/t-shirts"></label>
			</div>
			<h3><?php esc_html_e( 'Views and photos', 'visuaro-product-designer-for-woocommerce' ); ?></h3>
			<div data-views class="dsgn-wiz-views"></div>
			<h3><?php esc_html_e( 'Colours customers can choose', 'visuaro-product-designer-for-woocommerce' ); ?></h3>
			<div data-colors class="dsgn-te-colorways"></div>
			<div class="dsgn-wizard__footer">
				<span data-status class="dsgn-te-status"></span>
				<button type="button" class="button" data-dsgn-dialog-close><?php esc_html_e( 'Cancel', 'visuaro-product-designer-for-woocommerce' ); ?></button>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Create and edit print areas', 'visuaro-product-designer-for-woocommerce' ); ?></button>
			</div>
		</form>
	</dialog>
	<?php if ( array() === $templates ) : ?>
		<div class="dsgn-panel dsgn-empty-state"><p><?php esc_html_e( 'No templates yet. Create one from your product photos or install the bundled mockups.', 'visuaro-product-designer-for-woocommerce' ); ?></p></div>
	<?php endif; ?>
	<div class="dsgn-cards dsgn-cards--templates">
	<?php foreach ( $templates as $template ) : ?>
		<?php
		$manifest = json_decode( (string) $template['manifest'], true );
		$views    = is_array( $manifest ) && is_array( $manifest['views'] ?? null ) ? count( $manifest['views'] ) : 1;
		$thumb    = $thumb_for( $template );
		$edit     = admin_url( 'admin.php?page=visuaro-templates&template=' . (int) $template['id'] );
		?>
		<div class="dsgn-tcard" data-template="<?php echo esc_attr( (string) $template['id'] ); ?>">
			<a class="dsgn-tcard__thumb" href="<?php echo esc_url( $edit ); ?>">
			<?php
			if ( '' !== $thumb ) :
				?>
				<img src="<?php echo esc_url( $thumb ); ?>" alt="" loading="lazy">
				<?php
else :
	?>
				<span><?php esc_html_e( 'No photo yet', 'visuaro-product-designer-for-woocommerce' ); ?></span><?php endif; ?></a>
			<div class="dsgn-tcard__body">
				<strong><a href="<?php echo esc_url( $edit ); ?>"><?php echo esc_html( (string) $template['name'] ); ?></a></strong>
				<span class="dsgn-tcard__meta"><?php echo esc_html( (string) $template['category'] ); ?> &middot; <?php echo esc_html( sprintf( /* translators: %d: number of views */ _n( '%d view', '%d views', $views, 'visuaro-product-designer-for-woocommerce' ), $views ) ); ?> &middot; <?php echo esc_html( (string) $template['source'] ); ?></span>
			</div>
			<div class="dsgn-tcard__actions">
				<a class="button button-small" href="<?php echo esc_url( $edit ); ?>"><?php esc_html_e( 'Edit', 'visuaro-product-designer-for-woocommerce' ); ?></a>
				<button type="button" class="button button-small" data-dsgn-template-duplicate="<?php echo esc_attr( (string) $template['id'] ); ?>"><?php esc_html_e( 'Duplicate', 'visuaro-product-designer-for-woocommerce' ); ?></button>
				<button type="button" class="button-link-delete" data-dsgn-template-delete="<?php echo esc_attr( (string) $template['id'] ); ?>"><?php esc_html_e( 'Delete', 'visuaro-product-designer-for-woocommerce' ); ?></button>
			</div>
		</div>
	<?php endforeach; ?>
	</div>
</div>
