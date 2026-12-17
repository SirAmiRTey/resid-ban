<?php
/**
 * Modern BACS card rendering and hardened receipt upload handler.
 *
 * @package SirAmirTey\ResidBan
 */

namespace SirAmirTey\ResidBan;

defined( 'ABSPATH' ) || exit;

/**
 * Class Receipt_Handler
 */
class Receipt_Handler {

	/**
	 * Transient prefix for per-order upload feedback notices.
	 *
	 * @var string
	 */
	const NOTICE_TRANSIENT_PREFIX = 'resid_ban_upload_notice_';

	/**
	 * Maximum allowed image width in pixels (Pixel Flood / decompression bomb guard).
	 *
	 * @var int
	 */
	const MAX_IMAGE_WIDTH = 4096;

	/**
	 * Maximum allowed image height in pixels (Pixel Flood / decompression bomb guard).
	 *
	 * @var int
	 */
	const MAX_IMAGE_HEIGHT = 4096;

	/**
	 * Maximum allowed total image pixels (width * height).
	 *
	 * @var int
	 */
	const MAX_IMAGE_PIXELS = 16000000;

	/**
	 * Settings service.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Orders already rendered in the current request to avoid duplicate card output.
	 *
	 * @var array<int, bool>
	 */
	private $rendered_orders = array();

