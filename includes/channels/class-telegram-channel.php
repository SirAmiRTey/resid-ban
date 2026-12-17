<?php
/**
 * Telegram Bot API notification channel with Cloudflare Worker relay,
 * SSRF hardening, multipart media upload, and automatic text fallback.
 *
 * @package SirAmirTey\ResidBan\Channels
 */

namespace SirAmirTey\ResidBan\Channels;

use SirAmirTey\ResidBan\Message_Formatter;
use SirAmirTey\ResidBan\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Class Telegram_Channel
 */
class Telegram_Channel implements Channel_Interface {

	/**
	 * Official Telegram Bot API base URL.
	 *
	 * @var string
	 */
	const TELEGRAM_API_BASE = 'https://api.telegram.org';

	/**
	 * Default HTTP timeout in seconds.
	 *
	 * @var int
	 */
	const DEFAULT_TIMEOUT = 12;

	/**
	 * Short HTTP timeout for synchronous checkout fallback mode.
	 *
	 * @var int
	 */
	const SYNC_FALLBACK_TIMEOUT = 6;

	/**
	 * Maximum photo size accepted by Telegram sendPhoto (10 MB).
	 *
	 * @var int
	 */
	const MAX_PHOTO_BYTES = 10485760;

	/**
	 * Maximum document size accepted via Bot API sendDocument (20 MB).
	 *
	 * @var int
	 */
	const MAX_DOCUMENT_BYTES = 20971520;

	/**
	 * Settings service.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Plugin settings service.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_id(): string {
		return 'telegram';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_label(): string {
		return __( 'تلگرام (Telegram)', 'resid-ban' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_enabled(): bool {
		return $this->settings->is_notifications_enabled()
			&& 'telegram' === $this->settings->get( 'active_channel', 'telegram' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_configured(): bool {
		$token    = trim( (string) $this->settings->get( 'telegram_bot_token', '' ) );
		$chat_ids = $this->settings->get_telegram_chat_ids();
		return '' !== $token && ! empty( $chat_ids );
	}

	/**
	 * Build Telegram Bot API endpoint URL (direct or via validated HTTPS proxy).
	 *
	 * @param string      $method    Telegram API method (e.g. 'getMe', 'sendMessage', 'sendPhoto').
	 * @param string|null $token     Optional token override.
	 * @param string|null $proxy_url Optional proxy URL override.
	 * @return string|\WP_Error Full endpoint URL or WP_Error when token/proxy is invalid.
	 */
	public function build_endpoint_url( string $method, ?string $token = null, ?string $proxy_url = null ) {
		$token = null !== $token ? trim( $token ) : (string) $this->settings->get( 'telegram_bot_token', '' );
		$token = (string) preg_replace( '/[\x00-\x1F\x7F\s]+/', '', $token );

		if ( '' === $token ) {
			return new \WP_Error(
				'resid_ban_missing_token',
				__( 'توکن ربات تلگرام (Bot Token) وارد نشده است.', 'resid-ban' )
			);
		}

		$raw_proxy = null !== $proxy_url ? trim( $proxy_url ) : (string) $this->settings->get( 'telegram_proxy_url', '' );
		$base      = self::TELEGRAM_API_BASE;

		if ( '' !== $raw_proxy ) {
			$validated_proxy = Settings::validate_proxy_url( $raw_proxy );
			if ( is_wp_error( $validated_proxy ) ) {
				return $validated_proxy;
			}
			$base = untrailingslashit( $validated_proxy );
		}

		$clean_method = ltrim( trim( $method ), '/' );

		return $base . '/bot' . $token . '/' . $clean_method;
	}

	/**
	 * {@inheritDoc}
	 */
	public function test_connection( array $overrides = array() ): array {
		$token   = isset( $overrides['bot_token'] ) ? (string) $overrides['bot_token'] : null;
		$proxy   = isset( $overrides['proxy_url'] ) ? (string) $overrides['proxy_url'] : null;
		$timeout = isset( $overrides['timeout'] ) ? (int) $overrides['timeout'] : self::DEFAULT_TIMEOUT;

		return $this->request_json( 'GET', 'getMe', array(), $timeout, $token, $proxy );
	}

