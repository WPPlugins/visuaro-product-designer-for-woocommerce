<?php
/**
 * Product data "Designer" tab.
 *
 * @var array<string, mixed>|null $config
 * @var array<string, mixed>      $settings
 * @var bool                      $enabled
 * @var list<array<string,mixed>> $templates
 * @var list<\Visuaro\ProductDesigner\Domain\PrintMethod\PrintMethod> $methods
 * @var string                    $unit       Measurement unit the size fields are shown in (mm, cm or in).
 * @var string                    $unit_label Translated unit abbreviation.
 * @package Visuaro\ProductDesigner
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variables are local to the method that includes this file.
$field = static function ( string $key, $default = '' ) use ( $settings ): string {
	return isset( $settings[ $key ] ) ? (string) $settings[ $key ] : (string) $default;
};
?>
<div id="visuaro_product_data" class="panel woocommerce_options_panel hidden">
	<p class="description" style="padding:0 12px"><a href="<?php echo esc_url( admin_url( 'admin.php?page=visuaro-docs#product' ) ); ?>"><?php esc_html_e( 'Learn more about the Designer tab', 'visuaro-product-designer-for-woocommerce' ); ?></a></p>
	<div class="options_group">
		<p class="form-field">
			<label for="visuaro_enabled"><?php esc_html_e( 'Enable designer', 'visuaro-product-designer-for-woocommerce' ); ?></label>
			<input type="checkbox" id="visuaro_enabled" name="visuaro[enabled]" value="1" <?php checked( $enabled ); ?> />
			<span class="description"><?php esc_html_e( 'Show the Customize button on this product.', 'visuaro-product-designer-for-woocommerce' ); ?></span>
		</p>
		<p class="form-field">
			<label for="visuaro_template_id"><?php esc_html_e( 'Mockup template', 'visuaro-product-designer-for-woocommerce' ); ?></label>
			<select id="visuaro_template_id" name="visuaro[template_id]" class="wc-enhanced-select" style="width:50%">
				<option value="0"><?php esc_html_e( 'None (blank print area below)', 'visuaro-product-designer-for-woocommerce' ); ?></option>
				<?php foreach ( $templates as $template ) : ?>
					<option value="<?php echo esc_attr( (string) $template['id'] ); ?>" <?php selected( (int) ( $config['template_id'] ?? 0 ), (int) $template['id'] ); ?>><?php echo esc_html( $template['name'] . ( '' !== $template['category'] ? ' (' . $template['category'] . ')' : '' ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<span class="description"><?php esc_html_e( 'Templates define the product image, views and print areas. Manage them under Visuaro, Templates.', 'visuaro-product-designer-for-woocommerce' ); ?></span>
		</p>
		<p class="form-field">
			<label for="visuaro_print_method"><?php esc_html_e( 'Print method', 'visuaro-product-designer-for-woocommerce' ); ?></label>
			<select id="visuaro_print_method" name="visuaro[print_method]">
				<?php $visuaro_default_method = \Visuaro\ProductDesigner\Domain\PrintMethod\PrintMethod::tryFrom( (string) ( get_option( 'visuaro_settings', array() )['default_print_method'] ?? 'dtg' ) ); ?>
				<option value="" <?php selected( $field( 'print_method', '' ), '' ); ?>>
					<?php
					/* translators: %s: print method name */
					echo esc_html( sprintf( __( 'Store default (%s)', 'visuaro-product-designer-for-woocommerce' ), null !== $visuaro_default_method ? $visuaro_default_method->label() : 'DTG' ) );
					?>
				</option>
				<?php foreach ( $methods as $method ) : ?>
					<option value="<?php echo esc_attr( $method->value ); ?>" <?php selected( $field( 'print_method', '' ), $method->value ); ?>><?php echo esc_html( $method->label() ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p class="form-field">
			<label for="visuaro_button_text"><?php esc_html_e( 'Button text', 'visuaro-product-designer-for-woocommerce' ); ?></label>
			<input type="text" id="visuaro_button_text" name="visuaro[button_text]" value="<?php echo esc_attr( $field( 'button_text' ) ); ?>" placeholder="<?php esc_attr_e( 'Customize', 'visuaro-product-designer-for-woocommerce' ); ?>" />
		</p>
	</div>
	<div class="options_group">
		<p><strong><?php esc_html_e( 'Blank print area (used when no template is selected)', 'visuaro-product-designer-for-woocommerce' ); ?></strong></p>
		<p class="form-field dimensions_field">
			<label>
			<?php
			/* translators: %s: measurement unit abbreviation (mm, cm or in) */
			echo esc_html( sprintf( __( 'Size (%s)', 'visuaro-product-designer-for-woocommerce' ), $unit_label ) );
			?>
			</label>
			<span class="wrap">
				<input type="hidden" name="visuaro[unit]" value="<?php echo esc_attr( $unit ); ?>" />
				<input type="number" step="<?php echo esc_attr( \Visuaro\ProductDesigner\Support\Units::inputStep( $unit ) ); ?>" min="0" name="visuaro[width_mm]" value="<?php echo esc_attr( \Visuaro\ProductDesigner\Support\Units::formatDisplay( (float) $field( 'width_mm', '200' ), $unit ) ); ?>" placeholder="<?php esc_attr_e( 'Width', 'visuaro-product-designer-for-woocommerce' ); ?>" style="width:90px" />
				<input type="number" step="<?php echo esc_attr( \Visuaro\ProductDesigner\Support\Units::inputStep( $unit ) ); ?>" min="0" name="visuaro[height_mm]" value="<?php echo esc_attr( \Visuaro\ProductDesigner\Support\Units::formatDisplay( (float) $field( 'height_mm', '250' ), $unit ) ); ?>" placeholder="<?php esc_attr_e( 'Height', 'visuaro-product-designer-for-woocommerce' ); ?>" style="width:90px" />
			</span>
		</p>
		<p class="form-field">
			<label>
			<?php
			/* translators: %s: measurement unit abbreviation (mm, cm or in) */
			echo esc_html( sprintf( __( 'Bleed / safe (%s)', 'visuaro-product-designer-for-woocommerce' ), $unit_label ) );
			?>
			</label>
			<span class="wrap">
				<input type="number" step="<?php echo esc_attr( \Visuaro\ProductDesigner\Support\Units::inputStep( $unit ) ); ?>" min="0" name="visuaro[bleed_mm]" value="<?php echo esc_attr( \Visuaro\ProductDesigner\Support\Units::formatDisplay( (float) $field( 'bleed_mm', '0' ), $unit ) ); ?>" style="width:90px" />
				<input type="number" step="<?php echo esc_attr( \Visuaro\ProductDesigner\Support\Units::inputStep( $unit ) ); ?>" min="0" name="visuaro[safe_mm]" value="<?php echo esc_attr( \Visuaro\ProductDesigner\Support\Units::formatDisplay( (float) $field( 'safe_mm', '3' ), $unit ) ); ?>" style="width:90px" />
			</span>
		</p>
		<p class="form-field">
			<label for="visuaro_target_dpi"><?php esc_html_e( 'Target DPI', 'visuaro-product-designer-for-woocommerce' ); ?></label>
			<input type="number" id="visuaro_target_dpi" min="36" max="2400" name="visuaro[target_dpi]" value="<?php echo esc_attr( $field( 'target_dpi', '' ) ); ?>" placeholder="<?php echo esc_attr( (string) \Visuaro\ProductDesigner\Admin\Settings\Settings::defaultDpi() ); ?>" style="width:90px" />
			<span class="description"><?php esc_html_e( 'Leave empty to use the store default (Settings, Print output).', 'visuaro-product-designer-for-woocommerce' ); ?></span>
		</p>
	</div>
	<div class="options_group">
		<p><strong><?php esc_html_e( 'Customer tools', 'visuaro-product-designer-for-woocommerce' ); ?></strong></p>
		<?php
		foreach ( array(
			'allow_text'      => __( 'Text', 'visuaro-product-designer-for-woocommerce' ),
			'allow_uploads'   => __( 'Image uploads', 'visuaro-product-designer-for-woocommerce' ),
			'allow_shapes'    => __( 'Shapes', 'visuaro-product-designer-for-woocommerce' ),
			'allow_clipart'   => __( 'Clipart library', 'visuaro-product-designer-for-woocommerce' ),
			'allow_qr'        => __( 'QR codes and barcodes', 'visuaro-product-designer-for-woocommerce' ),
			'require_design'  => __( 'Require a design before adding to cart', 'visuaro-product-designer-for-woocommerce' ),
		) as $key => $label ) :
			$checked = array_key_exists( $key, $settings ) ? (bool) $settings[ $key ] : 'require_design' !== $key;
			?>
			<p class="form-field">
				<label for="visuaro_<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
				<input type="checkbox" id="visuaro_<?php echo esc_attr( $key ); ?>" name="visuaro[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( $checked ); ?> />
			</p>
		<?php endforeach; ?>
		<p class="form-field">
			<label for="visuaro_editor_layout"><?php esc_html_e( 'Customer layout', 'visuaro-product-designer-for-woocommerce' ); ?></label>
			<select id="visuaro_editor_layout" name="visuaro[editor_layout]">
				<?php
				foreach ( array(
					''       => __( 'Store default (Settings, General)', 'visuaro-product-designer-for-woocommerce' ),
					'studio' => __( 'Full studio', 'visuaro-product-designer-for-woocommerce' ),
					'simple' => __( 'Simple', 'visuaro-product-designer-for-woocommerce' ),
				) as $value => $label ) :
					?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( (string) $field( 'editor_layout', '' ), $value ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p class="form-field">
			<label for="visuaro_max_layers"><?php esc_html_e( 'Max objects', 'visuaro-product-designer-for-woocommerce' ); ?></label>
			<input type="number" id="visuaro_max_layers" min="1" max="2000" name="visuaro[max_layers]" value="<?php echo esc_attr( $field( 'max_layers', '200' ) ); ?>" style="width:90px" />
		</p>
	</div>
	<?php
	/**
	 * Fires inside the product Designer tab, for extra product options.
	 *
	 * @since 1.0.0
	 * @param WP_Post $post Product post.
	 */
	do_action( 'visuaro/product/tab/fields', $post );
	?>
	<div class="options_group">
		<p><strong><?php esc_html_e( 'Pricing overrides (leave blank to use global settings)', 'visuaro-product-designer-for-woocommerce' ); ?></strong></p>
		<?php
		foreach ( array(
			'pricing_base'           => __( 'Customization fee', 'visuaro-product-designer-for-woocommerce' ),
			'pricing_per_print_area' => __( 'Per print area used', 'visuaro-product-designer-for-woocommerce' ),
			'pricing_per_text'       => __( 'Per text object', 'visuaro-product-designer-for-woocommerce' ),
			'pricing_per_image'      => __( 'Per image', 'visuaro-product-designer-for-woocommerce' ),
			'pricing_per_upload'     => __( 'Per uploaded file', 'visuaro-product-designer-for-woocommerce' ),
			'pricing_per_cm2'        => __( 'Per square cm covered', 'visuaro-product-designer-for-woocommerce' ),
		) as $key => $label ) :
			?>
			<p class="form-field">
				<label for="visuaro_<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?> (<?php echo esc_html( get_woocommerce_currency_symbol() ); ?>)</label>
				<input type="number" step="0.01" min="0" id="visuaro_<?php echo esc_attr( $key ); ?>" name="visuaro[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $field( $key ) ); ?>" style="width:120px" />
			</p>
		<?php endforeach; ?>
	</div>
</div>
