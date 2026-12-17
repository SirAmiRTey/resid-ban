<?php
/**
 * Settings management, dynamic BACS reader, SSRF validation, token masking, and log ring-buffer.
 *
 * @package SirAmirTey\ResidBan
 */

namespace SirAmirTey\ResidBan;

defined( 'ABSPATH' ) || exit;

/**
 * Class Settings
 */
class Settings {

	/**
	 * WordPress option key for plugin configuration.
	 *
	 * @var string
	 */
	const OPTION_KEY = 'resid_ban_settings';

	/**
	 * WordPress option key for the recent notification log ring-buffer.
	 *
	 * @var string
	 */
	const LOGS_OPTION_KEY = 'resid_ban_recent_logs';

	/**
	 * Maximum number of stored notification logs.
	 *
	 * @var int
	 */
	const MAX_LOGS = 20;

	/**
	 * Allowed delivery modes.
	 *
	 * @var string[]
	 */
	const DELIVERY_MODES = array( 'async', 'sync_fallback' );

	/**
	 * Allowed BACS sources.
	 *
	 * @var string[]
	 */
	const BACS_SOURCES = array( 'wc_bacs', 'custom_override' );

	/**
	 * Allowed receipt file extensions / MIME keys.
	 *
	 * @var string[]
	 */
	const ALLOWED_MIME_KEYS = array( 'jpg', 'png', 'webp', 'pdf' );

	/**
	 * Supported active channels.
	 *
	 * @var string[]
	 */
	const SUPPORTED_CHANNELS = array( 'telegram' );

	/**
	 * Return default plugin settings (zero hardcoded bank cards or brand lock-in).
	 *
	 * @return array<string, mixed>
	 */
	public static function get_defaults(): array {
		return array(
			'bacs_card_enabled'         => true,
			'bacs_source'               => 'wc_bacs',
			'custom_bank_name'          => '',
			'custom_account_name'       => '',
			'custom_card_number'        => '',
			'custom_iban'               => '',
			'allowed_mimes'             => array( 'jpg', 'png', 'webp', 'pdf' ),
			'max_file_size_mb'          => 5,
			'upload_allowed_statuses'   => array( 'on-hold', 'pending', 'failed' ),
			'show_order_column_badge'   => true,
			'show_admin_pending_notice' => true,
			'notifications_enabled'     => true,
			'active_channel'            => 'telegram',
			'telegram_bot_token'        => '',
			'telegram_chat_ids'         => '',
			'telegram_proxy_url'        => '',
			'delivery_mode'             => 'async',
			'trigger_statuses'          => array( 'processing', 'on-hold', 'completed' ),
			'notify_on_receipt_upload'  => true,
			'send_receipt_media'        => true,
			'message_template'          => self::get_default_template(),
		);
	}

	/**
	 * Return default Persian HTML message template (photo is sent via sendPhoto when uploaded).
	 *
	 * @return string
	 */
	public static function get_default_template(): string {
		return "🛒 <b>سفارش #{order_id}</b> — <i>{status}</i>\n\n"
			. "👤 <b>مشتری:</b> {customer_name}\n"
			. "📞 <b>تلفن:</b> <code>{phone}</code>\n"
			. "📍 <b>شهر:</b> {city}\n"
			. "💳 <b>روش پرداخت:</b> {payment_method}\n\n"
			. "📦 <b>اقلام سفارش:</b>\n{items}\n\n"
			. "💰 <b>مبلغ کل:</b> <b>{total}</b>\n"
			. "🧾 <b>کد پیگیری فیش:</b> <code>{tracking_code}</code>\n"
			. "📝 <b>توضیحات مشتری:</b> {customer_note}\n\n"
			. '🔗 <a href="{order_url}">مشاهده و مدیریت سفارش در پیشخوان</a>';
	}

	/**
	 * Return the secure 10-line Cloudflare Worker relay script.
	 *
	 * Strictly proxies only /bot<id>:<token>/<method> paths and buffers non-GET
	 * request bodies (including multipart/form-data photos) cleanly without host/length conflicts.
	 *
	 * @return string
	 */
	public static function get_cloudflare_worker_code(): string {
		return implode(
			"\n",
			array(
				'export default {',
				'  async fetch(request) {',
				'    const url = new URL(request.url);',
				"    if (!/^\\/bot[0-9]+:[A-Za-z0-9_-]+\\/[A-Za-z0-9_]+$/.test(url.pathname)) return new Response('Forbidden', { status: 403 });",
				'    const headers = new Headers(request.headers);',
				"    headers.delete('host'); headers.delete('content-length');",
				"    const body = (request.method !== 'GET' && request.method !== 'HEAD') ? await request.arrayBuffer() : undefined;",
				"    return fetch('https://api.telegram.org' + url.pathname + url.search, { method: request.method, headers, body });",
				'  }',
				'};',
			)
		);
	}

