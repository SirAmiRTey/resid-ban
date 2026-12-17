<?php
/**
 * WooCommerce submenu registration, strictly scoped admin asset loading, and page data contract.
 *
 * @package SirAmirTey\ResidBan
 */

namespace SirAmirTey\ResidBan;

defined( 'ABSPATH' ) || exit;

/**
 * Class Admin_Page
 */
class Admin_Page {

	/**
	 * Admin submenu slug under WooCommerce.
	 *
	 * @var string
	 */
	const MENU_SLUG = 'resid-ban';

	/**
	 * Required capability for accessing plugin settings.
	 *
	 * @var string
	 */
	const CAPABILITY = 'manage_woocommerce';

	/**
	 * Hook suffix returned by add_submenu_page().
	 *
	 * @var string
	 */
	private $page_hook = '';

	/**
	 * Settings service.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Message formatter.
	 *
	 * @var Message_Formatter
	 */
	private $formatter;

	/**
	 * Dispatcher service.
	 *
	 * @var Dispatcher
	 */
	private $dispatcher;

	/**
	 * Constructor.
	 *
	 * @param Settings          $settings   Settings service.
	 * @param Message_Formatter $formatter  Message formatter.
	 * @param Dispatcher        $dispatcher Notification dispatcher.
	 */
	public function __construct( Settings $settings, Message_Formatter $formatter, Dispatcher $dispatcher ) {
		$this->settings   = $settings;
		$this->formatter  = $formatter;
		$this->dispatcher = $dispatcher;
	}

	/**
	 * Register WordPress admin menu and asset hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 99 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Register top-level admin menu item directly below WooCommerce Payments.
	 *
	 * @return void
	 */
	public function register_menu(): void {
		$icon_svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="black" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 3h16v18l-3-2-2.5 2L12 19l-2.5 2L7 19l-3 2V3z"/><line x1="8" y1="8" x2="16" y2="8"/><line x1="8" y1="12" x2="16" y2="12"/><line x1="8" y1="16" x2="12" y2="16"/></svg>';
		$icon_uri = 'data:image/svg+xml;base64,' . base64_encode( $icon_svg );

		$hook = add_menu_page(
			__( 'رسیدبان — مدیریت فیش بانکی و اطلاع‌رسانی سفارش', 'resid-ban' ),
			__( 'رسیدبان', 'resid-ban' ),
			self::CAPABILITY,
			self::MENU_SLUG,
			array( $this, 'render_page' ),
			$icon_uri,
			$this->resolve_menu_position_below_payments()
		);

		if ( is_string( $hook ) ) {
			$this->page_hook = $hook;
		}
	}

	/**
	 * Resolve a menu position immediately below WooCommerce Payments (or WooCommerce if absent).
	 *
	 * @return float|int
	 */
	private function resolve_menu_position_below_payments() {
		global $menu;

		$payments_pos  = null;
		$woocommerce_pos = null;

		if ( is_array( $menu ) ) {
			foreach ( $menu as $pos => $item ) {
				if ( ! is_array( $item ) || empty( $item[2] ) ) {
					continue;
				}
				$slug  = strtolower( (string) $item[2] );
				$label = isset( $item[0] ) ? wp_strip_all_tags( (string) $item[0] ) : '';

				if ( 'woocommerce' === $slug ) {
					$woocommerce_pos = (float) $pos;
				}

				if (
					false !== strpos( $slug, 'tab=checkout' )
					|| false !== strpos( $slug, 'payments' )
					|| 0 === strpos( $label, 'پرداخت' )
				) {
					$payments_pos = (float) $pos;
					break;
				}
			}
		}

		$anchor    = null !== $payments_pos ? $payments_pos : ( null !== $woocommerce_pos ? $woocommerce_pos : 56.0 );
		$candidate = $anchor + 0.25;

		if ( is_array( $menu ) ) {
			while ( isset( $menu[ (string) $candidate ] ) ) {
				$candidate += 0.05;
			}
		}

		return $candidate;
	}