	/**
	 * {@inheritDoc}
	 */
	public function discover_targets( array $overrides = array() ): array {
		$token   = isset( $overrides['bot_token'] ) ? (string) $overrides['bot_token'] : null;
		$proxy   = isset( $overrides['proxy_url'] ) ? (string) $overrides['proxy_url'] : null;
		$timeout = isset( $overrides['timeout'] ) ? (int) $overrides['timeout'] : self::DEFAULT_TIMEOUT;

		$response = $this->request_json(
			'GET',
			'getUpdates',
			array(
				'limit'           => 25,
				'allowed_updates' => wp_json_encode( array( 'message', 'channel_post', 'my_chat_member', 'callback_query' ) ),
			),
			$timeout,
			$token,
			$proxy
		);

		if ( empty( $response['ok'] ) ) {
			$response['chats'] = array();
			return $response;
		}

		$updates = is_array( $response['data'] ) ? $response['data'] : array();
		$chats   = array();

		foreach ( $updates as $update ) {
			if ( ! is_array( $update ) ) {
				continue;
			}

			$chat = null;
			if ( isset( $update['message']['chat'] ) && is_array( $update['message']['chat'] ) ) {
				$chat = $update['message']['chat'];
			} elseif ( isset( $update['channel_post']['chat'] ) && is_array( $update['channel_post']['chat'] ) ) {
				$chat = $update['channel_post']['chat'];
			} elseif ( isset( $update['my_chat_member']['chat'] ) && is_array( $update['my_chat_member']['chat'] ) ) {
				$chat = $update['my_chat_member']['chat'];
			} elseif ( isset( $update['callback_query']['message']['chat'] ) && is_array( $update['callback_query']['message']['chat'] ) ) {
				$chat = $update['callback_query']['message']['chat'];
			}

			if ( ! is_array( $chat ) || ! isset( $chat['id'] ) ) {
				continue;
			}

			$chat_id = (string) $chat['id'];
			$title   = '';
			if ( ! empty( $chat['title'] ) ) {
				$title = (string) $chat['title'];
			} else {
				$first = isset( $chat['first_name'] ) ? (string) $chat['first_name'] : '';
				$last  = isset( $chat['last_name'] ) ? (string) $chat['last_name'] : '';
				$title = trim( $first . ' ' . $last );
			}

			if ( '' === $title && ! empty( $chat['username'] ) ) {
				$title = '@' . (string) $chat['username'];
			}

			$chats[ $chat_id ] = array(
				'id'       => $chat_id,
				'chat_id'  => $chat_id,
				'type'     => isset( $chat['type'] ) ? (string) $chat['type'] : 'private',
				'title'    => '' !== $title ? $title : $chat_id,
				'username' => isset( $chat['username'] ) ? '@' . ltrim( (string) $chat['username'], '@' ) : '',
			);
		}

		$response['chats'] = array_values( $chats );
		return $response;
	}

	/**
	 * {@inheritDoc}
	 */
	public function send_text( string $target, string $html, int $timeout = self::DEFAULT_TIMEOUT, array $overrides = array() ): array {
		$chat_id = trim( $target );
		if ( '' === $chat_id ) {
			return array(
				'ok'          => false,
				'status_code' => 0,
				'latency_ms'  => 0,
				'data'        => null,
				'error_code'  => 'missing_chat_id',
				'error'       => __( 'شناسه چت (Chat ID) خالی است.', 'resid-ban' ),
				'retryable'   => false,
				'via_proxy'   => false,
				'media_mode'  => 'text',
			);
		}

		$token = isset( $overrides['bot_token'] ) ? (string) $overrides['bot_token'] : null;
		$proxy = isset( $overrides['proxy_url'] ) ? (string) $overrides['proxy_url'] : null;

		$res = $this->request_json(
			'POST',
			'sendMessage',
			array(
				'chat_id'                  => $chat_id,
				'text'                     => Message_Formatter::truncate_telegram_html( $html, Message_Formatter::MAX_MESSAGE_LENGTH ),
				'parse_mode'               => 'HTML',
				'disable_web_page_preview' => true,
			),
			$timeout,
			$token,
			$proxy
		);

		$res['media_mode'] = 'text';
		return $res;
	}