	/**
	 * Ensure default options exist on activation without overwriting existing values.
	 *
	 * @return void
	 */
	public static function ensure_defaults(): void {
		if ( false === get_option( self::OPTION_KEY, false ) ) {
			add_option( self::OPTION_KEY, self::get_defaults(), '', false );
		}
		if ( false === get_option( self::LOGS_OPTION_KEY, false ) ) {
			add_option( self::LOGS_OPTION_KEY, array(), '', false );
		}
	}

	/**
	 * Fetch all stored settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public function get_all(): array {
		$saved = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		$merged = array_merge( self::get_defaults(), $saved );

		$merged['bacs_card_enabled']         = (bool) $merged['bacs_card_enabled'];
		$merged['bacs_source']               = in_array( $merged['bacs_source'], self::BACS_SOURCES, true )
			? $merged['bacs_source']
			: 'wc_bacs';
		$merged['custom_bank_name']          = is_string( $merged['custom_bank_name'] ) ? trim( $merged['custom_bank_name'] ) : '';
		$merged['custom_account_name']       = is_string( $merged['custom_account_name'] ) ? trim( $merged['custom_account_name'] ) : '';
		$merged['custom_card_number']        = is_string( $merged['custom_card_number'] ) ? self::normalize_digits( $merged['custom_card_number'] ) : '';
		$merged['custom_iban']               = is_string( $merged['custom_iban'] ) ? self::normalize_iban( $merged['custom_iban'] ) : '';
		$merged['allowed_mimes']             = self::sanitize_allowed_mimes( $merged['allowed_mimes'] );
		$merged['max_file_size_mb']          = self::clamp_file_size_mb( $merged['max_file_size_mb'] );
		$merged['upload_allowed_statuses']   = self::sanitize_statuses( $merged['upload_allowed_statuses'] );
		$merged['show_order_column_badge']   = (bool) $merged['show_order_column_badge'];
		$merged['show_admin_pending_notice'] = (bool) $merged['show_admin_pending_notice'];

		$merged['notifications_enabled']    = (bool) $merged['notifications_enabled'];
		$merged['active_channel']           = in_array( $merged['active_channel'], self::SUPPORTED_CHANNELS, true )
			? $merged['active_channel']
			: 'telegram';
		$merged['telegram_bot_token']       = is_string( $merged['telegram_bot_token'] ) ? trim( $merged['telegram_bot_token'] ) : '';
		$merged['telegram_chat_ids']        = is_string( $merged['telegram_chat_ids'] ) ? $merged['telegram_chat_ids'] : '';
		$merged['telegram_proxy_url']       = is_string( $merged['telegram_proxy_url'] ) ? untrailingslashit( trim( $merged['telegram_proxy_url'] ) ) : '';
		$merged['delivery_mode']            = in_array( $merged['delivery_mode'], self::DELIVERY_MODES, true )
			? $merged['delivery_mode']
			: 'async';
		$merged['trigger_statuses']         = self::sanitize_statuses( $merged['trigger_statuses'] );
		$merged['notify_on_receipt_upload'] = (bool) $merged['notify_on_receipt_upload'];
		$merged['send_receipt_media']       = (bool) $merged['send_receipt_media'];
		$merged['message_template']         = ( is_string( $merged['message_template'] ) && '' !== trim( $merged['message_template'] ) )
			? $merged['message_template']
			: self::get_default_template();

		return $merged;
	}

	/**
	 * Fetch a single setting value.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback value.
	 * @return mixed
	 */
	public function get( string $key, $default = null ) {
		$all = $this->get_all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * Whether notifications are globally enabled.
	 *
	 * @return bool
	 */
	public function is_notifications_enabled(): bool {
		return (bool) $this->get( 'notifications_enabled', false );
	}

	/**
	 * Return normalized trigger order status slugs (without `wc-`).
	 *
	 * @return string[]
	 */
	public function get_trigger_statuses(): array {
		return self::sanitize_statuses( $this->get( 'trigger_statuses', array() ) );
	}

	/**
	 * Return normalized upload-allowed order status slugs (without `wc-`).
	 *
	 * @return string[]
	 */
	public function get_upload_allowed_statuses(): array {
		return self::sanitize_statuses( $this->get( 'upload_allowed_statuses', array() ) );
	}

	/**
	 * Return parsed and deduplicated Telegram chat IDs from stored settings.
	 *
	 * @return string[]
	 */
	public function get_telegram_chat_ids(): array {
		return self::parse_chat_ids( (string) $this->get( 'telegram_chat_ids', '' ) );
	}

	/**
	 * Return allowed MIME config map for enabled receipt extensions.
	 *
	 * @return array<string, string[]> Extension => accepted MIME types.
	 */
	public function get_allowed_mime_map(): array {
		$catalog = array(
			'jpg'  => array( 'image/jpeg', 'image/pjpeg' ),
			'png'  => array( 'image/png' ),
			'webp' => array( 'image/webp' ),
			'pdf'  => array( 'application/pdf' ),
		);

		$enabled = $this->get( 'allowed_mimes', self::ALLOWED_MIME_KEYS );
		$map     = array();

		foreach ( $enabled as $ext ) {
			if ( isset( $catalog[ $ext ] ) ) {
				$map[ $ext ] = $catalog[ $ext ];
			}
		}

		if ( empty( $map ) ) {
			$map['jpg'] = $catalog['jpg'];
		}

		return $map;
	}

	/**
	 * Read WooCommerce core BACS accounts dynamically (`woocommerce_bacs_accounts`).
	 *
	 * Never contains hardcoded bank card data.
	 *
	 * @return array<int, array<string, string>>
	 */
	public function get_wc_bacs_preview_accounts(): array {
		$raw = get_option( 'woocommerce_bacs_accounts', array() );
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$accounts = array();
		foreach ( $raw as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$bank_name      = isset( $row['bank_name'] ) ? trim( (string) $row['bank_name'] ) : '';
			$account_name   = isset( $row['account_name'] ) ? trim( (string) $row['account_name'] ) : '';
			$account_number = isset( $row['account_number'] ) ? trim( (string) $row['account_number'] ) : '';
			$sort_code      = isset( $row['sort_code'] ) ? trim( (string) $row['sort_code'] ) : '';
			$iban           = isset( $row['iban'] ) ? self::normalize_iban( (string) $row['iban'] ) : '';

			$digits_acc  = preg_replace( '/\D+/', '', self::normalize_digits( $account_number ) );
			$digits_sort = preg_replace( '/\D+/', '', self::normalize_digits( $sort_code ) );

			// Iranian WooCommerce stores commonly put the 16-digit card number in account_number or sort_code.
			$card_number = '';
			if ( is_string( $digits_acc ) && 16 === strlen( $digits_acc ) ) {
				$card_number = $digits_acc;
			} elseif ( is_string( $digits_sort ) && 16 === strlen( $digits_sort ) ) {
				$card_number = $digits_sort;
			}

			if ( '' === $bank_name && '' === $account_name && '' === $account_number && '' === $card_number && '' === $iban ) {
				continue;
			}

			$accounts[] = array(
				'bank_name'      => $bank_name,
				'account_name'   => $account_name,
				'account_number' => $account_number,
				'card_number'    => $card_number,
				'card_formatted' => '' !== $card_number ? self::format_card_number( $card_number ) : $account_number,
				'iban'           => $iban,
			);
		}

		return $accounts;
	}

	/**
	 * Resolve active bank accounts for frontend card rendering (`wc_bacs` or `custom_override`).
	 *
	 * @return array<int, array<string, string>>
	 */
	public function get_active_bacs_accounts(): array {
		if ( 'custom_override' === $this->get( 'bacs_source', 'wc_bacs' ) ) {
			$bank_name    = (string) $this->get( 'custom_bank_name', '' );
			$account_name = (string) $this->get( 'custom_account_name', '' );
			$card_raw     = (string) $this->get( 'custom_card_number', '' );
			$card_digits  = (string) preg_replace( '/\D+/', '', $card_raw );
			$iban         = (string) $this->get( 'custom_iban', '' );

			if ( '' === $card_digits && '' === $iban && '' === $account_name && '' === $bank_name ) {
				return array();
			}

			return array(
				array(
					'bank_name'      => $bank_name,
					'account_name'   => $account_name,
					'account_number' => $card_digits,
					'card_number'    => $card_digits,
					'card_formatted' => '' !== $card_digits ? self::format_card_number( $card_digits ) : '',
					'iban'           => $iban,
				),
			);
		}

		return $this->get_wc_bacs_preview_accounts();
	}

	/**
	 * Format a 16-digit card number into 4-digit hyphenated groups for readable display.
	 *
	 * @param string $digits Raw card digits.
	 * @return string
	 */
	public static function format_card_number( string $digits ): string {
		$clean = (string) preg_replace( '/\D+/', '', self::normalize_digits( $digits ) );
		if ( '' === $clean ) {
			return '';
		}
		return trim( chunk_split( $clean, 4, '-' ), '-' );
	}

	/**
	 * Return settings safe for admin UI & REST exposure (never exposes raw telegram_bot_token).
	 *
	 * @return array<string, mixed>
	 */
	public function get_public_settings(): array {
		$all   = $this->get_all();
		$token = (string) $all['telegram_bot_token'];

		return array(
			'bacs_card_enabled'         => (bool) $all['bacs_card_enabled'],
			'bacs_source'               => (string) $all['bacs_source'],
			'custom_bank_name'          => (string) $all['custom_bank_name'],
			'custom_account_name'       => (string) $all['custom_account_name'],
			'custom_card_number'        => (string) $all['custom_card_number'],
			'custom_iban'               => (string) $all['custom_iban'],
			'allowed_mimes'             => $all['allowed_mimes'],
			'max_file_size_mb'          => (int) $all['max_file_size_mb'],
			'upload_allowed_statuses'   => $all['upload_allowed_statuses'],
			'show_order_column_badge'   => (bool) $all['show_order_column_badge'],
			'show_admin_pending_notice' => (bool) $all['show_admin_pending_notice'],
			'notifications_enabled'     => (bool) $all['notifications_enabled'],
			'active_channel'            => (string) $all['active_channel'],
			'has_telegram_bot_token'    => '' !== $token,
			'telegram_bot_token_masked' => self::mask_token( $token ),
			'telegram_chat_ids'         => (string) $all['telegram_chat_ids'],
			'telegram_proxy_url'        => (string) $all['telegram_proxy_url'],
			'delivery_mode'             => (string) $all['delivery_mode'],
			'trigger_statuses'          => $all['trigger_statuses'],
			'notify_on_receipt_upload'  => (bool) $all['notify_on_receipt_upload'],
			'send_receipt_media'        => (bool) $all['send_receipt_media'],
			'message_template'          => (string) $all['message_template'],
			'default_template'          => self::get_default_template(),
		);
	}

	/**
	 * Validate, sanitize, and save settings.
	 *
	 * @param array<string, mixed> $input Raw settings payload.
	 * @return array<string, mixed>|\WP_Error Sanitized public settings or WP_Error on validation error.
	 */
	public function save( array $input ) {
		$current = $this->get_all();

		$bacs_card_enabled = array_key_exists( 'bacs_card_enabled', $input )
			? self::sanitize_bool( $input['bacs_card_enabled'] )
			: (bool) $current['bacs_card_enabled'];

		$bacs_source = $current['bacs_source'];
		if ( array_key_exists( 'bacs_source', $input ) ) {
			$candidate   = sanitize_key( (string) $input['bacs_source'] );
			$bacs_source = in_array( $candidate, self::BACS_SOURCES, true ) ? $candidate : 'wc_bacs';
		}

		$custom_bank_name = array_key_exists( 'custom_bank_name', $input )
			? sanitize_text_field( (string) $input['custom_bank_name'] )
			: (string) $current['custom_bank_name'];

		$custom_account_name = array_key_exists( 'custom_account_name', $input )
			? sanitize_text_field( (string) $input['custom_account_name'] )
			: (string) $current['custom_account_name'];

		$custom_card_number = array_key_exists( 'custom_card_number', $input )
			? (string) preg_replace( '/\D+/', '', self::normalize_digits( (string) $input['custom_card_number'] ) )
			: (string) $current['custom_card_number'];

		$custom_iban = array_key_exists( 'custom_iban', $input )
			? self::normalize_iban( (string) $input['custom_iban'] )
			: (string) $current['custom_iban'];

		$allowed_mimes = array_key_exists( 'allowed_mimes', $input )
			? self::sanitize_allowed_mimes( $input['allowed_mimes'] )
			: $current['allowed_mimes'];

		$max_file_size_mb = array_key_exists( 'max_file_size_mb', $input )
			? self::clamp_file_size_mb( $input['max_file_size_mb'] )
			: (int) $current['max_file_size_mb'];

		$upload_allowed_statuses = array_key_exists( 'upload_allowed_statuses', $input )
			? self::sanitize_statuses( $input['upload_allowed_statuses'] )
			: $current['upload_allowed_statuses'];

		$show_order_column_badge = array_key_exists( 'show_order_column_badge', $input )
			? self::sanitize_bool( $input['show_order_column_badge'] )
			: (bool) $current['show_order_column_badge'];

		$show_admin_pending_notice = array_key_exists( 'show_admin_pending_notice', $input )
			? self::sanitize_bool( $input['show_admin_pending_notice'] )
			: (bool) $current['show_admin_pending_notice'];

		$notifications_enabled = array_key_exists( 'notifications_enabled', $input )
			? self::sanitize_bool( $input['notifications_enabled'] )
			: (bool) $current['notifications_enabled'];

		$active_channel = $current['active_channel'];
		if ( array_key_exists( 'active_channel', $input ) ) {
			$candidate_channel = sanitize_key( (string) $input['active_channel'] );
			$active_channel    = in_array( $candidate_channel, self::SUPPORTED_CHANNELS, true ) ? $candidate_channel : 'telegram';
		}

		// Preserve existing token if omitted or masked placeholder submitted.
		$telegram_bot_token = (string) $current['telegram_bot_token'];
		if ( ! empty( $input['clear_telegram_bot_token'] ) ) {
			$telegram_bot_token = '';
		} elseif ( array_key_exists( 'telegram_bot_token', $input ) ) {
			$submitted_token = self::sanitize_token( (string) $input['telegram_bot_token'] );
			if ( '' === $submitted_token ) {
				$telegram_bot_token = '';
			} elseif ( ! self::is_masked_placeholder( $submitted_token ) ) {
				$telegram_bot_token = $submitted_token;
			}
		}

		$telegram_chat_ids = (string) $current['telegram_chat_ids'];
		if ( array_key_exists( 'telegram_chat_ids', $input ) ) {
			$parsed_ids        = self::parse_chat_ids( $input['telegram_chat_ids'] );
			$telegram_chat_ids = implode( ', ', $parsed_ids );
		}

		$telegram_proxy_url = (string) $current['telegram_proxy_url'];
		if ( array_key_exists( 'telegram_proxy_url', $input ) ) {
			$validated_proxy = self::validate_proxy_url( (string) $input['telegram_proxy_url'] );
			if ( is_wp_error( $validated_proxy ) ) {
				return $validated_proxy;
			}
			$telegram_proxy_url = $validated_proxy;
		}

		$delivery_mode = $current['delivery_mode'];
		if ( array_key_exists( 'delivery_mode', $input ) ) {
			$candidate_mode = sanitize_key( (string) $input['delivery_mode'] );
			$delivery_mode  = in_array( $candidate_mode, self::DELIVERY_MODES, true ) ? $candidate_mode : 'async';
		}

		$trigger_statuses = array_key_exists( 'trigger_statuses', $input )
			? self::sanitize_statuses( $input['trigger_statuses'] )
			: $current['trigger_statuses'];

		$notify_on_receipt_upload = array_key_exists( 'notify_on_receipt_upload', $input )
			? self::sanitize_bool( $input['notify_on_receipt_upload'] )
			: (bool) $current['notify_on_receipt_upload'];

		$send_receipt_media = array_key_exists( 'send_receipt_media', $input )
			? self::sanitize_bool( $input['send_receipt_media'] )
			: (bool) $current['send_receipt_media'];

		$message_template = (string) $current['message_template'];
		if ( array_key_exists( 'message_template', $input ) ) {
			$raw_tpl          = self::sanitize_template( (string) $input['message_template'] );
			$message_template = '' !== trim( $raw_tpl ) ? $raw_tpl : self::get_default_template();
		}

		$updated = array(
			'bacs_card_enabled'         => $bacs_card_enabled,
			'bacs_source'               => $bacs_source,
			'custom_bank_name'          => $custom_bank_name,
			'custom_account_name'       => $custom_account_name,
			'custom_card_number'        => $custom_card_number,
			'custom_iban'               => $custom_iban,
			'allowed_mimes'             => $allowed_mimes,
			'max_file_size_mb'          => $max_file_size_mb,
			'upload_allowed_statuses'   => $upload_allowed_statuses,
			'show_order_column_badge'   => $show_order_column_badge,
			'show_admin_pending_notice' => $show_admin_pending_notice,
			'notifications_enabled'     => $notifications_enabled,
			'active_channel'            => $active_channel,
			'telegram_bot_token'        => $telegram_bot_token,
			'telegram_chat_ids'         => $telegram_chat_ids,
			'telegram_proxy_url'        => $telegram_proxy_url,
			'delivery_mode'             => $delivery_mode,
			'trigger_statuses'          => $trigger_statuses,
			'notify_on_receipt_upload'  => $notify_on_receipt_upload,
			'send_receipt_media'        => $send_receipt_media,
			'message_template'          => $message_template,
		);

		update_option( self::OPTION_KEY, $updated, false );

		return $this->get_public_settings();
	}

	/**
	 * Mask a Telegram bot token (first 6 + •••• + last 4 characters).
	 *
	 * @param string $token Raw bot token.
	 * @return string
	 */
	public static function mask_token( string $token ): string {
		$token = trim( $token );
		if ( '' === $token ) {
			return '';
		}

		$length = strlen( $token );
		if ( $length <= 4 ) {
			return '••••';
		}
		if ( $length <= 10 ) {
			return substr( $token, 0, 2 ) . '••••' . substr( $token, -2 );
		}

		return substr( $token, 0, 6 ) . '••••' . substr( $token, -4 );
	}

	/**
	 * Determine whether a submitted token string is a masked placeholder.
	 *
	 * @param string $value Submitted token value.
	 * @return bool
	 */
	public static function is_masked_placeholder( string $value ): bool {
		$trimmed = trim( $value );
		if ( '' === $trimmed ) {
			return false;
		}

		return false !== strpos( $trimmed, '••••' ) || 1 === preg_match( '/^[•*]+$/u', $trimmed );
	}

	/**
	 * Parse comma/newline/space-separated Telegram Chat IDs and @usernames.
	 *
	 * @param string|array<int, string> $raw Raw chat IDs input.
	 * @return string[]
	 */
	public static function parse_chat_ids( $raw ): array {
		if ( is_array( $raw ) ) {
			$raw = implode( ',', array_map( 'strval', $raw ) );
		}
		if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
			return array();
		}

		$tokens = preg_split( '/[\s,;]+/u', trim( $raw ) );
		if ( ! is_array( $tokens ) ) {
			return array();
		}

		$valid = array();
		foreach ( $tokens as $token ) {
			$item = trim( $token );
			if ( '' === $item ) {
				continue;
			}

			if ( 1 === preg_match( '/^-?\d{1,20}$/', $item ) ) {
				$valid[] = $item;
				continue;
			}

			if ( 1 === preg_match( '/^@[A-Za-z][A-Za-z0-9_]{2,63}$/', $item ) ) {
				$valid[] = $item;
			}
		}

		return array_values( array_unique( $valid ) );
	}

