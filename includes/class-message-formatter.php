<?php
/**
 * Telegram HTML message formatter with WooCommerce order extraction, receipt metadata,
 * and tag-balanced safe HTML truncation (4096 text / 1024 media caption).
 *
 * @package SirAmirTey\ResidBan
 */

namespace SirAmirTey\ResidBan;

defined( 'ABSPATH' ) || exit;

/**
 * Class Message_Formatter
 */
class Message_Formatter {

	/**
	 * Telegram maximum message text length in UTF-8 characters.
	 *
	 * @var int
	 */
	const MAX_MESSAGE_LENGTH = 4096;

	/**
	 * Telegram maximum media caption length in UTF-8 characters.
	 *
	 * @var int
	 */
	const MAX_CAPTION_LENGTH = 1024;

	/**
	 * Ordered list of supported placeholder keys (without braces).
	 *
	 * @var string[]
	 */
	const TAG_KEYS = array(
		'order_id',
		'status',
		'customer_name',
		'phone',
		'city',
		'total',
		'payment_method',
		'items',
		'customer_note',
		'tracking_code',
		'receipt_url',
		'order_url',
	);

	/**
	 * Return structured metadata for all 12 supported template tags for the admin UI.
	 *
	 * @return array<int, array<string, string>>
	 */
	public function get_supported_tags(): array {
		return array(
			array(
				'tag'         => '{order_id}',
				'label'       => __( 'شماره سفارش', 'resid-ban' ),
				'description' => __( 'شناسه یا شماره نمایشی سفارش ووکامرس', 'resid-ban' ),
			),
			array(
				'tag'         => '{status}',
				'label'       => __( 'وضعیت سفارش', 'resid-ban' ),
				'description' => __( 'برچسب فارسی وضعیت فعلی سفارش', 'resid-ban' ),
			),
			array(
				'tag'         => '{customer_name}',
				'label'       => __( 'نام مشتری', 'resid-ban' ),
				'description' => __( 'نام و نام خانوادگی صورتحساب مشتری', 'resid-ban' ),
			),
			array(
				'tag'         => '{phone}',
				'label'       => __( 'تلفن تماس', 'resid-ban' ),
				'description' => __( 'شماره تماس ثبت‌شده در سفارش', 'resid-ban' ),
			),
			array(
				'tag'         => '{city}',
				'label'       => __( 'شهر', 'resid-ban' ),
				'description' => __( 'شهر مقصد ارسال یا صورتحساب', 'resid-ban' ),
			),
			array(
				'tag'         => '{total}',
				'label'       => __( 'مبلغ کل', 'resid-ban' ),
				'description' => __( 'مبلغ کل سفارش بدون تگ‌های HTML ووکامرس', 'resid-ban' ),
			),
			array(
				'tag'         => '{payment_method}',
				'label'       => __( 'روش پرداخت', 'resid-ban' ),
				'description' => __( 'عنوان روش پرداخت انتخاب‌شده توسط مشتری', 'resid-ban' ),
			),
			array(
				'tag'         => '{items}',
				'label'       => __( 'فهرست اقلام', 'resid-ban' ),
				'description' => __( 'نام و تعداد کالاهای سفارش', 'resid-ban' ),
			),
			array(
				'tag'         => '{customer_note}',
				'label'       => __( 'یادداشت مشتری', 'resid-ban' ),
				'description' => __( 'توضیحات مشتری هنگام ثبت سفارش', 'resid-ban' ),
			),
			array(
				'tag'         => '{tracking_code}',
				'label'       => __( 'کد پیگیری فیش', 'resid-ban' ),
				'description' => __( 'شماره پیگیری یا ارجاع بانکی واردشده توسط مشتری', 'resid-ban' ),
			),
			array(
				'tag'         => '{receipt_url}',
				'label'       => __( 'لینک فیش', 'resid-ban' ),
				'description' => __( 'لینک مستقیم فایل فیش بانکی آپلودشده', 'resid-ban' ),
			),
			array(
				'tag'         => '{order_url}',
				'label'       => __( 'لینک سفارش', 'resid-ban' ),
				'description' => __( 'لینک صفحه مدیریت سفارش در پیشخوان وردپرس', 'resid-ban' ),
			),
		);
	}

