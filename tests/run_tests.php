<?php
/**
 * Standalone PHP CLI test suite for ResidBan (resid-ban).
 *
 * Covers:
 * - Message_Formatter: all 12 tags, {total} HTML/NBSP cleanup, Telegram HTML escaping,
 *   4096-char text & 1024-char caption safe tag-balanced truncation
 * - Settings: token masking & preservation, multi-Chat-ID parsing, BACS dynamic + override,
 *   SSRF guard (https-only, userinfo/query/fragment, localhost/.local, IPv4/IPv6 private/loopback/metadata)
 * - Telegram_Channel: Channel_Interface contract, direct vs proxy URL, getMe/getUpdates/sendMessage,
 *   sendPhoto/sendDocument binary size/readability check + automatic sendMessage fallback,
 *   and strict redirection => 0 + sslverify => true enforcement
 * - Receipt_Handler: IDOR ownership checks (guest order_key, registered user_id mismatch even with valid order_key,
 *   manager override), finalized status lock, MIME/size/binary magic checks (real PNG/PDF vs fake PHP/text),
 *   _resid_ban_receipt_* persistence, and read-only _maggen_receipt_* legacy fallback
 * - Dispatcher: independent event keys (status_on-hold + receipt_uploaded_{id}), send_attachment media dispatch,
 *   async Action Scheduler vs sync_fallback 6s + automatic AS retry on transient error, dedup & force resend
 * - Order_Admin: wc_get_page_screen_id('shop-order') HPOS metabox resolution + 'shop_order' fallback + rendering
 * - uninstall.php: removes only options/transients/AS hooks while preserving order financial meta & attachments
 * - Plugin hygiene & better-colors checks (ABSPATH/WP_UNINSTALL_PLUGIN guards, index.php in all dirs, .pot, GitHub files, zero raw colors in component CSS)
 *
 * Run: php plugins/resid-ban/tests/run_tests.php
 *
 * @package SirAmirTey\ResidBan\Tests
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}
if ( ! defined( 'RESID_BAN_VERSION' ) ) {
	define( 'RESID_BAN_VERSION', '1.1.0' );
}
if ( ! defined( 'RESID_BAN_PLUGIN_DIR' ) ) {
	define( 'RESID_BAN_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
}
if ( ! defined( 'RESID_BAN_PLUGIN_URL' ) ) {
	define( 'RESID_BAN_PLUGIN_URL', 'https://example.com/wp-content/plugins/resid-ban/' );
}

/* =========================================================================
   Minimal WordPress & WooCommerce Test Shims
   ========================================================================= */

$GLOBALS['rb_test_options']        = array();
$GLOBALS['rb_test_transients']     = array();
$GLOBALS['rb_test_as_actions']     = array();
$GLOBALS['rb_test_cron_actions']   = array();
$GLOBALS['rb_test_hooks']          = array();
$GLOBALS['rb_test_http_requests']  = array();
$GLOBALS['rb_test_http_responder'] = null;
$GLOBALS['rb_test_orders']         = array();
$GLOBALS['rb_test_attachments']    = array();
$GLOBALS['rb_test_current_user']   = 0;
$GLOBALS['rb_test_user_caps']      = array();
$GLOBALS['rb_test_meta_boxes']     = array();
$GLOBALS['rb_test_wc_screen_id']   = 'woocommerce_page_wc-orders';
$GLOBALS['rb_test_endpoints']      = array();
$GLOBALS['rb_test_enqueued_styles']  = array();
$GLOBALS['rb_test_enqueued_scripts'] = array();
$GLOBALS['rb_test_sideload_next']  = 901;

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public $code;
		public $message;
		public $data;
		public function __construct( $code = '', $message = '', $data = '' ) {
			$this->code    = $code;
			$this->message = $message;
			$this->data    = $data;
		}
		public function get_error_code() {
			return $this->code;
		}
		public function get_error_message() {
			return $this->message;
		}
		public function get_error_data() {
			return $this->data;
		}
	}
}

if ( ! class_exists( 'WP_REST_Server' ) ) {
	class WP_REST_Server {
		const READABLE  = 'GET';
		const CREATABLE = 'POST';
		const DELETABLE = 'DELETE';
	}
}

if ( ! class_exists( 'WP_REST_Request' ) ) {
	class WP_REST_Request {
		private $params = array();
		public function __construct( array $params = array() ) {
			$this->params = $params;
		}
		public function get_json_params() {
			return $this->params;
		}
		public function get_body_params() {
			return $this->params;
		}
		public function get_param( $key ) {
			return $this->params[ $key ] ?? null;
		}
	}
}

if ( ! class_exists( 'WP_REST_Response' ) ) {
	class WP_REST_Response {
		public $data;
		public $status;
		public function __construct( $data = null, int $status = 200 ) {
			$this->data   = $data;
			$this->status = $status;
		}
	}
}

if ( ! class_exists( 'WC_Order' ) ) {
	class WC_Order {
		private $id;
		private $order_number;
		private $order_key;
		private $user_id;
		private $status;
		private $payment_method;
		private $payment_method_title;
		private $billing_first_name;
		private $billing_last_name;
		private $billing_phone;
		private $billing_city;
		private $formatted_total;
		private $customer_note;
		private $edit_url;
		private $items;
		private $meta = array();
		private $notes = array();
		public $save_count = 0;

		public function __construct( array $props = array() ) {
			$this->id                   = (int) ( $props['id'] ?? 100 );
			$this->order_number         = (string) ( $props['order_number'] ?? $this->id );
			$this->order_key            = (string) ( $props['order_key'] ?? 'wc_order_testkey_' . $this->id );
			$this->user_id              = (int) ( $props['user_id'] ?? 0 );
			$this->status               = (string) ( $props['status'] ?? 'on-hold' );
			$this->payment_method       = (string) ( $props['payment_method'] ?? 'bacs' );
			$this->payment_method_title = (string) ( $props['payment_method_title'] ?? 'انتقال مستقیم بانکی' );
			$this->billing_first_name   = (string) ( $props['billing_first_name'] ?? 'سارا' );
			$this->billing_last_name    = (string) ( $props['billing_last_name'] ?? 'محمدی' );
			$this->billing_phone        = (string) ( $props['billing_phone'] ?? '09120001122' );
			$this->billing_city         = (string) ( $props['billing_city'] ?? 'تهران' );
			$this->formatted_total      = (string) ( $props['formatted_total'] ?? '<span class="woocommerce-Price-amount amount"><bdi>12,500,000&nbsp;<span class="woocommerce-Price-currencySymbol">تومان</span></bdi></span>' );
			$this->customer_note        = (string) ( $props['customer_note'] ?? '' );
			$this->edit_url             = (string) ( $props['edit_url'] ?? 'https://example.com/wp-admin/admin.php?page=wc-orders&action=edit&id=' . $this->id );
			$this->items                = $props['items'] ?? array();
			$this->meta                 = $props['meta'] ?? array();
		}

		public function get_id() { return $this->id; }
		public function get_order_number() { return $this->order_number; }
		public function get_order_key() { return $this->order_key; }
		public function get_user_id() { return $this->user_id; }
		public function get_status() { return $this->status; }
		public function has_status( $statuses ) {
			$list = is_array( $statuses ) ? $statuses : array( $statuses );
			return in_array( $this->status, $list, true );
		}
		public function set_status_direct( string $s ): void { $this->status = $s; }
		public function get_payment_method() { return $this->payment_method; }
		public function get_payment_method_title() { return $this->payment_method_title; }
		public function get_formatted_billing_full_name() { return trim( $this->billing_first_name . ' ' . $this->billing_last_name ); }
		public function get_billing_first_name() { return $this->billing_first_name; }
		public function get_billing_last_name() { return $this->billing_last_name; }
		public function get_billing_phone() { return $this->billing_phone; }
		public function get_billing_city() { return $this->billing_city; }
		public function get_formatted_order_total() { return $this->formatted_total; }
		public function get_customer_note() { return $this->customer_note; }
		public function get_edit_order_url() { return $this->edit_url; }
		public function get_checkout_order_received_url() { return 'https://example.com/checkout/order-received/' . $this->id . '/?key=' . $this->order_key; }
		public function get_items() { return $this->items; }
		public function get_meta( $key, $single = true ) {
			return $this->meta[ $key ] ?? '';
		}
		public function update_meta_data( $key, $value ): void {
			$this->meta[ $key ] = $value;
		}
		public function add_order_note( $note ): void {
			$this->notes[] = $note;
		}
		public function get_notes(): array { return $this->notes; }
		public function save(): int {
			++$this->save_count;
			$GLOBALS['rb_test_orders'][ $this->id ] = $this;
			return $this->id;
		}
		public function update_status( $new_status, $note = '' ): void {
			$this->status = $new_status;
			if ( '' !== $note ) {
				$this->notes[] = $note;
			}
		}
	}
}

