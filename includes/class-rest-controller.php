<?php
/**
 * WP REST API controller under resid-ban/v1.
 *
 * @package SirAmirTey\ResidBan
 */

namespace SirAmirTey\ResidBan;

use SirAmirTey\ResidBan\Channels\Telegram_Channel;

defined( 'ABSPATH' ) || exit;

/**
 * Class REST_Controller
 */
class REST_Controller {

	/**
	 * REST API namespace.
	 *
	 * @var string
	 */
	const REST_NAMESPACE = 'resid-ban/v1';

	/**
	 * Settings service.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Telegram notification channel.
	 *
	 * @var Telegram_Channel
	 */
	private $telegram;

	/**
	 * Message formatter.
	 *
	 * @var Message_Formatter
	 */
	private $formatter;

	/**
	 * Notification dispatcher.
	 *
	 * @var Dispatcher
	 */
	private $dispatcher;

	/**
	 * Constructor.
	 *
	 * @param Settings          $settings   Settings service.
	 * @param Telegram_Channel  $telegram   Telegram channel instance.
	 * @param Message_Formatter $formatter  Message formatter.
	 * @param Dispatcher        $dispatcher Order dispatcher.
	 */
	public function __construct(
		Settings $settings,
		Telegram_Channel $telegram,
		Message_Formatter $formatter,
		Dispatcher $dispatcher
	) {
		$this->settings   = $settings;
		$this->telegram   = $telegram;
		$this->formatter  = $formatter;
		$this->dispatcher = $dispatcher;
	}