	/**
	 * Build realistic generic Persian sample order data for Test Send and live preview.
	 *
	 * @return array<string, string>
	 */
	public function build_sample_order_data(): array {
		$sample_order_url = function_exists( 'admin_url' )
			? admin_url( 'admin.php?page=wc-orders&action=edit&id=4821' )
			: 'https://example.com/wp-admin/admin.php?page=wc-orders&action=edit&id=4821';

		$sample_receipt_url = function_exists( 'home_url' )
			? home_url( '/wp-content/uploads/resid-ban-sample-receipt.jpg' )
			: 'https://example.com/wp-content/uploads/resid-ban-sample-receipt.jpg';

		return array(
			'order_id'       => '4821',
			'status'         => __( 'در انتظار بررسی', 'resid-ban' ),
			'customer_name'  => __( 'سارا محمدی', 'resid-ban' ),
			'phone'          => '09120004821',
			'city'           => __( 'تهران', 'resid-ban' ),
			'total'          => '2,450,000 تومان',
			'payment_method' => __( 'انتقال مستقیم بانکی (کارت به کارت)', 'resid-ban' ),
			'items'          => "• هدفون بی‌سیم استودیویی × 1\n• پایه شارژ رومیزی × 2",
			'customer_note'  => __( 'لطفاً پیش از ارسال با هماهنگی تماس بگیرید.', 'resid-ban' ),
			'tracking_code'  => '84920174',
			'receipt_url'    => $sample_receipt_url,
			'order_url'      => $sample_order_url,
		);
	}

	/**
	 * Format a Telegram HTML message from a WooCommerce order (4096-char limit).
	 *
	 * @param \WC_Order            $order           WooCommerce order object.
	 * @param string               $template        HTML template string.
	 * @param string|null          $status_override Optional normalized status slug.
	 * @param array<string, mixed> $extra           Optional extra overrides (tracking_code, receipt_url).
	 * @return string
	 */
	public function format_text(
		\WC_Order $order,
		string $template,
		?string $status_override = null,
		array $extra = array()
	): string {
		$data = $this->extract_order_data( $order, $status_override, $extra );
		return $this->format_from_data( $data, $template, self::MAX_MESSAGE_LENGTH );
	}

	/**
	 * Format a Telegram media caption from a WooCommerce order (1024-char limit).
	 *
	 * @param \WC_Order            $order           WooCommerce order object.
	 * @param string               $template        HTML template string.
	 * @param string|null          $status_override Optional normalized status slug.
	 * @param array<string, mixed> $extra           Optional extra overrides (tracking_code, receipt_url).
	 * @param bool                 $strip_receipt_url Remove lines containing {receipt_url} when attaching media directly.
	 * @return string
	 */
	public function format_caption(
		\WC_Order $order,
		string $template,
		?string $status_override = null,
		array $extra = array(),
		bool $strip_receipt_url = true
	): string {
		$effective_template = $strip_receipt_url ? self::strip_receipt_url_lines( $template ) : $template;
		$data               = $this->extract_order_data( $order, $status_override, $extra );
		return $this->format_from_data( $data, $effective_template, self::MAX_CAPTION_LENGTH );
	}

	/**
	 * Remove template lines containing {receipt_url} so attached photos don't repeat raw links.
	 *
	 * @param string $template Raw HTML template.
	 * @return string
	 */
	public static function strip_receipt_url_lines( string $template ): string {
		if ( false === strpos( $template, '{receipt_url}' ) ) {
			return $template;
		}
		$lines = preg_split( "/\r\n|\n|\r/", $template );
		if ( ! is_array( $lines ) ) {
			return str_replace( '{receipt_url}', '', $template );
		}
		$kept = array();
		foreach ( $lines as $line ) {
			if ( false === strpos( $line, '{receipt_url}' ) ) {
				$kept[] = $line;
			}
		}
		return implode( "\n", $kept );
	}