	/**
	 * Enqueue admin tokens, CSS, and JS strictly on this plugin's settings page.
	 *
	 * @param string $hook_suffix Current admin screen hook suffix.
	 * @return void
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( '' === $this->page_hook || $hook_suffix !== $this->page_hook ) {
			return;
		}

		wp_enqueue_style(
			'rb-tokens',
			RESID_BAN_PLUGIN_URL . 'assets/css/tokens.css',
			array(),
			RESID_BAN_VERSION
		);

		wp_enqueue_style(
			'rb-admin',
			RESID_BAN_PLUGIN_URL . 'assets/css/admin.css',
			array( 'rb-tokens' ),
			RESID_BAN_VERSION
		);

		wp_enqueue_script(
			'rb-admin',
			RESID_BAN_PLUGIN_URL . 'assets/js/admin.js',
			array(),
			RESID_BAN_VERSION,
			true
		);

		wp_localize_script(
			'rb-admin',
			'residBanAdmin',
			$this->get_page_data()
		);
	}

	/**
	 * Build the exact data contract shared between templates/admin-page.php and window.residBanAdmin.
	 *
	 * @return array<string, mixed>
	 */
	public function get_page_data(): array {
		$hpos_enabled = class_exists( '\\Automattic\\WooCommerce\\Utilities\\OrderUtil' )
			&& method_exists( '\\Automattic\\WooCommerce\\Utilities\\OrderUtil', 'custom_orders_table_usage_is_enabled' )
			&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();

		$channels_data = array();
		foreach ( $this->dispatcher->get_channels() as $channel ) {
			$channels_data[] = array(
				'id'         => $channel->get_id(),
				'label'      => $channel->get_label(),
				'status'     => 'active',
				'enabled'    => $channel->is_enabled(),
				'configured' => $channel->is_configured(),
			);
		}

		// Planned extension channels showing ready-for-extension architecture.
		$channels_data[] = array(
			'id'         => 'rubika',
			'label'      => __( 'روبیکا (Rubika)', 'resid-ban' ),
			'status'     => 'coming_soon',
			'enabled'    => false,
			'configured' => false,
		);
		$channels_data[] = array(
			'id'         => 'bale',
			'label'      => __( 'بله (Bale)', 'resid-ban' ),
			'status'     => 'coming_soon',
			'enabled'    => false,
			'configured' => false,
		);

		return array(
			'restUrl'             => esc_url_raw( rest_url( REST_Controller::REST_NAMESPACE . '/' ) ),
			'nonce'               => wp_create_nonce( 'wp_rest' ),
			'settings'            => $this->settings->get_public_settings(),
			'orderStatuses'       => $this->get_order_statuses(),
			'templateTags'        => $this->formatter->get_supported_tags(),
			'sampleData'          => $this->formatter->build_sample_order_data(),
			'logs'                => $this->settings->get_logs(),
			'channels'            => $channels_data,
			'bacsPreviewAccounts' => $this->settings->get_wc_bacs_preview_accounts(),
			'env'                 => array(
				'php_version'                => PHP_VERSION,
				'wc_version'                 => defined( 'WC_VERSION' ) ? WC_VERSION : '',
				'hpos_enabled'               => $hpos_enabled,
				'action_scheduler_available' => function_exists( 'as_enqueue_async_action' ),
				'wp_cron_disabled'           => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
			),
			'workerCode'          => Settings::get_cloudflare_worker_code(),
		);
	}

	/**
	 * Render the plugin settings template.
	 *
	 * @return void
	 */
	public function render_page(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'شما مجوز مشاهده این صفحه را ندارید.', 'resid-ban' ) );
		}

		$page_data = $this->get_page_data();
		$template  = RESID_BAN_PLUGIN_DIR . 'templates/admin-page.php';

		if ( file_exists( $template ) ) {
			include $template;
		}
	}

	/**
	 * Return WooCommerce order statuses as an associative slug => label map without `wc-` prefix.
	 *
	 * @return array<string, string>
	 */
	private function get_order_statuses(): array {
		$raw = function_exists( 'wc_get_order_statuses' ) ? wc_get_order_statuses() : array();
		if ( ! is_array( $raw ) || empty( $raw ) ) {
			$raw = array(
				'wc-pending'    => __( 'در انتظار پرداخت', 'resid-ban' ),
				'wc-processing' => __( 'در حال انجام', 'resid-ban' ),
				'wc-on-hold'    => __( 'در انتظار بررسی', 'resid-ban' ),
				'wc-completed'  => __( 'تکمیل شده', 'resid-ban' ),
				'wc-cancelled'  => __( 'لغو شده', 'resid-ban' ),
				'wc-refunded'   => __( 'مسترد شده', 'resid-ban' ),
				'wc-failed'     => __( 'ناموفق', 'resid-ban' ),
			);
		}

		$statuses = array();
		foreach ( $raw as $slug => $label ) {
			$clean_slug                             = 0 === strpos( (string) $slug, 'wc-' ) ? substr( (string) $slug, 3 ) : (string) $slug;
			$statuses[ sanitize_key( $clean_slug ) ] = (string) $label;
		}

		return $statuses;
	}
}
