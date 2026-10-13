<?php
/**
 * Pro upgrade banner.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * A small, dismissible note about the Pro edition, shown only on Visuaro's
 * own screens (dashboard, templates, fonts, production, settings, status and
 * docs). It never appears on the WordPress dashboard, the Plugins screen, the
 * product editor or any other admin page, makes no remote request and loads
 * nothing from another server. Dismissing it is remembered per user for 30
 * days. The Pro edition never shows it.
 */
final class UpgradeBanner {

	private const META   = 'visuaro_upgrade_banner_dismissed';
	private const SNOOZE = 30 * DAY_IN_SECONDS;
	private const ACTION = 'visuaro_dismiss_upgrade_banner';
	private const URL    = 'https://propluginslab.io/shop/plugins/pro-plugins/visuaro-product-designer-for-woocommerce/';

	public function register(): void {
		if ( defined( 'VISUARO_PRO_VERSION' ) ) {
			return;
		}
		add_action( 'admin_notices', array( $this, 'render' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'dismiss' ) );
	}

	private function shouldShow(): bool {
		global $plugin_page;
		$page = is_string( $plugin_page ) ? $plugin_page : '';
		if ( 'visuaro' !== $page && 0 !== strpos( $page, 'visuaro-' ) ) {
			return false;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return false;
		}
		$dismissed = (int) get_user_meta( get_current_user_id(), self::META, true );
		return 0 === $dismissed || ( time() - $dismissed ) > self::SNOOZE;
	}

	public function render(): void {
		if ( ! $this->shouldShow() ) {
			return;
		}
		$upgrade  = add_query_arg(
			array(
				'utm_source'   => 'wp-plugin',
				'utm_medium'   => 'banner',
				'utm_campaign' => 'visuaro-product-designer-for-woocommerce',
			),
			self::URL
		);
		$dismiss  = wp_nonce_url( add_query_arg( 'action', self::ACTION, admin_url( 'admin-post.php' ) ), self::ACTION );
		$features = array(
			__( 'AI background removal, upscaling and vectorizing, with no API key needed', 'visuaro-product-designer-for-woocommerce' ),
			__( 'Live co-editing, comments, approvals and share links', 'visuaro-product-designer-for-woocommerce' ),
			__( 'DTF gang sheets, white underbase, separations, embroidery and cutter files', 'visuaro-product-designer-for-woocommerce' ),
			__( 'ICC colour profiles, rule based pricing, print vendor dispatch and cloud storage', 'visuaro-product-designer-for-woocommerce' ),
		);
		?>
		<div class="notice dsgn-notice dsgn-upgrade">
			<div class="dsgn-upgrade__body">
				<p class="dsgn-upgrade__title"><?php esc_html_e( 'Run a full print shop with Visuaro Pro', 'visuaro-product-designer-for-woocommerce' ); ?></p>
				<ul class="dsgn-upgrade__list">
					<?php foreach ( $features as $visuaro_feature ) : ?>
						<li><?php echo esc_html( $visuaro_feature ); ?></li>
					<?php endforeach; ?>
				</ul>
			</div>
			<div class="dsgn-upgrade__actions">
				<a class="button button-primary" href="<?php echo esc_url( $upgrade ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Upgrade to Pro', 'visuaro-product-designer-for-woocommerce' ); ?></a>
				<a class="dsgn-upgrade__dismiss" href="<?php echo esc_url( $dismiss ); ?>"><?php esc_html_e( 'Dismiss', 'visuaro-product-designer-for-woocommerce' ); ?></a>
			</div>
		</div>
		<?php
	}

	/** Remembers that this user dismissed the banner, then goes back. */
	public function dismiss(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'visuaro-product-designer-for-woocommerce' ), 403 );
		}
		check_admin_referer( self::ACTION );
		update_user_meta( get_current_user_id(), self::META, time() );
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url( 'admin.php?page=visuaro' ) );
		exit;
	}
}