	/**
	 * Validate an optional proxy base URL against SSRF and insecure schemes.
	 *
	 * Enforces HTTPS, WordPress URL validation, absence of userinfo/query/fragment,
	 * and blocks localhost, .local/.internal, loopback, private (RFC 1918), link-local/metadata,
	 * IPv6 ULA, and IPv4-mapped IPv6 addresses.
	 *
	 * @param string $url Raw proxy URL.
	 * @return string|\WP_Error Normalized URL (without trailing slash) or WP_Error.
	 */
	public static function validate_proxy_url( string $url ) {
		$url = trim( $url );
		if ( '' === $url ) {
			return '';
		}

		$parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $url ) : parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return new \WP_Error(
				'resid_ban_invalid_proxy_url',
				__( 'آدرس سرور واسط (Proxy URL) معتبر نیست.', 'resid-ban' ),
				array( 'status' => 400 )
			);
		}

		if ( 'https' !== strtolower( (string) $parts['scheme'] ) ) {
			return new \WP_Error(
				'resid_ban_proxy_https_required',
				__( 'آدرس سرور واسط باید حتماً با پروتکل امن https:// شروع شود.', 'resid-ban' ),
				array( 'status' => 400 )
			);
		}

		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) ) {
			return new \WP_Error(
				'resid_ban_proxy_disallowed_parts',
				__( 'آدرس سرور واسط نباید شامل نام کاربری، پارامتر کوئری (?) یا هشتگ (#) باشد.', 'resid-ban' ),
				array( 'status' => 400 )
			);
		}

		if ( function_exists( 'wp_http_validate_url' ) && ! wp_http_validate_url( $url ) ) {
			return new \WP_Error(
				'resid_ban_proxy_wp_validation_failed',
				__( 'آدرس سرور واسط توسط بررسی امنیتی وردپرس رد شد.', 'resid-ban' ),
				array( 'status' => 400 )
			);
		}

		$host = strtolower( trim( (string) $parts['host'], "[] \t\n\r\0\x0B." ) );
		if ( '' === $host ) {
			return new \WP_Error(
				'resid_ban_proxy_empty_host',
				__( 'نام میزبان در آدرس سرور واسط نامعتبر است.', 'resid-ban' ),
				array( 'status' => 400 )
			);
		}

		$blocked_suffixes = array( '.localhost', '.local', '.internal', '.arpa', '.localdomain' );
		if ( 'localhost' === $host || 'metadata.google.internal' === $host ) {
			return new \WP_Error(
				'resid_ban_proxy_blocked_host',
				__( 'استفاده از میزبان محلی یا شبکه داخلی در آدرس پروکسی مجاز نیست.', 'resid-ban' ),
				array( 'status' => 400 )
			);
		}

		foreach ( $blocked_suffixes as $suffix ) {
			$suffix_len = strlen( $suffix );
			if ( strlen( $host ) >= $suffix_len && substr( $host, -$suffix_len ) === $suffix ) {
				return new \WP_Error(
					'resid_ban_proxy_blocked_host',
					__( 'استفاده از دامنه‌های محلی (.local / .internal) در آدرس پروکسی مجاز نیست.', 'resid-ban' ),
					array( 'status' => 400 )
				);
			}
		}

		if ( false !== filter_var( $host, FILTER_VALIDATE_IP ) ) {
			if ( self::is_disallowed_ip( $host ) ) {
				return new \WP_Error(
					'resid_ban_proxy_blocked_ip',
					__( 'آدرس IP خصوصی، لوپ‌بک یا متادیتا در Proxy URL مجاز نیست.', 'resid-ban' ),
					array( 'status' => 400 )
				);
			}
		} elseif ( function_exists( 'gethostbynamel' ) ) {
			$resolved = @gethostbynamel( $host ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( is_array( $resolved ) ) {
				foreach ( $resolved as $resolved_ip ) {
					if ( self::is_disallowed_ip( $resolved_ip ) ) {
						return new \WP_Error(
							'resid_ban_proxy_blocked_resolved_ip',
							__( 'دامنه پروکسی به یک IP داخلی یا غیرمجاز اشاره می‌کند.', 'resid-ban' ),
							array( 'status' => 400 )
						);
					}
				}
			}
		}

		return untrailingslashit( $url );
	}

	/**
	 * Check whether an IPv4 or IPv6 address belongs to loopback, private, link-local, or reserved space.
	 *
	 * @param string $ip IP address literal.
	 * @return bool
	 */
	public static function is_disallowed_ip( string $ip ): bool {
		$ip = trim( $ip, "[] \t\n\r\0\x0B" );

		if ( false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			if ( false === filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
				return true;
			}

			$long = ip2long( $ip );
			if ( false === $long ) {
				return true;
			}

			$cidrs = array(
				array( 0x00000000, 0xFF000000 ),
				array( 0x0A000000, 0xFF000000 ),
				array( 0x64400000, 0xFFC00000 ),
				array( 0x7F000000, 0xFF000000 ),
				array( 0xA9FE0000, 0xFFFF0000 ),
				array( 0xAC100000, 0xFFF00000 ),
				array( 0xC0A80000, 0xFFFF0000 ),
				array( 0xE0000000, 0xE0000000 ),
			);

			foreach ( $cidrs as $range ) {
				if ( ( $long & $range[1] ) === $range[0] ) {
					return true;
				}
			}

			return false;
		}

		if ( false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			$packed = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( false === $packed || 16 !== strlen( $packed ) ) {
				return true;
			}

			// :: and ::1.
			$prefix_15 = substr( $packed, 0, 15 );
			if ( str_repeat( "\x00", 15 ) === $prefix_15 && ( "\x00" === $packed[15] || "\x01" === $packed[15] ) ) {
				return true;
			}

			// IPv4-mapped IPv6 (::ffff:0:0/96).
			if ( str_repeat( "\x00", 10 ) . "\xff\xff" === substr( $packed, 0, 12 ) ) {
				$mapped_v4 = inet_ntop( substr( $packed, 12, 4 ) );
				return false === $mapped_v4 || self::is_disallowed_ip( $mapped_v4 );
			}

			$first  = ord( $packed[0] );
			$second = ord( $packed[1] );

			// fc00::/7 (Unique Local Addresses).
			if ( 0xFC === ( $first & 0xFE ) ) {
				return true;
			}

			// fe80::/10 (Link-Local).
			if ( 0xFE === $first && 0x80 === ( $second & 0xC0 ) ) {
				return true;
			}

			// ff00::/8 (Multicast).
			if ( 0xFF === $first ) {
				return true;
			}

			return false;
		}

		return true;
	}

	/**
	 * Retrieve recent notification logs (newest first, max 20).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_logs(): array {
		$logs = get_option( self::LOGS_OPTION_KEY, array() );
		return is_array( $logs ) ? array_values( $logs ) : array();
	}

	/**
	 * Append a log entry to the ring-buffer capped at MAX_LOGS.
	 *
	 * @param array<string, mixed> $entry Log entry payload.
	 * @return void
	 */
	public function append_log( array $entry ): void {
		$logs = $this->get_logs();
		array_unshift( $logs, $entry );
		$logs = array_slice( $logs, 0, self::MAX_LOGS );
		update_option( self::LOGS_OPTION_KEY, $logs, false );
	}

	/**
	 * Clear all stored recent notification logs.
	 *
	 * @return void
	 */
	public function clear_logs(): void {
		update_option( self::LOGS_OPTION_KEY, array(), false );
	}

	/**
	 * Convert Persian/Arabic numerals to ASCII digits.
	 *
	 * @param string $value Input string.
	 * @return string
	 */
	public static function normalize_digits( string $value ): string {
		$persian = array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' );
		$arabic  = array( '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩' );
		$latin   = array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' );

		$value = str_replace( $persian, $latin, $value );
		$value = str_replace( $arabic, $latin, $value );
		return trim( $value );
	}

	/**
	 * Normalize Iranian IBAN string (uppercase, spaces stripped).
	 *
	 * @param string $iban Raw IBAN input.
	 * @return string
	 */
	private static function normalize_iban( string $iban ): string {
		$clean = strtoupper( (string) preg_replace( '/\s+/', '', self::normalize_digits( $iban ) ) );
		return (string) preg_replace( '/[^A-Z0-9]/', '', $clean );
	}

	/**
	 * Sanitize allowed receipt extensions list.
	 *
	 * @param mixed $raw Raw allowed_mimes value.
	 * @return string[]
	 */
	private static function sanitize_allowed_mimes( $raw ): array {
		if ( ! is_array( $raw ) ) {
			return array( 'jpg', 'png', 'webp', 'pdf' );
		}

		$clean = array();
		foreach ( $raw as $item ) {
			$ext = sanitize_key( (string) $item );
			if ( 'jpeg' === $ext ) {
				$ext = 'jpg';
			}
			if ( in_array( $ext, self::ALLOWED_MIME_KEYS, true ) ) {
				$clean[] = $ext;
			}
		}

		$clean = array_values( array_unique( $clean ) );
		return ! empty( $clean ) ? $clean : array( 'jpg' );
	}

	/**
	 * Clamp maximum upload file size in megabytes between 1 and 20.
	 *
	 * @param mixed $raw Raw MB value.
	 * @return int
	 */
	private static function clamp_file_size_mb( $raw ): int {
		$val = (int) $raw;
		if ( $val < 1 ) {
			return 1;
		}
		if ( $val > 20 ) {
			return 20;
		}
		return $val;
	}

	/**
	 * Sanitize list of WooCommerce order statuses (without `wc-` prefix).
	 *
	 * @param mixed $raw Statuses input.
	 * @return string[]
	 */
	private static function sanitize_statuses( $raw ): array {
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$clean = array();
		foreach ( $raw as $status ) {
			$slug = sanitize_key( (string) $status );
			if ( 0 === strpos( $slug, 'wc-' ) ) {
				$slug = substr( $slug, 3 );
			}
			if ( '' !== $slug ) {
				$clean[] = $slug;
			}
		}

		return array_values( array_unique( $clean ) );
	}

	/**
	 * Sanitize boolean input from REST/form payloads.
	 *
	 * @param mixed $value Raw boolean-like value.
	 * @return bool
	 */
	private static function sanitize_bool( $value ): bool {
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( is_string( $value ) ) {
			$lower = strtolower( trim( $value ) );
			return in_array( $lower, array( '1', 'true', 'yes', 'on' ), true );
		}
		return ! empty( $value );
	}

	/**
	 * Sanitize a Telegram bot token string without stripping colons or masked bullets.
	 *
	 * @param string $token Raw token string.
	 * @return string
	 */
	private static function sanitize_token( string $token ): string {
		$token = trim( $token );
		if ( self::is_masked_placeholder( $token ) ) {
			return $token;
		}
		return (string) preg_replace( '/[\x00-\x1F\x7F\s]+/', '', $token );
	}

	/**
	 * Sanitize message template preserving Telegram-supported HTML tags and link placeholders.
	 *
	 * @param string $template Raw template string.
	 * @return string
	 */
	private static function sanitize_template( string $template ): string {
		$template = str_replace( array( "\r\n", "\r" ), "\n", $template );
		$allowed  = array(
			'b'      => array(),
			'strong' => array(),
			'i'      => array(),
			'em'     => array(),
			'u'      => array(),
			'ins'    => array(),
			's'      => array(),
			'strike' => array(),
			'del'    => array(),
			'code'   => array( 'class' => true ),
			'pre'    => array(),
			'a'      => array( 'href' => true ),
		);

		if ( function_exists( 'wp_kses' ) ) {
			$order_sentinel   = 'https://resid-ban-placeholder.invalid/order-url';
			$receipt_sentinel = 'https://resid-ban-placeholder.invalid/receipt-url';
			$guarded          = str_replace(
				array( '{order_url}', '{receipt_url}' ),
				array( $order_sentinel, $receipt_sentinel ),
				$template
			);
			$cleaned          = wp_kses( $guarded, $allowed );
			return trim(
				str_replace(
					array( $order_sentinel, $receipt_sentinel ),
					array( '{order_url}', '{receipt_url}' ),
					$cleaned
				)
			);
		}

		return trim( strip_tags( $template, '<b><strong><i><em><u><ins><s><strike><del><code><pre><a>' ) );
	}
}
