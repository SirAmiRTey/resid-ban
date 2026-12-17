<?php
/**
 * Channel-agnostic order & receipt notification dispatcher.
 *
 * Uses independent event keys (`status_{$status}` and `receipt_uploaded_{$attachment_id}`)
 * so uploading a receipt always notifies even when the order status notification already fired.
 *
 * @package SirAmirTey\ResidBan
 */

namespace SirAmirTey\ResidBan;

use SirAmirTey\ResidBan\Channels\Channel_Interface;
use SirAmirTey\ResidBan\Channels\Telegram_Channel;

defined( 'ABSPATH' ) || exit;

/**
 * Class Dispatcher
 */
class Dispatcher {

	/**
	 * Async action hook name for Action Scheduler and WP-Cron fallback.
	 *
	 * @var string
	 */
	const ASYNC_HOOK = 'resid_ban_send_notification';

	/**
	 * Order meta key storing dispatched event keys.
	 *
	 * @var string
	 */
	const META_NOTIFIED_EVENTS = '_resid_ban_notified_events';

	/**
	 * Order meta key storing the last delivery result summary.
	 *
	 * @var string
	 */
	const META_LAST_RESULT = '_resid_ban_last_result';

	/**
	 * Transient lock TTL in seconds.
	 *
	 * @var int
	 */
	const LOCK_TTL = 30;

	/**
	 * Settings service.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Registered notification channels keyed by ID.
	 *
	 * @var array<string, Channel_Interface>
	 */
	private $channels;

	/**
	 * Message formatter.
	 *
	 * @var Message_Formatter
	 */
	private $formatter;

	/**
	 * Constructor.
	 *
	 * @param Settings                         $settings  Settings service.
	 * @param array<string, Channel_Interface> $channels  Registered channels.
	 * @param Message_Formatter                $formatter Message formatter.
	 */
	public function __construct( Settings $settings, array $channels, Message_Formatter $formatter ) {
		$this->settings  = $settings;
		$this->channels  = $channels;
		$this->formatter = $formatter;
	}

	/**
	 * Register WooCommerce, receipt upload, and async worker hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'woocommerce_order_status_changed', array( $this, 'on_status_changed' ), 20, 4 );
		add_action( 'woocommerce_checkout_order_created', array( $this, 'on_order_created' ), 20, 1 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'on_order_created' ), 20, 1 );
		add_action( 'resid_ban_receipt_uploaded', array( $this, 'on_receipt_uploaded' ), 20, 3 );
		add_action( self::ASYNC_HOOK, array( $this, 'handle_async_notification' ), 10, 3 );
	}

	/**
	 * Resolve the currently active Channel_Interface implementation.
	 *
	 * @return Channel_Interface|null
	 */
	public function get_active_channel(): ?Channel_Interface {
		$active_id = (string) $this->settings->get( 'active_channel', 'telegram' );
		if ( isset( $this->channels[ $active_id ] ) ) {
			return $this->channels[ $active_id ];
		}
		return ! empty( $this->channels ) ? reset( $this->channels ) : null;
	}

	/**
	 * Return all registered channels.
	 *
	 * @return array<string, Channel_Interface>
	 */
	public function get_channels(): array {
		return $this->channels;
	}

	/**
	 * Handle WooCommerce order status transitions.
	 *
	 * @param int            $order_id   Order ID.
	 * @param string         $old_status Previous status slug.
	 * @param string         $new_status New status slug.
	 * @param \WC_Order|null $order      Order object if provided.
	 * @return void
	 */
	public function on_status_changed( $order_id, string $old_status, string $new_status, $order = null ): void {
		$order_id = absint( $order_id );
		if ( $order_id <= 0 ) {
			return;
		}

		$normalized_new = self::normalize_status( $new_status );
		$normalized_old = self::normalize_status( $old_status );

		if ( '' === $normalized_new || $normalized_new === $normalized_old ) {
			return;
		}

		if ( ! $this->should_trigger_for_status( $normalized_new ) ) {
			return;
		}

		$event_key   = 'status_' . $normalized_new;
		$force_async = $this->is_checkout_request();
		$this->queue_or_send( $order_id, $event_key, false, $force_async );
	}