	/**
	 * Backward-compatible alias for format_text().
	 *
	 * @param \WC_Order   $order           WooCommerce order object.
	 * @param string      $template        HTML template string.
	 * @param string|null $status_override Optional normalized order status slug.
	 * @return string
	 */
	public function format_from_order( \WC_Order $order, string $template, ?string $status_override = null ): string {
		return $this->format_text( $order, $template, $status_override );
	}

	/**
	 * Extract and clean all 12 placeholder values from a WooCommerce order.
	 *
	 * @param \WC_Order            $order           WooCommerce order object.
	 * @param string|null          $status_override Optional status slug override.
	 * @param array<string, mixed> $extra           Optional overrides for tracking_code or receipt_url.
	 * @return array<string, string>
	 */
	public function extract_order_data(
		\WC_Order $order,
		?string $status_override = null,
		array $extra = array()
	): array {
		$order_number = method_exists( $order, 'get_order_number' )
			? (string) $order->get_order_number()
			: (string) $order->get_id();

		$raw_status  = null !== $status_override && '' !== $status_override
			? $status_override
			: (string) $order->get_status();
		$status_name = $this->resolve_status_label( $raw_status );

		$customer_name = '';
		if ( method_exists( $order, 'get_formatted_billing_full_name' ) ) {
			$customer_name = trim( (string) $order->get_formatted_billing_full_name() );
		}
		if ( '' === $customer_name ) {
			$first         = method_exists( $order, 'get_billing_first_name' ) ? (string) $order->get_billing_first_name() : '';
			$last          = method_exists( $order, 'get_billing_last_name' ) ? (string) $order->get_billing_last_name() : '';
			$customer_name = trim( $first . ' ' . $last );
		}
		if ( '' === $customer_name ) {
			$customer_name = __( 'مشتری مهمان', 'resid-ban' );
		}

		$phone = method_exists( $order, 'get_billing_phone' ) ? trim( (string) $order->get_billing_phone() ) : '';
		if ( '' === $phone ) {
			$phone = '—';
		}

		$city = method_exists( $order, 'get_billing_city' ) ? trim( (string) $order->get_billing_city() ) : '';
		if ( '' === $city ) {
			$city = '—';
		}

		$formatted_total = method_exists( $order, 'get_formatted_order_total' )
			? (string) $order->get_formatted_order_total()
			: '';
		$clean_total     = self::clean_total( $formatted_total );
		if ( '' === $clean_total ) {
			$clean_total = '0';
		}

		$payment_method = method_exists( $order, 'get_payment_method_title' )
			? trim( (string) $order->get_payment_method_title() )
			: '';
		if ( '' === $payment_method ) {
			$payment_method = '—';
		}

		$items_lines = array();
		if ( method_exists( $order, 'get_items' ) ) {
			foreach ( $order->get_items() as $item ) {
				if ( is_object( $item ) && method_exists( $item, 'get_name' ) ) {
					$item_name = trim( (string) $item->get_name() );
					$qty       = method_exists( $item, 'get_quantity' ) ? (int) $item->get_quantity() : 1;
				} elseif ( is_array( $item ) ) {
					$item_name = isset( $item['name'] ) ? trim( (string) $item['name'] ) : '';
					$qty       = isset( $item['quantity'] ) ? (int) $item['quantity'] : 1;
				} else {
					continue;
				}

				if ( '' !== $item_name ) {
					$items_lines[] = '• ' . $item_name . ' × ' . max( 1, $qty );
				}
			}
		}
		$items_text = ! empty( $items_lines ) ? implode( "\n", $items_lines ) : '—';

		$customer_note = method_exists( $order, 'get_customer_note' )
			? trim( (string) $order->get_customer_note() )
			: '';
		if ( '' === $customer_note ) {
			$customer_note = __( 'ندارد', 'resid-ban' );
		}

		$receipt_meta  = Receipt_Handler::get_order_receipt_meta( $order );
		$tracking_code = isset( $extra['tracking_code'] ) && '' !== trim( (string) $extra['tracking_code'] )
			? trim( (string) $extra['tracking_code'] )
			: (string) $receipt_meta['tracking_code'];
		if ( '' === $tracking_code ) {
			$tracking_code = '—';
		}

		$receipt_url = isset( $extra['receipt_url'] ) && '' !== trim( (string) $extra['receipt_url'] )
			? trim( (string) $extra['receipt_url'] )
			: (string) $receipt_meta['attachment_url'];
		if ( '' === $receipt_url ) {
			$receipt_url = '—';
		}

		$order_url = '';
		if ( method_exists( $order, 'get_edit_order_url' ) ) {
			$order_url = (string) $order->get_edit_order_url();
		}
		if ( '' === $order_url && function_exists( 'admin_url' ) ) {
			$order_url = admin_url( 'post.php?post=' . $order->get_id() . '&action=edit' );
		}

		return array(
			'order_id'       => '' !== $order_number ? $order_number : (string) $order->get_id(),
			'status'         => $status_name,
			'customer_name'  => $customer_name,
			'phone'          => $phone,
			'city'           => $city,
			'total'          => $clean_total,
			'payment_method' => $payment_method,
			'items'          => $items_text,
			'customer_note'  => $customer_note,
			'tracking_code'  => $tracking_code,
			'receipt_url'    => $receipt_url,
			'order_url'      => $order_url,
		);
	}

