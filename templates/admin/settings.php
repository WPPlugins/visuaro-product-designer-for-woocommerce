<?php
/**
 * Settings view, generated from SettingsSchema.
 *
 * @var array<string, mixed>       $values
 * @var list<array<string, mixed>> $sections
 * @var string                     $nonce
 * @var string                     $docs_url
 * @var string                     $currency
 * @package Visuaro\ProductDesigner
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variables are local to the method that includes this file.
?>
<form method="post" class="dsgn-settings">
	<input type="hidden" name="_dsgn_nonce" value="<?php echo esc_attr( $nonce ); ?>">
	<input type="hidden" name="dsgn_action" value="save">
	<nav class="nav-tab-wrapper dsgn-tabs" data-dsgn-tabs>
		<?php foreach ( $sections as $section ) : ?>
			<a href="#dsgn-tab-<?php echo esc_attr( (string) $section['id'] ); ?>" class="nav-tab"><?php echo esc_html( (string) $section['title'] ); ?></a>
		<?php endforeach; ?>
	</nav>
	<?php foreach ( $sections as $section ) : ?>
		<section id="dsgn-tab-<?php echo esc_attr( (string) $section['id'] ); ?>" class="dsgn-tab">
			<?php if ( ! empty( $section['intro'] ) ) : ?>
				<p class="dsgn-tab__intro"><?php echo esc_html( (string) $section['intro'] ); ?></p>
			<?php endif; ?>
			<table class="form-table" role="presentation">
				<?php
				foreach ( (array) $section['fields'] as $field ) :
					$key   = (string) $field['key'];
					$type  = (string) ( $field['type'] ?? 'text' );
					$name  = 's[' . $key . ']';
					$id    = 'dsgn-setting-' . $key;
					$value = $values[ $key ] ?? '';
					?>
					<tr>
						<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( (string) $field['label'] ); ?></label></th>
						<td>
							<?php
							switch ( $type ) {
								case 'checkbox':
									printf( '<label><input type="checkbox" id="%1$s" name="%2$s" value="1" %3$s> %4$s</label>', esc_attr( $id ), esc_attr( $name ), checked( ! empty( $value ), true, false ), esc_html( (string) ( $field['description'] ?? '' ) ) );
									break;
								case 'select':
									printf( '<select id="%1$s" name="%2$s">', esc_attr( $id ), esc_attr( $name ) );
									foreach ( (array) $field['options'] as $option => $label ) {
										printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( (string) $option ), selected( (string) $value, (string) $option, false ), esc_html( (string) $label ) );
									}
									echo '</select>';
									break;
								case 'multicheck':
									echo '<fieldset id="' . esc_attr( $id ) . '" class="dsgn-multicheck"><legend class="screen-reader-text">' . esc_html( (string) $field['label'] ) . '</legend>';
									foreach ( (array) $field['options'] as $option => $label ) {
										printf( '<label><input type="checkbox" name="%1$s[]" value="%2$s" %3$s> %4$s</label>', esc_attr( $name ), esc_attr( (string) $option ), checked( in_array( (string) $option, array_map( 'strval', (array) $value ), true ), true, false ), esc_html( (string) $label ) );
									}
									echo '</fieldset>';
									break;
								case 'number':
									printf( '<input type="number" id="%1$s" name="%2$s" value="%3$s" min="%4$s" max="%5$s" step="1" class="small-text">', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) (int) $value ), esc_attr( (string) ( $field['min'] ?? 0 ) ), esc_attr( (string) ( $field['max'] ?? '' ) ) );
									break;
								case 'money':
									printf( '<span class="dsgn-money">%1$s <input type="number" id="%2$s" name="%3$s" value="%4$s" min="0" step="0.01" class="small-text"></span>', esc_html( $currency ), esc_attr( $id ), esc_attr( $name ), esc_attr( (string) (float) $value ) );
									break;
								case 'color':
									// Native colour picker: it needs a six digit hex value, so an empty or short value shows the default.
									$hex = is_scalar( $value ) && preg_match( '/^#[0-9a-fA-F]{6}$/', (string) $value ) ? (string) $value : (string) ( $field['default'] ?? '#2563eb' );
									printf( '<input type="color" id="%1$s" name="%2$s" value="%3$s" class="dsgn-color" data-dsgn-color>', esc_attr( $id ), esc_attr( $name ), esc_attr( $hex ) );
									break;
								case 'list':
									printf( '<input type="text" id="%1$s" name="%2$s" value="%3$s" class="large-text">', esc_attr( $id ), esc_attr( $name ), esc_attr( implode( ', ', array_map( 'strval', (array) $value ) ) ) );
									break;
								case 'textarea':
									printf( '<textarea id="%1$s" name="%2$s" rows="4" class="large-text">%3$s</textarea>', esc_attr( $id ), esc_attr( $name ), esc_textarea( is_scalar( $value ) ? (string) $value : '' ) );
									break;
								case 'secret':
									printf( '<input type="password" id="%1$s" name="%2$s" value="" class="regular-text" autocomplete="new-password" placeholder="%3$s">', esc_attr( $id ), esc_attr( $name ), '' !== (string) $value ? esc_attr__( 'Stored. Type a new value to replace it.', 'visuaro-product-designer-for-woocommerce' ) : '' );
									break;
								case 'custom':
									/**
									 * Renders a custom settings field.
									 *
									 * @since 1.0.0
									 * @param array<string, mixed> $field  Field definition.
									 * @param array<string, mixed> $values All settings.
									 */
									do_action( 'visuaro/settings/render_field', $field, $values );
									break;
								default:
									printf( '<input type="text" id="%1$s" name="%2$s" value="%3$s" class="regular-text" placeholder="%4$s">', esc_attr( $id ), esc_attr( $name ), esc_attr( is_scalar( $value ) ? (string) $value : '' ), esc_attr( (string) ( $field['placeholder'] ?? '' ) ) );
							}
							if ( ! empty( $field['suffix'] ) && in_array( $type, array( 'number', 'text' ), true ) ) {
								echo ' <span class="dsgn-suffix">' . esc_html( (string) $field['suffix'] ) . '</span>';
							}
							if ( 'checkbox' !== $type && ! empty( $field['description'] ) ) {
								echo '<p class="description">' . esc_html( (string) $field['description'] ) . '</p>';
							}
							if ( ! empty( $field['help'] ) ) {
								printf( '<p class="dsgn-learn"><a href="%1$s">%2$s</a></p>', esc_url( $docs_url . '#setting-' . $key ), esc_html__( 'Learn more', 'visuaro-product-designer-for-woocommerce' ) );
							}
							?>
						</td>
					</tr>
				<?php endforeach; ?>
			</table>
		</section>
	<?php endforeach; ?>
	<p class="submit"><button class="button button-primary"><?php esc_html_e( 'Save settings', 'visuaro-product-designer-for-woocommerce' ); ?></button></p>
</form>