	/**
	 * Handle newly created orders created directly in a target trigger status.
	 *
	 * Always queues asynchronously so checkout never blocks on external messaging APIs.
	 *
	 * @param \WC_Order|int $order Order object or ID.
	 * @return void
	 */
	public function on_order_created( $order ): void {
		$order_obj = $order instanceof \WC_Order ? $order : ( function_exists( 'wc_get_order' ) ? wc_get_order( absint( $order ) ) : null );
		if ( ! $order_obj instanceof \WC_Order ) {
			return;
		}

		$status = self::normalize_status( (string) $order_obj->get_status() );
		if ( '' === $status || ! $this->should_trigger_for_status( $status ) ) {
			return;
		}

		$this->queue_or_send( (int) $order_obj->get_id(), 'status_' . $status, false, true );
	}

	/**
	 * Handle customer receipt upload event (`resid_ban_receipt_uploaded`).
	 *
	 * Uses independent event key `receipt_uploaded_{$attachment_id}` so receipt uploads
	 * are never suppressed by prior order status notifications.
	 *
	 * @param int    $order_id      WooCommerce order ID.
	 * @param int    $attachment_id Saved receipt attachment ID.
	 * @param string $tracking_code Customer-submitted tracking code.
	 * @return void
	 */
	public function on_receipt_uploaded( int $order_id, int $attachment_id, string $tracking_code = '' ): void {
		unset( $tracking_code );

		$order_id      = absint( $order_id );
		$attachment_id = absint( $attachment_id );

		if ( $order_id <= 0 || $attachment_id <= 0 ) {
			return;
		}

		if ( ! $this->settings->get( 'notify_on_receipt_upload', true ) ) {
			return;
		}

		$event_key = 'receipt_uploaded_' . $attachment_id;
		$this->queue_or_send( $order_id, $event_key, false );
	}

	/**
	 * Action Scheduler / WP-Cron worker callback.
	 *
	 * @param int    $order_id  Order ID.
	 * @param string $event_key Event key ('status_on-hold' or 'receipt_uploaded_123').
	 * @param bool   $force     Bypass already-notified dedup check when true.
	 * @return void
	 */
	public function handle_async_notification( $order_id, string $event_key = '', bool $force = false ): void {
		$this->dispatch_now( absint( $order_id ), $event_key, $force, Telegram_Channel::DEFAULT_TIMEOUT );
	}

	/**
	 * Enqueue notification via Action Scheduler / WP-Cron or dispatch synchronously.
	 *
	 * Checkout requests ALWAYS queue asynchronously even when delivery_mode is `sync_fallback`
	 * so customer checkout submission never waits on Telegram or Cloudflare Worker latency.
	 *
	 * @param int    $order_id    Order ID.
	 * @param string $event_key   Event key.
	 * @param bool   $force       Bypass already-notified dedup check.
	 * @param bool   $force_async Force non-blocking async queueing regardless of delivery_mode.
	 * @return array<string, mixed>|null Result array when synchronous, null when queued.
	 */
	public function queue_or_send( int $order_id, string $event_key, bool $force = false, bool $force_async = false ): ?array {
		$channel = $this->get_active_channel();
		if ( ! $channel || ! $channel->is_enabled() ) {
			return null;
		}

		$order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
		if ( ! $order instanceof \WC_Order ) {
			return null;
		}

		if ( ! $channel->is_configured() ) {
			$this->record_unconfigured_attempt( $order, $event_key, $channel->get_id() );
			return null;
		}

		if ( ! $force && $this->is_event_already_notified( $order, $event_key ) ) {
			return null;
		}

		if ( $force_async || $this->is_checkout_request() ) {
			$this->enqueue_async( $order_id, $event_key, $force, 0 );
			return null;
		}

		$mode = (string) $this->settings->get( 'delivery_mode', 'async' );
		if ( 'sync_fallback' === $mode ) {
			$result = $this->dispatch_now( $order_id, $event_key, $force, Telegram_Channel::SYNC_FALLBACK_TIMEOUT );
			if ( empty( $result['ok'] ) && ! empty( $result['retryable'] ) && empty( $result['skipped'] ) ) {
				$this->enqueue_async( $order_id, $event_key, $force, 15 );
			}
			return $result;
		}

		$this->enqueue_async( $order_id, $event_key, $force, 0 );
		return null;
	}