	/**
	 * {@inheritDoc}
	 */
	public function send_attachment(
		string $target,
		string $file_path,
		string $mime_type,
		string $caption_html,
		int $timeout = 15,
		array $overrides = array(),
		string $fallback_text = ''
	): array {
		$chat_id       = trim( $target );
		$fallback_body = '' !== $fallback_text ? $fallback_text : $caption_html;

		if ( '' === $chat_id ) {
			return $this->send_text( $target, $fallback_body, $timeout, $overrides );
		}

		$media_spec = $this->resolve_media_spec( $mime_type );
		if ( null === $media_spec ) {
			$res                    = $this->send_text( $chat_id, $fallback_body, $timeout, $overrides );
			$res['fallback_applied'] = true;
			$res['fallback_reason']  = 'unsupported_mime';
			return $res;
		}

		if ( '' === $file_path || ! file_exists( $file_path ) || ! is_readable( $file_path ) ) {
			$res                    = $this->send_text( $chat_id, $fallback_body, $timeout, $overrides );
			$res['fallback_applied'] = true;
			$res['fallback_reason']  = 'unreadable_file';
			return $res;
		}

		$file_size = @filesize( $file_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $file_size || $file_size <= 0 || $file_size > $media_spec['max_bytes'] ) {
			$res                    = $this->send_text( $chat_id, $fallback_body, $timeout, $overrides );
			$res['fallback_applied'] = true;
			$res['fallback_reason']  = 'file_size_exceeded';
			return $res;
		}

		$binary = @file_get_contents( $file_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false === $binary || '' === $binary ) {
			$res                    = $this->send_text( $chat_id, $fallback_body, $timeout, $overrides );
			$res['fallback_applied'] = true;
			$res['fallback_reason']  = 'empty_read';
			return $res;
		}

		$token        = isset( $overrides['bot_token'] ) ? (string) $overrides['bot_token'] : null;
		$proxy        = isset( $overrides['proxy_url'] ) ? (string) $overrides['proxy_url'] : null;
		$safe_caption = Message_Formatter::truncate_telegram_html( $caption_html, Message_Formatter::MAX_CAPTION_LENGTH );
		$filename     = basename( $file_path );

		$res = $this->request_multipart(
			$media_spec['method'],
			array(
				'chat_id'    => $chat_id,
				'parse_mode' => 'HTML',
				'caption'    => $safe_caption,
			),
			$media_spec['field'],
			$filename,
			$mime_type,
			$binary,
			$timeout,
			$token,
			$proxy
		);

		$res['media_mode'] = $media_spec['method'];

		if ( ! empty( $res['ok'] ) ) {
			return $res;
		}

		if ( $this->should_fallback_to_text( $res ) ) {
			$fallback                     = $this->send_text( $chat_id, $fallback_body, $timeout, $overrides );
			$fallback['fallback_applied'] = true;
			$fallback['fallback_reason']  = (string) ( $res['error_code'] ?? 'media_rejected' );
			$fallback['media_error']      = (string) ( $res['error'] ?? '' );
			return $fallback;
		}

		return $res;
	}

	/**
	 * Determine Telegram upload method, field name, and max byte threshold for a MIME type.
	 *
	 * @param string $mime_type Normalized MIME type.
	 * @return array{method: string, field: string, max_bytes: int}|null
	 */
	public function resolve_media_spec( string $mime_type ): ?array {
		$mime = strtolower( trim( $mime_type ) );

		if ( in_array( $mime, array( 'image/jpeg', 'image/pjpeg', 'image/png', 'image/webp' ), true ) ) {
			return array(
				'method'    => 'sendPhoto',
				'field'     => 'photo',
				'max_bytes' => self::MAX_PHOTO_BYTES,
			);
		}

		if ( 'application/pdf' === $mime ) {
			return array(
				'method'    => 'sendDocument',
				'field'     => 'document',
				'max_bytes' => self::MAX_DOCUMENT_BYTES,
			);
		}

		return null;
	}

	/**
	 * Determine whether a failed media request should automatically fall back to sendMessage.
	 *
	 * Triggers fallback on Telegram 400/413 format/dimension/size errors or multipart rejection.
	 *
	 * @param array<string, mixed> $res Response envelope from request_multipart().
	 * @return bool
	 */
	private function should_fallback_to_text( array $res ): bool {
		$status_code = isset( $res['status_code'] ) ? (int) $res['status_code'] : 0;
		$error_code  = isset( $res['error_code'] ) ? (string) $res['error_code'] : '';

		return in_array( $status_code, array( 400, 413, 415 ), true )
			|| in_array( $error_code, array( 'tg_400', 'http_413', 'http_415' ), true );
	}