	/**
	 * Register REST API endpoints under resid-ban/v1.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			'/settings',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save_settings' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/diagnostics/test-connection',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'test_connection' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/diagnostics/get-updates',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'get_updates' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/diagnostics/send-test',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'send_test' ),
				'permission_callback' => array( $this, 'check_permission' ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/logs',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_logs' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'clear_logs' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/orders/(?P<id>\d+)/resend',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'resend_order' ),
				'permission_callback' => array( $this, 'check_permission' ),
				'args'                => array(
					'id' => array(
						'required'          => true,
						'validate_callback' => static function ( $param ): bool {
							return is_numeric( $param ) && (int) $param > 0;
						},
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * Verify WooCommerce capability for every REST route.
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return true|\WP_Error
	 */
	public function check_permission( \WP_REST_Request $request ) {
		unset( $request );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return new \WP_Error(
				'resid_ban_forbidden',
				__( 'شما دسترسی لازم برای مدیریت افزونه رسیدبان را ندارید.', 'resid-ban' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * GET /settings
	 *
	 * @return \WP_REST_Response
	 */
	public function get_settings(): \WP_REST_Response {
		return rest_ensure_response(
			array(
				'ok'       => true,
				'settings' => $this->settings->get_public_settings(),
			)
		);
	}

	/**
	 * POST /settings
	 *
	 * @param \WP_REST_Request $request Request payload.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function save_settings( \WP_REST_Request $request ) {
		$params = $this->extract_params( $request );
		$result = $this->settings->save( $params );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response(
			array(
				'ok'       => true,
				'settings' => $result,
				'message'  => __( 'تنظیمات با موفقیت ذخیره شد.', 'resid-ban' ),
			)
		);
	}

	/**
	 * POST /diagnostics/test-connection
	 *
	 * @param \WP_REST_Request $request Request payload.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function test_connection( \WP_REST_Request $request ) {
		$resolved = $this->resolve_diagnostic_credentials( $request );
		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}

		$res      = $this->telegram->test_connection( $resolved );
		$bot_data = is_array( $res['data'] ) ? $res['data'] : null;

		return rest_ensure_response(
			array(
				'ok'         => ! empty( $res['ok'] ),
				'data'       => $bot_data,
				'bot'        => $bot_data,
				'latency_ms' => (int) ( $res['latency_ms'] ?? 0 ),
				'via_proxy'  => ! empty( $res['via_proxy'] ),
				'error_code' => (string) ( $res['error_code'] ?? '' ),
				'error'      => (string) ( $res['error'] ?? '' ),
			)
		);
	}

	/**
	 * POST /diagnostics/get-updates
	 *
	 * @param \WP_REST_Request $request Request payload.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_updates( \WP_REST_Request $request ) {
		$resolved = $this->resolve_diagnostic_credentials( $request );
		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}

		$res = $this->telegram->discover_targets( $resolved );

		return rest_ensure_response(
			array(
				'ok'         => ! empty( $res['ok'] ),
				'chats'      => isset( $res['chats'] ) && is_array( $res['chats'] ) ? $res['chats'] : array(),
				'latency_ms' => (int) ( $res['latency_ms'] ?? 0 ),
				'via_proxy'  => ! empty( $res['via_proxy'] ),
				'error_code' => (string) ( $res['error_code'] ?? '' ),
				'error'      => (string) ( $res['error'] ?? '' ),
			)
		);
	}

	/**
	 * POST /diagnostics/send-test
	 *
	 * @param \WP_REST_Request $request Request payload.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function send_test( \WP_REST_Request $request ) {
		$resolved = $this->resolve_diagnostic_credentials( $request );
		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}

		$params       = $this->extract_params( $request );
		$raw_chat_ids = $params['telegram_chat_ids']
			?? $params['chat_ids']
			?? (string) $this->settings->get( 'telegram_chat_ids', '' );

		$chat_ids = Settings::parse_chat_ids( $raw_chat_ids );
		if ( empty( $chat_ids ) ) {
			return rest_ensure_response(
				array(
					'ok'            => false,
					'sent_count'    => 0,
					'total_targets' => 0,
					'latency_ms'    => 0,
					'via_proxy'     => '' !== $resolved['proxy_url'],
					'error_code'    => 'missing_chat_id',
					'error'         => __( 'حداقل یک شناسه چت (Chat ID) معتبر وارد کنید.', 'resid-ban' ),
				)
			);
		}

		$template = isset( $params['message_template'] ) && '' !== trim( (string) $params['message_template'] )
			? (string) $params['message_template']
			: (string) $this->settings->get( 'message_template', Settings::get_default_template() );

		$sample_data = $this->formatter->build_sample_order_data();
		$html        = $this->formatter->format_from_data( $sample_data, $template, Message_Formatter::MAX_MESSAGE_LENGTH );

		$sent_count    = 0;
		$total_latency = 0;
		$via_proxy     = false;
		$first_error   = '';
		$first_code    = '';
		$results       = array();

		foreach ( $chat_ids as $chat_id ) {
			$res            = $this->telegram->send_text( $chat_id, $html, Telegram_Channel::DEFAULT_TIMEOUT, $resolved );
			$total_latency += (int) ( $res['latency_ms'] ?? 0 );
			$via_proxy      = $via_proxy || ! empty( $res['via_proxy'] );

			if ( ! empty( $res['ok'] ) ) {
				++$sent_count;
			} elseif ( '' === $first_error ) {
				$first_error = (string) ( $res['error'] ?? '' );
				$first_code  = (string) ( $res['error_code'] ?? '' );
			}

			$results[] = array(
				'chat_id'     => $chat_id,
				'ok'          => ! empty( $res['ok'] ),
				'status_code' => (int) ( $res['status_code'] ?? 0 ),
				'latency_ms'  => (int) ( $res['latency_ms'] ?? 0 ),
				'error_code'  => (string) ( $res['error_code'] ?? '' ),
				'error'       => (string) ( $res['error'] ?? '' ),
			);
		}

		$all_ok = $sent_count === count( $chat_ids );

		return rest_ensure_response(
			array(
				'ok'            => $all_ok,
				'sent_count'    => $sent_count,
				'total_targets' => count( $chat_ids ),
				'latency_ms'    => count( $chat_ids ) > 0 ? (int) round( $total_latency / count( $chat_ids ) ) : 0,
				'via_proxy'     => $via_proxy,
				'error_code'    => $all_ok ? '' : $first_code,
				'error'         => $all_ok ? '' : $first_error,
				'results'       => $results,
				'preview_html'  => $html,
			)
		);
	}

	/**
	 * GET /logs
	 *
	 * @return \WP_REST_Response
	 */
	public function get_logs(): \WP_REST_Response {
		return rest_ensure_response(
			array(
				'ok'   => true,
				'logs' => $this->settings->get_logs(),
			)
		);
	}

	/**
	 * DELETE /logs
	 *
	 * @return \WP_REST_Response
	 */
	public function clear_logs(): \WP_REST_Response {
		$this->settings->clear_logs();

		return rest_ensure_response(
			array(
				'ok'      => true,
				'logs'    => array(),
				'message' => __( 'تاریخچه گزارش‌ها پاک شد.', 'resid-ban' ),
			)
		);
	}

	/**
	 * POST /orders/{id}/resend
	 *
	 * @param \WP_REST_Request $request Incoming REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function resend_order( \WP_REST_Request $request ) {
		$order_id = absint( $request->get_param( 'id' ) );
		$order    = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
		if ( ! $order instanceof \WC_Order ) {
			return new \WP_Error(
				'resid_ban_order_not_found',
				__( 'سفارش مورد نظر یافت نشد.', 'resid-ban' ),
				array( 'status' => 404 )
			);
		}

		$receipt   = Receipt_Handler::get_order_receipt_meta( $order );
		$event_key = $receipt['attachment_id'] > 0
			? 'receipt_uploaded_' . (int) $receipt['attachment_id']
			: 'status_' . sanitize_key( (string) $order->get_status() );

		$res = $this->dispatcher->dispatch_now( $order_id, $event_key, true, Telegram_Channel::DEFAULT_TIMEOUT );

		return rest_ensure_response(
			array(
				'ok'              => ! empty( $res['ok'] ),
				'skipped'         => ! empty( $res['skipped'] ),
				'reason'          => isset( $res['reason'] ) ? (string) $res['reason'] : '',
				'sent_count'      => isset( $res['sent_count'] ) ? (int) $res['sent_count'] : 0,
				'total_targets'   => isset( $res['total_targets'] ) ? (int) $res['total_targets'] : 0,
				'last_result'     => isset( $res['last_result'] ) ? $res['last_result'] : null,
				'notified_events' => $this->dispatcher->get_notified_events( $order ),
				'error'           => isset( $res['error'] ) ? (string) $res['error'] : '',
				'message'         => ! empty( $res['ok'] )
					? __( 'پیام اطلاع‌رسانی با موفقیت دوباره ارسال شد.', 'resid-ban' )
					: (string) ( $res['error'] ?? __( 'ارسال مجدد ناموفق بود.', 'resid-ban' ) ),
			)
		);
	}

	/**
	 * Resolve optional unsaved credentials from diagnostic request body, falling back to stored settings.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return array{bot_token: string, proxy_url: string}|\WP_Error
	 */
	private function resolve_diagnostic_credentials( \WP_REST_Request $request ) {
		$params = $this->extract_params( $request );

		$token = (string) $this->settings->get( 'telegram_bot_token', '' );
		$raw   = $params['telegram_bot_token'] ?? ( $params['bot_token'] ?? null );
		if ( null !== $raw ) {
			$submitted = trim( (string) $raw );
			if ( '' !== $submitted && ! Settings::is_masked_placeholder( $submitted ) ) {
				$token = (string) preg_replace( '/[\x00-\x1F\x7F\s]+/', '', $submitted );
			} elseif ( '' === $submitted ) {
				$token = '';
			}
		}

		$proxy_url = (string) $this->settings->get( 'telegram_proxy_url', '' );
		$raw_proxy = $params['telegram_proxy_url'] ?? ( $params['proxy_url'] ?? null );
		if ( null !== $raw_proxy ) {
			$validated = Settings::validate_proxy_url( (string) $raw_proxy );
			if ( is_wp_error( $validated ) ) {
				return $validated;
			}
			$proxy_url = $validated;
		}

		return array(
			'bot_token' => $token,
			'proxy_url' => $proxy_url,
		);
	}

	/**
	 * Extract JSON or form parameters safely from REST request.
	 *
	 * @param \WP_REST_Request $request Incoming request.
	 * @return array<string, mixed>
	 */
	private function extract_params( \WP_REST_Request $request ): array {
		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = $request->get_body_params();
		}
		return is_array( $params ) ? $params : array();
	}
}