	/**
	 * Detect whether the current PHP execution is inside a WooCommerce checkout request.
	 *
	 * @return bool
	 */
	public function is_checkout_request(): bool {
		if ( defined( 'WOOCOMMERCE_CHECKOUT' ) && WOOCOMMERCE_CHECKOUT ) {
			return true;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only request context detection.
		$wc_ajax = isset( $_REQUEST['wc-ajax'] ) ? sanitize_key( (string) $_REQUEST['wc-ajax'] ) : '';
		if ( in_array( $wc_ajax, array( 'checkout', 'update_order_review' ), true ) ) {
			return true;
		}

		if ( function_exists( 'doing_action' ) ) {
			if (
				doing_action( 'woocommerce_checkout_order_created' )
				|| doing_action( 'woocommerce_checkout_order_processed' )
				|| doing_action( 'woocommerce_store_api_checkout_order_processed' )
			) {
				return true;
			}
		}

		if ( defined( 'REST_REQUEST' ) && REST_REQUEST && ! empty( $_SERVER['REQUEST_URI'] ) ) {
			$uri = strtolower( (string) $_SERVER['REQUEST_URI'] );
			if ( false !== strpos( $uri, '/wc/store/' ) && false !== strpos( $uri, 'checkout' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Immediately send notification for an order event across configured targets.
	 *
	 * @param int    $order_id  Order ID.
	 * @param string $event_key Event key ('status_*' or 'receipt_uploaded_*').
	 * @param bool   $force     Whether to bypass duplicate guard.
	 * @param int    $timeout   HTTP request timeout in seconds.
	 * @return array<string, mixed>
	 */
	public function dispatch_now(
		int $order_id,
		string $event_key = '',
		bool $force = false,
		int $timeout = Telegram_Channel::DEFAULT_TIMEOUT
	): array {
		$channel = $this->get_active_channel();
		if ( ! $channel || ! $channel->is_enabled() ) {
			return array(
				'ok'      => false,
				'skipped' => true,
				'reason'  => 'disabled',
				'error'   => __( 'ارسال خودکار اطلاع‌رسانی در تنظیمات غیرفعال است.', 'resid-ban' ),
			);
		}

		$order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
		if ( ! $order instanceof \WC_Order ) {
			return array(
				'ok'      => false,
				'skipped' => true,
				'reason'  => 'order_not_found',
				'error'   => __( 'سفارش یافت نشد.', 'resid-ban' ),
			);
		}

		$event_key = '' !== $event_key
			? $event_key
			: 'status_' . self::normalize_status( (string) $order->get_status() );

		if ( ! $channel->is_configured() ) {
			$err_msg = __( 'پیکربندی ربات تلگرام (توکن یا شناسه چت) هنوز انجام نشده است — اطلاع‌رسانی ارسال نشد.', 'resid-ban' );
			$this->record_unconfigured_attempt( $order, $event_key, $channel->get_id() );
			return array(
				'ok'      => false,
				'skipped' => true,
				'reason'  => 'missing_credentials',
				'error'   => $err_msg,
			);
		}

		if ( ! $force && $this->is_event_already_notified( $order, $event_key ) ) {
			return array(
				'ok'      => true,
				'skipped' => true,
				'reason'  => 'already_notified',
			);
		}

		$lock_key = $this->acquire_lock( $order_id, $event_key );
		if ( false === $lock_key ) {
			return array(
				'ok'      => true,
				'skipped' => true,
				'reason'  => 'locked',
			);
		}

		try {
			$targets = $this->settings->get_telegram_chat_ids();
			if ( empty( $targets ) ) {
				return array(
					'ok'      => false,
					'skipped' => true,
					'reason'  => 'missing_targets',
					'error'   => __( 'هیچ شناسه مقصدی تعریف نشده است.', 'resid-ban' ),
				);
			}

			$template       = (string) $this->settings->get( 'message_template', Settings::get_default_template() );
			$status_override = 0 === strpos( $event_key, 'status_' ) ? substr( $event_key, 7 ) : null;
			$full_html      = $this->formatter->format_text( $order, $template, $status_override );

			$is_receipt_event = 0 === strpos( $event_key, 'receipt_uploaded_' );
			$send_media       = $is_receipt_event && (bool) $this->settings->get( 'send_receipt_media', true );
			$receipt_meta     = $send_media ? Receipt_Handler::get_order_receipt_meta( $order ) : array();
			$attachment_path  = $send_media ? $this->resolve_optimal_attachment_path( $receipt_meta ) : '';
			$caption_html     = $send_media ? $this->formatter->format_caption( $order, $template, $status_override, array(), true ) : '';

			$success_count = 0;
			$any_retryable = false;
			$results       = array();
			$last_error    = '';
			$delivery_mode = (string) $this->settings->get( 'delivery_mode', 'async' );
			$order_number  = method_exists( $order, 'get_order_number' ) ? (string) $order->get_order_number() : (string) $order_id;
			$event_label   = $this->format_event_label( $event_key );

			foreach ( $targets as $target ) {
				if ( $send_media && '' !== $attachment_path ) {
					$media_timeout = max( $timeout, 25 );
					$res           = $channel->send_attachment(
						$target,
						$attachment_path,
						(string) ( $receipt_meta['mime_type'] ?? '' ),
						$caption_html,
						$media_timeout,
						array(),
						$full_html
					);
				} else {
					$res = $channel->send_text( $target, $full_html, $timeout );
				}

				$results[] = array_merge( array( 'target' => $target ), $res );

				if ( ! empty( $res['ok'] ) ) {
					++$success_count;
				} else {
					$last_error = (string) ( $res['error'] ?? '' );
					if ( ! empty( $res['retryable'] ) ) {
						$any_retryable = true;
					}
				}

				$this->settings->append_log(
					array(
						'timestamp'     => function_exists( 'current_time' ) ? current_time( 'mysql' ) : gmdate( 'Y-m-d H:i:s' ),
						'order_id'      => $order_id,
						'order_number'  => $order_number,
						'event'         => $event_key,
						'event_label'   => $event_label,
						'channel'       => $channel->get_id(),
						'delivery_mode' => $delivery_mode,
						'target'        => $target,
						'media_mode'    => isset( $res['media_mode'] ) ? (string) $res['media_mode'] : 'text',
						'ok'            => ! empty( $res['ok'] ),
						'status_code'   => isset( $res['status_code'] ) ? (int) $res['status_code'] : 0,
						'latency_ms'    => isset( $res['latency_ms'] ) ? (int) $res['latency_ms'] : 0,
						'via_proxy'     => ! empty( $res['via_proxy'] ),
						'error_code'    => isset( $res['error_code'] ) ? (string) $res['error_code'] : '',
						'error'         => isset( $res['error'] ) ? (string) $res['error'] : '',
					)
				);
			}

			$all_ok     = $success_count === count( $targets );
			$partial_ok = $success_count > 0;

			if ( $partial_ok ) {
				$notified = $this->get_notified_events( $order );
				if ( ! in_array( $event_key, $notified, true ) ) {
					$notified[] = $event_key;
					$order->update_meta_data( self::META_NOTIFIED_EVENTS, $notified );
				}
			}

			$last_result = array(
				'ok'            => $all_ok,
				'partial_ok'    => $partial_ok,
				'event'         => $event_key,
				'event_label'   => $event_label,
				'channel'       => $channel->get_id(),
				'sent_count'    => $success_count,
				'total_targets' => count( $targets ),
				'timestamp'     => function_exists( 'current_time' ) ? current_time( 'mysql' ) : gmdate( 'Y-m-d H:i:s' ),
				'error'         => $all_ok ? '' : $last_error,
			);

			$order->update_meta_data( self::META_LAST_RESULT, $last_result );
			$order->save();

			return array(
				'ok'            => $all_ok,
				'partial_ok'    => $partial_ok,
				'skipped'       => false,
				'retryable'     => ! $all_ok && $any_retryable,
				'sent_count'    => $success_count,
				'total_targets' => count( $targets ),
				'results'       => $results,
				'last_result'   => $last_result,
				'error'         => $last_error,
			);
		} finally {
			$this->release_lock( $lock_key );
		}
	}

	/**
	 * Read notified event keys from order metadata.
	 *
	 * @param \WC_Order $order WooCommerce order object.
	 * @return string[]
	 */
	public function get_notified_events( \WC_Order $order ): array {
		$raw = $order->get_meta( self::META_NOTIFIED_EVENTS, true );
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$clean = array();
		foreach ( $raw as $item ) {
			$key = sanitize_key( (string) $item );
			if ( '' !== $key ) {
				$clean[] = $key;
			}
		}

		return array_values( array_unique( $clean ) );
	}

	/**
	 * Format a readable Persian label for an internal event key.
	 *
	 * @param string $event_key Event key ('status_on-hold' or 'receipt_uploaded_123').
	 * @return string
	 */
	public function format_event_label( string $event_key ): string {
		if ( 0 === strpos( $event_key, 'receipt_uploaded_' ) ) {
			return __( 'ثبت فیش بانکی', 'resid-ban' );
		}

		if ( 0 === strpos( $event_key, 'status_' ) ) {
			$slug = substr( $event_key, 7 );
			if ( function_exists( 'wc_get_order_status_name' ) ) {
				$label = wc_get_order_status_name( $slug );
				if ( is_string( $label ) && '' !== $label ) {
					return $label;
				}
			}
			return $slug;
		}

		return $event_key;
	}

	/**
	 * Enqueue asynchronous dispatch via Action Scheduler (preferred) or WP-Cron fallback.
	 *
	 * @param int    $order_id      Order ID.
	 * @param string $event_key     Event key.
	 * @param bool   $force         Force resend flag.
	 * @param int    $delay_seconds Delay in seconds.
	 * @return void
	 */
	private function enqueue_async( int $order_id, string $event_key, bool $force = false, int $delay_seconds = 0 ): void {
		$args = array( $order_id, $event_key, $force );

		if ( function_exists( 'as_enqueue_async_action' ) ) {
			if ( $delay_seconds > 0 && function_exists( 'as_schedule_single_action' ) ) {
				as_schedule_single_action( time() + $delay_seconds, self::ASYNC_HOOK, $args, 'resid-ban' );
				return;
			}
			as_enqueue_async_action( self::ASYNC_HOOK, $args, 'resid-ban' );
			return;
		}

		if ( function_exists( 'wp_schedule_single_event' ) ) {
			wp_schedule_single_event( time() + max( 0, $delay_seconds ), self::ASYNC_HOOK, $args );
		}
	}

	/**
	 * Check whether an order event has already been notified.
	 *
	 * @param \WC_Order $order     Order instance.
	 * @param string    $event_key Event key.
	 * @return bool
	 */
	private function is_event_already_notified( \WC_Order $order, string $event_key ): bool {
		return in_array( sanitize_key( $event_key ), $this->get_notified_events( $order ), true );
	}

	/**
	 * Check whether notifications are enabled for the given normalized status slug.
	 *
	 * @param string $status Normalized status slug.
	 * @return bool
	 */
	private function should_trigger_for_status( string $status ): bool {
		if ( ! $this->settings->is_notifications_enabled() ) {
			return false;
		}

		return in_array( $status, $this->settings->get_trigger_statuses(), true );
	}

	/**
	 * Normalize a WooCommerce status slug by stripping optional `wc-` prefix.
	 *
	 * @param string $status Raw status slug.
	 * @return string
	 */
	private static function normalize_status( string $status ): string {
		$slug = sanitize_key( $status );
		if ( 0 === strpos( $slug, 'wc-' ) ) {
			$slug = substr( $slug, 3 );
		}
		return $slug;
	}

	/**
	 * Acquire a 30-second transient lock for an order event.
	 *
	 * @param int    $order_id  Order ID.
	 * @param string $event_key Event key.
	 * @return string|false Lock key when acquired, false when already locked.
	 */
	private function acquire_lock( int $order_id, string $event_key ) {
		$lock_key = 'resid_ban_lock_' . $order_id . '_' . md5( $event_key );
		if ( function_exists( 'get_transient' ) && false !== get_transient( $lock_key ) ) {
			return false;
		}
		if ( function_exists( 'set_transient' ) ) {
			set_transient( $lock_key, 1, self::LOCK_TTL );
		}
		return $lock_key;
	}

	/**
	 * Release a previously acquired transient lock.
	 *
	 * @param string $lock_key Lock transient key.
	 * @return void
	 */
	private function release_lock( string $lock_key ): void {
		if ( function_exists( 'delete_transient' ) ) {
			delete_transient( $lock_key );
		}
	}

	/**
	 * Log a missed notification attempt when the bot token or chat ID is not configured yet.
	 *
	 * @param \WC_Order $order      Order object.
	 * @param string    $event_key  Event key.
	 * @param string    $channel_id Active channel ID.
	 * @return void
	 */
	private function record_unconfigured_attempt( \WC_Order $order, string $event_key, string $channel_id ): void {
		$order_id   = (int) $order->get_id();
		$dedup_key  = 'resid_ban_unconf_' . $order_id . '_' . md5( $event_key );
		if ( function_exists( 'get_transient' ) && false !== get_transient( $dedup_key ) ) {
			return;
		}
		if ( function_exists( 'set_transient' ) ) {
			set_transient( $dedup_key, 1, 60 );
		}

		$order_number = method_exists( $order, 'get_order_number' ) ? (string) $order->get_order_number() : (string) $order_id;
		$event_label  = $this->format_event_label( $event_key );
		$error_msg    = __( 'سفارش ثبت شد اما پیکربندی ربات تلگرام (توکن یا شناسه چت) تکمیل نشده بود؛ پیام ارسال نشد.', 'resid-ban' );
		$timestamp    = function_exists( 'current_time' ) ? current_time( 'mysql' ) : gmdate( 'Y-m-d H:i:s' );

		$this->settings->append_log(
			array(
				'timestamp'     => $timestamp,
				'order_id'      => $order_id,
				'order_number'  => $order_number,
				'event'         => $event_key,
				'event_label'   => $event_label,
				'channel'       => $channel_id,
				'delivery_mode' => (string) $this->settings->get( 'delivery_mode', 'async' ),
				'target'        => '—',
				'media_mode'    => 'text',
				'ok'            => false,
				'status_code'   => 0,
				'latency_ms'    => 0,
				'via_proxy'     => false,
				'error_code'    => 'not_configured',
				'error'         => $error_msg,
			)
		);

		$order->update_meta_data(
			self::META_LAST_RESULT,
			array(
				'ok'            => false,
				'partial_ok'    => false,
				'event'         => $event_key,
				'event_label'   => $event_label,
				'channel'       => $channel_id,
				'sent_count'    => 0,
				'total_targets' => 0,
				'timestamp'     => $timestamp,
				'error'         => $error_msg,
			)
		);
		$order->save();
	}

	/**
	 * Resolve the best attachment path for fast Telegram upload.
	 *
	 * Keeps the original file when <= 1.5 MB; for larger camera photos, prefers
	 * WordPress's readable `large` / `2048x2048` / `medium_large` sub-size so
	 * Cloudflare Worker relays never time out on multi-megabyte uploads.
	 *
	 * @param array<string, mixed> $receipt_meta Receipt metadata array.
	 * @return string
	 */
	private function resolve_optimal_attachment_path( array $receipt_meta ): string {
		$original_path = isset( $receipt_meta['file_path'] ) ? (string) $receipt_meta['file_path'] : '';
		if ( '' === $original_path || ! file_exists( $original_path ) || ! is_readable( $original_path ) ) {
			return $original_path;
		}

		$is_image = ! empty( $receipt_meta['is_image'] );
		$size     = @filesize( $original_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! $is_image || false === $size || $size <= 1572864 ) {
			return $original_path;
		}

		$attachment_id = isset( $receipt_meta['attachment_id'] ) ? (int) $receipt_meta['attachment_id'] : 0;
		if ( $attachment_id > 0 && function_exists( 'wp_get_attachment_metadata' ) ) {
			$meta = wp_get_attachment_metadata( $attachment_id );
			if ( is_array( $meta ) && ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
				$dir = dirname( $original_path );
				foreach ( array( '1536x1536', 'large', 'medium_large' ) as $size_key ) {
					if ( ! empty( $meta['sizes'][ $size_key ]['file'] ) ) {
						$candidate = $dir . '/' . basename( (string) $meta['sizes'][ $size_key ]['file'] );
						if ( file_exists( $candidate ) && is_readable( $candidate ) ) {
							$c_size = @filesize( $candidate ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
							if ( false !== $c_size && $c_size > 0 && $c_size <= 1572864 ) {
								return $candidate;
							}
						}
					}
				}
			}
		}

		return $original_path;
	}
}