function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
function __( $text, $domain = 'default' ) { return (string) $text; }
function esc_html__( $text, $domain = 'default' ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_html_e( $text, $domain = 'default' ) { echo htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr__( $text, $domain = 'default' ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr_e( $text, $domain = 'default' ) { echo htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $url ) { return htmlspecialchars( (string) $url, ENT_QUOTES, 'UTF-8' ); }
function esc_url_raw( $url ) { return (string) $url; }
function wp_kses_post( $data ) { return (string) $data; }
function absint( $val ) { return abs( (int) $val ); }
function sanitize_key( $key ) { return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) ); }
function sanitize_text_field( $str ) { return trim( strip_tags( (string) $str ) ); }
function sanitize_textarea_field( $str ) { return trim( strip_tags( (string) $str ) ); }
function wp_unslash( $value ) { return $value; }
function untrailingslashit( $value ) { return rtrim( (string) $value, '/\\' ); }
function wp_strip_all_tags( $text, $remove_breaks = false ) {
	$text = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $text );
	$text = strip_tags( (string) $text );
	return $remove_breaks ? preg_replace( '/[\r\n\t ]+/', ' ', $text ) : trim( $text );
}
function wp_json_encode( $data, $options = 0 ) { return json_encode( $data, $options | JSON_UNESCAPED_UNICODE ); }
function wp_parse_url( $url, $component = -1 ) { return parse_url( (string) $url, $component ); }
function wp_http_validate_url( $url ) {
	$parts = parse_url( (string) $url );
	return is_array( $parts ) && ! empty( $parts['scheme'] ) && ! empty( $parts['host'] ) ? $url : false;
}
function wp_rand( $min = 0, $max = 0 ) { return random_int( (int) $min, (int) $max ); }
function add_query_arg( $args, $url = '' ) {
	$sep = strpos( (string) $url, '?' ) === false ? '?' : '&';
	return $url . $sep . http_build_query( $args );
}
function get_option( $key, $default = false ) {
	return array_key_exists( $key, $GLOBALS['rb_test_options'] ) ? $GLOBALS['rb_test_options'][ $key ] : $default;
}
function add_option( $key, $value, $dep = '', $autoload = 'yes' ) {
	if ( ! array_key_exists( $key, $GLOBALS['rb_test_options'] ) ) {
		$GLOBALS['rb_test_options'][ $key ] = $value;
		return true;
	}
	return false;
}
function update_option( $key, $value, $autoload = null ) {
	$GLOBALS['rb_test_options'][ $key ] = $value;
	return true;
}
function delete_option( $key ) {
	unset( $GLOBALS['rb_test_options'][ $key ] );
	return true;
}
function get_transient( $key ) {
	return array_key_exists( $key, $GLOBALS['rb_test_transients'] ) ? $GLOBALS['rb_test_transients'][ $key ] : false;
}
function set_transient( $key, $value, $exp = 0 ) {
	$GLOBALS['rb_test_transients'][ $key ] = $value;
	return true;
}
function delete_transient( $key ) {
	unset( $GLOBALS['rb_test_transients'][ $key ] );
	return true;
}
function current_time( $type ) { return gmdate( 'Y-m-d H:i:s' ); }
function admin_url( $path = '' ) { return 'https://example.com/wp-admin/' . ltrim( (string) $path, '/' ); }
function home_url( $path = '' ) { return 'https://example.com/' . ltrim( (string) $path, '/' ); }
function rest_url( $path = '' ) { return 'https://example.com/wp-json/' . ltrim( (string) $path, '/' ); }
function rest_ensure_response( $data ) { return new WP_REST_Response( $data ); }
function wc_get_order( $id ) { return $GLOBALS['rb_test_orders'][ (int) $id ] ?? null; }
function wc_get_order_statuses() {
	return array(
		'wc-pending'    => 'در انتظار پرداخت',
		'wc-processing' => 'در حال انجام',
		'wc-on-hold'    => 'در انتظار بررسی',
		'wc-completed'  => 'تکمیل شده',
		'wc-failed'     => 'ناموفق',
	);
}
function wc_get_order_status_name( $slug ) {
	$map = wc_get_order_statuses();
	$key = 'wc-' . ltrim( (string) $slug, 'wc-' );
	return $map[ $key ] ?? $slug;
}
function wc_get_page_screen_id( $page ) { return $GLOBALS['rb_test_wc_screen_id']; }
function is_user_logged_in() { return $GLOBALS['rb_test_current_user'] > 0; }
function get_current_user_id() { return (int) $GLOBALS['rb_test_current_user']; }
function current_user_can( $cap ) { return ! empty( $GLOBALS['rb_test_user_caps'][ $cap ] ); }
function wp_verify_nonce( $nonce, $action ) { return hash_equals( 'valid_nonce_' . $action, (string) $nonce ); }
function wp_create_nonce( $action ) { return 'valid_nonce_' . $action; }
function wp_nonce_url( $url, $action ) { return add_query_arg( array( '_wpnonce' => wp_create_nonce( $action ) ), $url ); }
function add_action( $hook, $cb, $prio = 10, $args = 1 ) {}
function add_filter( $hook, $cb, $prio = 10, $args = 1 ) {}
function do_action( $hook, ...$args ) {
	$GLOBALS['rb_test_hooks'][] = array( 'hook' => $hook, 'args' => $args );
}
function add_menu_page( $page_title, $menu_title, $cap, $menu_slug, $cb = '', $icon = '', $pos = null ) {
	$GLOBALS['rb_test_top_menus'][] = compact( 'page_title', 'menu_title', 'cap', 'menu_slug', 'pos' );
	return 'toplevel_page_' . $menu_slug;
}
function add_submenu_page( $parent, $page_title, $menu_title, $cap, $menu_slug, $cb = '' ) {
	return $parent . '_page_' . $menu_slug;
}
function add_meta_box( $id, $title, $cb, $screen, $context, $priority ) {
	$GLOBALS['rb_test_meta_boxes'][] = compact( 'id', 'title', 'screen', 'context', 'priority' );
}
function is_wc_endpoint_url( $endpoint = '' ) {
	return in_array( $endpoint, $GLOBALS['rb_test_endpoints'], true );
}
function wp_enqueue_style( $handle, $src = '', $deps = array(), $ver = false ) {
	$GLOBALS['rb_test_enqueued_styles'][] = $handle;
}
function wp_enqueue_script( $handle, $src = '', $deps = array(), $ver = false, $in_footer = false ) {
	$GLOBALS['rb_test_enqueued_scripts'][] = $handle;
}
function wp_localize_script( $handle, $name, $data ) {}
function wp_add_inline_style( $handle, $css ) {}
function wp_get_attachment_url( $id ) { return $GLOBALS['rb_test_attachments'][ (int) $id ]['url'] ?? ''; }
function get_attached_file( $id ) { return $GLOBALS['rb_test_attachments'][ (int) $id ]['path'] ?? ''; }
function get_post_mime_type( $id ) { return $GLOBALS['rb_test_attachments'][ (int) $id ]['mime'] ?? ''; }
function wp_check_filetype_and_ext( $file, $filename, $mimes = null ) {
	$ext = strtolower( (string) pathinfo( (string) $filename, PATHINFO_EXTENSION ) );
	$map = is_array( $mimes ) ? $mimes : array(
		'jpg|jpeg|jpe' => 'image/jpeg',
		'png'          => 'image/png',
		'webp'         => 'image/webp',
		'pdf'          => 'application/pdf',
	);
	foreach ( $map as $pattern => $mime ) {
		$exts = explode( '|', $pattern );
		if ( in_array( $ext, $exts, true ) ) {
			return array( 'ext' => $ext, 'type' => $mime, 'proper_filename' => false );
		}
	}
	return array( 'ext' => false, 'type' => false, 'proper_filename' => false );
}
function media_handle_sideload( $file, $post_id = 0, $desc = null, $post_data = array() ) {
	$id = ++$GLOBALS['rb_test_sideload_next'];
	$saved_name = basename( (string) ( $file['name'] ?? 'file.png' ) );
	$ext = strtolower( (string) pathinfo( $saved_name, PATHINFO_EXTENSION ) );
	$mime_map = array( 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'pdf' => 'application/pdf' );
	$GLOBALS['rb_test_attachments'][ $id ] = array(
		'url'      => 'https://example.com/wp-content/uploads/' . $saved_name,
		'path'     => (string) ( $file['tmp_name'] ?? '' ),
		'filename' => $saved_name,
		'mime'     => $mime_map[ $ext ] ?? 'application/octet-stream',
	);
	return $id;
}
function as_enqueue_async_action( $hook, $args = array(), $group = '' ) {
	$GLOBALS['rb_test_as_actions'][] = compact( 'hook', 'args', 'group' );
	return count( $GLOBALS['rb_test_as_actions'] );
}
function as_schedule_single_action( $ts, $hook, $args = array(), $group = '' ) {
	$GLOBALS['rb_test_as_actions'][] = compact( 'ts', 'hook', 'args', 'group' );
	return count( $GLOBALS['rb_test_as_actions'] );
}
function as_unschedule_all_actions( $hook ) {
	$GLOBALS['rb_test_as_actions'] = array_values(
		array_filter(
			$GLOBALS['rb_test_as_actions'],
			static function ( $item ) use ( $hook ) {
				return ( $item['hook'] ?? '' ) !== $hook;
			}
		)
	);
}
function wp_schedule_single_event( $ts, $hook, $args = array() ) {
	$GLOBALS['rb_test_cron_actions'][] = compact( 'ts', 'hook', 'args' );
	return true;
}
function wp_clear_scheduled_hook( $hook ) {
	$GLOBALS['rb_test_cron_actions'] = array();
}
function wp_remote_get( $url, $args = array() ) {
	$GLOBALS['rb_test_http_requests'][] = array( 'method' => 'GET', 'url' => $url, 'args' => $args );
	if ( is_callable( $GLOBALS['rb_test_http_responder'] ) ) {
		return call_user_func( $GLOBALS['rb_test_http_responder'], 'GET', $url, $args );
	}
	return array( 'response' => array( 'code' => 200 ), 'body' => '{"ok":true,"result":{}}' );
}
function wp_remote_post( $url, $args = array() ) {
	$GLOBALS['rb_test_http_requests'][] = array( 'method' => 'POST', 'url' => $url, 'args' => $args );
	if ( is_callable( $GLOBALS['rb_test_http_responder'] ) ) {
		return call_user_func( $GLOBALS['rb_test_http_responder'], 'POST', $url, $args );
	}
	return array( 'response' => array( 'code' => 200 ), 'body' => '{"ok":true,"result":{"message_id":77}}' );
}
function wp_remote_retrieve_response_code( $res ) { return (int) ( $res['response']['code'] ?? 0 ); }
function wp_remote_retrieve_body( $res ) { return (string) ( $res['body'] ?? '' ); }

