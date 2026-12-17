<?php
/**
 * Plugin Name: رسیدبان | ResidBan
 * Plugin URI: https://siramirtey.ir
 * Description: کارت‌به‌کارت مدرن ووکامرس، آپلود امن فیش بانکی با کد پیگیری و اطلاع‌رسانی خودکار تلگرام (سازگار با HPOS و Cloudflare Worker).
 * Version: 1.1.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * WC requires at least: 7.0
 * WC tested up to: 11.2
 * Author: SirAmiRTey
 * Author URI: https://siramirtey.ir
 * Text Domain: resid-ban
 * Domain Path: /languages
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package SirAmirTey\ResidBan
 */

defined( 'ABSPATH' ) || exit;

define( 'RESID_BAN_VERSION', '1.1.0' );
define( 'RESID_BAN_PLUGIN_FILE', __FILE__ );
define( 'RESID_BAN_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'RESID_BAN_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once RESID_BAN_PLUGIN_DIR . 'includes/channels/interface-channel.php';
require_once RESID_BAN_PLUGIN_DIR . 'includes/channels/class-telegram-channel.php';
require_once RESID_BAN_PLUGIN_DIR . 'includes/class-settings.php';
require_once RESID_BAN_PLUGIN_DIR . 'includes/class-message-formatter.php';
require_once RESID_BAN_PLUGIN_DIR . 'includes/class-receipt-handler.php';
require_once RESID_BAN_PLUGIN_DIR . 'includes/class-dispatcher.php';
require_once RESID_BAN_PLUGIN_DIR . 'includes/class-order-admin.php';
require_once RESID_BAN_PLUGIN_DIR . 'includes/class-rest-controller.php';
require_once RESID_BAN_PLUGIN_DIR . 'includes/class-admin-page.php';
require_once RESID_BAN_PLUGIN_DIR . 'includes/class-plugin.php';

/**
 * Declare WooCommerce High-Performance Order Storage (HPOS) compatibility.
 */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
				'custom_order_tables',
				RESID_BAN_PLUGIN_FILE,
				true
			);
		}
	}
);

/**
 * Initialize default options on plugin activation.
 */
register_activation_hook(
	RESID_BAN_PLUGIN_FILE,
	static function () {
		\SirAmirTey\ResidBan\Settings::ensure_defaults();
	}
);

/**
 * Bootstrap plugin once WooCommerce is loaded.
 */
add_action(
	'plugins_loaded',
	static function () {
		load_plugin_textdomain(
			'resid-ban',
			false,
			dirname( plugin_basename( RESID_BAN_PLUGIN_FILE ) ) . '/languages'
		);

		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				static function () {
					if ( ! current_user_can( 'activate_plugins' ) ) {
						return;
					}
					echo '<div class="notice notice-warning"><p>';
					echo esc_html__( 'افزونه رسیدبان (ResidBan) برای عملکرد صحیح نیازمند فعال بودن افزونه ووکامرس (WooCommerce) است.', 'resid-ban' );
					echo '</p></div>';
				}
			);
			return;
		}

		\SirAmirTey\ResidBan\Plugin::instance()->init();
	},
	20
);