	/**
	 * Execute an HTTP JSON/query request against Telegram Bot API or validated proxy relay.
	 *
	 * Enforces redirection => 0 and sslverify => true on every call for SSRF/TLS safety.
	 *
	 * @param string               $http_method    'GET' or 'POST'.
	 * @param string               $api_method     Telegram API method name.
	 * @param array<string, mixed> $params         Query parameters (GET) or JSON body (POST).
	 * @param int                  $timeout        Request timeout in seconds.
	 * @param string|null          $token_override Optional token override.
	 * @param string|null          $proxy_override Optional proxy URL override.
	 * @return array<string, mixed>
	 */
	private function request_json(
		string $http_method,
		string $api_method,
		array $params = array(),
		int $timeout = self::DEFAULT_TIMEOUT,
		?string $token_override = null,
		?string $proxy_override = null
	): array {
		$endpoint = $this->build_endpoint_url( $api_method, $token_override, $proxy_override );
		if ( is_wp_error( $endpoint ) ) {
			return array(
				'ok'          => false,
				'status_code' => 0,
				'latency_ms'  => 0,
				'data'        => null,
				'error_code'  => $endpoint->get_error_code(),
				'error'       => $endpoint->get_error_message(),
				'retryable'   => false,
				'via_proxy'   => false,
			);
		}

		$raw_proxy = null !== $proxy_override ? trim( $proxy_override ) : (string) $this->settings->get( 'telegram_proxy_url', '' );
		$via_proxy = '' !== $raw_proxy;
		$timeout   = max( 1, $timeout );
		$started   = microtime( true );

		$args = array(
			'timeout'     => $timeout,
			'redirection' => 0,
			'sslverify'   => true,
		);

		if ( 'GET' === strtoupper( $http_method ) ) {
			$url = ! empty( $params ) ? add_query_arg( $params, $endpoint ) : $endpoint;
			$res = wp_remote_get( $url, $args );
		} else {
			$args['headers'] = array(
				'Content-Type' => 'application/json; charset=utf-8',
			);
			$args['body']    = wp_json_encode( $params );
			$res             = wp_remote_post( $endpoint, $args );
		}

		return $this->parse_http_response( $res, $started, $via_proxy );
	}

	/**
	 * Execute an RFC-compliant multipart/form-data POST request for Telegram file uploads.
	 *
	 * @param string               $api_method     Telegram API method ('sendPhoto' or 'sendDocument').
	 * @param array<string, mixed> $fields         Scalar form fields.
	 * @param string               $file_field     Multipart field name ('photo' or 'document').
	 * @param string               $filename       Sanitized basename of uploaded file.
	 * @param string               $mime_type      Verified MIME type.
	 * @param string               $binary         Raw binary payload.
	 * @param int                  $timeout        HTTP timeout in seconds.
	 * @param string|null          $token_override Optional token override.
	 * @param string|null          $proxy_override Optional proxy URL override.
	 * @return array<string, mixed>
	 */
	private function request_multipart(
		string $api_method,
		array $fields,
		string $file_field,
		string $filename,
		string $mime_type,
		string $binary,
		int $timeout = 15,
		?string $token_override = null,
		?string $proxy_override = null
	): array {
		$endpoint = $this->build_endpoint_url( $api_method, $token_override, $proxy_override );
		if ( is_wp_error( $endpoint ) ) {
			return array(
				'ok'          => false,
				'status_code' => 0,
				'latency_ms'  => 0,
				'data'        => null,
				'error_code'  => $endpoint->get_error_code(),
				'error'       => $endpoint->get_error_message(),
				'retryable'   => false,
				'via_proxy'   => false,
			);
		}

		$raw_proxy = null !== $proxy_override ? trim( $proxy_override ) : (string) $this->settings->get( 'telegram_proxy_url', '' );
		$via_proxy = '' !== $raw_proxy;
		$timeout   = max( 1, $timeout );
		$started   = microtime( true );
		$boundary  = '----ResidBanBoundary' . str_replace( array( '+', '/', '=' ), '', base64_encode( (string) wp_rand( 100000, 999999 ) . microtime() ) );
		$eol       = "\r\n";

		$body = '';
		foreach ( $fields as $name => $value ) {
			$safe_name = str_replace( array( '"', "\r", "\n" ), '', (string) $name );
			$body     .= '--' . $boundary . $eol;
			$body     .= 'Content-Disposition: form-data; name="' . $safe_name . '"' . $eol . $eol;
			$body     .= (string) $value . $eol;
		}

		$safe_file_field = str_replace( array( '"', "\r", "\n" ), '', $file_field );
		$safe_filename   = str_replace( array( '"', "\r", "\n", '\\', '/' ), '_', $filename );
		$safe_mime       = str_replace( array( "\r", "\n" ), '', $mime_type );

		$body .= '--' . $boundary . $eol;
		$body .= 'Content-Disposition: form-data; name="' . $safe_file_field . '"; filename="' . $safe_filename . '"' . $eol;
		$body .= 'Content-Type: ' . $safe_mime . $eol . $eol;
		$body .= $binary . $eol;
		$body .= '--' . $boundary . '--' . $eol;

		$body_bytes = function_exists( 'mb_strlen' ) ? mb_strlen( $body, '8bit' ) : strlen( $body );

		$res = wp_remote_post(
			$endpoint,
			array(
				'timeout'     => $timeout,
				'redirection' => 0,
				'sslverify'   => true,
				'headers'     => array(
					'Content-Type'   => 'multipart/form-data; boundary=' . $boundary,
					'Content-Length' => (string) $body_bytes,
					'Expect'         => '',
				),
				'body'        => $body,
			)
		);

		return $this->parse_http_response( $res, $started, $via_proxy );
	}