/* =========================================================================
   Load Plugin Classes
   ========================================================================= */

require_once RESID_BAN_PLUGIN_DIR . 'includes/class-settings.php';
require_once RESID_BAN_PLUGIN_DIR . 'includes/channels/interface-channel.php';
require_once RESID_BAN_PLUGIN_DIR . 'includes/channels/class-telegram-channel.php';
require_once RESID_BAN_PLUGIN_DIR . 'includes/class-message-formatter.php';
require_once RESID_BAN_PLUGIN_DIR . 'includes/class-receipt-handler.php';
require_once RESID_BAN_PLUGIN_DIR . 'includes/class-dispatcher.php';
require_once RESID_BAN_PLUGIN_DIR . 'includes/class-order-admin.php';
require_once RESID_BAN_PLUGIN_DIR . 'includes/class-rest-controller.php';
require_once RESID_BAN_PLUGIN_DIR . 'includes/class-admin-page.php';

use SirAmirTey\ResidBan\Settings;
use SirAmirTey\ResidBan\Channels\Channel_Interface;
use SirAmirTey\ResidBan\Channels\Telegram_Channel;
use SirAmirTey\ResidBan\Message_Formatter;
use SirAmirTey\ResidBan\Receipt_Handler;
use SirAmirTey\ResidBan\Dispatcher;
use SirAmirTey\ResidBan\Order_Admin;
use SirAmirTey\ResidBan\REST_Controller;

$passed   = 0;
$failed   = 0;
$failures = array();

function rb_assert( bool $cond, string $label, string $detail = '' ): void {
	global $passed, $failed, $failures;
	if ( $cond ) {
		++$passed;
		echo "[PASS] {$label}\n";
	} else {
		++$failed;
		$msg = '' !== $detail ? "{$label} => {$detail}" : $label;
		$failures[] = $msg;
		fwrite( STDERR, "[FAIL] {$msg}\n" );
	}
}