	/**
	 * In-request notices keyed by order ID (useful in CLI/non-redirect flows).
	 *
	 * @var array<int, array<int, array<string, string>>>
	 */
	private $runtime_notices = array();

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Plugin settings service.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Register WooCommerce frontend hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'woocommerce_thankyou_bacs', array( $this, 'render_thankyou_bacs' ), 20 );
		add_action( 'woocommerce_order_details_after_order_table', array( $this, 'render_order_details' ), 20 );
		add_action( 'template_redirect', array( $this, 'handle_upload_submission' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ) );
	}

	/**
	 * Enqueue frontend tokens, CSS, and JS strictly on order-received and view-order endpoints.
	 *
	 * @return void
	 */
	public function enqueue_frontend_assets(): void {
		if ( ! $this->settings->get( 'bacs_card_enabled', true ) ) {
			return;
		}

		if ( ! function_exists( 'is_wc_endpoint_url' ) ) {
			return;
		}

		if ( ! is_wc_endpoint_url( 'order-received' ) && ! is_wc_endpoint_url( 'view-order' ) ) {
			return;
		}

		wp_enqueue_style(
			'rb-tokens',
			RESID_BAN_PLUGIN_URL . 'assets/css/tokens.css',
			array(),
			RESID_BAN_VERSION
		);

		wp_enqueue_style(
			'rb-frontend',
			RESID_BAN_PLUGIN_URL . 'assets/css/frontend.css',
			array( 'rb-tokens' ),
			RESID_BAN_VERSION
		);

		wp_enqueue_script(
			'rb-frontend',
			RESID_BAN_PLUGIN_URL . 'assets/js/frontend.js',
			array(),
			RESID_BAN_VERSION,
			true
		);

		wp_localize_script(
			'rb-frontend',
			'residBanFrontend',
			array(
				'maxSizeMb'    => (int) $this->settings->get( 'max_file_size_mb', 5 ),
				'allowedMimes' => $this->settings->get( 'allowed_mimes', Settings::ALLOWED_MIME_KEYS ),
				'i18n'         => array(
					'copied'          => __( 'کپی شد!', 'resid-ban' ),
					'copy'            => __( 'کپی', 'resid-ban' ),
					'copyFailed'      => __( 'کپی انجام نشد', 'resid-ban' ),
					'fileTooLarge'    => __( 'حجم فایل بیشتر از سقف مجاز است.', 'resid-ban' ),
					'invalidFileType' => __( 'فرمت فایل انتخاب‌شده مجاز نیست.', 'resid-ban' ),
					'uploading'       => __( 'در حال ارسال فیش...', 'resid-ban' ),
				),
			)
		);
	}

	/**
	 * Render modern BACS bank card on the thank-you page for BACS orders.
	 *
	 * @param int $order_id WooCommerce order ID.
	 * @return void
	 */
	public function render_thankyou_bacs( $order_id ): void {
		$order = function_exists( 'wc_get_order' ) ? wc_get_order( absint( $order_id ) ) : null;
		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		$this->render_for_order( $order );
	}

	/**
	 * Render bank card / receipt upload box on My Account -> View Order (or thankyou fallback).
	 *
	 * @param \WC_Order $order WooCommerce order object.
	 * @return void
	 */
	public function render_order_details( $order ): void {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		if ( 'bacs' !== $order->get_payment_method() ) {
			return;
		}

		$this->render_for_order( $order );
	}

	/**
	 * Render the ResidBan bank card template if enabled and not yet rendered for this order.
	 *
	 * @param \WC_Order $order WooCommerce order object.
	 * @return void
	 */
	private function render_for_order( \WC_Order $order ): void {
		if ( ! $this->settings->get( 'bacs_card_enabled', true ) ) {
			return;
		}

		$order_id = (int) $order->get_id();
		if ( isset( $this->rendered_orders[ $order_id ] ) ) {
			return;
		}

		$card_data = $this->build_card_data( $order );

		// Only hide WooCommerce core BACS table when ResidBan renders at least one bank account.
		if ( empty( $card_data['accounts'] ) && ! $card_data['can_upload'] && empty( $card_data['receipt'] ) ) {
			return;
		}

		$this->rendered_orders[ $order_id ] = true;

		if ( ! empty( $card_data['accounts'] ) ) {
			echo '<style>.woocommerce-bacs-bank-details{display:none!important;}</style>';
		}

		$template = RESID_BAN_PLUGIN_DIR . 'templates/bank-card.php';
		if ( file_exists( $template ) ) {
			include $template;
		}
	}

	/**
	 * Build view-model data passed to templates/bank-card.php.
	 *
	 * @param \WC_Order $order WooCommerce order object.
	 * @return array<string, mixed>
	 */
	public function build_card_data( \WC_Order $order ): array {
		$order_id         = (int) $order->get_id();
		$allowed_statuses = $this->settings->get_upload_allowed_statuses();
		$receipt          = self::get_order_receipt_meta( $order );
		$status_slug      = (string) $order->get_status();
		$status_label     = function_exists( 'wc_get_order_status_name' )
			? (string) wc_get_order_status_name( $status_slug )
			: $status_slug;

		$notices = $this->pop_notices( $order_id );

		return array(
			'order_id'        => $order_id,
			'order_key'       => (string) $order->get_order_key(),
			'status'          => $status_slug,
			'status_label'    => $status_label,
			'total_formatted' => Message_Formatter::clean_total( (string) $order->get_formatted_order_total() ),
			'accounts'        => $this->settings->get_active_bacs_accounts(),
			'receipt'         => $receipt['attachment_id'] > 0 ? $receipt : null,
			'can_upload'      => $order->has_status( $allowed_statuses ),
			'allowed_mimes'   => $this->settings->get( 'allowed_mimes', Settings::ALLOWED_MIME_KEYS ),
			'max_size_mb'     => (int) $this->settings->get( 'max_file_size_mb', 5 ),
			'nonce'           => function_exists( 'wp_create_nonce' ) ? wp_create_nonce( 'resid_ban_upload_receipt_' . $order_id ) : '',
			'notices'         => $notices,
		);
	}

	/**
	 * Handle frontend POST receipt upload requests on template_redirect.
	 *
	 * @return void
	 */
	public function handle_upload_submission(): void {
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified inside process_upload_request().
		if ( ! isset( $_POST['resid_ban_action'] ) || 'upload_receipt' !== $_POST['resid_ban_action'] ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$result   = $this->process_upload_request( $_POST, $_FILES );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$order_id = isset( $_POST['resid_ban_order_id'] ) ? absint( $_POST['resid_ban_order_id'] ) : 0;

		if ( is_wp_error( $result ) ) {
			$this->push_notice( $order_id, 'error', $result->get_error_message() );
		} else {
			$this->push_notice(
				$order_id,
				'success',
				__( 'فیش بانکی شما با موفقیت ثبت شد و برای بررسی به مدیریت ارسال گردید.', 'resid-ban' )
			);
		}

		$redirect_url = wp_get_referer();
		if ( ! $redirect_url && function_exists( 'wc_get_order' ) && $order_id > 0 ) {
			$order = wc_get_order( $order_id );
			if ( $order instanceof \WC_Order ) {
				$redirect_url = $order->get_checkout_order_received_url();
			}
		}

		if ( $redirect_url ) {
			wp_safe_redirect( $redirect_url );
			exit;
		}
	}

	/**
	 * Validate ownership, nonce, order status, MIME/extension, and binary header before saving receipt.
	 *
	 * @param array<string, mixed> $post  Submitted POST payload.
	 * @param array<string, mixed> $files Submitted FILES payload.
	 * @return array<string, mixed>|\WP_Error Upload result metadata or WP_Error.
	 */
	public function process_upload_request( array $post, array $files ) {
		if ( ! isset( $post['resid_ban_action'] ) || 'upload_receipt' !== $post['resid_ban_action'] ) {
			return new \WP_Error(
				'resid_ban_invalid_action',
				__( 'درخواست نامعتبر است.', 'resid-ban' )
			);
		}

		$order_id  = isset( $post['resid_ban_order_id'] ) ? absint( $post['resid_ban_order_id'] ) : 0;
		$order_key = isset( $post['resid_ban_order_key'] ) ? sanitize_text_field( wp_unslash( (string) $post['resid_ban_order_key'] ) ) : '';
		$nonce     = isset( $post['resid_ban_nonce'] ) ? sanitize_text_field( wp_unslash( (string) $post['resid_ban_nonce'] ) ) : '';

		if ( $order_id <= 0 ) {
			return new \WP_Error(
				'resid_ban_invalid_order',
				__( 'شماره سفارش معتبر نیست.', 'resid-ban' )
			);
		}

		if ( ! function_exists( 'wp_verify_nonce' ) || ! wp_verify_nonce( $nonce, 'resid_ban_upload_receipt_' . $order_id ) ) {
			return new \WP_Error(
				'resid_ban_invalid_nonce',
				__( 'نشست امنیتی منقضی شده است. لطفاً صفحه را تازه‌سازی کنید و دوباره تلاش کنید.', 'resid-ban' )
			);
		}

		$order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
		if ( ! $order instanceof \WC_Order ) {
			return new \WP_Error(
				'resid_ban_order_not_found',
				__( 'سفارش مورد نظر یافت نشد.', 'resid-ban' )
			);
		}

		if ( ! $this->verify_order_ownership( $order, $order_key ) ) {
			return new \WP_Error(
				'resid_ban_forbidden_order',
				__( 'شما مجوز ثبت فیش برای این سفارش را ندارید.', 'resid-ban' )
			);
		}

		$allowed_statuses = $this->settings->get_upload_allowed_statuses();
		if ( ! $order->has_status( $allowed_statuses ) ) {
			return new \WP_Error(
				'resid_ban_status_locked',
				__( 'وضعیت فعلی این سفارش امکان ثبت یا تغییر فیش بانکی را ندارد.', 'resid-ban' )
			);
		}

		if ( empty( $files['resid_ban_receipt_file'] ) || ! is_array( $files['resid_ban_receipt_file'] ) ) {
			return new \WP_Error(
				'resid_ban_missing_file',
				__( 'لطفاً فایل تصویر یا PDF فیش بانکی را انتخاب کنید.', 'resid-ban' )
			);
		}

		$file = $files['resid_ban_receipt_file'];
		if ( isset( $file['error'] ) && UPLOAD_ERR_OK !== (int) $file['error'] ) {
			return new \WP_Error(
				'resid_ban_upload_error',
				__( 'خطا در دریافت فایل آپلودشده. لطفاً دوباره تلاش کنید.', 'resid-ban' )
			);
		}

		$tmp_path = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
		$raw_name = isset( $file['name'] ) ? (string) $file['name'] : '';
		$size     = isset( $file['size'] ) ? (int) $file['size'] : 0;

		if ( '' === $tmp_path || ! file_exists( $tmp_path ) || ! is_readable( $tmp_path ) ) {
			return new \WP_Error(
				'resid_ban_unreadable_tmp',
				__( 'فایل موقت آپلود در دسترس نیست.', 'resid-ban' )
			);
		}

		$max_mb    = (int) $this->settings->get( 'max_file_size_mb', 5 );
		$max_bytes = $max_mb * 1024 * 1024;
		if ( $size <= 0 || $size > $max_bytes ) {
			return new \WP_Error(
				'resid_ban_file_too_large',
				sprintf(
					/* translators: %d: maximum file size in megabytes */
					__( 'حجم فایل باید کمتر از %d مگابایت باشد.', 'resid-ban' ),
					$max_mb
				)
			);
		}

		$allowed_wp_mimes = $this->build_wp_allowed_mimes();
		$checked          = wp_check_filetype_and_ext( $tmp_path, $raw_name, $allowed_wp_mimes );
		$ext              = isset( $checked['ext'] ) ? strtolower( (string) $checked['ext'] ) : '';
		$detected_mime    = isset( $checked['type'] ) ? strtolower( (string) $checked['type'] ) : '';

		if ( 'jpeg' === $ext ) {
			$ext = 'jpg';
		}

		if ( '' === $ext || '' === $detected_mime || ! in_array( $detected_mime, $allowed_wp_mimes, true ) ) {
			return new \WP_Error(
				'resid_ban_invalid_mime',
				__( 'فرمت فایل مجاز نیست. لطفاً تصویر (JPG/PNG/WebP) یا فایل PDF معتبر ارسال کنید.', 'resid-ban' )
			);
		}

		$sanitized_file = self::sanitize_uploaded_file( $tmp_path, $ext, $detected_mime, $order_id );
		if ( is_wp_error( $sanitized_file ) ) {
			return $sanitized_file;
		}

		$attachment_id = $this->persist_uploaded_file( $sanitized_file, $order_id, $allowed_wp_mimes );
		if ( is_wp_error( $attachment_id ) ) {
			if ( ! empty( $sanitized_file['tmp_name'] ) && file_exists( $sanitized_file['tmp_name'] ) ) {
				@unlink( $sanitized_file['tmp_name'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink
			}
			return $attachment_id;
		}

		$raw_tracking  = isset( $post['resid_ban_tracking_code'] ) ? wp_unslash( (string) $post['resid_ban_tracking_code'] ) : '';
		$tracking_code = mb_substr( sanitize_text_field( Settings::normalize_digits( $raw_tracking ) ), 0, 64, 'UTF-8' );
		$uploaded_at   = function_exists( 'current_time' ) ? (string) current_time( 'mysql' ) : gmdate( 'Y-m-d H:i:s' );

		$order->update_meta_data( '_resid_ban_receipt_attachment_id', (int) $attachment_id );
		$order->update_meta_data( '_resid_ban_receipt_tracking', $tracking_code );
		$order->update_meta_data( '_resid_ban_receipt_uploaded_at', $uploaded_at );
		$order->save();

		if ( method_exists( $order, 'add_order_note' ) ) {
			$note = '' !== $tracking_code
				? sprintf(
					/* translators: 1: attachment ID, 2: tracking code */
					__( 'فیش بانکی توسط مشتری بارگذاری شد (پیوست #%1$d، کد پیگیری: %2$s).', 'resid-ban' ),
					(int) $attachment_id,
					$tracking_code
				)
				: sprintf(
					/* translators: %d: attachment ID */
					__( 'فیش بانکی توسط مشتری بارگذاری شد (پیوست #%d).', 'resid-ban' ),
					(int) $attachment_id
				);
			$order->add_order_note( $note );
		}

		if ( function_exists( 'delete_transient' ) ) {
			delete_transient( Order_Admin::PENDING_COUNT_TRANSIENT );
		}

		if ( function_exists( 'do_action' ) ) {
			do_action( 'resid_ban_receipt_uploaded', $order_id, (int) $attachment_id, $tracking_code );
		}

		return array(
			'ok'            => true,
			'order_id'      => $order_id,
			'attachment_id' => (int) $attachment_id,
			'tracking_code' => $tracking_code,
			'uploaded_at'   => $uploaded_at,
		);
	}

	/**
	 * Enforce strict order ownership to prevent IDOR on receipt uploads.
	 *
	 * - Shop managers (`manage_woocommerce`) are always allowed.
	 * - All other requests MUST provide an exact `order_key` (`hash_equals`).
	 * - Orders belonging to a registered account (`get_user_id() > 0`) ALSO require
	 *   that user to be logged in with matching user ID.
	 *
	 * @param \WC_Order $order         WooCommerce order instance.
	 * @param string    $submitted_key Submitted order_key from request.
	 * @return bool
	 */
	public function verify_order_ownership( \WC_Order $order, string $submitted_key ): bool {
		if ( function_exists( 'current_user_can' ) && current_user_can( 'manage_woocommerce' ) ) {
			return true;
		}

		$expected_key = (string) $order->get_order_key();
		if ( '' === $expected_key || '' === $submitted_key || ! hash_equals( $expected_key, $submitted_key ) ) {
			return false;
		}

		$order_user_id = (int) $order->get_user_id();
		if ( $order_user_id > 0 ) {
			if ( ! function_exists( 'is_user_logged_in' ) || ! is_user_logged_in() ) {
				return false;
			}
			$current_user_id = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
			return $current_user_id === $order_user_id;
		}

		return true;
	}

	/**
	 * Verify real binary magic bytes / image dimensions of an uploaded receipt file.
	 *
	 * @param string $tmp_path      Temporary uploaded file path.
	 * @param string $ext           Normalized extension ('jpg', 'png', 'webp', 'pdf').
	 * @param string $detected_mime Detected MIME type.
	 * @return bool
	 */
	public static function verify_binary_content( string $tmp_path, string $ext, string $detected_mime ): bool {
		if ( ! file_exists( $tmp_path ) || ! is_readable( $tmp_path ) ) {
			return false;
		}

		if ( 'pdf' === $ext || 'application/pdf' === $detected_mime ) {
			return true === self::verify_pdf_safety( $tmp_path );
		}

		$info = @getimagesize( $tmp_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! is_array( $info ) || empty( $info[0] ) || empty( $info[1] ) || empty( $info[2] ) ) {
			return false;
		}

		$width  = (int) $info[0];
		$height = (int) $info[1];
		if ( $width > self::MAX_IMAGE_WIDTH || $height > self::MAX_IMAGE_HEIGHT || ( $width * $height ) > self::MAX_IMAGE_PIXELS ) {
			return false;
		}

		$expected_types = array(
			'jpg'  => IMAGETYPE_JPEG,
			'png'  => IMAGETYPE_PNG,
			'webp' => defined( 'IMAGETYPE_WEBP' ) ? IMAGETYPE_WEBP : 18,
		);

		return isset( $expected_types[ $ext ] ) && (int) $info[2] === (int) $expected_types[ $ext ];
	}

	/**
	 * Verify PDF header magic bytes and reject dangerous active/scripted PDF payloads.
	 *
	 * @param string $tmp_path Path to uploaded PDF file.
	 * @return true|\WP_Error
	 */
	public static function verify_pdf_safety( string $tmp_path ) {
		if ( ! file_exists( $tmp_path ) || ! is_readable( $tmp_path ) ) {
			return new \WP_Error(
				'resid_ban_invalid_binary',
				__( 'فایل PDF قابل خواندن نیست.', 'resid-ban' )
			);
		}

		$raw = @file_get_contents( $tmp_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! is_string( $raw ) || '' === $raw ) {
			return new \WP_Error(
				'resid_ban_invalid_binary',
				__( 'محتوای فایل PDF خالی یا نامعتبر است.', 'resid-ban' )
			);
		}

		$trimmed = ltrim( substr( $raw, 0, 32 ), "\xEF\xBB\xBF\r\n\t " );
		if ( 0 !== strpos( $trimmed, '%PDF-' ) ) {
			return new \WP_Error(
				'resid_ban_invalid_binary',
				__( 'محتوای واقعی فایل با فرمت PDF مطابقت ندارد.', 'resid-ban' )
			);
		}

		// Reject active scripts, auto-launch/open actions, embedded payloads, and PHP tags.
		if ( 1 === preg_match( '/\/(JavaScript|JS|Launch|OpenAction|AA|EmbeddedFile|RichMedia)\b|<\?php|<\?=/i', $raw ) ) {
			return new \WP_Error(
				'resid_ban_unsafe_pdf',
				__( 'فایل PDF حاوی دستورات اجرایی یا اسکریپت غیرمجاز است و به دلایل امنیتی رد شد.', 'resid-ban' )
			);
		}

		return true;
	}

	/**
	 * Generate a randomized safe filename (`receipt-{order_id}-{random_hex}.{ext}`) neutralizing double extensions.
	 *
	 * @param int    $order_id WooCommerce order ID.
	 * @param string $ext      Normalized safe extension ('jpg', 'png', 'webp', 'pdf').
	 * @return string
	 */
	public static function generate_safe_filename( int $order_id, string $ext ): string {
		$clean_ext = in_array( $ext, array( 'jpg', 'png', 'webp', 'pdf' ), true ) ? $ext : 'jpg';
		try {
			$hex = bin2hex( random_bytes( 8 ) );
		} catch ( \Exception $e ) {
			$hex = substr( md5( uniqid( 'rb_', true ) . (string) wp_rand( 1000, 999999 ) ), 0, 16 );
		}
		return sprintf( 'receipt-%d-%s.%s', absint( $order_id ), $hex, $clean_ext );
	}

	/**
	 * Sanitize an uploaded receipt file:
	 * - Enforces image dimension & pixel-flood caps (<= 4096px, <= 16M pixels).
	 * - Re-renders images pixel-by-pixel via GD onto a fresh truecolor canvas (destroying EXIF/PHP/polyglot bytes).
	 * - Scans PDFs for dangerous active commands and copies verified content to a clean temp file.
	 * - Assigns a randomized safe filename (`receipt-{order_id}-{hex}.{ext}`).
	 *
	 * @param string $tmp_path      Temporary uploaded file path.
	 * @param string $ext           Normalized extension ('jpg', 'png', 'webp', 'pdf').
	 * @param string $detected_mime Verified MIME type.
	 * @param int    $order_id      WooCommerce order ID.
	 * @return array<string, mixed>|\WP_Error Sanitized file descriptor ready for media_handle_sideload().
	 */
	public static function sanitize_uploaded_file( string $tmp_path, string $ext, string $detected_mime, int $order_id ) {
		if ( ! file_exists( $tmp_path ) || ! is_readable( $tmp_path ) ) {
			return new \WP_Error(
				'resid_ban_unreadable_tmp',
				__( 'فایل موقت آپلود در دسترس نیست.', 'resid-ban' )
			);
		}

		$safe_name = self::generate_safe_filename( $order_id, $ext );

		if ( 'pdf' === $ext || 'application/pdf' === $detected_mime ) {
			$pdf_check = self::verify_pdf_safety( $tmp_path );
			if ( is_wp_error( $pdf_check ) ) {
				return $pdf_check;
			}

			$clean_tmp = self::create_temp_path( 'rb_pdf_' );
			if ( '' === $clean_tmp || ! @copy( $tmp_path, $clean_tmp ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				return new \WP_Error(
					'resid_ban_sanitize_io_error',
					__( 'خطا در آماده‌سازی فایل امن PDF.', 'resid-ban' )
				);
			}

			return array(
				'name'     => $safe_name,
				'type'     => 'application/pdf',
				'tmp_name' => $clean_tmp,
				'error'    => UPLOAD_ERR_OK,
				'size'     => (int) @filesize( $clean_tmp ), // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			);
		}

		$info = @getimagesize( $tmp_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! is_array( $info ) || empty( $info[0] ) || empty( $info[1] ) || empty( $info[2] ) ) {
			return new \WP_Error(
				'resid_ban_invalid_binary',
				__( 'محتوای واقعی فایل با فرمت تصویر مطابقت ندارد و معتبر نیست.', 'resid-ban' )
			);
		}

		$expected_types = array(
			'jpg'  => IMAGETYPE_JPEG,
			'png'  => IMAGETYPE_PNG,
			'webp' => defined( 'IMAGETYPE_WEBP' ) ? IMAGETYPE_WEBP : 18,
		);

		if ( ! isset( $expected_types[ $ext ] ) || (int) $info[2] !== (int) $expected_types[ $ext ] ) {
			return new \WP_Error(
				'resid_ban_invalid_binary',
				__( 'فرمت باینری تصویر با پسوند فایل هم‌خوانی ندارد.', 'resid-ban' )
			);
		}

		$width  = (int) $info[0];
		$height = (int) $info[1];
		if (
			$width <= 0
			|| $height <= 0
			|| $width > self::MAX_IMAGE_WIDTH
			|| $height > self::MAX_IMAGE_HEIGHT
			|| ( $width * $height ) > self::MAX_IMAGE_PIXELS
		) {
			return new \WP_Error(
				'resid_ban_image_dimensions_exceeded',
				__( 'ابعاد تصویر فیش بیش از حد مجاز است (حداکثر ۴۰۹۶×۴۰۹۶ پیکسل و ۱۶ مگاپیکسل).', 'resid-ban' )
			);
		}

		if ( ! extension_loaded( 'gd' ) || ! function_exists( 'imagecreatetruecolor' ) ) {
			return new \WP_Error(
				'resid_ban_image_sanitize_failed',
				__( 'ماژول پردازش امن تصویر (GD) روی سرور فعال نیست؛ فایل برای حفظ امنیت رد شد.', 'resid-ban' )
			);
		}

		$src = null;
		if ( 'jpg' === $ext && function_exists( 'imagecreatefromjpeg' ) ) {
			$src = @imagecreatefromjpeg( $tmp_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		} elseif ( 'png' === $ext && function_exists( 'imagecreatefrompng' ) ) {
			$src = @imagecreatefrompng( $tmp_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		} elseif ( 'webp' === $ext && function_exists( 'imagecreatefromwebp' ) ) {
			$src = @imagecreatefromwebp( $tmp_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		if ( ! $src ) {
			return new \WP_Error(
				'resid_ban_image_sanitize_failed',
				__( 'تصویر آپلودشده خراب یا مشکوک است و پردازش امن آن ناموفق بود.', 'resid-ban' )
			);
		}

		$dst = @imagecreatetruecolor( $width, $height ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! $dst ) {
			imagedestroy( $src );
			return new \WP_Error(
				'resid_ban_image_sanitize_failed',
				__( 'خطا در بازسازی امن تصویر فیش.', 'resid-ban' )
			);
		}

		if ( 'png' === $ext || 'webp' === $ext ) {
			imagealphablending( $dst, false );
			imagesavealpha( $dst, true );
			$transparent = imagecolorallocatealpha( $dst, 0, 0, 0, 127 );
			imagefilledrectangle( $dst, 0, 0, $width, $height, $transparent );
		} else {
			$white = imagecolorallocate( $dst, 255, 255, 255 );
			imagefilledrectangle( $dst, 0, 0, $width, $height, $white );
		}

		$copied = imagecopyresampled( $dst, $src, 0, 0, 0, 0, $width, $height, $width, $height );
		imagedestroy( $src );

		if ( ! $copied ) {
			imagedestroy( $dst );
			return new \WP_Error(
				'resid_ban_image_sanitize_failed',
				__( 'خطا در رندر مجدد تصویر فیش.', 'resid-ban' )
			);
		}

		$clean_tmp = self::create_temp_path( 'rb_img_' );
		if ( '' === $clean_tmp ) {
			imagedestroy( $dst );
			return new \WP_Error(
				'resid_ban_sanitize_io_error',
				__( 'امکان ایجاد فایل موقت امن وجود ندارد.', 'resid-ban' )
			);
		}

		$written = false;
		if ( 'jpg' === $ext && function_exists( 'imagejpeg' ) ) {
			$written = @imagejpeg( $dst, $clean_tmp, 88 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		} elseif ( 'png' === $ext && function_exists( 'imagepng' ) ) {
			$written = @imagepng( $dst, $clean_tmp, 6 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		} elseif ( 'webp' === $ext && function_exists( 'imagewebp' ) ) {
			$written = @imagewebp( $dst, $clean_tmp, 85 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		imagedestroy( $dst );

		if ( ! $written || ! file_exists( $clean_tmp ) || (int) @filesize( $clean_tmp ) <= 0 ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( file_exists( $clean_tmp ) ) {
				@unlink( $clean_tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink
			}
			return new \WP_Error(
				'resid_ban_image_sanitize_failed',
				__( 'ذخیره‌سازی تصویر ضدعفونی‌شده ناموفق بود.', 'resid-ban' )
			);
		}

		return array(
			'name'     => $safe_name,
			'type'     => $detected_mime,
			'tmp_name' => $clean_tmp,
			'error'    => UPLOAD_ERR_OK,
			'size'     => (int) @filesize( $clean_tmp ), // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		);
	}

	/**
	 * Create an isolated temporary file path for sanitized receipt output.
	 *
	 * @param string $prefix Filename prefix.
	 * @return string
	 */
	private static function create_temp_path( string $prefix ): string {
		if ( function_exists( 'wp_tempnam' ) ) {
			$path = wp_tempnam( $prefix );
			if ( is_string( $path ) && '' !== $path ) {
				return $path;
			}
		}

		$path = @tempnam( sys_get_temp_dir(), $prefix ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		return is_string( $path ) ? $path : '';
	}

	/**
	 * Read receipt metadata from an order using `_resid_ban_receipt_*` keys first,
	 * with read-only fallback to legacy `_maggen_receipt_*` meta keys.
	 *
	 * @param \WC_Order $order WooCommerce order object.
	 * @return array<string, mixed>
	 */
	public static function get_order_receipt_meta( \WC_Order $order ): array {
		$attachment_id = (int) $order->get_meta( '_resid_ban_receipt_attachment_id', true );
		$tracking_code = (string) $order->get_meta( '_resid_ban_receipt_tracking', true );
		$uploaded_at   = (string) $order->get_meta( '_resid_ban_receipt_uploaded_at', true );

		// Read-only backward compatibility fallback for legacy receipt meta.
		if ( $attachment_id <= 0 ) {
			$attachment_id = (int) $order->get_meta( '_maggen_receipt_attachment_id', true );
		}
		if ( '' === $tracking_code ) {
			$tracking_code = (string) $order->get_meta( '_maggen_receipt_tracking', true );
		}
		if ( '' === $uploaded_at ) {
			$uploaded_at = (string) $order->get_meta( '_maggen_receipt_uploaded_at', true );
		}

		$attachment_url = '';
		$file_path      = '';
		$mime_type      = '';
		$filename       = '';
		$is_image       = false;

		if ( $attachment_id > 0 ) {
			if ( function_exists( 'wp_get_attachment_url' ) ) {
				$url            = wp_get_attachment_url( $attachment_id );
				$attachment_url = is_string( $url ) ? $url : '';
			}
			if ( function_exists( 'get_attached_file' ) ) {
				$path      = get_attached_file( $attachment_id );
				$file_path = is_string( $path ) ? $path : '';
			}
			if ( function_exists( 'get_post_mime_type' ) ) {
				$mime      = get_post_mime_type( $attachment_id );
				$mime_type = is_string( $mime ) ? strtolower( $mime ) : '';
			}
			if ( '' !== $file_path ) {
				$filename = basename( $file_path );
			} elseif ( '' !== $attachment_url ) {
				$filename = basename( (string) wp_parse_url( $attachment_url, PHP_URL_PATH ) );
			}
			$is_image = 0 === strpos( $mime_type, 'image/' );
		}

		return array(
			'attachment_id'  => $attachment_id,
			'attachment_url' => $attachment_url,
			'file_path'      => $file_path,
			'mime_type'      => $mime_type,
			'is_image'       => $is_image,
			'filename'       => $filename,
			'tracking_code'  => trim( $tracking_code ),
			'uploaded_at'    => trim( $uploaded_at ),
		);
	}

	/**
	 * Build WordPress `mimes` array from enabled ResidBan receipt extensions.
	 *
	 * @return array<string, string>
	 */
	private function build_wp_allowed_mimes(): array {
		$enabled = $this->settings->get( 'allowed_mimes', Settings::ALLOWED_MIME_KEYS );
		$mimes   = array();

		foreach ( $enabled as $ext ) {
			if ( 'jpg' === $ext ) {
				$mimes['jpg|jpeg|jpe'] = 'image/jpeg';
			} elseif ( 'png' === $ext ) {
				$mimes['png'] = 'image/png';
			} elseif ( 'webp' === $ext ) {
				$mimes['webp'] = 'image/webp';
			} elseif ( 'pdf' === $ext ) {
				$mimes['pdf'] = 'application/pdf';
			}
		}

		if ( empty( $mimes ) ) {
			$mimes['jpg|jpeg|jpe'] = 'image/jpeg';
		}

		return $mimes;
	}

	/**
	 * Store validated receipt file in WordPress Media Library.
	 *
	 * @param array<string, mixed>  $file             Single $_FILES entry.
	 * @param int                   $order_id         WooCommerce order ID.
	 * @param array<string, string> $allowed_wp_mimes Allowed extension => mime map.
	 * @return int|\WP_Error Attachment ID or WP_Error.
	 */
	private function persist_uploaded_file( array $file, int $order_id, array $allowed_wp_mimes ) {
		if ( ! function_exists( 'media_handle_sideload' ) && defined( 'ABSPATH' ) ) {
			$admin_file = ABSPATH . 'wp-admin/includes/file.php';
			$admin_img  = ABSPATH . 'wp-admin/includes/image.php';
			$admin_med  = ABSPATH . 'wp-admin/includes/media.php';
			if ( file_exists( $admin_file ) ) {
				require_once $admin_file;
			}
			if ( file_exists( $admin_img ) ) {
				require_once $admin_img;
			}
			if ( file_exists( $admin_med ) ) {
				require_once $admin_med;
			}
		}

		if ( function_exists( 'media_handle_sideload' ) ) {
			return media_handle_sideload(
				$file,
				0,
				sprintf( 'ResidBan Receipt #%d', $order_id ),
				array(
					'test_form' => false,
					'mimes'     => $allowed_wp_mimes,
				)
			);
		}

		return new \WP_Error(
			'resid_ban_media_unavailable',
			__( 'ماژول بارگذاری رسانه وردپرس در دسترس نیست.', 'resid-ban' )
		);
	}

	/**
	 * Store a flash notice for the current order render pass.
	 *
	 * @param int    $order_id WooCommerce order ID.
	 * @param string $type     'success' or 'error'.
	 * @param string $message  Persian user-facing message.
	 * @return void
	 */
	private function push_notice( int $order_id, string $type, string $message ): void {
		$entry = array(
			'type'    => $type,
			'message' => $message,
		);

		$this->runtime_notices[ $order_id ][] = $entry;

		if ( $order_id > 0 && function_exists( 'set_transient' ) ) {
			$existing   = get_transient( self::NOTICE_TRANSIENT_PREFIX . $order_id );
			$notices    = is_array( $existing ) ? $existing : array();
			$notices[]  = $entry;
			set_transient( self::NOTICE_TRANSIENT_PREFIX . $order_id, $notices, 120 );
		}
	}

	/**
	 * Read and clear flash notices for an order.
	 *
	 * @param int $order_id WooCommerce order ID.
	 * @return array<int, array<string, string>>
	 */
	private function pop_notices( int $order_id ): array {
		$notices = isset( $this->runtime_notices[ $order_id ] ) ? $this->runtime_notices[ $order_id ] : array();
		unset( $this->runtime_notices[ $order_id ] );

		if ( $order_id > 0 && function_exists( 'get_transient' ) ) {
			$stored = get_transient( self::NOTICE_TRANSIENT_PREFIX . $order_id );
			if ( is_array( $stored ) && ! empty( $stored ) ) {
				$notices = array_merge( $notices, $stored );
				delete_transient( self::NOTICE_TRANSIENT_PREFIX . $order_id );
			}
		}

		return $notices;
	}
}