	/**
	 * Parse WordPress HTTP response into uniform ResidBan result envelope.
	 *
	 * @param array<string, mixed>|\WP_Error $res       wp_remote_* return value.
	 * @param float                          $started   Request start microtime.
	 * @param bool                           $via_proxy Whether request used a proxy relay.
	 * @return array<string, mixed>
	 */
	private function parse_http_response( $res, float $started, bool $via_proxy ): array {
		$latency_ms = (int) round( ( microtime( true ) - $started ) * 1000 );

		if ( is_wp_error( $res ) ) {
			$classified = $this->classify_transport_error( $res, $via_proxy );
			return array(
				'ok'          => false,
				'status_code' => 0,
				'latency_ms'  => $latency_ms,
				'data'        => null,
				'error_code'  => $classified['error_code'],
				'error'       => $classified['error'],
				'retryable'   => $classified['retryable'],
				'via_proxy'   => $via_proxy,
			);
		}

		$status_code = (int) wp_remote_retrieve_response_code( $res );
		$raw_body    = (string) wp_remote_retrieve_body( $res );
		$decoded     = json_decode( $raw_body, true );

		if ( $status_code >= 300 && $status_code < 400 ) {
			return array(
				'ok'          => false,
				'status_code' => $status_code,
				'latency_ms'  => $latency_ms,
				'data'        => null,
				'error_code'  => 'redirect_blocked',
				'error'       => __( 'ریدایرکت مسدود شد؛ سرور مقصد نباید پاسخ 3xx برگرداند.', 'resid-ban' ),
				'retryable'   => false,
				'via_proxy'   => $via_proxy,
			);
		}

		if ( is_array( $decoded ) && isset( $decoded['ok'] ) && true === $decoded['ok'] ) {
			return array(
				'ok'          => true,
				'status_code' => $status_code,
				'latency_ms'  => $latency_ms,
				'data'        => isset( $decoded['result'] ) ? $decoded['result'] : null,
				'error_code'  => '',
				'error'       => '',
				'retryable'   => false,
				'via_proxy'   => $via_proxy,
			);
		}

		$classified = $this->classify_http_error( $status_code, is_array( $decoded ) ? $decoded : null, $raw_body, $via_proxy );

		return array(
			'ok'          => false,
			'status_code' => $status_code,
			'latency_ms'  => $latency_ms,
			'data'        => is_array( $decoded ) ? $decoded : null,
			'error_code'  => $classified['error_code'],
			'error'       => $classified['error'],
			'retryable'   => $classified['retryable'],
			'via_proxy'   => $via_proxy,
		);
	}