	/**
	 * Format a Telegram HTML message from an associative tag-value array.
	 *
	 * Escapes every dynamic placeholder value with htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
	 * while preserving valid HTML tags authored inside the template itself.
	 *
	 * @param array<string, mixed> $data     Placeholder values keyed without braces.
	 * @param string               $template Template string.
	 * @param int                  $limit    Maximum UTF-8 character length (4096 or 1024).
	 * @return string
	 */
	public function format_from_data( array $data, string $template, int $limit = self::MAX_MESSAGE_LENGTH ): string {
		if ( '' === trim( $template ) ) {
			$template = Settings::get_default_template();
		}

		if ( isset( $data['total'] ) ) {
			$data['total'] = self::clean_total( (string) $data['total'] );
		}

		$replacements = array();
		foreach ( self::TAG_KEYS as $key ) {
			$raw_val                      = isset( $data[ $key ] ) ? (string) $data[ $key ] : '';
			$replacements[ '{' . $key . '}' ] = self::escape_telegram_html( $raw_val );
		}

		$rendered = strtr( $template, $replacements );
		return self::truncate_telegram_html( $rendered, $limit );
	}

	/**
	 * Clean WooCommerce formatted order total HTML into plain normalized text.
	 *
	 * Strips WooCommerce price HTML and decodes HTML entities (&nbsp;, &amp;, etc.)
	 * BEFORE Telegram HTML escaping.
	 *
	 * @param string $formatted_total Raw formatted total string.
	 * @return string
	 */
	public static function clean_total( string $formatted_total ): string {
		$stripped = wp_strip_all_tags( $formatted_total );
		$decoded  = html_entity_decode( $stripped, ENT_QUOTES, 'UTF-8' );
		$cleaned  = preg_replace( '/[\x{00A0}\s]+/u', ' ', $decoded );

		return trim( (string) $cleaned );
	}

