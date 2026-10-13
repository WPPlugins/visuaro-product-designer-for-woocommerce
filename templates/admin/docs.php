<?php
/**
 * Help and docs view.
 *
 * @var list<array<string, mixed>> $topics
 * @var list<array<string, mixed>> $sections
 * @var string                     $settings
 * @package Visuaro\ProductDesigner
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variables are local to the method that includes this file.
?>
<div class="dsgn-docs">
	<nav class="dsgn-docs__toc" aria-label="<?php esc_attr_e( 'Contents', 'visuaro-product-designer-for-woocommerce' ); ?>">
		<label class="screen-reader-text" for="dsgn-docs-search"><?php esc_html_e( 'Search the documentation', 'visuaro-product-designer-for-woocommerce' ); ?></label>
		<input type="search" id="dsgn-docs-search" class="dsgn-docs__search" placeholder="<?php esc_attr_e( 'Search the docs', 'visuaro-product-designer-for-woocommerce' ); ?>" data-dsgn-docs-search>
		<ol>
			<?php foreach ( $topics as $topic ) : ?>
				<li><a href="#<?php echo esc_attr( (string) $topic['id'] ); ?>"><?php echo esc_html( (string) $topic['title'] ); ?></a></li>
			<?php endforeach; ?>
			<li><a href="#settings-reference"><?php esc_html_e( 'Settings reference', 'visuaro-product-designer-for-woocommerce' ); ?></a></li>
		</ol>
	</nav>
	<div class="dsgn-docs__body">
		<?php foreach ( $topics as $topic ) : ?>
			<section id="<?php echo esc_attr( (string) $topic['id'] ); ?>" class="dsgn-docs__topic" data-dsgn-doc>
				<h2><?php echo esc_html( (string) $topic['title'] ); ?></h2>
				<?php foreach ( (array) $topic['blocks'] as $block ) : ?>
					<?php if ( isset( $block['p'] ) ) : ?>
						<p><?php echo esc_html( (string) $block['p'] ); ?></p>
					<?php elseif ( isset( $block['steps'] ) ) : ?>
						<ol>
							<?php foreach ( (array) $block['steps'] as $step ) : ?>
								<li><?php echo esc_html( (string) $step ); ?></li>
							<?php endforeach; ?>
						</ol>
					<?php elseif ( isset( $block['list'] ) ) : ?>
						<ul>
							<?php foreach ( (array) $block['list'] as $item ) : ?>
								<li><?php echo esc_html( (string) $item ); ?></li>
							<?php endforeach; ?>
						</ul>
					<?php elseif ( isset( $block['terms'] ) ) : ?>
						<dl>
							<?php foreach ( (array) $block['terms'] as $term => $definition ) : ?>
								<dt><?php echo esc_html( (string) $term ); ?></dt>
								<dd><?php echo esc_html( (string) $definition ); ?></dd>
							<?php endforeach; ?>
						</dl>
					<?php endif; ?>
				<?php endforeach; ?>
			</section>
		<?php endforeach; ?>
		<section id="settings-reference" class="dsgn-docs__topic" data-dsgn-doc>
			<h2><?php esc_html_e( 'Settings reference', 'visuaro-product-designer-for-woocommerce' ); ?></h2>
			<p>
				<?php
				printf(
					/* translators: %s: link to the settings screen */
					esc_html__( 'Every option on %s, tab by tab.', 'visuaro-product-designer-for-woocommerce' ),
					'<a href="' . esc_url( $settings ) . '">' . esc_html__( 'Visuaro, Settings', 'visuaro-product-designer-for-woocommerce' ) . '</a>'
				);
				?>
			</p>
			<?php foreach ( $sections as $section ) : ?>
				<h3><?php echo esc_html( (string) $section['title'] ); ?></h3>
				<?php if ( ! empty( $section['intro'] ) ) : ?>
					<p><?php echo esc_html( (string) $section['intro'] ); ?></p>
				<?php endif; ?>
				<dl>
					<?php foreach ( (array) $section['fields'] as $field ) : ?>
						<dt id="setting-<?php echo esc_attr( (string) $field['key'] ); ?>"><?php echo esc_html( (string) $field['label'] ); ?></dt>
						<dd>
							<?php echo esc_html( (string) ( $field['description'] ?? '' ) ); ?>
							<?php if ( ! empty( $field['help'] ) ) : ?>
								<br><?php echo esc_html( (string) $field['help'] ); ?>
							<?php endif; ?>
							<?php if ( ! empty( $field['options'] ) && in_array( $field['type'] ?? '', array( 'select', 'multicheck' ), true ) ) : ?>
								<br><span class="dsgn-docs__choices">
								<?php
								/* translators: %s: list of choices */
								echo esc_html( sprintf( __( 'Choices: %s.', 'visuaro-product-designer-for-woocommerce' ), implode( ', ', array_map( 'strval', (array) $field['options'] ) ) ) );
								?>
								</span>
							<?php endif; ?>
						</dd>
					<?php endforeach; ?>
				</dl>
			<?php endforeach; ?>
		</section>
	</div>
</div>