	/**
	 * Classify WP_Error transport failures with clear Iranian-hosting Persian guidance.
	 *
	 * @param \WP_Error $error     WordPress HTTP transport error.
	 * @param bool      $via_proxy Whether request used a proxy relay.
	 * @return array<string, mixed>
	 */
	private function classify_transport_error( \WP_Error $error, bool $via_proxy ): array {
		$msg   = $error->get_error_message();
		$lower = strtolower( $msg );

		if ( false !== strpos( $lower, 'timed out' ) || false !== strpos( $lower, 'timeout' ) || false !== strpos( $lower, 'curl error 28' ) ) {
			$hint = $via_proxy
				? __( 'زمان انتظار پاسخ از سرور واسط (Worker) به پایان رسید. اتصال Worker یا کندی موقت شبکه سرور را بررسی کنید.', 'resid-ban' )
				: __( 'زمان انتظار اتصال به تلگرام به پایان رسید (احتمال فیلترینگ یا مسدودیت شبکه در هاست ایران). لطفاً از سرور واسط Cloudflare Worker استفاده کنید.', 'resid-ban' );

			return array(
				'error_code' => 'timeout',
				'error'      => $hint,
				'retryable'  => true,
			);
		}

		if ( false !== strpos( $lower, 'could not resolve' ) || false !== strpos( $lower, 'name or service not known' ) || false !== strpos( $lower, 'curl error 6' ) ) {
			return array(
				'error_code' => 'dns_error',
				'error'      => __( 'خطای DNS: نام میزبان تلگرام یا سرور واسط پیدا نشد. آدرس Proxy URL و تنظیمات DNS هاست را بررسی کنید.', 'resid-ban' ),
				'retryable'  => true,
			);
		}

		if ( false !== strpos( $lower, 'ssl' ) || false !== strpos( $lower, 'certificate' ) || false !== strpos( $lower, 'curl error 35' ) || false !== strpos( $lower, 'curl error 60' ) ) {
			return array(
				'error_code' => 'ssl_error',
				'error'      => __( 'خطای گواهی یا اتصال امن SSL/TLS هنگام ارتباط با سرور مقصد. نسخه cURL/OpenSSL هاست یا گواهی دامنه واسط را بررسی کنید.', 'resid-ban' ),
				'retryable'  => true,
			);
		}

		if ( false !== strpos( $lower, 'failed to connect' ) || false !== strpos( $lower, 'connection refused' ) || false !== strpos( $lower, 'curl error 7' ) ) {
			$hint = $via_proxy
				? __( 'اتصال به سرور واسط برقرار نشد. فعال بودن دامنه Cloudflare Worker و پورت خروجی 443 هاست را بررسی کنید.', 'resid-ban' )
				: __( 'اتصال به api.telegram.org برقرار نشد (احتمال مسدودیت IP تلگرام در دیتاسنتر ایران). استفاده از Cloudflare Worker پیشنهاد می‌شود.', 'resid-ban' );

			return array(
				'error_code' => 'connection_failed',
				'error'      => $hint,
				'retryable'  => true,
			);
		}

		if ( false !== strpos( $lower, 'redirect' ) ) {
			return array(
				'error_code' => 'redirect_blocked',
				'error'      => __( 'ریدایرکت مسدود شد؛ سرور واسط باید مستقیماً پاسخ تلگرام را برگرداند.', 'resid-ban' ),
				'retryable'  => false,
			);
		}

		return array(
			'error_code' => 'transport_error',
			'error'      => sprintf(
				/* translators: %s: technical transport error message */
				__( 'خطای ارتباط شبکه با سرور تلگرام: %s', 'resid-ban' ),
				$msg
			),
			'retryable'  => true,
		);
	}

