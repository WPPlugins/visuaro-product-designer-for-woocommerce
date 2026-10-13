<?php
/**
 * "Print files ready" store email.
 *
 * @package Visuaro\ProductDesigner
 */

declare(strict_types=1);

namespace Visuaro\ProductDesigner\Integrations\WooCommerce\Emails;

defined( 'ABSPATH' ) || exit;

/**
 * Sent to the store when the print files of a designed order item are ready,
 * with secure download links (valid seven days) and, optionally, the files
 * attached. Enable, disable and edit it under WooCommerce, Settings, Emails.
 */
final class PrintFilesReadyEmail extends \WC_Email {

	/** @var list<array{label: string, url: string}> */
	public $links = array();

	/** @var list<string> */
	private $files = array();

	public function __construct() {
		$this->id             = 'visuaro_print_files_ready';
		$this->title          = __( 'Visuaro: print files ready', 'visuaro-product-designer-for-woocommerce' );
		$this->description    = __( 'Sent to the store when the print files of a designed order item have been generated, with secure download links.', 'visuaro-product-designer-for-woocommerce' );
		$this->template_base  = VISUARO_PATH . 'templates/';
		$this->template_html  = 'emails/print-files-ready.php';
		$this->template_plain = 'emails/plain/print-files-ready.php';
		$this->placeholders   = array(
			'{order_number}' => '',
		);
		parent::__construct();
		$this->recipient = $this->get_option( 'recipient', get_option( 'admin_email' ) );
	}

	public function get_default_subject(): string {
		return __( '[{site_title}] Print files ready for order #{order_number}', 'visuaro-product-designer-for-woocommerce' );
	}

	public function get_default_heading(): string {
		return __( 'Print files ready', 'visuaro-product-designer-for-woocommerce' );
	}

	/**
	 * @param \WC_Order                               $order Order.
	 * @param list<array{label: string, url: string}> $links Download links.
	 * @param list<string>                            $files Local paths to attach (may be empty).
	 */
	public function trigger( \WC_Order $order, array $links, array $files = array() ): void {
		$this->setup_locale();
		$this->object                         = $order;
		$this->links                          = $links;
		$this->files                          = $files;
		$this->placeholders['{order_number}'] = $order->get_order_number();
		if ( $this->is_enabled() && $this->get_recipient() ) {
			$this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		}
		$this->restore_locale();
	}

	/** @return list<string> */
	public function get_attachments(): array {
		return array_values( array_filter( $this->files, 'is_readable' ) );
	}

	public function get_content_html(): string {
		return wc_get_template_html(
			$this->template_html,
			array(
				'order'         => $this->object,
				'links'         => $this->links,
				'email_heading' => $this->get_heading(),
				'sent_to_admin' => true,
				'plain_text'    => false,
				'email'         => $this,
			),
			'',
			$this->template_base
		);
	}

	public function get_content_plain(): string {
		return wc_get_template_html(
			$this->template_plain,
			array(
				'order'         => $this->object,
				'links'         => $this->links,
				'email_heading' => $this->get_heading(),
				'sent_to_admin' => true,
				'plain_text'    => true,
				'email'         => $this,
			),
			'',
			$this->template_base
		);
	}

	/** Recipient field in WooCommerce, Settings, Emails. */
	public function init_form_fields(): void {
		parent::init_form_fields();
		$this->form_fields = array_merge(
			array(
				'recipient' => array(
					'title'       => __( 'Recipient(s)', 'visuaro-product-designer-for-woocommerce' ),
					'type'        => 'text',
					/* translators: %s: admin email */
					'description' => sprintf( __( 'Comma separated. Defaults to %s.', 'visuaro-product-designer-for-woocommerce' ), '<code>' . esc_html( (string) get_option( 'admin_email' ) ) . '</code>' ),
					'placeholder' => '',
					'default'     => '',
					'desc_tip'    => false,
				),
			),
			$this->form_fields
		);
	}
}
