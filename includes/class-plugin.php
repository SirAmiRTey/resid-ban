<?php
/**
 * Main plugin service container and lifecycle orchestrator for ResidBan.
 *
 * @package SirAmirTey\ResidBan
 */

namespace SirAmirTey\ResidBan;

use SirAmirTey\ResidBan\Channels\Telegram_Channel;

defined( 'ABSPATH' ) || exit;

/**
 * Class Plugin
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Whether hooks have already been initialized.
	 *
	 * @var bool
	 */
	private $initialized = false;

	/**
	 * Settings service.
	 *
	 * @var Settings
	 */
	public $settings;

	/**
	 * Telegram channel.
	 *
	 * @var Telegram_Channel
	 */
	public $telegram_channel;

	/**
	 * Message formatter.
	 *
	 * @var Message_Formatter
	 */
	public $formatter;

	/**
	 * Receipt handler.
	 *
	 * @var Receipt_Handler
	 */
	public $receipt_handler;

	/**
	 * Notification dispatcher.
	 *
	 * @var Dispatcher
	 */
	public $dispatcher;

	/**
	 * Order admin handler.
	 *
	 * @var Order_Admin
	 */
	public $order_admin;

	/**
	 * REST API controller.
	 *
	 * @var REST_Controller
	 */
	public $rest_controller;

	/**
	 * Admin settings page.
	 *
	 * @var Admin_Page
	 */
	public $admin_page;

	/**
	 * Retrieve singleton instance.
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor.
	 */
	private function __construct() {
		$this->settings         = new Settings();
		$this->telegram_channel = new Telegram_Channel( $this->settings );
		$this->formatter        = new Message_Formatter();
		$this->receipt_handler  = new Receipt_Handler( $this->settings );

		$channels = array(
			$this->telegram_channel->get_id() => $this->telegram_channel,
		);

		$this->dispatcher      = new Dispatcher( $this->settings, $channels, $this->formatter );
		$this->order_admin     = new Order_Admin( $this->settings, $this->dispatcher );
		$this->rest_controller = new REST_Controller(
			$this->settings,
			$this->telegram_channel,
			$this->formatter,
			$this->dispatcher
		);
		$this->admin_page      = new Admin_Page( $this->settings, $this->formatter, $this->dispatcher );
	}

	/**
	 * Register all WordPress, WooCommerce, and REST hooks once.
	 *
	 * @return void
	 */
	public function init(): void {
		if ( $this->initialized ) {
			return;
		}
		$this->initialized = true;

		Settings::ensure_defaults();

		$this->receipt_handler->register_hooks();
		$this->dispatcher->register_hooks();
		$this->order_admin->register_hooks();
		$this->admin_page->register_hooks();

		add_action( 'rest_api_init', array( $this->rest_controller, 'register_routes' ) );
		add_filter(
			'plugin_action_links_' . plugin_basename( RESID_BAN_PLUGIN_FILE ),
			array( $this, 'add_plugin_action_links' )
		);
	}

	/**
	 * Add quick Settings link in WordPress Plugins table.
	 *
	 * @param string[] $links Existing action links.
	 * @return string[]
	 */
	public function add_plugin_action_links( array $links ): array {
		$url  = admin_url( 'admin.php?page=' . Admin_Page::MENU_SLUG );
		$link = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'تنظیمات', 'resid-ban' ) . '</a>';
		array_unshift( $links, $link );
		return $links;
	}
}