	/**
	 * Classify HTTP status and Telegram/Cloudflare error payloads in Persian.
	 *
	 * @param int                       $status_code HTTP status code.
	 * @param array<string, mixed>|null $decoded     Decoded JSON body if available.
	 * @param string                    $raw_body    Raw HTTP response body.
	 * @param bool                      $via_proxy   Whether request went through proxy relay.
	 * @return array<string, mixed>
	 */
	private function classify_http_error( int $status_code, ?array $decoded, string $raw_body, bool $via_proxy ): array {
		$has_tg_payload = is_array( $decoded ) && isset( $decoded['ok'] ) && false === $decoded['ok'];
		$tg_desc        = $has_tg_payload && ! empty( $decoded['description'] ) ? (string) $decoded['description'] : '';

		if ( $via_proxy && ! $has_tg_payload ) {
			if ( 403 === $status_code ) {
				return array(
					'error_code' => 'worker_403',
					'error'      => __( 'خطای ۴۰۳ از سرور واسط (Cloudflare Worker): دسترسی رد شد. بررسی کنید اسکریپت Worker دقیقاً مسیر /bot* را مجاز کرده و فایروال کلودفلر درخواست سرور را مسدود نکرده باشد.', 'resid-ban' ),
					'retryable'  => false,
				);
			}

			if ( 404 === $status_code ) {
				return array(
					'error_code' => 'worker_404',
					'error'      => __( 'خطای ۴۰۴ از سرور واسط: مسیر Worker یافت نشد. مطمئن شوید کد روی Worker دیپلوی شده و در Proxy URL فقط آدرس پایه دامنه (بدون /bot) وارد شده است.', 'resid-ban' ),
					'retryable'  => false,
				);
			}

			if ( $status_code >= 500 ) {
				return array(
					'error_code' => 'worker_5xx',
					'error'      => sprintf(
						/* translators: %d: HTTP 5xx code */
						__( 'خطای داخلی سرور واسط (کد %d): اجرای اسکریپت Cloudflare Worker با خطا مواجه شد.', 'resid-ban' ),
						$status_code
					),
					'retryable'  => true,
				);
			}
		}

		if ( 400 === $status_code ) {
			return array(
				'error_code' => 'tg_400',
				'error'      => sprintf(
					/* translators: %s: Telegram API description */
					__( 'خطای ۴۰۰ تلگرام (Bad Request): شناسه چت نامعتبر است یا قالب HTML پیام ایراد دارد. (%s)', 'resid-ban' ),
					'' !== $tg_desc ? $tg_desc : 'Bad Request'
				),
				'retryable'  => false,
			);
		}

		if ( 401 === $status_code ) {
			return array(
				'error_code' => 'tg_401',
				'error'      => __( 'خطای ۴۰۱ تلگرام (Unauthorized): توکن ربات (Bot Token) نادرست یا باطل شده است.', 'resid-ban' ),
				'retryable'  => false,
			);
		}

		if ( 403 === $status_code ) {
			return array(
				'error_code' => 'tg_403',
				'error'      => __( 'خطای ۴۰۳ تلگرام (Forbidden): ربات مجوز ارسال پیام به این چت را ندارد (کاربر باید ربات را /start کند یا ربات در گروه/کانال ادمین باشد).', 'resid-ban' ),
				'retryable'  => false,
			);
		}

		if ( 404 === $status_code ) {
			return array(
				'error_code' => 'tg_404',
				'error'      => __( 'خطای ۴۰۴ تلگرام: توکن ربات یا متد API نادرست است.', 'resid-ban' ),
				'retryable'  => false,
			);
		}

		if ( 429 === $status_code ) {
			$retry_after = is_array( $decoded ) && isset( $decoded['parameters']['retry_after'] )
				? (int) $decoded['parameters']['retry_after']
				: 0;
			return array(
				'error_code' => 'tg_429',
				'error'      => $retry_after > 0
					? sprintf(
						/* translators: %d: seconds to wait */
						__( 'خطای ۴۲۹ تلگرام (Rate Limit): محدودیت موقت درخواست‌ها. تلاش مجدد پس از %d ثانیه توصیه می‌شود.', 'resid-ban' ),
						$retry_after
					)
					: __( 'خطای ۴۲۹ تلگرام (Rate Limit): محدودیت موقت تعداد پیام. تلاش مجدد در صف انجام خواهد شد.', 'resid-ban' ),
				'retryable'  => true,
			);
		}

		if ( $status_code >= 500 ) {
			return array(
				'error_code' => 'tg_5xx',
				'error'      => sprintf(
					/* translators: %d: HTTP status code */
					__( 'خطای موقت سرور تلگرام (کد %d). تلاش مجدد انجام خواهد شد.', 'resid-ban' ),
					$status_code
				),
				'retryable'  => true,
			);
		}

		$snippet = '' !== $tg_desc ? $tg_desc : mb_substr( wp_strip_all_tags( $raw_body ), 0, 120, 'UTF-8' );
		return array(
			'error_code' => 'http_' . $status_code,
			'error'      => sprintf(
				/* translators: 1: HTTP code, 2: error description */
				__( 'خطای غیرمنتظره (HTTP %1$d): %2$s', 'resid-ban' ),
				$status_code,
				'' !== $snippet ? $snippet : __( 'پاسخ نامعتبر از سرور.', 'resid-ban' )
			),
			'retryable'  => false,
		);
	}
}
