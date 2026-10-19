<?php
/**
 * System status view.
 *
 * @var array<string, array{ok: bool, label: string, detail: string}> $report
 * @var int    $db_version
 * @var int    $db_latest
 * @var bool   $built
 * @var string $queue
 * @var list<array<string, mixed>> $jobs
 * @var int    $failed
 * @var list<array<string, mixed>> $audit
 * @var string $nonce
 * @package Visuaro\ProductDesigner
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variables are local to the method that includes this file.
?>
<div class="dsgn-columns">
	<div class="dsgn-panel">
		<h2><?php esc_html_e( 'Environment', 'visuaro-product-designer-for-woocommerce' ); ?></h2>
		<table class="widefat striped">
			<tbody>
			<?php foreach ( $report as $item ) : ?>
				<tr><td><?php echo esc_html( $item['label'] ); ?></td><td><?php echo $item['ok'] ? '<span style="color:#15803d">&#10003;</span>' : '<span style="color:#b45309">&#9888;</span>'; ?> <?php echo esc_html( $item['detail'] ); ?></td></tr>
			<?php endforeach; ?>
			<tr><td><?php esc_html_e( 'Database schema', 'visuaro-product-designer-for-woocommerce' ); ?></td><td><?php echo $db_version >= $db_latest ? '<span style="color:#15803d">&#10003;</span>' : '<span style="color:#b45309">&#9888;</span>'; ?> <?php echo esc_html( sprintf( 'v%d / v%d', $db_version, $db_latest ) ); ?></td></tr>
			<tr><td><?php esc_html_e( 'Editor bundle', 'visuaro-product-designer-for-woocommerce' ); ?></td><td><?php echo $built ? '<span style="color:#15803d">&#10003;</span> ' . esc_html__( 'Built', 'visuaro-product-designer-for-woocommerce' ) : '<span style="color:#b91c1c">&#10007;</span> ' . esc_html__( 'Missing: run npm install and npm run build', 'visuaro-product-designer-for-woocommerce' ); ?></td></tr>
			<?php $visuaro_sealed_ok = \Visuaro\ProductDesigner\Security\Token\SecretStore::sealedValuesReadable(); ?>
			<tr><td><?php esc_html_e( 'Saved keys and credentials', 'visuaro-product-designer-for-woocommerce' ); ?></td><td><?php echo $visuaro_sealed_ok ? '<span style="color:#15803d">&#10003;</span> ' . esc_html__( 'Readable', 'visuaro-product-designer-for-woocommerce' ) : '<span style="color:#b91c1c">&#10007;</span> ' . esc_html__( 'Not readable: the WordPress salts changed. Enter your API keys and credentials again, and define VISUARO_ENCRYPTION_KEY in wp-config.php to avoid this in future.', 'visuaro-product-designer-for-woocommerce' ); ?></td></tr>
			<tr><td><?php esc_html_e( 'Queue backend', 'visuaro-product-designer-for-woocommerce' ); ?></td><td><?php echo esc_html( $queue ); ?></td></tr>
			<tr><td><?php esc_html_e( 'Plugin version', 'visuaro-product-designer-for-woocommerce' ); ?></td><td><?php echo esc_html( VISUARO_VERSION ); ?></td></tr>
			</tbody>
		</table>
	</div>
	<div class="dsgn-panel">
		<h2><?php esc_html_e( 'Tools', 'visuaro-product-designer-for-woocommerce' ); ?></h2>
		<?php
		foreach ( array(
			'install_library' => __( 'Install bundled mockup library', 'visuaro-product-designer-for-woocommerce' ),
			'migrate'         => __( 'Run database migrations', 'visuaro-product-designer-for-woocommerce' ),
			'flush_cache'     => __( 'Flush Visuaro cache', 'visuaro-product-designer-for-woocommerce' ),
			'retry_failed'    => sprintf( /* translators: %d: count */ __( 'Retry failed jobs (%d)', 'visuaro-product-designer-for-woocommerce' ), $failed ),
			'rotate_secret'   => __( 'Rotate signing secret', 'visuaro-product-designer-for-woocommerce' ),
		) as $action => $label ) :
			?>
			<form method="post" style="margin:0 0 8px"><input type="hidden" name="_dsgn_nonce" value="<?php echo esc_attr( $nonce ); ?>"><input type="hidden" name="dsgn_action" value="<?php echo esc_attr( $action ); ?>"><button class="button"><?php echo esc_html( $label ); ?></button></form>
		<?php endforeach; ?>
		<p class="description"><?php esc_html_e( 'WP-CLI: wp visuaro doctor | migrate | cache flush | template install | render <design-uuid> | purge', 'visuaro-product-designer-for-woocommerce' ); ?></p>
	</div>
</div>
<div class="dsgn-panel">
	<h2><?php esc_html_e( 'Recent jobs', 'visuaro-product-designer-for-woocommerce' ); ?></h2>
	<table class="widefat striped"><thead><tr><th>ID</th><th><?php esc_html_e( 'Type', 'visuaro-product-designer-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Status', 'visuaro-product-designer-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Attempts', 'visuaro-product-designer-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Error', 'visuaro-product-designer-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Created', 'visuaro-product-designer-for-woocommerce' ); ?></th></tr></thead><tbody>
	<?php
	foreach ( $jobs as $job ) :
		?>
		<tr><td><?php echo (int) $job['id']; ?></td><td><?php echo esc_html( (string) $job['type'] ); ?></td><td><?php echo esc_html( (string) $job['status'] ); ?></td><td><?php echo (int) $job['attempts']; ?></td><td><?php echo esc_html( (string) ( $job['last_error'] ?? '' ) ); ?></td><td><?php echo esc_html( (string) $job['created_at'] ); ?></td></tr><?php endforeach; ?>
	</tbody></table>
</div>
<div class="dsgn-panel">
	<h2><?php esc_html_e( 'Audit log', 'visuaro-product-designer-for-woocommerce' ); ?></h2>
	<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'When', 'visuaro-product-designer-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Who', 'visuaro-product-designer-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Action', 'visuaro-product-designer-for-woocommerce' ); ?></th><th><?php esc_html_e( 'Subject', 'visuaro-product-designer-for-woocommerce' ); ?></th><th>IP</th></tr></thead><tbody>
	<?php
	foreach ( $audit as $entry ) :
		?>
		<?php $user = (int) $entry['actor_id'] > 0 ? get_userdata( (int) $entry['actor_id'] ) : null; ?><tr><td><?php echo esc_html( (string) $entry['created_at'] ); ?></td><td><?php echo esc_html( $user ? $user->user_login : __( 'guest', 'visuaro-product-designer-for-woocommerce' ) ); ?></td><td><?php echo esc_html( (string) $entry['action'] ); ?></td><td><?php echo esc_html( $entry['subject_type'] . ' ' . $entry['subject_id'] ); ?></td><td><?php echo esc_html( (string) $entry['ip'] ); ?></td></tr><?php endforeach; ?>
	</tbody></table>
</div>
