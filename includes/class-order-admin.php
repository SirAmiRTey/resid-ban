<?php
/**
 * WooCommerce Order Admin integration: HPOS/classic receipt metabox,
 * Quick Approve actions, order list column badge, and pending-receipt admin notice.
 *
 * @package SirAmirTey\ResidBan
 */

namespace SirAmirTey\ResidBan;

defined( 'ABSPATH' ) || exit;

/**
 * Class Order_Admin
 */
class Order_Admin {

	/**
	 * Transient key for 5-minute cached pending receipts count.
	 *
	 * @var string
	 */
	const PENDING_COUNT_TRANSIENT = 'resid_ban_pending_receipts_count';

	/**
	 * Settings service.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Notification dispatcher.
	 *
	 * @var Dispatcher
	 */
	private $dispatcher;

	/**
	 * Constructor.
	 *
	 * @param Settings   $settings   Settings service.
	 * @param Dispatcher $dispatcher Notification dispatcher.
	 */
	public function __construct( Settings $settings, Dispatcher $dispatcher ) {
		$this->settings   = $settings;
		$this->dispatcher = $dispatcher;
	}

	/**
	 * Register WordPress admin and WooCommerce order hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'add_meta_boxes', array( $this, 'register_meta_box' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_resid_ban_quick_approve', array( $this, 'handle_quick_approve' ) );
		add_action( 'admin_notices', array( $this, 'render_pending_receipts_notice' ) );

		// Invalidate pending receipt count cache on order status transitions.
		add_action( 'woocommerce_order_status_changed', array( $this, 'invalidate_pending_count_cache' ) );

		// Order list badge column (HPOS + classic CPT).
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( $this, 'add_receipt_column' ), 20 );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( $this, 'render_hpos_receipt_column' ), 20, 2 );
		add_filter( 'manage_edit-shop_order_columns', array( $this, 'add_receipt_column' ), 20 );
		add_action( 'manage_shop_order_posts_custom_column', array( $this, 'render_legacy_receipt_column' ), 20, 2 );
	}

	/**
	 * Register the ResidBan metabox on HPOS and classic order edit screens.
	 *
	 * @return void
	 */
	public function register_meta_box(): void {
		$screen = 'shop_order';
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$wc_screen = wc_get_page_screen_id( 'shop-order' );
			if ( is_string( $wc_screen ) && '' !== $wc_screen ) {
				$screen = $wc_screen;
			}
		}

