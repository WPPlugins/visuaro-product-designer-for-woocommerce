<?php
/**
 * Dashboard view.
 *
 * @var array<string, int|float>   $stats
 * @var int                        $failed_jobs
 * @var list<array<string, mixed>> $recent_jobs
 * @var int                        $products
 * @var int                        $template_count
 * @var bool                       $can_samples
 * @var array<string, int>         $samples
 * @package Visuaro\ProductDesigner
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variables are local to the method that includes this file.
$cards = array(
	array( __( 'Editor opens', 'visuaro-product-designer-for-woocommerce' ), (string) $stats['editor_opens'], '' ),
	array( __( 'Designs saved', 'visuaro-product-designer-for-woocommerce' ), (string) $stats['designs_saved'], '' ),
	array( __( 'Added to cart', 'visuaro-product-designer-for-woocommerce' ), (string) $stats['add_to_cart'], sprintf( /* translators: %s: percentage */ __( '%s%% of opens', 'visuaro-product-designer-for-woocommerce' ), $stats['conversion'] ) ),
	array( __( 'Print check blocks', 'visuaro-product-designer-for-woocommerce' ), (string) $stats['preflight_blocks'], '' ),
	array( __( 'Awaiting print files', 'visuaro-product-designer-for-woocommerce' ), (string) $stats['orders_pending'], '' ),
	array( __( 'Ready for production', 'visuaro-product-designer-for-woocommerce' ), (string) $stats['orders_ready'], '' ),
);
?>
<div class="dsgn-cards">
	<?php foreach ( $cards as $card ) : ?>
		<div class="dsgn-card"><span class="dsgn-card__label"><?php echo esc_html( $card[0] ); ?></span><span class="dsgn-card__value"><?php echo esc_html( $card[1] ); ?></span><span class="dsgn-card__hint"><?php echo esc_html( $card[2] ); ?></span></div>
	<?php endforeach; ?>
</div>
<div class="dsgn-columns">
	<div class="dsgn-panel">
		<h2><?php esc_html_e( 'Getting started', 'visuaro-product-designer-for-woocommerce' ); ?></h2>
		<ol class="dsgn-steps">
			<li><?php echo wp_kses_post( sprintf( /* translators: %s: link */ __( 'Install the bundled mockup library under %s and draw print areas on the products you sell.', 'visuaro-product-designer-for-woocommerce' ), '<a href="' . esc_url( admin_url( 'admin.php?page=visuaro-templates' ) ) . '">' . esc_html__( 'Templates', 'visuaro-product-designer-for-woocommerce' ) . '</a>' ) ); ?></li>
			<li><?php esc_html_e( 'Edit a product, open the Designer tab, enable the designer and pick a template.', 'visuaro-product-designer-for-woocommerce' ); ?></li>
			<li><?php echo wp_kses_post( sprintf( /* translators: %s: link */ __( 'Set surcharges under %s. Prices are always calculated on the server.', 'visuaro-product-designer-for-woocommerce' ), '<a href="' . esc_url( admin_url( 'admin.php?page=visuaro-pricing' ) ) . '">' . esc_html__( 'Pricing rules', 'visuaro-product-designer-for-woocommerce' ) . '</a>' ) ); ?></li>
			<li><?php echo wp_kses_post( sprintf( /* translators: %s: link */ __( 'Upload TrueType fonts under %s so PDF print files embed live text.', 'visuaro-product-designer-for-woocommerce' ), '<a href="' . esc_url( admin_url( 'admin.php?page=visuaro-fonts' ) ) . '">' . esc_html__( 'Fonts', 'visuaro-product-designer-for-woocommerce' ) . '</a>' ) ); ?></li>
		</ol>
		<p><?php echo esc_html( sprintf( /* translators: 1: products, 2: templates */ __( '%1$d products have the designer enabled. %2$d mockup templates are installed.', 'visuaro-product-designer-for-woocommerce' ), $products, $template_count ) ); ?></p>
		<?php if ( $can_samples ) : ?>
			<h3><?php esc_html_e( 'Sample products', 'visuaro-product-designer-for-woocommerce' ); ?></h3>
			<form method="post">
				<?php wp_nonce_field( 'visuaro_samples', '_dsgn_nonce' ); ?>
				<?php if ( array() === $samples ) : ?>
					<p><?php esc_html_e( 'See the designer at work in one click: a T-shirt, a hoodie, a mug, a tote bag and a cap, ready to design. They are private, so only store staff can see them.', 'visuaro-product-designer-for-woocommerce' ); ?></p>
					<button type="submit" class="button button-primary" name="dsgn_action" value="create_samples"><?php esc_html_e( 'Create sample products', 'visuaro-product-designer-for-woocommerce' ); ?></button>
				<?php else : ?>
					<ul>
						<?php foreach ( $samples as $sample_id ) : ?>
							<li><a href="<?php echo esc_url( (string) get_permalink( $sample_id ) ); ?>"><?php echo esc_html( get_post_field( 'post_title', $sample_id ) ); ?></a> (<a href="<?php echo esc_url( (string) get_edit_post_link( $sample_id, 'raw' ) ); ?>"><?php esc_html_e( 'Edit', 'visuaro-product-designer-for-woocommerce' ); ?></a>)</li>
						<?php endforeach; ?>
					</ul>
					<button type="submit" class="button" name="dsgn_action" value="remove_samples"><?php esc_html_e( 'Remove sample products', 'visuaro-product-designer-for-woocommerce' ); ?></button>
				<?php endif; ?>
			</form>
		<?php endif; ?>
	</div>
	<div class="dsgn-panel">
		<h2><?php esc_html_e( 'Background jobs', 'visuaro-product-designer-for-woocommerce' ); ?></h2>
		<?php if ( $failed_jobs > 0 ) : ?>
			<p class="dsgn-warning"><?php echo esc_html( sprintf( /* translators: %d: count */ __( '%d jobs failed. Review them under Status and tools.', 'visuaro-product-designer-for-woocommerce' ), $failed_jobs ) ); ?></p>
		<?php endif; ?>
		<table class="widefat striped">
			<thead><tr><th><?php esc_html_e( 'Type', 'visuaro-product-designer-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Status', 'visuaro-product-designer-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Attempts', 'visuaro-product-designer-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Created', 'visuaro-product-designer-for-woocommerce' ); ?></th></tr></thead>
			<tbody>
			<?php if ( array() === $recent_jobs ) : ?>
				<tr><td colspan="4"><?php esc_html_e( 'No jobs yet.', 'visuaro-product-designer-for-woocommerce' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $recent_jobs as $job ) : ?>
				<tr><td><?php echo esc_html( (string) $job['type'] ); ?></td><td><?php echo esc_html( (string) $job['status'] ); ?></td><td><?php echo esc_html( (string) $job['attempts'] ); ?></td><td><?php echo esc_html( (string) $job['created_at'] ); ?></td></tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>
</div>