function rb_assert_same( $expected, $actual, string $label ): void {
	$ok = ( $expected === $actual );
	rb_assert( $ok, $label, $ok ? '' : 'expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) );
}

function rb_make_png_file(): string {
	$tmp = tempnam( sys_get_temp_dir(), 'rb_png_' );
	$png = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' );
	file_put_contents( $tmp, $png );
	return $tmp;
}

function rb_make_pdf_file( int $pad_bytes = 0 ): string {
	$tmp = tempnam( sys_get_temp_dir(), 'rb_pdf_' );
	$content = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n";
	if ( $pad_bytes > 0 ) {
		$content .= str_repeat( '0', $pad_bytes );
	}
	file_put_contents( $tmp, $content . "\n%%EOF\n" );
	return $tmp;
}

echo "=== ResidBan Verification Test Suite ===\n\n";

/* =========================================================================
   1. Message_Formatter: 12 Tags, {total} HTML Cleanup, Escaping & Truncation
   ========================================================================= */
$formatter = new Message_Formatter();
rb_assert_same( 12, count( $formatter->get_supported_tags() ), 'Formatter exposes all 12 template tags' );

$sample_order = new WC_Order(
	array(
		'id'                   => 501,
		'order_number'         => '501',
		'status'               => 'on-hold',
		'billing_first_name'   => 'علی <script>alert(1)</script>',
		'billing_last_name'    => 'رضایی & پسران',
		'billing_phone'        => '09123456789',
		'billing_city'         => 'شیراز',
		'formatted_total'      => '<span class="woocommerce-Price-amount amount"><bdi>12,500,000&nbsp;<span class="woocommerce-Price-currencySymbol">تومان</span></bdi></span>',
		'payment_method_title' => 'کارت به کارت',
		'customer_note'        => 'تحویل > ۵ عصر & بدون زنگ <بله>',
		'items'                => array(
			array( 'name' => 'مودم صنعتی <4G> & روتر', 'quantity' => 2 ),
		),
		'meta'                 => array(
			'_resid_ban_receipt_tracking'      => 'TRK<9988>&1',
			'_resid_ban_receipt_attachment_id' => 77,
		),
	)
);
$GLOBALS['rb_test_attachments'][77] = array(
	'url'  => 'https://example.com/uploads/r77.png?x=1&y=2',
	'path' => '/tmp/r77.png',
	'mime' => 'image/png',
);

$formatted = $formatter->format_text( $sample_order, Settings::get_default_template() );
rb_assert( false !== strpos( $formatted, '501' ), 'Formatted output includes {order_id}' );
rb_assert( false !== strpos( $formatted, 'در انتظار بررسی' ), 'Formatted output includes Persian {status}' );
rb_assert( false !== strpos( $formatted, '12,500,000 تومان' ), '{total} strips WC HTML/NBSP cleanly to 12,500,000 تومان' );
rb_assert( false === strpos( $formatted, '<bdi>' ) && false === strpos( $formatted, '&nbsp;' ), '{total} leaves zero <bdi> or &nbsp; artifacts' );
rb_assert( false === strpos( $formatted, '<script>' ) && false !== strpos( $formatted, '&lt;script&gt;' ), 'Escapes <script> inside customer_name' );
rb_assert( false !== strpos( $formatted, 'تحویل &gt; ۵ عصر &amp; بدون زنگ &lt;بله&gt;' ), 'Escapes >, &, < inside customer_note' );
rb_assert( false !== strpos( $formatted, 'مودم صنعتی &lt;4G&gt; &amp; روتر' ), 'Escapes dynamic < > & inside items' );
rb_assert( false !== strpos( $formatted, 'TRK&lt;9988&gt;&amp;1' ), 'Escapes dynamic < > & inside tracking_code' );
$formatted_with_receipt = $formatter->format_text( $sample_order, Settings::get_default_template() . "\n{receipt_url}" );
rb_assert( false !== strpos( $formatted_with_receipt, 'https://example.com/uploads/r77.png?x=1&amp;y=2' ), 'Escapes & inside receipt_url' );
rb_assert( false === strpos( $formatted, 'r77.png' ), 'Default template does not emit raw receipt_url link' );
rb_assert( false !== strpos( $formatted, '<b>مبلغ کل:</b>' ) && false !== strpos( $formatted, '<a href="' ), 'Preserves template <b> and <a> HTML tags' );

// Caption strips {receipt_url} lines when attaching media directly, while full_html keeps it for fallback.
$tpl_with_url = "<b>سفارش #{order_id}</b>\nلینک فیش: {receipt_url}\nکد: {tracking_code}";
$cap_stripped = $formatter->format_caption( $sample_order, $tpl_with_url, null, array(), true );
rb_assert( false === strpos( $cap_stripped, 'لینک فیش' ) && false === strpos( $cap_stripped, 'r77.png' ), 'Caption strips {receipt_url} line when photo is attached directly' );
$text_fallback = $formatter->format_text( $sample_order, $tpl_with_url );
rb_assert( false !== strpos( $text_fallback, 'r77.png' ), 'Text fallback keeps {receipt_url} when media is not sent' );

// 4096 text & 1024 caption safe truncation.
$long_html = '<b>سفارش</b> <i>' . str_repeat( 'متن_طولانی_', 600 ) . '</i>';
$trunc_text = Message_Formatter::truncate_telegram_html( $long_html, Message_Formatter::MAX_MESSAGE_LENGTH );
$trunc_cap  = Message_Formatter::truncate_telegram_html( $long_html, Message_Formatter::MAX_CAPTION_LENGTH );
rb_assert( mb_strlen( $trunc_text, 'UTF-8' ) <= 4096, 'Truncated text <= 4096 UTF-8 chars' );
rb_assert( mb_strlen( $trunc_cap, 'UTF-8' ) <= 1024, 'Truncated caption <= 1024 UTF-8 chars' );
rb_assert( substr( $trunc_cap, -4 ) === '</i>', 'Caption truncation cleanly closes open <i> tag' );

/* =========================================================================
   2. Settings: Zero Brand Hardcoding, Token Masking, BACS, SSRF Guard
   ========================================================================= */
$settings = new Settings();
$defaults = Settings::get_defaults();
rb_assert_same( '', $defaults['custom_card_number'], 'Default custom_card_number is empty (no hardcoded card)' );
rb_assert_same( '', $defaults['custom_iban'], 'Default custom_iban is empty (no hardcoded IBAN)' );
rb_assert_same( 'wc_bacs', $defaults['bacs_source'], 'Default bacs_source reads woocommerce_bacs_accounts' );

// Dynamic BACS read.
$GLOBALS['rb_test_options']['woocommerce_bacs_accounts'] = array(
	array(
		'bank_name'      => 'بانک تست نمونه',
		'account_name'   => 'فروشگاه نمونه',
		'account_number' => '6037-9975-0000-1111',
		'iban'           => 'IR120170000000123456789012',
	),
);
$accounts = $settings->get_active_bacs_accounts();
rb_assert_same( 1, count( $accounts ), 'Reads dynamic woocommerce_bacs_accounts' );
rb_assert_same( '6037997500001111', $accounts[0]['card_number'], 'Normalizes dynamic BACS card digits' );
rb_assert_same( '6037-9975-0000-1111', $accounts[0]['card_formatted'], 'Formats dynamic BACS card in 4-digit groups' );

// Token masking + masked save preservation.
$masked = Settings::mask_token( '123456789:ABCdefGHIjklMNOpqrs' );
rb_assert_same( '123456••••pqrs', $masked, 'mask_token formats first 6 + •••• + last 4' );
rb_assert( Settings::is_masked_placeholder( $masked ), 'is_masked_placeholder recognizes masked token' );
$save1 = $settings->save(
	array(
		'telegram_bot_token' => '123456789:ABCdefGHIjklMNOpqrs',
		'telegram_chat_ids'  => '100200300, -10099887766, @MyShopChannel, bad id, 100200300',
		'telegram_proxy_url' => 'https://relay.example.workers.dev/',
		'delivery_mode'      => 'async',
	)
);
rb_assert( ! is_wp_error( $save1 ), 'Valid settings save succeeds' );
rb_assert_same( '100200300, -10099887766, @MyShopChannel', $save1['telegram_chat_ids'], 'Parses and deduplicates Chat IDs cleanly' );
rb_assert( ! array_key_exists( 'telegram_bot_token', $save1 ), 'Public settings do not leak raw telegram_bot_token' );
$save2 = $settings->save( array( 'telegram_bot_token' => $masked, 'delivery_mode' => 'sync_fallback' ) );
rb_assert( ! is_wp_error( $save2 ), 'Saving masked placeholder succeeds' );
rb_assert_same( '123456789:ABCdefGHIjklMNOpqrs', $settings->get( 'telegram_bot_token' ), 'Masked placeholder preserves existing raw token' );

// SSRF Proxy Validation.
$ssrf_bad = array(
	'http://relay.workers.dev',
	'https://localhost/relay',
	'https://127.0.0.1/relay',
	'https://10.0.0.5/relay',
	'https://172.16.1.2/relay',
	'https://192.168.1.50/relay',
	'https://169.254.169.254/latest/meta-data',
	'https://[::1]/relay',
	'https://[fc00::1]/relay',
	'https://[fe80::1]/relay',
	'https://[::ffff:127.0.0.1]/relay',
	'https://gw.local/relay',
	'https://user:pass@relay.workers.dev',
	'https://relay.workers.dev?next=http://127.0.0.1',
);
foreach ( $ssrf_bad as $bad_url ) {
	rb_assert( is_wp_error( Settings::validate_proxy_url( $bad_url ) ), 'SSRF guard rejects ' . $bad_url );
}
rb_assert_same( 'https://relay.example.workers.dev', Settings::validate_proxy_url( 'https://relay.example.workers.dev/' ), 'SSRF guard accepts public HTTPS proxy URL' );

/* =========================================================================
   3. Telegram_Channel: Interface, URL, Multipart sendPhoto/Document, Fallback, redirection => 0
   ========================================================================= */
$tg = new Telegram_Channel( $settings );
rb_assert( $tg instanceof Channel_Interface, 'Telegram_Channel implements Channel_Interface' );
rb_assert_same( 'https://relay.example.workers.dev/bot123456789:ABCdefGHIjklMNOpqrs/getMe', $tg->build_endpoint_url( 'getMe' ), 'Proxy URL builds /bot<token>/<method>' );
rb_assert_same( 'https://api.telegram.org/bot123456789:ABCdefGHIjklMNOpqrs/sendPhoto', $tg->build_endpoint_url( 'sendPhoto', null, '' ), 'Empty proxy builds official api.telegram.org URL' );

// Mock HTTP calls for sendPhoto & fallback.
$GLOBALS['rb_test_http_requests'] = array();
$png_path = rb_make_png_file();
$pdf_path = rb_make_pdf_file();

$GLOBALS['rb_test_http_responder'] = static function ( $method, $url, $args ) {
	if ( false !== strpos( $url, '/sendPhoto' ) ) {
		return array( 'response' => array( 'code' => 200 ), 'body' => '{"ok":true,"result":{"message_id":101}}' );
	}
	if ( false !== strpos( $url, '/sendDocument' ) ) {
		return array( 'response' => array( 'code' => 400 ), 'body' => '{"ok":false,"error_code":400,"description":"Bad Request: wrong file"}' );
	}
	return array( 'response' => array( 'code' => 200 ), 'body' => '{"ok":true,"result":{"message_id":102}}' );
};

$photo_res = $tg->send_attachment( '100200300', $png_path, 'image/png', '<b>فیش سفارش</b>', 15, array(), 'متن کامل' );
rb_assert( ! empty( $photo_res['ok'] ), 'send_attachment succeeds for valid PNG via sendPhoto' );
rb_assert_same( 'sendPhoto', $photo_res['media_mode'], 'Image MIME uses sendPhoto' );
$req0 = $GLOBALS['rb_test_http_requests'][0];
rb_assert_same( 0, $req0['args']['redirection'], 'sendPhoto enforces redirection => 0' );
rb_assert_same( true, $req0['args']['sslverify'], 'sendPhoto enforces sslverify => true' );
rb_assert( false !== strpos( (string) ( $req0['args']['headers']['Content-Type'] ?? '' ), 'multipart/form-data; boundary=' ), 'sendPhoto sends multipart/form-data header' );
rb_assert_same( (string) strlen( (string) $req0['args']['body'] ), (string) ( $req0['args']['headers']['Content-Length'] ?? '' ), 'sendPhoto sends exact byte Content-Length for multipart body' );
rb_assert_same( '', $req0['args']['headers']['Expect'] ?? null, 'sendPhoto disables Expect: 100-continue' );
$worker_js = Settings::get_cloudflare_worker_code();
rb_assert( false !== strpos( $worker_js, 'await request.arrayBuffer()' ) && false === strpos( $worker_js, 'init.body = request.body' ), 'Cloudflare Worker buffers body with await request.arrayBuffer()' );

// Fallback on Telegram 400 during sendDocument.
$doc_res = $tg->send_attachment( '100200300', $pdf_path, 'application/pdf', '<b>فیش PDF</b>', 15, array(), 'متن جایگزین کامل' );
rb_assert( ! empty( $doc_res['ok'] ) && ! empty( $doc_res['fallback_applied'] ), 'send_attachment falls back to sendMessage when Telegram rejects media with 400' );
rb_assert_same( 'text', $doc_res['media_mode'], 'Fallback returns media_mode=text' );

// Fallback on unreadable file & oversized >10MB image.
$missing_res = $tg->send_attachment( '100200300', '/tmp/does-not-exist-rb.png', 'image/png', '<b>cap</b>', 15, array(), 'متن جایگزین' );
rb_assert( ! empty( $missing_res['ok'] ) && 'unreadable_file' === ( $missing_res['fallback_reason'] ?? '' ), 'Unreadable attachment falls back cleanly to sendMessage' );

$big_png = tempnam( sys_get_temp_dir(), 'rb_big_' );
file_put_contents( $big_png, str_repeat( 'A', Telegram_Channel::MAX_PHOTO_BYTES + 64 ) );
$oversized_res = $tg->send_attachment( '100200300', $big_png, 'image/png', '<b>cap</b>', 15, array(), 'متن جایگزین' );
rb_assert( ! empty( $oversized_res['ok'] ) && 'file_size_exceeded' === ( $oversized_res['fallback_reason'] ?? '' ), 'Oversized >10MB image falls back cleanly to sendMessage' );
@unlink( $big_png );

/* =========================================================================
   4. Receipt_Handler: IDOR Ownership, MIME/Binary Checks, Status Lock, Legacy Fallback
   ========================================================================= */
$receipt_handler = new Receipt_Handler( $settings );

// Guest order (user_id = 0).
$guest_order = new WC_Order(
	array(
		'id'        => 601,
		'user_id'   => 0,
		'order_key' => 'wc_order_guest_secret',
		'status'    => 'on-hold',
	)
);
$GLOBALS['rb_test_orders'][601] = $guest_order;

// Registered customer order (user_id = 42).
$user_order = new WC_Order(
	array(
		'id'        => 602,
		'user_id'   => 42,
		'order_key' => 'wc_order_user42_secret',
		'status'    => 'on-hold',
	)
);
$GLOBALS['rb_test_orders'][602] = $user_order;

// Completed order (locked against overwrite).
$done_order = new WC_Order(
	array(
		'id'        => 603,
		'user_id'   => 0,
		'order_key' => 'wc_order_done_secret',
		'status'    => 'completed',
	)
);
$GLOBALS['rb_test_orders'][603] = $done_order;

// Legacy migrated order (_maggen_receipt_*).
$legacy_order = new WC_Order(
	array(
		'id'     => 604,
		'status' => 'on-hold',
		'meta'   => array(
			'_maggen_receipt_attachment_id' => 77,
			'_maggen_receipt_tracking'      => 'LEG-5544',
			'_maggen_receipt_uploaded_at'   => '2026-12-01 10:00:00',
		),
	)
);
$legacy_meta = Receipt_Handler::get_order_receipt_meta( $legacy_order );
rb_assert_same( 77, $legacy_meta['attachment_id'], 'Reads legacy _maggen_receipt_attachment_id fallback' );
rb_assert_same( 'LEG-5544', $legacy_meta['tracking_code'], 'Reads legacy _maggen_receipt_tracking fallback' );

// IDOR: wrong order_key rejected.
$GLOBALS['rb_test_current_user'] = 0;
$GLOBALS['rb_test_user_caps']    = array();
$idor1 = $receipt_handler->process_upload_request(
	array(
		'resid_ban_action'    => 'upload_receipt',
		'resid_ban_order_id'  => 601,
		'resid_ban_order_key' => 'wrong_key',
		'resid_ban_nonce'     => wp_create_nonce( 'resid_ban_upload_receipt_601' ),
	),
	array()
);
rb_assert( is_wp_error( $idor1 ) && 'resid_ban_forbidden_order' === $idor1->get_error_code(), 'Rejects mismatched order_key (IDOR)' );

// Amendment #2: registered order rejects different user even WITH valid order_key!
$GLOBALS['rb_test_current_user'] = 99;
$idor2 = $receipt_handler->process_upload_request(
	array(
		'resid_ban_action'    => 'upload_receipt',
		'resid_ban_order_id'  => 602,
		'resid_ban_order_key' => 'wc_order_user42_secret',
		'resid_ban_nonce'     => wp_create_nonce( 'resid_ban_upload_receipt_602' ),
	),
	array()
);
rb_assert( is_wp_error( $idor2 ) && 'resid_ban_forbidden_order' === $idor2->get_error_code(), 'Amendment #2: Rejects registered order upload by wrong logged-in user even with valid order_key' );

// Completed order rejects upload.
$GLOBALS['rb_test_current_user'] = 0;
$locked_res = $receipt_handler->process_upload_request(
	array(
		'resid_ban_action'    => 'upload_receipt',
		'resid_ban_order_id'  => 603,
		'resid_ban_order_key' => 'wc_order_done_secret',
		'resid_ban_nonce'     => wp_create_nonce( 'resid_ban_upload_receipt_603' ),
	),
	array(
		'resid_ban_receipt_file' => array(
			'name'     => 'r.png',
			'tmp_name' => $png_path,
			'size'     => filesize( $png_path ),
			'error'    => UPLOAD_ERR_OK,
		),
	)
);
rb_assert( is_wp_error( $locked_res ) && 'resid_ban_status_locked' === $locked_res->get_error_code(), 'Prevents overwriting receipt on completed order' );

// Fake image payload (PHP text renamed .png) rejected by getimagesize binary check.
$fake_png = tempnam( sys_get_temp_dir(), 'rb_fake_' );
file_put_contents( $fake_png, '<?php echo "evil"; ?>' );
$fake_res = $receipt_handler->process_upload_request(
	array(
		'resid_ban_action'    => 'upload_receipt',
		'resid_ban_order_id'  => 601,
		'resid_ban_order_key' => 'wc_order_guest_secret',
		'resid_ban_nonce'     => wp_create_nonce( 'resid_ban_upload_receipt_601' ),
	),
	array(
		'resid_ban_receipt_file' => array(
			'name'     => 'shell.png',
			'tmp_name' => $fake_png,
			'size'     => filesize( $fake_png ),
			'error'    => UPLOAD_ERR_OK,
		),
	)
);
rb_assert( is_wp_error( $fake_res ) && 'resid_ban_invalid_binary' === $fake_res->get_error_code(), 'Rejects spoofed PNG payload failing getimagesize()' );
@unlink( $fake_png );

// Oversized upload rejected (> max_file_size_mb).
$oversize_res = $receipt_handler->process_upload_request(
	array(
		'resid_ban_action'    => 'upload_receipt',
		'resid_ban_order_id'  => 601,
		'resid_ban_order_key' => 'wc_order_guest_secret',
		'resid_ban_nonce'     => wp_create_nonce( 'resid_ban_upload_receipt_601' ),
	),
	array(
		'resid_ban_receipt_file' => array(
			'name'     => 'big.png',
			'tmp_name' => $png_path,
			'size'     => ( 6 * 1024 * 1024 ),
			'error'    => UPLOAD_ERR_OK,
		),
	)
);
rb_assert( is_wp_error( $oversize_res ) && 'resid_ban_file_too_large' === $oversize_res->get_error_code(), 'Rejects upload exceeding configured max_file_size_mb' );

// Valid guest upload saves _resid_ban_receipt_* and fires resid_ban_receipt_uploaded.
$GLOBALS['rb_test_hooks'] = array();
$ok_upload = $receipt_handler->process_upload_request(
	array(
		'resid_ban_action'        => 'upload_receipt',
		'resid_ban_order_id'      => 601,
		'resid_ban_order_key'     => 'wc_order_guest_secret',
		'resid_ban_nonce'         => wp_create_nonce( 'resid_ban_upload_receipt_601' ),
		'resid_ban_tracking_code' => '۱۲۳۴۵۶',
	),
	array(
		'resid_ban_receipt_file' => array(
			'name'     => 'receipt.png',
			'tmp_name' => $png_path,
			'size'     => filesize( $png_path ),
			'error'    => UPLOAD_ERR_OK,
		),
	)
);
rb_assert( is_array( $ok_upload ) && ! empty( $ok_upload['ok'] ), 'Valid guest PNG upload succeeds' );
rb_assert_same( '123456', $guest_order->get_meta( '_resid_ban_receipt_tracking', true ), 'Normalizes Persian digits in tracking code and saves meta' );
$uploaded_hooks = array_values( array_filter( $GLOBALS['rb_test_hooks'], static function ( $h ) { return 'resid_ban_receipt_uploaded' === $h['hook']; } ) );
rb_assert_same( 1, count( $uploaded_hooks ), 'Fires resid_ban_receipt_uploaded hook on success' );

// Registered user upload succeeds when logged in as exact user_id=42.
$GLOBALS['rb_test_current_user'] = 42;
$ok_user_upload = $receipt_handler->process_upload_request(
	array(
		'resid_ban_action'        => 'upload_receipt',
		'resid_ban_order_id'      => 602,
		'resid_ban_order_key'     => 'wc_order_user42_secret',
		'resid_ban_nonce'         => wp_create_nonce( 'resid_ban_upload_receipt_602' ),
		'resid_ban_tracking_code' => '998877',
	),
	array(
		'resid_ban_receipt_file' => array(
			'name'     => 'receipt.pdf',
			'tmp_name' => $pdf_path,
			'size'     => filesize( $pdf_path ),
			'error'    => UPLOAD_ERR_OK,
		),
	)
);
rb_assert( is_array( $ok_user_upload ) && ! empty( $ok_user_upload['ok'] ), 'Valid registered customer PDF upload succeeds for matching user_id' );

// v1.1.0 Security Hardening Tests (isolated on order #608):
$sec_order = new WC_Order(
	array(
		'id'        => 608,
		'user_id'   => 0,
		'order_key' => 'wc_order_sec608',
		'status'    => 'on-hold',
	)
);
$GLOBALS['rb_test_orders'][608]  = $sec_order;
$GLOBALS['rb_test_current_user'] = 0;

// 4a. EXIF/Polyglot <?php payload inside JPEG is completely destroyed by GD pixel re-encoding & filename randomized.
$polyglot_jpg = tempnam( sys_get_temp_dir(), 'rb_poly_' );
$gd_img       = imagecreatetruecolor( 16, 16 );
imagejpeg( $gd_img, $polyglot_jpg, 90 );
imagedestroy( $gd_img );
file_put_contents( $polyglot_jpg, "<?php system(\$_GET['cmd']); ?>", FILE_APPEND );
rb_assert( false !== strpos( (string) file_get_contents( $polyglot_jpg ), '<?php' ), 'Test fixture JPEG contains raw <?php polyglot payload before upload' );

$poly_res = $receipt_handler->process_upload_request(
	array(
		'resid_ban_action'        => 'upload_receipt',
		'resid_ban_order_id'      => 608,
		'resid_ban_order_key'     => 'wc_order_sec608',
		'resid_ban_nonce'         => wp_create_nonce( 'resid_ban_upload_receipt_608' ),
		'resid_ban_tracking_code' => '112233',
	),
	array(
		'resid_ban_receipt_file' => array(
			'name'     => 'shell.php.jpg',
			'tmp_name' => $polyglot_jpg,
			'size'     => filesize( $polyglot_jpg ),
			'error'    => UPLOAD_ERR_OK,
		),
	)
);
rb_assert( is_array( $poly_res ) && ! empty( $poly_res['ok'] ), 'Polyglot JPEG passes through GD pixel re-encoding sanitization' );
$poly_att_id = (int) ( $poly_res['attachment_id'] ?? 0 );
$poly_att    = $GLOBALS['rb_test_attachments'][ $poly_att_id ] ?? array();
$clean_bytes = ! empty( $poly_att['path'] ) ? (string) file_get_contents( $poly_att['path'] ) : '';
rb_assert( '' !== $clean_bytes && false === strpos( $clean_bytes, '<?php' ) && false === strpos( $clean_bytes, 'system(' ), 'GD pixel re-encoding completely destroys <?php polyglot/EXIF payload' );
rb_assert( 1 === preg_match( '/^receipt-608-[a-f0-9]{16}\.jpg$/', (string) ( $poly_att['filename'] ?? '' ) ), 'Double-extension shell.php.jpg randomized to receipt-608-{hex}.jpg' );
@unlink( $polyglot_jpg );
if ( ! empty( $poly_att['path'] ) ) {
	@unlink( $poly_att['path'] );
}

// 4b. Malicious PDF containing dangerous active commands is rejected.
foreach ( array( '/JavaScript', '/JS', '/OpenAction', '/Launch', '/AA', '/EmbeddedFile', '/RichMedia', '<?php' ) as $bad_token ) {
	$bad_pdf = tempnam( sys_get_temp_dir(), 'rb_badpdf_' );
	file_put_contents( $bad_pdf, "%PDF-1.4\n1 0 obj << {$bad_token} (alert(1)) >> endobj\n%%EOF\n" );
	$bad_pdf_res = $receipt_handler->process_upload_request(
		array(
			'resid_ban_action'    => 'upload_receipt',
			'resid_ban_order_id'  => 608,
			'resid_ban_order_key' => 'wc_order_sec608',
			'resid_ban_nonce'     => wp_create_nonce( 'resid_ban_upload_receipt_608' ),
		),
		array(
			'resid_ban_receipt_file' => array(
				'name'     => 'evil.pdf',
				'tmp_name' => $bad_pdf,
				'size'     => filesize( $bad_pdf ),
				'error'    => UPLOAD_ERR_OK,
			),
		)
	);
	rb_assert( is_wp_error( $bad_pdf_res ) && 'resid_ban_unsafe_pdf' === $bad_pdf_res->get_error_code(), 'Rejects dangerous PDF containing ' . $bad_token );
	@unlink( $bad_pdf );
}

// 4c. Pixel Flood bomb (> 4096px width or > 16,000,000 pixels) is rejected before GD decode.
$huge_png = tempnam( sys_get_temp_dir(), 'rb_huge_' );
$wide_img = imagecreatetruecolor( 4200, 10 );
imagepng( $wide_img, $huge_png, 9 );
imagedestroy( $wide_img );
$huge_res = $receipt_handler->process_upload_request(
	array(
		'resid_ban_action'    => 'upload_receipt',
		'resid_ban_order_id'  => 608,
		'resid_ban_order_key' => 'wc_order_sec608',
		'resid_ban_nonce'     => wp_create_nonce( 'resid_ban_upload_receipt_608' ),
	),
	array(
		'resid_ban_receipt_file' => array(
			'name'     => 'bomb.png',
			'tmp_name' => $huge_png,
			'size'     => filesize( $huge_png ),
			'error'    => UPLOAD_ERR_OK,
		),
	)
);
rb_assert( is_wp_error( $huge_res ) && 'resid_ban_image_dimensions_exceeded' === $huge_res->get_error_code(), 'Rejects image exceeding 4096px width (Pixel Flood guard)' );
@unlink( $huge_png );

$pixel_bomb = tempnam( sys_get_temp_dir(), 'rb_pxbomb_' );
$ihdr_data  = pack( 'NNCCCCC', 4001, 4001, 8, 2, 0, 0, 0 );
$png_header = "\x89PNG\r\n\x1a\n" . pack( 'N', 13 ) . 'IHDR' . $ihdr_data . pack( 'N', crc32( 'IHDR' . $ihdr_data ) );
file_put_contents( $pixel_bomb, $png_header );
$px_res = $receipt_handler->process_upload_request(
	array(
		'resid_ban_action'    => 'upload_receipt',
		'resid_ban_order_id'  => 608,
		'resid_ban_order_key' => 'wc_order_sec608',
		'resid_ban_nonce'     => wp_create_nonce( 'resid_ban_upload_receipt_608' ),
	),
	array(
		'resid_ban_receipt_file' => array(
			'name'     => 'pixel-bomb.png',
			'tmp_name' => $pixel_bomb,
			'size'     => filesize( $pixel_bomb ),
			'error'    => UPLOAD_ERR_OK,
		),
	)
);
rb_assert( is_wp_error( $px_res ) && 'resid_ban_image_dimensions_exceeded' === $px_res->get_error_code(), 'Rejects 4001x4001 (>16M pixels) decompression bomb before GD decode' );
@unlink( $pixel_bomb );

// Frontend asset gating (Amendment #3).
$GLOBALS['rb_test_enqueued_styles']  = array();
$GLOBALS['rb_test_enqueued_scripts'] = array();
$GLOBALS['rb_test_endpoints']        = array();
$receipt_handler->enqueue_frontend_assets();
rb_assert_same( 0, count( $GLOBALS['rb_test_enqueued_styles'] ), 'Amendment #3: Frontend assets NOT enqueued on regular pages' );

$GLOBALS['rb_test_endpoints'] = array( 'order-received' );
$receipt_handler->enqueue_frontend_assets();
rb_assert( in_array( 'rb-frontend', $GLOBALS['rb_test_enqueued_styles'], true ) && in_array( 'rb-frontend', $GLOBALS['rb_test_enqueued_scripts'], true ), 'Amendment #3: Frontend assets enqueued on order-received endpoint' );

/* =========================================================================
   5. Dispatcher: Independent Event Keys, Media Dispatch, Async & Sync Fallback + Retry
   ========================================================================= */
$dispatcher = new Dispatcher( $settings, array( 'telegram' => $tg ), $formatter );
$settings->save(
	array(
		'notifications_enabled' => true,
		'delivery_mode'         => 'sync_fallback',
		'telegram_chat_ids'     => '100200300',
		'send_receipt_media'    => true,
	)
);

// Status event followed by receipt_uploaded event on the SAME order.
$GLOBALS['rb_test_http_requests'] = array();
$GLOBALS['rb_test_http_responder'] = static function () {
	return array( 'response' => array( 'code' => 200 ), 'body' => '{"ok":true,"result":{"message_id":555}}' );
};

$status_dispatch = $dispatcher->queue_or_send( 601, 'status_on-hold', false );
rb_assert( ! empty( $status_dispatch['ok'] ), 'status_on-hold dispatches cleanly' );
$att_id = (int) $guest_order->get_meta( '_resid_ban_receipt_attachment_id', true );
$receipt_dispatch = $dispatcher->queue_or_send( 601, 'receipt_uploaded_' . $att_id, false );
rb_assert( ! empty( $receipt_dispatch['ok'] ) && empty( $receipt_dispatch['skipped'] ), 'Amendment #1: receipt_uploaded_{id} dispatches independently even after status_on-hold' );

$events_saved = $dispatcher->get_notified_events( $guest_order );
rb_assert( in_array( 'status_on-hold', $events_saved, true ) && in_array( 'receipt_uploaded_' . $att_id, $events_saved, true ), 'Both independent event keys stored in _resid_ban_notified_events' );

// Duplicate status_on-hold suppressed, force=true allowed.
$GLOBALS['rb_test_http_requests'] = array();
$dup_queue = $dispatcher->queue_or_send( 601, 'status_on-hold', false );
rb_assert( null === $dup_queue && 0 === count( $GLOBALS['rb_test_http_requests'] ), 'Deduplication suppresses duplicate status_on-hold in queue_or_send' );
$dup_dispatch = $dispatcher->dispatch_now( 601, 'status_on-hold', false );
rb_assert( ! empty( $dup_dispatch['skipped'] ) && 'already_notified' === $dup_dispatch['reason'], 'Deduplication returns already_notified in dispatch_now' );
$force_dispatch = $dispatcher->queue_or_send( 601, 'status_on-hold', true );
rb_assert( ! empty( $force_dispatch['ok'] ) && empty( $force_dispatch['skipped'] ), 'Force resend bypasses deduplication' );

// Sync fallback 6s timeout + auto AS retry on transport error.
$GLOBALS['rb_test_as_actions']    = array();
$GLOBALS['rb_test_http_requests'] = array();
$GLOBALS['rb_test_http_responder'] = static function () {
	return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 6000 milliseconds' );
};
$fail_order = new WC_Order( array( 'id' => 605, 'status' => 'processing' ) );
$GLOBALS['rb_test_orders'][605] = $fail_order;
$sync_fail = $dispatcher->queue_or_send( 605, 'status_processing', false );
rb_assert( empty( $sync_fail['ok'] ) && ! empty( $sync_fail['retryable'] ), 'Sync fallback flags transport timeout as retryable' );
rb_assert_same( 6, (int) $GLOBALS['rb_test_http_requests'][0]['args']['timeout'], 'Sync fallback enforces 6s HTTP timeout' );
rb_assert_same( 1, count( $GLOBALS['rb_test_as_actions'] ), 'Sync fallback schedules automatic Action Scheduler retry on transport error' );
rb_assert( ! in_array( 'status_processing', $dispatcher->get_notified_events( $fail_order ), true ), 'Failed dispatch does NOT mark event as notified' );

// Checkout requests ALWAYS queue asynchronously even when delivery_mode is sync_fallback (zero checkout blocking).
$settings->save( array( 'delivery_mode' => 'sync_fallback' ) );
$GLOBALS['rb_test_as_actions']    = array();
$GLOBALS['rb_test_http_requests'] = array();
$checkout_order = new WC_Order( array( 'id' => 607, 'status' => 'on-hold' ) );
$GLOBALS['rb_test_orders'][607] = $checkout_order;
$dispatcher->on_order_created( $checkout_order );
rb_assert_same( 0, count( $GLOBALS['rb_test_http_requests'] ), 'on_order_created performs ZERO blocking HTTP calls even in sync_fallback mode' );
rb_assert_same( 1, count( $GLOBALS['rb_test_as_actions'] ), 'on_order_created enqueues Action Scheduler job immediately' );

$GLOBALS['rb_test_as_actions']    = array();
$GLOBALS['rb_test_http_requests'] = array();
$_REQUEST['wc-ajax'] = 'checkout';
$dispatcher->on_status_changed( 607, 'pending', 'on-hold', $checkout_order );
unset( $_REQUEST['wc-ajax'] );
rb_assert_same( 0, count( $GLOBALS['rb_test_http_requests'] ), 'on_status_changed during wc-ajax=checkout performs ZERO blocking HTTP calls even in sync_fallback' );
rb_assert_same( 1, count( $GLOBALS['rb_test_as_actions'] ), 'on_status_changed during wc-ajax=checkout queues Action Scheduler job' );

// Async mode queues Action Scheduler without HTTP calls.
$settings->save( array( 'delivery_mode' => 'async' ) );
$GLOBALS['rb_test_as_actions']    = array();
$GLOBALS['rb_test_http_requests'] = array();
$dispatcher->queue_or_send( 605, 'status_processing', false );
rb_assert_same( 0, count( $GLOBALS['rb_test_http_requests'] ), 'Async mode performs zero blocking HTTP calls' );
rb_assert_same( 1, count( $GLOBALS['rb_test_as_actions'] ), 'Async mode enqueues Action Scheduler job' );

// Unconfigured bot logs missed notification instead of silent skip.
$settings->save( array( 'clear_telegram_bot_token' => true ) );
$settings->clear_logs();
$unconf_order = new WC_Order( array( 'id' => 606, 'status' => 'on-hold' ) );
$GLOBALS['rb_test_orders'][606] = $unconf_order;
$dispatcher->queue_or_send( 606, 'status_on-hold', false );
$unconf_logs = $settings->get_logs();
rb_assert_same( 1, count( $unconf_logs ), 'Unconfigured bot records missed order event in recent logs' );
rb_assert_same( 'not_configured', $unconf_logs[0]['error_code'] ?? '', 'Unconfigured log sets error_code=not_configured' );
rb_assert( false === ( $unconf_order->get_meta( Dispatcher::META_LAST_RESULT, true )['ok'] ?? true ), 'Unconfigured attempt saves failed last_result on order' );
$settings->save( array( 'telegram_bot_token' => '123456789:ABCdefGHIjklMNOpqrs' ) );

// Admin menu placement directly below WooCommerce Payments.
$GLOBALS['menu'] = array(
	55 => array( 'ووکامرس', 'manage_woocommerce', 'woocommerce' ),
	56 => array( 'پرداخت‌ها', 'manage_woocommerce', 'wc-admin&path=/payments/overview' ),
	57 => array( 'محصولات', 'edit_products', 'edit.php?post_type=product' ),
);
$GLOBALS['rb_test_top_menus'] = array();
$admin_page_test = new \SirAmirTey\ResidBan\Admin_Page( $settings, $formatter, $dispatcher );
$admin_page_test->register_menu();
rb_assert_same( 56.25, $GLOBALS['rb_test_top_menus'][0]['pos'], 'Menu positions ResidBan directly below WooCommerce Payments' );

/* =========================================================================
   6. Order_Admin & REST_Controller Checks
   ========================================================================= */
$order_admin = new Order_Admin( $settings, $dispatcher );
$GLOBALS['rb_test_meta_boxes']   = array();
$GLOBALS['rb_test_wc_screen_id'] = 'woocommerce_page_wc-orders';
$order_admin->register_meta_box();
rb_assert_same( 'woocommerce_page_wc-orders', $GLOBALS['rb_test_meta_boxes'][0]['screen'], 'Metabox uses wc_get_page_screen_id(shop-order)' );

$GLOBALS['rb_test_meta_boxes']   = array();
$GLOBALS['rb_test_wc_screen_id'] = '';
$order_admin->register_meta_box();
rb_assert_same( 'shop_order', $GLOBALS['rb_test_meta_boxes'][0]['screen'], 'Metabox falls back to shop_order when wc_get_page_screen_id returns empty' );

ob_start();
$order_admin->render_meta_box( $guest_order );
$metabox_html = (string) ob_get_clean();
rb_assert( false !== strpos( $metabox_html, 'id="rb-metabox-resend"' ), 'Metabox renders #rb-metabox-resend button' );
rb_assert( false !== strpos( $metabox_html, 'class="rb-metabox-last-result"' ), 'Metabox always renders .rb-metabox-last-result element' );
$order_admin_src = (string) file_get_contents( RESID_BAN_PLUGIN_DIR . 'includes/class-order-admin.php' );
rb_assert( false !== strpos( $order_admin_src, "'toplevel_page_' . Admin_Page::MENU_SLUG" ), 'Pending receipts notice includes toplevel_page_resid-ban screen ID' );

$rest = new REST_Controller( $settings, $tg, $formatter, $dispatcher );
$GLOBALS['rb_test_user_caps'] = array();
rb_assert( is_wp_error( $rest->check_permission( new WP_REST_Request() ) ), 'REST controller denies users without manage_woocommerce' );
$GLOBALS['rb_test_user_caps'] = array( 'manage_woocommerce' => true );
rb_assert_same( true, $rest->check_permission( new WP_REST_Request() ), 'REST controller allows manage_woocommerce users' );

/* =========================================================================
   7. uninstall.php Safety (Amendment #4) & Plugin Hygiene + Better-Colors Checks
   ========================================================================= */
set_transient( Order_Admin::PENDING_COUNT_TRANSIENT, 5, 300 );
define( 'WP_UNINSTALL_PLUGIN', true );
include RESID_BAN_PLUGIN_DIR . 'uninstall.php';
rb_assert( false === get_option( Settings::OPTION_KEY, false ), 'uninstall.php deletes resid_ban_settings option' );
rb_assert( false === get_option( Settings::LOGS_OPTION_KEY, false ), 'uninstall.php deletes resid_ban_recent_logs option' );
rb_assert( false === get_transient( Order_Admin::PENDING_COUNT_TRANSIENT ), 'uninstall.php deletes pending receipts transient' );
rb_assert_same( 0, count( $GLOBALS['rb_test_as_actions'] ), 'uninstall.php unschedules Action Scheduler jobs' );
rb_assert( (int) $guest_order->get_meta( '_resid_ban_receipt_attachment_id', true ) > 0, 'Amendment #4: uninstall.php preserves order receipt attachment metadata' );
rb_assert_same( '123456', $guest_order->get_meta( '_resid_ban_receipt_tracking', true ), 'Amendment #4: uninstall.php preserves order tracking metadata' );

$required_files = array(
	'index.php',
	'includes/index.php',
	'includes/channels/index.php',
	'templates/index.php',
	'assets/index.php',
	'assets/css/index.php',
	'assets/js/index.php',
	'languages/index.php',
	'languages/resid-ban.pot',
	'uninstall.php',
	'README.md',
	'readme.txt',
	'LICENSE',
	'.gitignore',
	'.gitattributes',
	'.github/workflows/ci.yml',
);
foreach ( $required_files as $rel ) {
	$full = RESID_BAN_PLUGIN_DIR . $rel;
	rb_assert( file_exists( $full ) && filesize( $full ) > 0, 'Required file exists & non-empty: ' . $rel );
}

$component_css = array(
	'assets/css/admin.css',
	'assets/css/frontend.css',
	'assets/css/order-metabox.css',
);
foreach ( $component_css as $css_rel ) {
	$css = (string) file_get_contents( RESID_BAN_PLUGIN_DIR . $css_rel );
	$has_raw = 1 === preg_match( '/#[0-9a-fA-F]{3,8}\b|\brgba?\s*\(|\bhsla?\s*\(|\boklch\s*\(/i', $css );
	rb_assert( ! $has_raw, 'better-colors: Zero raw Hex/RGB/OKLCH literals in ' . $css_rel );
}

// Verify v1.1.0 version consistency and standard POST (non-AJAX) frontend form.
$main_plugin_src = (string) file_get_contents( RESID_BAN_PLUGIN_DIR . 'resid-ban.php' );
$readme_txt_src  = (string) file_get_contents( RESID_BAN_PLUGIN_DIR . 'readme.txt' );
$receipt_src     = (string) file_get_contents( RESID_BAN_PLUGIN_DIR . 'includes/class-receipt-handler.php' );
$frontend_js_src = (string) file_get_contents( RESID_BAN_PLUGIN_DIR . 'assets/js/frontend.js' );
rb_assert( false !== strpos( $main_plugin_src, 'Version: 1.1.0' ) && false !== strpos( $main_plugin_src, "define( 'RESID_BAN_VERSION', '1.1.0' );" ), 'resid-ban.php bumped to version 1.1.0' );
rb_assert( false !== strpos( $readme_txt_src, 'Stable tag: 1.1.0' ), 'readme.txt Stable tag bumped to 1.1.0' );
rb_assert( false === strpos( $receipt_src, 'wp_ajax_resid_ban_upload_receipt' ) && false === strpos( $frontend_js_src, 'fetch(' ), 'Frontend upload reverted cleanly to standard POST (zero AJAX fetch/wp_ajax)' );

@unlink( $png_path );
@unlink( $pdf_path );

echo "\n=== Summary: {$passed} passed, {$failed} failed ===\n";
exit( $failed > 0 ? 1 : 0 );