		add_meta_box(
			'resid_ban_order_metabox',
			__( 'رسیدبان — فیش بانکی و تلگرام', 'resid-ban' ),
			array( $this, 'render_meta_box' ),
			$screen,
			'side',
			'high'
		);
	}

	/**
	 * Enqueue metabox tokens, CSS, and JS strictly on order edit screens.
	 *
	 * @return void
	 */
	public function enqueue_assets(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return;
		}

		$hpos_screen = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'woocommerce_page_wc-orders';
		$allowed_ids = array_filter( array( 'shop_order', $hpos_screen, 'woocommerce_page_wc-orders' ) );

		if ( ! in_array( $screen->id, $allowed_ids, true ) ) {
			return;
		}

		$order_id = $this->resolve_screen_order_id();
		if ( $order_id <= 0 ) {
			return;
		}

		wp_enqueue_style(
			'rb-tokens',
			RESID_BAN_PLUGIN_URL . 'assets/css/tokens.css',
			array(),
			RESID_BAN_VERSION
		);

		wp_enqueue_style(
			'rb-order-metabox',
			RESID_BAN_PLUGIN_URL . 'assets/css/order-metabox.css',
			array( 'rb-tokens' ),
			RESID_BAN_VERSION
		);

		wp_enqueue_script(
			'rb-order-metabox',
			RESID_BAN_PLUGIN_URL . 'assets/js/order-metabox.js',
			array(),
			RESID_BAN_VERSION,
			true
		);

		wp_localize_script(
			'rb-order-metabox',
			'residBanMetabox',
			array(
				'restUrl' => esc_url_raw( rest_url( REST_Controller::REST_NAMESPACE . '/' ) ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'orderId' => $order_id,
				'i18n'    => array(
					'sending' => __( 'در حال ارسال مجدد...', 'resid-ban' ),
					'sent'    => __( 'اطلاع‌رسانی با موفقیت ارسال شد.', 'resid-ban' ),
					'error'   => __( 'خطا در ارسال مجدد اطلاع‌رسانی.', 'resid-ban' ),
				),
			)
		);
	}

	/**
	 * Render order metabox contents (receipt preview, quick approve, badges, resend button).
	 *
	 * @param \WC_Order|\WP_Post $post_or_order Order object (HPOS) or post object (classic).
	 * @return void
	 */
	public function render_meta_box( $post_or_order ): void {
		$order = $this->resolve_order( $post_or_order );
		if ( ! $order instanceof \WC_Order ) {
			echo '<p>' . esc_html__( 'سفارش یافت نشد.', 'resid-ban' ) . '</p>';
			return;
		}

		$order_id        = (int) $order->get_id();
		$receipt         = Receipt_Handler::get_order_receipt_meta( $order );
		$notified_events = $this->dispatcher->get_notified_events( $order );
		$last_result     = $order->get_meta( Dispatcher::META_LAST_RESULT, true );
		if ( ! is_array( $last_result ) ) {
			$last_result = array();
		}

		$approve_processing_url = wp_nonce_url(
			add_query_arg(
				array(
					'action'        => 'resid_ban_quick_approve',
					'order_id'      => $order_id,
					'target_status' => 'processing',
				),
				admin_url( 'admin-post.php' )
			),
			'resid_ban_quick_approve_' . $order_id
		);

		$approve_completed_url = wp_nonce_url(
			add_query_arg(
				array(
					'action'        => 'resid_ban_quick_approve',
					'order_id'      => $order_id,
					'target_status' => 'completed',
				),
				admin_url( 'admin-post.php' )
			),
			'resid_ban_quick_approve_' . $order_id
		);
		?>
		<div class="rb-metabox-wrap" dir="rtl">
			<div class="rb-metabox-section">
				<strong class="rb-metabox-heading"><?php esc_html_e( 'فیش بانکی مشتری', 'resid-ban' ); ?></strong>

				<?php if ( $receipt['attachment_id'] > 0 ) : ?>
					<div class="rb-metabox-receipt">
						<?php if ( $receipt['is_image'] && '' !== $receipt['attachment_url'] ) : ?>
							<a href="<?php echo esc_url( $receipt['attachment_url'] ); ?>" target="_blank" rel="noopener noreferrer" class="rb-metabox-thumb-link">
								<img src="<?php echo esc_url( $receipt['attachment_url'] ); ?>" alt="<?php esc_attr_e( 'تصویر فیش بانکی', 'resid-ban' ); ?>" class="rb-metabox-thumb" />
							</a>
						<?php elseif ( '' !== $receipt['attachment_url'] ) : ?>
							<a href="<?php echo esc_url( $receipt['attachment_url'] ); ?>" target="_blank" rel="noopener noreferrer" class="rb-metabox-file-pill">
								<?php echo esc_html( '' !== $receipt['filename'] ? $receipt['filename'] : __( 'مشاهده فایل فیش (PDF)', 'resid-ban' ) ); ?>
							</a>
						<?php endif; ?>

						<?php if ( '' !== $receipt['tracking_code'] ) : ?>
							<p class="rb-metabox-meta-row">
								<span><?php esc_html_e( 'کد پیگیری:', 'resid-ban' ); ?></span>
								<code class="rb-num"><?php echo esc_html( $receipt['tracking_code'] ); ?></code>
							</p>
						<?php endif; ?>

						<?php if ( '' !== $receipt['uploaded_at'] ) : ?>
							<p class="rb-metabox-meta-row">
								<span><?php esc_html_e( 'زمان ثبت:', 'resid-ban' ); ?></span>
								<span class="rb-num"><?php echo esc_html( $receipt['uploaded_at'] ); ?></span>
							</p>
						<?php endif; ?>
					</div>

					<?php if ( $order->has_status( array( 'on-hold', 'pending', 'failed' ) ) ) : ?>
						<div class="rb-metabox-actions">
							<a href="<?php echo esc_url( $approve_processing_url ); ?>" class="button button-primary rb-metabox-approve-btn">
								<?php esc_html_e( 'تایید فیش (در حال انجام)', 'resid-ban' ); ?>
							</a>
							<a href="<?php echo esc_url( $approve_completed_url ); ?>" class="button rb-metabox-approve-btn">
								<?php esc_html_e( 'تکمیل سفارش', 'resid-ban' ); ?>
							</a>
						</div>
					<?php endif; ?>
				<?php else : ?>
					<p class="rb-metabox-empty"><?php esc_html_e( 'هنوز فیشی برای این سفارش بارگذاری نشده است.', 'resid-ban' ); ?></p>
				<?php endif; ?>
			</div>

			<hr class="rb-metabox-divider" />

			<div class="rb-metabox-section">
				<strong class="rb-metabox-heading"><?php esc_html_e( 'وضعیت اطلاع‌رسانی تلگرام', 'resid-ban' ); ?></strong>

				<div class="rb-metabox-badges">
					<?php if ( ! empty( $notified_events ) ) : ?>
						<?php foreach ( $notified_events as $event_key ) : ?>
							<span class="rb-metabox-badge rb-metabox-badge-ok">
								<?php echo esc_html( $this->dispatcher->format_event_label( $event_key ) ); ?>
							</span>
						<?php endforeach; ?>
					<?php else : ?>
						<span class="rb-metabox-badge rb-metabox-badge-muted">
							<?php esc_html_e( 'هنوز ارسالی ثبت نشده', 'resid-ban' ); ?>
						</span>
					<?php endif; ?>
				</div>

				<p class="rb-metabox-last-result"<?php echo empty( $last_result ) ? ' hidden' : ''; ?>>
					<?php
					if ( ! empty( $last_result ) ) {
						$sent  = isset( $last_result['sent_count'] ) ? (int) $last_result['sent_count'] : 0;
						$total = isset( $last_result['total_targets'] ) ? (int) $last_result['total_targets'] : 0;
						$time  = isset( $last_result['timestamp'] ) ? (string) $last_result['timestamp'] : '';
						echo esc_html(
							sprintf(
								/* translators: 1: sent count, 2: total count, 3: timestamp */
								__( 'آخرین ارسال: %1$d از %2$d مقصد (%3$s)', 'resid-ban' ),
								$sent,
								$total,
								$time
							)
						);
					}
					?>
				</p>

				<button type="button" id="rb-metabox-resend" class="button rb-metabox-resend-btn" data-order-id="<?php echo esc_attr( (string) $order_id ); ?>">
					<?php esc_html_e( 'ارسال مجدد اطلاع‌رسانی', 'resid-ban' ); ?>
				</button>
				<div class="rb-metabox-feedback" aria-live="polite"></div>
			</div>
		</div>
		<?php
	}

	/**
	 * Handle Quick Approve action from the order metabox (`admin-post.php?action=resid_ban_quick_approve`).
	 *
	 * @return void
	 */
	public function handle_quick_approve(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'شما مجوز تایید سفارش را ندارید.', 'resid-ban' ), 403 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified right below.
		$order_id      = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$target_status = isset( $_GET['target_status'] ) ? sanitize_key( (string) $_GET['target_status'] ) : 'processing';

		check_admin_referer( 'resid_ban_quick_approve_' . $order_id );

		if ( ! in_array( $target_status, array( 'processing', 'completed' ), true ) ) {
			$target_status = 'processing';
		}

		$order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
		if ( $order instanceof \WC_Order ) {
			$order->update_status(
				$target_status,
				__( 'فیش بانکی توسط مدیریت از طریق رسیدبان تایید شد.', 'resid-ban' ),
				true
			);
			delete_transient( self::PENDING_COUNT_TRANSIENT );
		}

		$redirect_url = wp_get_referer();
		if ( ! $redirect_url && $order instanceof \WC_Order ) {
			$redirect_url = $order->get_edit_order_url();
		}
		if ( ! $redirect_url ) {
			$redirect_url = admin_url();
		}

		wp_safe_redirect( $redirect_url );
		exit;
	}

	/**
	 * Add receipt status column to WooCommerce orders table (HPOS & classic).
	 *
	 * @param array<string, string> $columns Existing columns.
	 * @return array<string, string>
	 */
	public function add_receipt_column( array $columns ): array {
		if ( ! $this->settings->get( 'show_order_column_badge', true ) ) {
			return $columns;
		}

		$updated = array();
		foreach ( $columns as $key => $label ) {
			$updated[ $key ] = $label;
			if ( 'order_status' === $key ) {
				$updated['resid_ban_receipt'] = __( 'فیش بانکی', 'resid-ban' );
			}
		}

		if ( ! isset( $updated['resid_ban_receipt'] ) ) {
			$updated['resid_ban_receipt'] = __( 'فیش بانکی', 'resid-ban' );
		}

		return $updated;
	}

	/**
	 * Render receipt badge column in HPOS orders list.
	 *
	 * @param string    $column_name Column slug.
	 * @param \WC_Order $order       WooCommerce order object.
	 * @return void
	 */
	public function render_hpos_receipt_column( string $column_name, $order ): void {
		if ( 'resid_ban_receipt' !== $column_name || ! $order instanceof \WC_Order ) {
			return;
		}
		$this->echo_receipt_badge( $order );
	}

	/**
	 * Render receipt badge column in classic CPT orders list.
	 *
	 * @param string $column_name Column slug.
	 * @param int    $post_id     Order post ID.
	 * @return void
	 */
	public function render_legacy_receipt_column( string $column_name, int $post_id ): void {
		if ( 'resid_ban_receipt' !== $column_name || ! function_exists( 'wc_get_order' ) ) {
			return;
		}
		$order = wc_get_order( $post_id );
		if ( $order instanceof \WC_Order ) {
			$this->echo_receipt_badge( $order );
		}
	}

	/**
	 * Output receipt badge HTML for an order row.
	 *
	 * @param \WC_Order $order WooCommerce order object.
	 * @return void
	 */
	private function echo_receipt_badge( \WC_Order $order ): void {
		if ( ! $this->settings->get( 'show_order_column_badge', true ) ) {
			return;
		}

		$receipt = Receipt_Handler::get_order_receipt_meta( $order );
		if ( $receipt['attachment_id'] > 0 ) {
			echo '<span class="rb-order-col-badge" style="display:inline-block;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:600;background:#d1fae5;color:#065f46;">';
			echo esc_html__( 'رسید ثبت شد ✓', 'resid-ban' );
			echo '</span>';
			return;
		}

		echo '<span style="color:#9ca3af;">—</span>';
	}

	/**
	 * Render admin notice when pending/on-hold orders have uploaded receipts waiting review.
	 * Uses a 5-minute cached transient to avoid heavy queries on every admin page load.
	 *
	 * @return void
	 */
	public function render_pending_receipts_notice(): void {
		if ( ! $this->settings->get( 'show_admin_pending_notice', true ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return;
		}

		$relevant = array(
			'dashboard',
			'edit-shop_order',
			'woocommerce_page_wc-orders',
			'toplevel_page_' . Admin_Page::MENU_SLUG,
			'woocommerce_page_' . Admin_Page::MENU_SLUG,
		);
		if ( ! in_array( $screen->id, $relevant, true ) ) {
			return;
		}

		$count = $this->get_pending_receipts_count();
		if ( $count <= 0 ) {
			return;
		}

		$orders_url = admin_url( 'admin.php?page=wc-orders&status=wc-on-hold' );
		if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\OrderUtil' )
			&& method_exists( '\\Automattic\\WooCommerce\\Utilities\\OrderUtil', 'custom_orders_table_usage_is_enabled' )
			&& ! \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ) {
			$orders_url = admin_url( 'edit.php?post_type=shop_order&post_status=wc-on-hold' );
		}
		?>
		<div class="notice notice-info is-dismissible">
			<p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %d: number of orders with pending uploaded receipts */
						__( 'رسیدبان: %d سفارش در انتظار بررسی دارای فیش بانکی ثبت‌شده است.', 'resid-ban' ),
						$count
					)
				);
				?>
				<a href="<?php echo esc_url( $orders_url ); ?>" style="margin-right:8px;font-weight:600;">
					<?php esc_html_e( 'مشاهده سفارش‌ها', 'resid-ban' ); ?>
				</a>
			</p>
		</div>
		<?php
	}

	/**
	 * Invalidate cached pending receipt count on order status changes.
	 *
	 * @return void
	 */
	public function invalidate_pending_count_cache(): void {
		if ( function_exists( 'delete_transient' ) ) {
			delete_transient( self::PENDING_COUNT_TRANSIENT );
		}
	}

	/**
	 * Count orders in `on-hold` or `pending` status that have a receipt attachment, cached 5 minutes.
	 *
	 * @return int
	 */
	private function get_pending_receipts_count(): int {
		$cached = get_transient( self::PENDING_COUNT_TRANSIENT );
		if ( false !== $cached && is_numeric( $cached ) ) {
			return (int) $cached;
		}

		if ( ! function_exists( 'wc_get_orders' ) ) {
			return 0;
		}

		$orders = wc_get_orders(
			array(
				'status'     => array( 'on-hold', 'pending' ),
				'limit'      => 100,
				'return'     => 'objects',
				'meta_query' => array(
					'relation' => 'OR',
					array(
						'key'     => '_resid_ban_receipt_attachment_id',
						'compare' => 'EXISTS',
					),
					array(
						'key'     => '_maggen_receipt_attachment_id',
						'compare' => 'EXISTS',
					),
				),
			)
		);

		$count = 0;
		if ( is_array( $orders ) ) {
			foreach ( $orders as $order ) {
				if ( $order instanceof \WC_Order ) {
					$receipt = Receipt_Handler::get_order_receipt_meta( $order );
					if ( $receipt['attachment_id'] > 0 ) {
						++$count;
					}
				}
			}
		}

		set_transient( self::PENDING_COUNT_TRANSIENT, $count, 5 * MINUTE_IN_SECONDS );
		return $count;
	}

	/**
	 * Resolve a WC_Order from a metabox callback argument.
	 *
	 * @param mixed $post_or_order Order object or WP_Post.
	 * @return \WC_Order|null
	 */
	private function resolve_order( $post_or_order ): ?\WC_Order {
		if ( $post_or_order instanceof \WC_Order ) {
			return $post_or_order;
		}
		if ( is_object( $post_or_order ) && isset( $post_or_order->ID ) && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( (int) $post_or_order->ID );
			return $order instanceof \WC_Order ? $order : null;
		}
		return null;
	}

	/**
	 * Resolve current order ID from admin query parameters (classic or HPOS).
	 *
	 * @return int
	 */
	private function resolve_screen_order_id(): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only ID lookup for asset localization.
		if ( isset( $_GET['id'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return absint( $_GET['id'] );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['post'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return absint( $_GET['post'] );
		}
		return 0;
	}
}