	/**
	 * Escape dynamic placeholder content for Telegram HTML parse_mode.
	 *
	 * @param string $value Raw text value.
	 * @return string
	 */
	public static function escape_telegram_html( string $value ): string {
		return htmlspecialchars( $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
	}

	/**
	 * Safely truncate rendered Telegram HTML within a UTF-8 character limit without
	 * leaving broken HTML tags, cut entities, or unclosed formatting tags.
	 *
	 * @param string $html  Rendered HTML message.
	 * @param int    $limit Maximum UTF-8 character limit.
	 * @return string
	 */
	public static function truncate_telegram_html( string $html, int $limit = self::MAX_MESSAGE_LENGTH ): string {
		$limit = max( 32, $limit );
		if ( mb_strlen( $html, 'UTF-8' ) <= $limit ) {
			return $html;
		}

		$suffix     = "\n…";
		$reserve    = min( 48, (int) floor( $limit / 4 ) );
		$cut_target = max( 1, $limit - $reserve );
		$truncated  = mb_substr( $html, 0, $cut_target, 'UTF-8' );

		for ( $attempt = 0; $attempt < 3; $attempt++ ) {
			$truncated = (string) preg_replace( '/<[^>]*$/u', '', $truncated );
			$truncated = (string) preg_replace( '/&(?:#[0-9]+|#x[0-9A-Fa-f]+|[A-Za-z0-9]+)?$/u', '', $truncated );

			$closing_tags = self::compute_closing_tags( $truncated );
			$candidate    = rtrim( $truncated ) . $suffix . $closing_tags;
			$len          = mb_strlen( $candidate, 'UTF-8' );

			if ( $len <= $limit ) {
				return $candidate;
			}

			$excess    = $len - $limit;
			$next_len  = max( 0, mb_strlen( $truncated, 'UTF-8' ) - $excess - 4 );
			$truncated = mb_substr( $truncated, 0, $next_len, 'UTF-8' );
		}

		$truncated = (string) preg_replace( '/<[^>]*$/u', '', $truncated );
		$truncated = (string) preg_replace( '/&(?:#[0-9]+|#x[0-9A-Fa-f]+|[A-Za-z0-9]+)?$/u', '', $truncated );

		return rtrim( $truncated ) . $suffix . self::compute_closing_tags( $truncated );
	}

	/**
	 * Compute balanced closing HTML tags in LIFO order for a truncated HTML fragment.
	 *
	 * @param string $fragment Partial HTML string.
	 * @return string
	 */
	private static function compute_closing_tags( string $fragment ): string {
		$open_stack = array();
		if ( preg_match_all( '/<(\/?)([a-zA-Z0-9]+)(?:\s[^>]*)?>/u', $fragment, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $tag_match ) {
				$is_closing = '/' === $tag_match[1];
				$tag_name   = strtolower( $tag_match[2] );

				if ( ! $is_closing ) {
					$open_stack[] = $tag_name;
				} else {
					$idx = array_search( $tag_name, array_reverse( $open_stack, true ), true );
					if ( false !== $idx ) {
						unset( $open_stack[ $idx ] );
						$open_stack = array_values( $open_stack );
					}
				}
			}
		}

		$closing = '';
		foreach ( array_reverse( $open_stack ) as $open_tag ) {
			$closing .= '</' . $open_tag . '>';
		}

		return $closing;
	}

	/**
	 * Resolve a WooCommerce order status slug to its human-readable label.
	 *
	 * @param string $status_slug Status slug with or without `wc-` prefix.
	 * @return string
	 */
	private function resolve_status_label( string $status_slug ): string {
		$slug = 0 === strpos( $status_slug, 'wc-' ) ? substr( $status_slug, 3 ) : $status_slug;

		if ( function_exists( 'wc_get_order_status_name' ) ) {
			$wc_label = wc_get_order_status_name( $slug );
			if ( is_string( $wc_label ) && '' !== $wc_label && $wc_label !== $slug ) {
				return $wc_label;
			}
		}

		$persian_fallbacks = array(
			'pending'        => __( 'در انتظار پرداخت', 'resid-ban' ),
			'processing'     => __( 'در حال انجام', 'resid-ban' ),
			'on-hold'        => __( 'در انتظار بررسی', 'resid-ban' ),
			'completed'      => __( 'تکمیل شده', 'resid-ban' ),
			'cancelled'      => __( 'لغو شده', 'resid-ban' ),
			'refunded'       => __( 'مسترد شده', 'resid-ban' ),
			'failed'         => __( 'ناموفق', 'resid-ban' ),
			'checkout-draft' => __( 'پیش‌نویس تسویه‌حساب', 'resid-ban' ),
		);

		return isset( $persian_fallbacks[ $slug ] ) ? $persian_fallbacks[ $slug ] : $slug;
	}
}
