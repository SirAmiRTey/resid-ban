<?php defined( 'ABSPATH' ) || exit;
/**
 * Admin 4-tab settings panel template for ResidBan.
 *
 * @package SirAmirTey\ResidBan
 * @var array $page_data Localized page configuration and state passed from Admin_Page.
 */

$rb_data = ( isset( $page_data ) && is_array( $page_data ) ) ? $page_data : array();

$rb_fallback_template = "<b>سفارش #{order_id}</b> — <i>{status}</i>\n"
	. "مشتری: {customer_name}\n"
	. "تلفن: <code>{phone}</code>\n"
	. "شهر: {city}\n"
	. "روش پرداخت: {payment_method}\n\n"
	. "<b>اقلام سفارش:</b>\n{items}\n\n"
	. "مبلغ کل: <b>{total}</b>\n"
	. "کد پیگیری فیش: <code>{tracking_code}</code>\n"
	. "توضیحات مشتری: {customer_note}\n"
	. '<a href="{order_url}">مشاهده و مدیریت سفارش در پیشخوان</a>';

$rb_raw_settings = ( isset( $rb_data['settings'] ) && is_array( $rb_data['settings'] ) ) ? $rb_data['settings'] : array();
$rb_settings     = array(
	'bacs_card_enabled'         => isset( $rb_raw_settings['bacs_card_enabled'] ) ? (bool) $rb_raw_settings['bacs_card_enabled'] : true,
	'bacs_source'               => isset( $rb_raw_settings['bacs_source'] ) ? (string) $rb_raw_settings['bacs_source'] : 'wc_bacs',
	'custom_bank_name'          => isset( $rb_raw_settings['custom_bank_name'] ) ? (string) $rb_raw_settings['custom_bank_name'] : '',
	'custom_account_name'       => isset( $rb_raw_settings['custom_account_name'] ) ? (string) $rb_raw_settings['custom_account_name'] : '',
	'custom_card_number'        => isset( $rb_raw_settings['custom_card_number'] ) ? (string) $rb_raw_settings['custom_card_number'] : '',
	'custom_iban'               => isset( $rb_raw_settings['custom_iban'] ) ? (string) $rb_raw_settings['custom_iban'] : '',
	'allowed_mimes'             => ( isset( $rb_raw_settings['allowed_mimes'] ) && is_array( $rb_raw_settings['allowed_mimes'] ) )
		? $rb_raw_settings['allowed_mimes']
		: array( 'jpg', 'png', 'webp', 'pdf' ),
	'max_file_size_mb'          => isset( $rb_raw_settings['max_file_size_mb'] ) ? (int) $rb_raw_settings['max_file_size_mb'] : 5,
	'upload_allowed_statuses'   => ( isset( $rb_raw_settings['upload_allowed_statuses'] ) && is_array( $rb_raw_settings['upload_allowed_statuses'] ) )
		? $rb_raw_settings['upload_allowed_statuses']
		: array( 'on-hold', 'pending', 'failed' ),
	'show_order_column_badge'   => isset( $rb_raw_settings['show_order_column_badge'] ) ? (bool) $rb_raw_settings['show_order_column_badge'] : true,
	'show_admin_pending_notice' => isset( $rb_raw_settings['show_admin_pending_notice'] ) ? (bool) $rb_raw_settings['show_admin_pending_notice'] : true,
	'notifications_enabled'     => isset( $rb_raw_settings['notifications_enabled'] ) ? (bool) $rb_raw_settings['notifications_enabled'] : true,
	'active_channel'            => isset( $rb_raw_settings['active_channel'] ) ? (string) $rb_raw_settings['active_channel'] : 'telegram',
	'has_telegram_bot_token'    => ! empty( $rb_raw_settings['has_telegram_bot_token'] ) || ! empty( $rb_raw_settings['has_bot_token'] ),
	'telegram_bot_token_masked' => isset( $rb_raw_settings['telegram_bot_token_masked'] )
		? (string) $rb_raw_settings['telegram_bot_token_masked']
		: ( isset( $rb_raw_settings['bot_token_masked'] ) ? (string) $rb_raw_settings['bot_token_masked'] : '' ),
	'telegram_chat_ids'         => isset( $rb_raw_settings['telegram_chat_ids'] ) ? (string) $rb_raw_settings['telegram_chat_ids'] : '',
	'telegram_proxy_url'        => isset( $rb_raw_settings['telegram_proxy_url'] ) ? (string) $rb_raw_settings['telegram_proxy_url'] : '',
	'delivery_mode'             => isset( $rb_raw_settings['delivery_mode'] ) ? (string) $rb_raw_settings['delivery_mode'] : 'async',
	'trigger_statuses'          => ( isset( $rb_raw_settings['trigger_statuses'] ) && is_array( $rb_raw_settings['trigger_statuses'] ) )
		? $rb_raw_settings['trigger_statuses']
		: array( 'processing', 'on-hold', 'completed' ),
	'notify_on_receipt_upload'  => isset( $rb_raw_settings['notify_on_receipt_upload'] ) ? (bool) $rb_raw_settings['notify_on_receipt_upload'] : true,
	'send_receipt_media'        => isset( $rb_raw_settings['send_receipt_media'] ) ? (bool) $rb_raw_settings['send_receipt_media'] : true,
	'message_template'          => isset( $rb_raw_settings['message_template'] ) && '' !== trim( (string) $rb_raw_settings['message_template'] )
		? (string) $rb_raw_settings['message_template']
		: $rb_fallback_template,
	'default_template'          => isset( $rb_raw_settings['default_template'] ) && '' !== trim( (string) $rb_raw_settings['default_template'] )
		? (string) $rb_raw_settings['default_template']
		: $rb_fallback_template,
);

$rb_order_statuses = ( isset( $rb_data['orderStatuses'] ) && is_array( $rb_data['orderStatuses'] ) && ! empty( $rb_data['orderStatuses'] ) )
	? $rb_data['orderStatuses']
	: array(
		'pending'    => __( 'در انتظار پرداخت', 'resid-ban' ),
		'processing' => __( 'در حال انجام', 'resid-ban' ),
		'on-hold'    => __( 'در انتظار بررسی', 'resid-ban' ),
		'completed'  => __( 'تکمیل شده', 'resid-ban' ),
		'cancelled'  => __( 'لغو شده', 'resid-ban' ),
		'refunded'   => __( 'مسترد شده', 'resid-ban' ),
		'failed'     => __( 'ناموفق', 'resid-ban' ),
	);

$rb_default_tags = array(
	array( 'tag' => '{order_id}', 'label' => __( 'شماره سفارش', 'resid-ban' ) ),
	array( 'tag' => '{status}', 'label' => __( 'وضعیت سفارش', 'resid-ban' ) ),
	array( 'tag' => '{customer_name}', 'label' => __( 'نام مشتری', 'resid-ban' ) ),
	array( 'tag' => '{phone}', 'label' => __( 'تلفن تماس', 'resid-ban' ) ),
	array( 'tag' => '{city}', 'label' => __( 'شهر', 'resid-ban' ) ),
	array( 'tag' => '{total}', 'label' => __( 'مبلغ کل', 'resid-ban' ) ),
	array( 'tag' => '{payment_method}', 'label' => __( 'روش پرداخت', 'resid-ban' ) ),
	array( 'tag' => '{items}', 'label' => __( 'اقلام سفارش', 'resid-ban' ) ),
	array( 'tag' => '{customer_note}', 'label' => __( 'یادداشت مشتری', 'resid-ban' ) ),
	array( 'tag' => '{tracking_code}', 'label' => __( 'کد پیگیری فیش', 'resid-ban' ) ),
	array( 'tag' => '{receipt_url}', 'label' => __( 'لینک فیش', 'resid-ban' ) ),
	array( 'tag' => '{order_url}', 'label' => __( 'لینک سفارش', 'resid-ban' ) ),
);

$rb_template_tags = array();
if ( isset( $rb_data['templateTags'] ) && is_array( $rb_data['templateTags'] ) && ! empty( $rb_data['templateTags'] ) ) {
	foreach ( $rb_data['templateTags'] as $rb_tag_k => $rb_tag_v ) {
		if ( is_array( $rb_tag_v ) && isset( $rb_tag_v['tag'] ) ) {
			$rb_template_tags[] = array(
				'tag'   => (string) $rb_tag_v['tag'],
				'label' => isset( $rb_tag_v['label'] ) ? (string) $rb_tag_v['label'] : (string) $rb_tag_v['tag'],
			);
		} else {
			$rb_template_tags[] = array(
				'tag'   => (string) $rb_tag_k,
				'label' => (string) $rb_tag_v,
			);
		}
	}
} else {
	$rb_template_tags = $rb_default_tags;
}

$rb_logs                  = ( isset( $rb_data['logs'] ) && is_array( $rb_data['logs'] ) ) ? $rb_data['logs'] : array();
$rb_bacs_preview_accounts = ( isset( $rb_data['bacsPreviewAccounts'] ) && is_array( $rb_data['bacsPreviewAccounts'] ) ) ? $rb_data['bacsPreviewAccounts'] : array();
$rb_channels_raw          = ( isset( $rb_data['channels'] ) && is_array( $rb_data['channels'] ) ) ? $rb_data['channels'] : array();

$rb_raw_env = ( isset( $rb_data['env'] ) && is_array( $rb_data['env'] ) ) ? $rb_data['env'] : array();
$rb_env     = array(
	'php_version'                => isset( $rb_raw_env['php_version'] ) ? (string) $rb_raw_env['php_version'] : PHP_VERSION,
	'wc_version'                 => isset( $rb_raw_env['wc_version'] ) ? (string) $rb_raw_env['wc_version'] : '—',
	'hpos_enabled'               => ! empty( $rb_raw_env['hpos_enabled'] ),
	'action_scheduler_available' => ! empty( $rb_raw_env['action_scheduler_available'] ),
	'wp_cron_disabled'           => ! empty( $rb_raw_env['wp_cron_disabled'] ),
);

$rb_worker_code = isset( $rb_data['workerCode'] ) && is_string( $rb_data['workerCode'] ) && '' !== trim( $rb_data['workerCode'] )
	? $rb_data['workerCode']
	: "export default {\n  async fetch(request) {\n    const url = new URL(request.url);\n    if (!/^\\/bot[0-9]+:[A-Za-z0-9_-]+\\/[A-Za-z0-9_]+$/.test(url.pathname)) return new Response('Forbidden', { status: 403 });\n    const headers = new Headers(request.headers);\n    headers.delete('host'); headers.delete('content-length');\n    const body = (request.method !== 'GET' && request.method !== 'HEAD') ? await request.arrayBuffer() : undefined;\n    return fetch('https://api.telegram.org' + url.pathname + url.search, { method: request.method, headers, body });\n  }\n};";

$rb_is_proxy_active = '' !== trim( $rb_settings['telegram_proxy_url'] );
$rb_is_custom_bacs  = 'custom_override' === $rb_settings['bacs_source'];
$rb_is_async        = 'sync_fallback' !== $rb_settings['delivery_mode'];

$rb_mime_options = array(
	'jpg'  => __( 'JPG / JPEG', 'resid-ban' ),
	'png'  => __( 'PNG', 'resid-ban' ),
	'webp' => __( 'WebP', 'resid-ban' ),
	'pdf'  => __( 'PDF', 'resid-ban' ),
);

$rb_telegram_configured = $rb_settings['has_telegram_bot_token'] && '' !== trim( $rb_settings['telegram_chat_ids'] );
if ( ! empty( $rb_channels_raw ) ) {
	foreach ( $rb_channels_raw as $rb_ch ) {
		if ( is_array( $rb_ch ) && isset( $rb_ch['id'] ) && 'telegram' === $rb_ch['id'] ) {
			$rb_telegram_configured = ! empty( $rb_ch['configured'] );
			break;
		}
	}
}
?>
<div id="rb-admin-app" class="rb-admin-wrap" dir="rtl">
	<noscript>
		<div class="rb-alert rb-alert-danger" role="alert">
			<?php echo esc_html__( 'برای مدیریت تنظیمات رسیدبان و اجرای تست‌های اتصال، فعال بودن جاوااسکریپت در مرورگر الزامی است.', 'resid-ban' ); ?>
		</div>
	</noscript>

	<!-- Header Strip -->
	<header class="rb-header">
		<div class="rb-header-main">
			<div class="rb-brand-mark" aria-hidden="true">
				<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
					<rect x="2" y="5" width="20" height="14" rx="2.5"/>
					<line x1="2" y1="10" x2="22" y2="10"/>
					<line x1="6" y1="15" x2="10" y2="15"/>
				</svg>
			</div>
			<div class="rb-header-copy">
				<h1 class="rb-title"><?php echo esc_html__( 'رسیدبان — مدیریت فیش بانکی و اطلاع‌رسانی سفارش', 'resid-ban' ); ?></h1>
				<p class="rb-subtitle"><?php echo esc_html__( 'نمایش کارت‌به‌کارت مدرن برای مشتریان، دریافت امن فیش پرداخت و ارسال خودکار به پیام‌رسان با پشتیبانی از Worker', 'resid-ban' ); ?></p>
			</div>
		</div>

		<div class="rb-status-strip" aria-label="<?php echo esc_attr__( 'وضعیت محیط اجرا و اتصال', 'resid-ban' ); ?>">
			<span id="rb-mode-badge" class="rb-pill <?php echo $rb_is_proxy_active ? 'rb-pill-info' : 'rb-pill-accent'; ?>">
				<span class="rb-pill-dot" aria-hidden="true"></span>
				<span id="rb-mode-badge-text">
					<?php
					echo $rb_is_proxy_active
						? esc_html__( 'تلگرام: سرور واسط (Worker)', 'resid-ban' )
						: esc_html__( 'تلگرام: اتصال مستقیم', 'resid-ban' );
					?>
				</span>
			</span>

			<?php if ( $rb_env['action_scheduler_available'] ) : ?>
				<span class="rb-pill rb-pill-success">
					<svg class="rb-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<circle cx="12" cy="12" r="9"/>
						<polyline points="8.5 12.5 11 15 15.5 9.5"/>
					</svg>
					<span><?php echo esc_html__( 'Action Scheduler فعال', 'resid-ban' ); ?></span>
				</span>
			<?php else : ?>
				<span class="rb-pill <?php echo $rb_env['wp_cron_disabled'] ? 'rb-pill-danger' : 'rb-pill-warning'; ?>">
					<span>
						<?php
						echo $rb_env['wp_cron_disabled']
							? esc_html__( 'Action Scheduler و WP-Cron غیرفعال', 'resid-ban' )
							: esc_html__( 'Action Scheduler غیرفعال (WP-Cron)', 'resid-ban' );
						?>
					</span>
				</span>
			<?php endif; ?>

			<span class="rb-pill rb-num">
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: HPOS status, 2: WooCommerce version, 3: PHP version */
						__( '%1$s · WC %2$s · PHP %3$s', 'resid-ban' ),
						$rb_env['hpos_enabled'] ? __( 'HPOS فعال', 'resid-ban' ) : __( 'حالت کلاسیک', 'resid-ban' ),
						$rb_env['wc_version'],
						$rb_env['php_version']
					)
				);
				?>
			</span>
		</div>
	</header>

	<!-- 4-Tab Navigation -->
	<nav class="rb-tabs-nav" role="tablist" aria-label="<?php echo esc_attr__( 'بخش‌های تنظیمات رسیدبان', 'resid-ban' ); ?>">
		<button
			type="button"
			role="tab"
			id="rb-tab-bacs-receipt"
			class="rb-tab-btn"
			aria-selected="true"
			aria-controls="rb-panel-bacs-receipt"
			tabindex="0"
			data-rb-tab="bacs-receipt"
		>
			<svg class="rb-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
				<rect x="2" y="5" width="20" height="14" rx="2"/>
				<line x1="2" y1="10" x2="22" y2="10"/>
			</svg>
			<span><?php echo esc_html__( 'کارت‌به‌کارت و آپلود فیش', 'resid-ban' ); ?></span>
		</button>

		<button
			type="button"
			role="tab"
			id="rb-tab-channels"
			class="rb-tab-btn"
			aria-selected="false"
			aria-controls="rb-panel-channels"
			tabindex="-1"
			data-rb-tab="channels"
		>
			<svg class="rb-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
				<line x1="22" y1="2" x2="11" y2="13"/>
				<polygon points="22 2 15 22 11 13 2 9 22 2"/>
			</svg>
			<span><?php echo esc_html__( 'پیام‌رسان‌ها', 'resid-ban' ); ?></span>
		</button>

		<button
			type="button"
			role="tab"
			id="rb-tab-templates"
			class="rb-tab-btn"
			aria-selected="false"
			aria-controls="rb-panel-templates"
			tabindex="-1"
			data-rb-tab="templates"
		>
			<svg class="rb-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
				<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
				<polyline points="14 2 14 8 20 8"/>
				<line x1="8" y1="13" x2="16" y2="13"/>
				<line x1="8" y1="17" x2="13" y2="17"/>
			</svg>
			<span><?php echo esc_html__( 'قالب پیام و رویدادها', 'resid-ban' ); ?></span>
		</button>

		<button
			type="button"
			role="tab"
			id="rb-tab-logs"
			class="rb-tab-btn"
			aria-selected="false"
			aria-controls="rb-panel-logs"
			tabindex="-1"
			data-rb-tab="logs"
		>
			<svg class="rb-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
				<line x1="8" y1="6" x2="21" y2="6"/>
				<line x1="8" y1="12" x2="21" y2="12"/>
				<line x1="8" y1="18" x2="21" y2="18"/>
				<line x1="3" y1="6" x2="3.01" y2="6"/>
				<line x1="3" y1="12" x2="3.01" y2="12"/>
				<line x1="3" y1="18" x2="3.01" y2="18"/>
			</svg>
			<span><?php echo esc_html__( 'گزارش ارسال‌ها', 'resid-ban' ); ?></span>
			<span id="rb-logs-tab-count" class="rb-tab-count rb-num"><?php echo esc_html( (string) count( $rb_logs ) ); ?></span>
		</button>
	</nav>

	<form id="rb-settings-form" class="rb-form" novalidate>

		<!-- ================================================================
		     TAB 1: BACS Card & Receipt Upload
		     ================================================================ -->
		<section
			id="rb-panel-bacs-receipt"
			class="rb-tab-panel"
			role="tabpanel"
			aria-labelledby="rb-tab-bacs-receipt"
			tabindex="0"
		>
			<div class="rb-card">
				<div class="rb-card-header">
					<div>
						<h2 class="rb-card-title"><?php echo esc_html__( 'کارت بانکی مدرن و بارگذاری فیش واریزی', 'resid-ban' ); ?></h2>
						<p class="rb-card-desc"><?php echo esc_html__( 'تنظیم منبع شماره کارت‌های فروشگاه و محدودیت‌های فایل فیش ارسالی مشتری', 'resid-ban' ); ?></p>
					</div>
				</div>

				<div class="rb-card-body">
					<div class="rb-switch-row">
						<div class="rb-switch-copy">
							<label for="rb-bacs-card-enabled" class="rb-label"><?php echo esc_html__( 'نمایش کارت مدرن و فرم ارسال فیش در صفحه تشکر و سفارش', 'resid-ban' ); ?></label>
							<p class="rb-help"><?php echo esc_html__( 'برای سفارش‌های پرداخت با انتقال بانکی مستقیم (BACS)، کارت با دکمه کپی یک‌کلیکی و فرم آپلود فیش نمایش داده می‌شود.', 'resid-ban' ); ?></p>
						</div>
						<label class="rb-switch">
							<input type="checkbox" id="rb-bacs-card-enabled" name="bacs_card_enabled" value="1" <?php checked( $rb_settings['bacs_card_enabled'] ); ?> />
							<span class="rb-switch-track" aria-hidden="true"></span>
							<span class="rb-switch-text" data-rb-switch-label="bacs_card_enabled">
								<?php echo $rb_settings['bacs_card_enabled'] ? esc_html__( 'فعال', 'resid-ban' ) : esc_html__( 'غیرفعال', 'resid-ban' ); ?>
							</span>
						</label>
					</div>

					<div class="rb-field">
						<span class="rb-label"><?php echo esc_html__( 'منبع اطلاعات حساب بانکی', 'resid-ban' ); ?></span>
						<div class="rb-radio-grid">
							<label class="rb-radio-card <?php echo ! $rb_is_custom_bacs ? 'is-selected' : ''; ?>">
								<input type="radio" name="bacs_source" value="wc_bacs" <?php checked( ! $rb_is_custom_bacs ); ?> />
								<span>
									<span class="rb-radio-title"><?php echo esc_html__( 'خواندن خودکار از ووکامرس (BACS)', 'resid-ban' ); ?></span>
									<span class="rb-radio-desc"><?php echo esc_html__( 'همگام با حساب‌های ثبت‌شده در پیکربندی پرداخت انتقال بانکی ووکامرس', 'resid-ban' ); ?></span>
								</span>
							</label>

							<label class="rb-radio-card <?php echo $rb_is_custom_bacs ? 'is-selected' : ''; ?>">
								<input type="radio" name="bacs_source" value="custom_override" <?php checked( $rb_is_custom_bacs ); ?> />
								<span>
									<span class="rb-radio-title"><?php echo esc_html__( 'تعریف دستی کارت و شبا (جایگزین)', 'resid-ban' ); ?></span>
									<span class="rb-radio-desc"><?php echo esc_html__( 'نمایش مشخصات کارت اختصاصی زیر به جای حساب‌های پیش‌فرض ووکامرس', 'resid-ban' ); ?></span>
								</span>
							</label>
						</div>
					</div>

					<!-- WC BACS Live Preview -->
					<div id="rb-wc-bacs-preview" class="rb-bacs-preview-box" <?php echo $rb_is_custom_bacs ? 'hidden' : ''; ?>>
						<div class="rb-field-head">
							<span class="rb-label"><?php echo esc_html__( 'حساب‌های خوانده‌شده از ووکامرس', 'resid-ban' ); ?></span>
							<?php
							$rb_wc_bacs_url = function_exists( 'admin_url' )
								? admin_url( 'admin.php?page=wc-settings&tab=checkout&section=bacs' )
								: '#';
							?>
							<a href="<?php echo esc_url( $rb_wc_bacs_url ); ?>" target="_blank" rel="noopener noreferrer">
								<?php echo esc_html__( 'مدیریت حساب‌های BACS در ووکامرس', 'resid-ban' ); ?>
							</a>
						</div>

						<?php if ( ! empty( $rb_bacs_preview_accounts ) ) : ?>
							<div class="rb-bacs-preview-list">
								<?php foreach ( $rb_bacs_preview_accounts as $rb_acc ) : ?>
									<?php
									$rb_acc_bank   = isset( $rb_acc['bank_name'] ) ? (string) $rb_acc['bank_name'] : '';
									$rb_acc_owner  = isset( $rb_acc['account_name'] ) ? (string) $rb_acc['account_name'] : '';
									$rb_acc_card   = isset( $rb_acc['card_formatted'] ) && '' !== $rb_acc['card_formatted']
										? (string) $rb_acc['card_formatted']
										: ( isset( $rb_acc['account_number'] ) ? (string) $rb_acc['account_number'] : '' );
									$rb_acc_iban   = isset( $rb_acc['iban'] ) ? (string) $rb_acc['iban'] : '';
									?>
									<div class="rb-bacs-preview-item">
										<span class="rb-bacs-preview-bank"><?php echo esc_html( '' !== $rb_acc_bank ? $rb_acc_bank : __( 'حساب بانکی', 'resid-ban' ) ); ?></span>
										<?php if ( '' !== $rb_acc_owner ) : ?>
											<span><?php echo esc_html( $rb_acc_owner ); ?></span>
										<?php endif; ?>
										<?php if ( '' !== $rb_acc_card ) : ?>
											<span class="rb-bacs-preview-code rb-num" dir="ltr"><?php echo esc_html( $rb_acc_card ); ?></span>
										<?php endif; ?>
										<?php if ( '' !== $rb_acc_iban ) : ?>
											<span class="rb-bacs-preview-code rb-num" dir="ltr"><?php echo esc_html( $rb_acc_iban ); ?></span>
										<?php endif; ?>
									</div>
								<?php endforeach; ?>
							</div>
						<?php else : ?>
							<p class="rb-help">
								<?php echo esc_html__( 'هنوز هیچ حساب بانکی در بخش پرداخت انتقال بانکی (BACS) ووکامرس ثبت نشده است. از لینک بالا یک حساب اضافه کنید یا گزینه تعریف دستی را انتخاب کنید.', 'resid-ban' ); ?>
							</p>
						<?php endif; ?>
					</div>

					<!-- Custom Override Fields -->
					<div id="rb-custom-bacs-fields" class="rb-bacs-preview-box" <?php echo ! $rb_is_custom_bacs ? 'hidden' : ''; ?>>
						<div class="rb-field-row">
							<div class="rb-field">
								<label for="rb-custom-bank-name" class="rb-label"><?php echo esc_html__( 'نام بانک', 'resid-ban' ); ?></label>
								<input type="text" id="rb-custom-bank-name" name="custom_bank_name" class="rb-input" value="<?php echo esc_attr( $rb_settings['custom_bank_name'] ); ?>" placeholder="<?php echo esc_attr__( 'مثال: بانک ملت', 'resid-ban' ); ?>" />
							</div>
							<div class="rb-field">
								<label for="rb-custom-account-name" class="rb-label"><?php echo esc_html__( 'نام صاحب حساب', 'resid-ban' ); ?></label>
								<input type="text" id="rb-custom-account-name" name="custom_account_name" class="rb-input" value="<?php echo esc_attr( $rb_settings['custom_account_name'] ); ?>" placeholder="<?php echo esc_attr__( 'نام کامل دارنده کارت', 'resid-ban' ); ?>" />
							</div>
						</div>

						<div class="rb-field-row">
							<div class="rb-field">
								<label for="rb-custom-card-number" class="rb-label"><?php echo esc_html__( 'شماره کارت ۱۶ رقمی', 'resid-ban' ); ?></label>
								<input type="text" id="rb-custom-card-number" name="custom_card_number" class="rb-input rb-input-ltr rb-num" dir="ltr" maxlength="25" value="<?php echo esc_attr( $rb_settings['custom_card_number'] ); ?>" placeholder="6104337800000000" />
							</div>
							<div class="rb-field">
								<label for="rb-custom-iban" class="rb-label"><?php echo esc_html__( 'شماره شبا (اختیاری)', 'resid-ban' ); ?></label>
								<input type="text" id="rb-custom-iban" name="custom_iban" class="rb-input rb-input-ltr rb-num" dir="ltr" maxlength="34" value="<?php echo esc_attr( $rb_settings['custom_iban'] ); ?>" placeholder="IR000000000000000000000000" />
							</div>
						</div>
					</div>

					<div class="rb-field-row">
						<div class="rb-field">
							<span class="rb-label"><?php echo esc_html__( 'فرمت‌های مجاز فیش', 'resid-ban' ); ?></span>
							<div class="rb-check-grid">
								<?php foreach ( $rb_mime_options as $rb_ext_key => $rb_ext_label ) : ?>
									<label class="rb-check-tile">
										<input
											type="checkbox"
											name="allowed_mimes[]"
											value="<?php echo esc_attr( $rb_ext_key ); ?>"
											<?php checked( in_array( $rb_ext_key, $rb_settings['allowed_mimes'], true ) ); ?>
										/>
										<span dir="ltr"><?php echo esc_html( $rb_ext_label ); ?></span>
									</label>
								<?php endforeach; ?>
							</div>
						</div>

						<div class="rb-field">
							<label for="rb-max-file-size" class="rb-label"><?php echo esc_html__( 'حداکثر حجم مجاز فایل (مگابایت)', 'resid-ban' ); ?></label>
							<input
								type="number"
								id="rb-max-file-size"
								name="max_file_size_mb"
								class="rb-input rb-input-sm rb-num"
								min="1"
								max="20"
								value="<?php echo esc_attr( (string) $rb_settings['max_file_size_mb'] ); ?>"
							/>
							<p class="rb-help"><?php echo esc_html__( 'بازه مجاز: ۱ تا ۲۰ مگابایت. تلگرام تصویر تا ۱۰ مگابایت را به صورت عکس و PDF تا ۲۰ مگابایت را به صورت فایل ارسال می‌کند.', 'resid-ban' ); ?></p>
						</div>
					</div>

					<div class="rb-field">
						<span class="rb-label"><?php echo esc_html__( 'وضعیت‌های مجاز برای بارگذاری فیش توسط مشتری', 'resid-ban' ); ?></span>
						<div class="rb-check-grid">
							<?php foreach ( $rb_order_statuses as $rb_slug => $rb_label ) : ?>
								<label class="rb-check-tile">
									<input
										type="checkbox"
										name="upload_allowed_statuses[]"
										value="<?php echo esc_attr( $rb_slug ); ?>"
										<?php checked( in_array( $rb_slug, $rb_settings['upload_allowed_statuses'], true ) ); ?>
									/>
									<span><?php echo esc_html( $rb_label ); ?></span>
								</label>
							<?php endforeach; ?>
						</div>
						<p class="rb-help"><?php echo esc_html__( 'برای امنیت مالی، در وضعیت‌های نهایی (مانند تکمیل‌شده یا در حال انجام) فرم آپلود قفل می‌شود.', 'resid-ban' ); ?></p>
					</div>

					<div class="rb-switch-row">
						<div class="rb-switch-copy">
							<label for="rb-show-column-badge" class="rb-label"><?php echo esc_html__( 'نمایش نشان «فیش ثبت شد» در جدول سفارش‌های پیشخوان', 'resid-ban' ); ?></label>
							<p class="rb-help"><?php echo esc_html__( 'سازگار با HPOS و جداول کلاسیک ووکامرس برای تشخیص سریع سفارش‌های دارای فیش.', 'resid-ban' ); ?></p>
						</div>
						<label class="rb-switch">
							<input type="checkbox" id="rb-show-column-badge" name="show_order_column_badge" value="1" <?php checked( $rb_settings['show_order_column_badge'] ); ?> />
							<span class="rb-switch-track" aria-hidden="true"></span>
							<span class="rb-switch-text" data-rb-switch-label="show_order_column_badge">
								<?php echo $rb_settings['show_order_column_badge'] ? esc_html__( 'فعال', 'resid-ban' ) : esc_html__( 'غیرفعال', 'resid-ban' ); ?>
							</span>
						</label>
					</div>

					<div class="rb-switch-row">
						<div class="rb-switch-copy">
							<label for="rb-show-pending-notice" class="rb-label"><?php echo esc_html__( 'هشدار پیشخوان برای فیش‌های در انتظار تایید', 'resid-ban' ); ?></label>
							<p class="rb-help"><?php echo esc_html__( 'نمایش تعداد سفارش‌های در انتظار بررسی که فیش واریزی آن‌ها ثبت شده است.', 'resid-ban' ); ?></p>
						</div>
						<label class="rb-switch">
							<input type="checkbox" id="rb-show-pending-notice" name="show_admin_pending_notice" value="1" <?php checked( $rb_settings['show_admin_pending_notice'] ); ?> />
							<span class="rb-switch-track" aria-hidden="true"></span>
							<span class="rb-switch-text" data-rb-switch-label="show_admin_pending_notice">
								<?php echo $rb_settings['show_admin_pending_notice'] ? esc_html__( 'فعال', 'resid-ban' ) : esc_html__( 'غیرفعال', 'resid-ban' ); ?>
							</span>
						</label>
					</div>
				</div>
			</div>
		</section>

		<!-- ================================================================
		     TAB 2: Messaging Channels & Diagnostics
		     ================================================================ -->
		<section
			id="rb-panel-channels"
			class="rb-tab-panel"
			role="tabpanel"
			aria-labelledby="rb-tab-channels"
			tabindex="0"
			hidden
		>
			<div class="rb-card">
				<div class="rb-card-header">
					<div>
						<h2 class="rb-card-title"><?php echo esc_html__( 'کانال‌های اطلاع‌رسانی و اتصال تلگرام', 'resid-ban' ); ?></h2>
						<p class="rb-card-desc"><?php echo esc_html__( 'پیکربندی ربات، شناسه‌های گیرنده، نحوه ارسال و سرور واسط بدون نیاز به دانش فنی', 'resid-ban' ); ?></p>
					</div>
				</div>

				<div class="rb-card-body">
					<div class="rb-switch-row">
						<div class="rb-switch-copy">
							<label for="rb-notifications-enabled" class="rb-label"><?php echo esc_html__( 'فعال‌سازی ارسال خودکار اعلان‌ها', 'resid-ban' ); ?></label>
							<p class="rb-help"><?php echo esc_html__( 'در صورت غیرفعال بودن، ارسال خودکار سفارش و فیش متوقف می‌شود اما ابزارهای تست همچنان قابل اجرا هستند.', 'resid-ban' ); ?></p>
						</div>
						<label class="rb-switch">
							<input type="checkbox" id="rb-notifications-enabled" name="notifications_enabled" value="1" <?php checked( $rb_settings['notifications_enabled'] ); ?> />
							<span class="rb-switch-track" aria-hidden="true"></span>
							<span class="rb-switch-text" data-rb-switch-label="notifications_enabled">
								<?php echo $rb_settings['notifications_enabled'] ? esc_html__( 'فعال', 'resid-ban' ) : esc_html__( 'غیرفعال', 'resid-ban' ); ?>
							</span>
						</label>
					</div>

					<!-- Channel Extension Cards -->
					<div class="rb-channels-grid" aria-label="<?php echo esc_attr__( 'پیام‌رسان‌های پشتیبانی‌شده', 'resid-ban' ); ?>">
						<div class="rb-channel-card is-active">
							<div class="rb-channel-head">
								<span class="rb-channel-name">
									<svg class="rb-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
										<line x1="22" y1="2" x2="11" y2="13"/>
										<polygon points="22 2 15 22 11 13 2 9 22 2"/>
									</svg>
									<span><?php echo esc_html__( 'تلگرام (Telegram)', 'resid-ban' ); ?></span>
								</span>
								<span class="rb-pill <?php echo $rb_telegram_configured ? 'rb-pill-success' : 'rb-pill-warning'; ?>">
									<?php echo $rb_telegram_configured ? esc_html__( 'پیکربندی‌شده', 'resid-ban' ) : esc_html__( 'نیازمند توکن و چت‌آیدی', 'resid-ban' ); ?>
								</span>
							</div>
							<p class="rb-channel-desc"><?php echo esc_html__( 'ارسال پیام HTML، تصویر فیش و فایل PDF به ربات، گروه یا کانال تلگرام با پشتیبانی از پروکسی Cloudflare.', 'resid-ban' ); ?></p>
						</div>

						<div class="rb-channel-card is-upcoming" aria-disabled="true">
							<div class="rb-channel-head">
								<span class="rb-channel-name">
									<svg class="rb-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
										<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
									</svg>
									<span><?php echo esc_html__( 'روبیکا (Rubika)', 'resid-ban' ); ?></span>
								</span>
								<span class="rb-pill"><?php echo esc_html__( 'به‌زودی', 'resid-ban' ); ?></span>
							</div>
							<p class="rb-channel-desc"><?php echo esc_html__( 'ساختار ماژولار کانال آماده افزودن اتصال رسمی ربات روبیکا در نسخه‌های بعدی است.', 'resid-ban' ); ?></p>
						</div>

						<div class="rb-channel-card is-upcoming" aria-disabled="true">
							<div class="rb-channel-head">
								<span class="rb-channel-name">
									<svg class="rb-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
										<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
									</svg>
									<span><?php echo esc_html__( 'بله (Bale)', 'resid-ban' ); ?></span>
								</span>
								<span class="rb-pill"><?php echo esc_html__( 'به‌زودی', 'resid-ban' ); ?></span>
							</div>
							<p class="rb-channel-desc"><?php echo esc_html__( 'اتصال مستقیم بازوی پیام‌رسان بله از طریق رابط یکپارچه Channel_Interface.', 'resid-ban' ); ?></p>
						</div>
					</div>

					<input type="hidden" name="active_channel" value="telegram" />

					<!-- Telegram Token & Chat IDs -->
					<div class="rb-field">
						<div class="rb-field-head">
							<label for="rb-telegram-bot-token" class="rb-label"><?php echo esc_html__( 'توکن ربات تلگرام (Bot Token)', 'resid-ban' ); ?></label>
							<?php if ( $rb_settings['has_telegram_bot_token'] ) : ?>
								<span id="rb-token-saved-badge" class="rb-pill rb-pill-success">
									<?php echo esc_html__( 'توکن ذخیره شده است', 'resid-ban' ); ?>
								</span>
							<?php endif; ?>
						</div>

						<div class="rb-input-group">
							<input
								type="password"
								id="rb-telegram-bot-token"
								name="telegram_bot_token"
								class="rb-input rb-input-ltr rb-num"
								dir="ltr"
								autocomplete="off"
								spellcheck="false"
								value="<?php echo esc_attr( $rb_settings['telegram_bot_token_masked'] ); ?>"
								placeholder="123456789:AAHxxxxxxxxxxxxxxxxxxxxxxxxxxxxx"
							/>
							<button
								type="button"
								id="rb-toggle-token-vis"
								class="rb-btn"
								aria-label="<?php echo esc_attr__( 'نمایش یا مخفی کردن توکن ربات', 'resid-ban' ); ?>"
								aria-pressed="false"
							>
								<svg class="rb-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
									<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
									<circle cx="12" cy="12" r="3"/>
								</svg>
								<span><?php echo esc_html__( 'نمایش', 'resid-ban' ); ?></span>
							</button>
							<?php if ( $rb_settings['has_telegram_bot_token'] ) : ?>
								<button type="button" id="rb-btn-clear-token" class="rb-btn rb-btn-danger-outline">
									<?php echo esc_html__( 'حذف توکن', 'resid-ban' ); ?>
								</button>
							<?php endif; ?>
						</div>
						<p class="rb-help"><?php echo esc_html__( 'برای حفظ امنیت، توکن ذخیره‌شده به صورت ماسک‌شده نمایش داده می‌شود و در صورت تغییر ندادن، همان توکن قبلی حفظ خواهد شد.', 'resid-ban' ); ?></p>
					</div>

					<div class="rb-field">
						<label for="rb-telegram-chat-ids" class="rb-label"><?php echo esc_html__( 'شناسه‌های چت گیرنده (Chat IDs)', 'resid-ban' ); ?></label>
						<textarea
							id="rb-telegram-chat-ids"
							name="telegram_chat_ids"
							class="rb-textarea rb-input-ltr rb-num"
							dir="ltr"
							rows="3"
							placeholder="123456789, -1001234567890, @channel_username"
						><?php echo esc_textarea( $rb_settings['telegram_chat_ids'] ); ?></textarea>
						<p class="rb-help"><?php echo esc_html__( 'یک یا چند شناسه عددی، شناسه گروه/کانال (-100...) یا نام کاربری (@username) را با ویرگول یا خط جدید جدا کنید.', 'resid-ban' ); ?></p>
					</div>

					<!-- Delivery Mode -->
					<div class="rb-field">
						<span class="rb-label"><?php echo esc_html__( 'حالت صف و زمان‌بندی ارسال', 'resid-ban' ); ?></span>
						<div class="rb-radio-grid">
							<label class="rb-radio-card <?php echo $rb_is_async ? 'is-selected' : ''; ?>">
								<input type="radio" name="delivery_mode" value="async" <?php checked( $rb_is_async ); ?> />
								<span>
									<span class="rb-radio-title"><?php echo esc_html__( 'صف پس‌زمینه Action Scheduler (پیشنهادی)', 'resid-ban' ); ?></span>
									<span class="rb-radio-desc"><?php echo esc_html__( 'بدون کند کردن صفحه پرداخت یا پیشخوان؛ ارسال در پس‌زمینه با قابلیت تلاش مجدد.', 'resid-ban' ); ?></span>
								</span>
							</label>

							<label class="rb-radio-card <?php echo ! $rb_is_async ? 'is-selected' : ''; ?>">
								<input type="radio" name="delivery_mode" value="sync_fallback" <?php checked( ! $rb_is_async ); ?> />
								<span>
									<span class="rb-radio-title"><?php echo esc_html__( 'ارسال فوری (۶ ثانیه) + تلاش مجدد در صف', 'resid-ban' ); ?></span>
									<span class="rb-radio-desc"><?php echo esc_html__( 'مناسب سایت‌هایی که WP-Cron غیرفعال است؛ در صورت خطای شبکه به صورت خودکار به صف منتقل می‌شود.', 'resid-ban' ); ?></span>
								</span>
							</label>
						</div>
					</div>

					<!-- Cloudflare Worker Proxy -->
					<div class="rb-field">
						<label for="rb-telegram-proxy-url" class="rb-label"><?php echo esc_html__( 'آدرس سرور واسط Cloudflare Worker (اختیاری)', 'resid-ban' ); ?></label>
						<input
							type="url"
							id="rb-telegram-proxy-url"
							name="telegram_proxy_url"
							class="rb-input rb-input-ltr"
							dir="ltr"
							value="<?php echo esc_attr( $rb_settings['telegram_proxy_url'] ); ?>"
							placeholder="https://tg-relay.example.workers.dev"
						/>
						<div id="rb-proxy-error" class="rb-field-error" role="alert" hidden></div>
						<p class="rb-help"><?php echo esc_html__( 'اگر سرور هاست در ایران قرار دارد و دسترسی مستقیم به api.telegram.org مسدود است، نشانی HTTPS ورکر کلودفلر خود را بدون / انتهایی وارد کنید.', 'resid-ban' ); ?></p>
					</div>

					<details class="rb-details">
						<summary class="rb-details-summary">
							<span><?php echo esc_html__( 'راهنمای ساخت سریع سرور واسط امن (کد ۱۰ خطی Cloudflare Worker)', 'resid-ban' ); ?></span>
							<svg class="rb-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
								<polyline points="6 9 12 15 18 9"/>
							</svg>
						</summary>
						<div class="rb-details-body">
							<p class="rb-help"><?php echo esc_html__( 'این کد فقط مسیرهای معتبر /bot<token>/<method> را عبور می‌دهد و ارسال فایل فیش (multipart) را بدون تغییر منتقل می‌کند.', 'resid-ban' ); ?></p>
							<div class="rb-code-toolbar">
								<span class="rb-help"><?php echo esc_html__( 'فایل worker.js در Cloudflare Workers:', 'resid-ban' ); ?></span>
								<button type="button" id="rb-btn-copy-worker" class="rb-btn rb-btn-sm">
									<span id="rb-copy-worker-label"><?php echo esc_html__( 'کپی کد Worker', 'resid-ban' ); ?></span>
								</button>
							</div>
							<pre id="rb-worker-code" class="rb-code-block" dir="ltr"><?php echo esc_html( $rb_worker_code ); ?></pre>
						</div>
					</details>

					<!-- Diagnostic Bar -->
					<div class="rb-diag-bar" aria-label="<?php echo esc_attr__( 'ابزارهای تست و عیب‌یابی فوری', 'resid-ban' ); ?>">
						<div class="rb-diag-actions">
							<button type="button" id="rb-btn-test-conn" class="rb-btn">
								<svg class="rb-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
									<path d="M5 12.55a11 11 0 0 1 14.08 0"/>
									<path d="M1.42 9a16 16 0 0 1 21.16 0"/>
									<path d="M8.53 16.11a6 6 0 0 1 6.95 0"/>
									<circle cx="12" cy="20" r="1"/>
								</svg>
								<span><?php echo esc_html__( 'تست اتصال (getMe)', 'resid-ban' ); ?></span>
							</button>

							<button type="button" id="rb-btn-get-updates" class="rb-btn">
								<svg class="rb-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
									<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
									<line x1="9" y1="10" x2="15" y2="10"/>
									<line x1="12" y1="7" x2="12" y2="13"/>
								</svg>
								<span><?php echo esc_html__( 'دریافت خودکار Chat ID', 'resid-ban' ); ?></span>
							</button>

							<button type="button" id="rb-btn-send-test" class="rb-btn rb-btn-outline-accent">
								<svg class="rb-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
									<line x1="22" y1="2" x2="11" y2="13"/>
									<polygon points="22 2 15 22 11 13 2 9 22 2"/>
								</svg>
								<span><?php echo esc_html__( 'ارسال پیام تستی', 'resid-ban' ); ?></span>
							</button>
						</div>

						<div id="rb-diag-output" class="rb-diag-output" hidden aria-live="polite"></div>
					</div>
				</div>
			</div>
		</section>

		<!-- ================================================================
		     TAB 3: Templates & Events + Sticky Live Telegram Preview
		     ================================================================ -->
		<section
			id="rb-panel-templates"
			class="rb-tab-panel"
			role="tabpanel"
			aria-labelledby="rb-tab-templates"
			tabindex="0"
			hidden
		>
			<div class="rb-grid-2">
				<div class="rb-col-stack">
					<div class="rb-card">
						<div class="rb-card-header">
							<div>
								<h2 class="rb-card-title"><?php echo esc_html__( 'رویدادهای ارسال و قالب پیام', 'resid-ban' ); ?></h2>
								<p class="rb-card-desc"><?php echo esc_html__( 'انتخاب وضعیت‌های سفارش، اعلان آپلود فیش و شخصی‌سازی متن HTML تلگرام', 'resid-ban' ); ?></p>
							</div>
							<button type="button" id="rb-btn-reset-template" class="rb-btn rb-btn-sm">
								<?php echo esc_html__( 'بازگردانی قالب پیش‌فرض', 'resid-ban' ); ?>
							</button>
						</div>

						<div class="rb-card-body">
							<div class="rb-field">
								<span class="rb-label"><?php echo esc_html__( 'وضعیت‌های سفارش محرک ارسال پیام', 'resid-ban' ); ?></span>
								<div class="rb-check-grid">
									<?php foreach ( $rb_order_statuses as $rb_slug => $rb_label ) : ?>
										<label class="rb-check-tile">
											<input
												type="checkbox"
												name="trigger_statuses[]"
												value="<?php echo esc_attr( $rb_slug ); ?>"
												<?php checked( in_array( $rb_slug, $rb_settings['trigger_statuses'], true ) ); ?>
											/>
											<span><?php echo esc_html( $rb_label ); ?></span>
										</label>
									<?php endforeach; ?>
								</div>
							</div>

							<div class="rb-switch-row">
								<div class="rb-switch-copy">
									<label for="rb-notify-on-receipt" class="rb-label"><?php echo esc_html__( 'ارسال اعلان هنگام ثبت فیش بانکی توسط مشتری', 'resid-ban' ); ?></label>
									<p class="rb-help"><?php echo esc_html__( 'حتی اگر قبلاً اعلان تغییر وضعیت سفارش ارسال شده باشد، با آپلود فیش پیام مجزا ارسال می‌شود.', 'resid-ban' ); ?></p>
								</div>
								<label class="rb-switch">
									<input type="checkbox" id="rb-notify-on-receipt" name="notify_on_receipt_upload" value="1" <?php checked( $rb_settings['notify_on_receipt_upload'] ); ?> />
									<span class="rb-switch-track" aria-hidden="true"></span>
									<span class="rb-switch-text" data-rb-switch-label="notify_on_receipt_upload">
										<?php echo $rb_settings['notify_on_receipt_upload'] ? esc_html__( 'فعال', 'resid-ban' ) : esc_html__( 'غیرفعال', 'resid-ban' ); ?>
									</span>
								</label>
							</div>

							<div class="rb-switch-row">
								<div class="rb-switch-copy">
									<label for="rb-send-receipt-media" class="rb-label"><?php echo esc_html__( 'ارسال خودکار عکس یا فایل PDF فیش همراه پیام', 'resid-ban' ); ?></label>
									<p class="rb-help"><?php echo esc_html__( 'از طریق متد sendPhoto یا sendDocument تلگرام ارسال می‌شود و در صورت حجم بالا به پیام متنی با لینک فیش بازمی‌گردد.', 'resid-ban' ); ?></p>
								</div>
								<label class="rb-switch">
									<input type="checkbox" id="rb-send-receipt-media" name="send_receipt_media" value="1" <?php checked( $rb_settings['send_receipt_media'] ); ?> />
									<span class="rb-switch-track" aria-hidden="true"></span>
									<span class="rb-switch-text" data-rb-switch-label="send_receipt_media">
										<?php echo $rb_settings['send_receipt_media'] ? esc_html__( 'فعال', 'resid-ban' ) : esc_html__( 'غیرفعال', 'resid-ban' ); ?>
									</span>
								</label>
							</div>

							<div class="rb-field">
								<span class="rb-label"><?php echo esc_html__( 'متغیرهای قابل درج در متن (با کلیک در محل نشانگر درج می‌شوند)', 'resid-ban' ); ?></span>
								<div class="rb-tag-chips">
									<?php foreach ( $rb_template_tags as $rb_t_item ) : ?>
										<button
											type="button"
											class="rb-tag-chip"
											data-rb-tag="<?php echo esc_attr( $rb_t_item['tag'] ); ?>"
										>
											<code dir="ltr"><?php echo esc_html( $rb_t_item['tag'] ); ?></code>
											<span><?php echo esc_html( $rb_t_item['label'] ); ?></span>
										</button>
									<?php endforeach; ?>
								</div>
							</div>

							<div class="rb-field">
								<label for="rb-message-template" class="rb-label"><?php echo esc_html__( 'متن قالب پیام (HTML تلگرام)', 'resid-ban' ); ?></label>
								<textarea
									id="rb-message-template"
									name="message_template"
									class="rb-textarea"
									rows="11"
								><?php echo esc_textarea( $rb_settings['message_template'] ); ?></textarea>
								<p class="rb-help"><?php echo esc_html__( 'تگ‌های مجاز تلگرام: <b>، <i>، <u>، <s>، <code>، <pre> و <a href="...">.', 'resid-ban' ); ?></p>
							</div>
						</div>
					</div>
				</div>

				<!-- Sticky Live Telegram Preview -->
				<aside class="rb-card rb-card-sticky" aria-label="<?php echo esc_attr__( 'پیش‌نمایش زنده پیام تلگرام', 'resid-ban' ); ?>">
					<div class="rb-card-header">
						<h2 class="rb-card-title"><?php echo esc_html__( 'پیش‌نمایش زنده در تلگرام', 'resid-ban' ); ?></h2>
						<span class="rb-pill rb-pill-accent"><?php echo esc_html__( 'داده نمونه', 'resid-ban' ); ?></span>
					</div>

					<div class="rb-preview-canvas">
						<div class="rb-tg-bubble">
							<div id="rb-preview-media-mock" class="rb-tg-media-mock" <?php echo ! $rb_settings['send_receipt_media'] ? 'hidden' : ''; ?>>
								<svg class="rb-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
									<rect x="3" y="3" width="18" height="18" rx="2"/>
									<circle cx="8.5" cy="8.5" r="1.5"/>
									<polyline points="21 15 16 10 5 21"/>
								</svg>
								<span><?php echo esc_html__( 'پیوست فیش واریزی (sendPhoto / sendDocument)', 'resid-ban' ); ?></span>
							</div>

							<div id="rb-live-preview" class="rb-tg-preview-body"></div>
							<span class="rb-tg-preview-time rb-num">12:30</span>
						</div>
					</div>
				</aside>
			</div>
		</section>

		<!-- ================================================================
		     TAB 4: Recent Delivery Logs
		     ================================================================ -->
		<section
			id="rb-panel-logs"
			class="rb-tab-panel"
			role="tabpanel"
			aria-labelledby="rb-tab-logs"
			tabindex="0"
			hidden
		>
			<div class="rb-card">
				<div class="rb-card-header">
					<div>
						<h2 class="rb-card-title"><?php echo esc_html__( 'گزارش ارسال‌های اخیر', 'resid-ban' ); ?></h2>
						<p class="rb-card-desc"><?php echo esc_html__( 'نگهداری ۲۰ رویداد آخر ارسال وضعیت سفارش و فیش واریزی همراه با وضعیت و تاخیر سرور', 'resid-ban' ); ?></p>
					</div>

					<div class="rb-logs-toolbar">
						<button type="button" id="rb-btn-clear-logs" class="rb-btn rb-btn-danger-outline" <?php echo empty( $rb_logs ) ? 'hidden' : ''; ?>>
							<?php echo esc_html__( 'پاک‌سازی گزارش‌ها', 'resid-ban' ); ?>
						</button>

						<div id="rb-clear-confirm" class="rb-clear-confirm" hidden>
							<span><?php echo esc_html__( 'تمام ۲۰ ردیف گزارش حذف شود؟', 'resid-ban' ); ?></span>
							<button type="button" id="rb-btn-confirm-clear" class="rb-btn rb-btn-sm rb-btn-danger-solid">
								<?php echo esc_html__( 'تایید حذف', 'resid-ban' ); ?>
							</button>
							<button type="button" id="rb-btn-cancel-clear" class="rb-btn rb-btn-sm">
								<?php echo esc_html__( 'انصراف', 'resid-ban' ); ?>
							</button>
						</div>
					</div>
				</div>

				<div id="rb-logs-container" class="rb-table-wrap">
					<?php if ( empty( $rb_logs ) ) : ?>
						<div class="rb-empty-state">
							<svg class="rb-icon" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
								<circle cx="12" cy="12" r="9"/>
								<line x1="12" y1="8" x2="12" y2="12"/>
								<line x1="12" y1="16" x2="12.01" y2="16"/>
							</svg>
							<p class="rb-empty-state-title"><?php echo esc_html__( 'هنوز اعلانی ثبت نشده است', 'resid-ban' ); ?></p>
							<p class="rb-help"><?php echo esc_html__( 'پس از اولین تست ارسال یا تغییر وضعیت سفارش و ثبت فیش، جزئیات پاسخ سرور در اینجا نمایش داده می‌شود.', 'resid-ban' ); ?></p>
						</div>
					<?php else : ?>
						<table class="rb-logs-table">
							<thead>
								<tr>
									<th><?php echo esc_html__( 'زمان', 'resid-ban' ); ?></th>
									<th><?php echo esc_html__( 'سفارش', 'resid-ban' ); ?></th>
									<th><?php echo esc_html__( 'رویداد', 'resid-ban' ); ?></th>
									<th><?php echo esc_html__( 'کانال / نوع', 'resid-ban' ); ?></th>
									<th><?php echo esc_html__( 'گیرنده', 'resid-ban' ); ?></th>
									<th><?php echo esc_html__( 'وضعیت', 'resid-ban' ); ?></th>
									<th><?php echo esc_html__( 'تاخیر / جزئیات', 'resid-ban' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $rb_logs as $rb_log ) : ?>
									<?php
									if ( ! is_array( $rb_log ) ) {
										continue;
									}
									$rb_l_time    = isset( $rb_log['timestamp'] ) ? (string) $rb_log['timestamp'] : ( isset( $rb_log['time'] ) ? (string) $rb_log['time'] : '—' );
									$rb_l_order   = isset( $rb_log['order_id'] ) ? (int) $rb_log['order_id'] : 0;
									$rb_l_onum    = isset( $rb_log['order_number'] ) && '' !== $rb_log['order_number'] ? (string) $rb_log['order_number'] : (string) $rb_l_order;
									$rb_l_event   = isset( $rb_log['event_label'] ) && '' !== $rb_log['event_label']
										? (string) $rb_log['event_label']
										: ( isset( $rb_log['event'] ) ? (string) $rb_log['event'] : ( isset( $rb_log['status'] ) ? (string) $rb_log['status'] : '—' ) );
									$rb_l_chan    = isset( $rb_log['channel'] ) ? (string) $rb_log['channel'] : 'telegram';
									$rb_l_media   = isset( $rb_log['media_mode'] ) ? (string) $rb_log['media_mode'] : 'text';
									$rb_l_target  = isset( $rb_log['target'] ) ? (string) $rb_log['target'] : '—';
									$rb_l_ok      = ! empty( $rb_log['ok'] );
									$rb_l_latency = isset( $rb_log['latency_ms'] ) ? (int) $rb_log['latency_ms'] : 0;
									$rb_l_err     = isset( $rb_log['error'] ) ? (string) $rb_log['error'] : '';
									?>
									<tr>
										<td data-label="<?php echo esc_attr__( 'زمان', 'resid-ban' ); ?>" class="rb-num" dir="ltr"><?php echo esc_html( $rb_l_time ); ?></td>
										<td data-label="<?php echo esc_attr__( 'سفارش', 'resid-ban' ); ?>" class="rb-num">
											<?php echo $rb_l_order > 0 ? esc_html( '#' . $rb_l_onum ) : esc_html__( 'تست', 'resid-ban' ); ?>
										</td>
										<td data-label="<?php echo esc_attr__( 'رویداد', 'resid-ban' ); ?>"><?php echo esc_html( $rb_l_event ); ?></td>
										<td data-label="<?php echo esc_attr__( 'کانال / نوع', 'resid-ban' ); ?>" dir="ltr"><?php echo esc_html( $rb_l_chan . ' / ' . $rb_l_media ); ?></td>
										<td data-label="<?php echo esc_attr__( 'گیرنده', 'resid-ban' ); ?>" class="rb-num" dir="ltr"><?php echo esc_html( $rb_l_target ); ?></td>
										<td data-label="<?php echo esc_attr__( 'وضعیت', 'resid-ban' ); ?>">
											<span class="rb-pill <?php echo $rb_l_ok ? 'rb-pill-success' : 'rb-pill-danger'; ?>">
												<?php echo $rb_l_ok ? esc_html__( 'موفق', 'resid-ban' ) : esc_html__( 'ناموفق', 'resid-ban' ); ?>
											</span>
										</td>
										<td data-label="<?php echo esc_attr__( 'تاخیر / جزئیات', 'resid-ban' ); ?>" class="rb-num">
											<?php
											echo '' !== $rb_l_err
												? esc_html( $rb_l_err )
												: esc_html( sprintf( /* translators: %d: latency in ms */ __( '%d میلی‌ثانیه', 'resid-ban' ), $rb_l_latency ) );
											?>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>
			</div>
		</section>

		<!-- Sticky Bottom Save Bar (Single Primary CTA) -->
		<footer class="rb-save-bar">
			<div class="rb-save-meta">
				<span id="rb-dirty-indicator" class="rb-dirty-badge" hidden>
					<?php echo esc_html__( 'تغییرات ذخیره نشده دارید', 'resid-ban' ); ?>
				</span>
				<div id="rb-toast" class="rb-toast" role="status" aria-live="polite" hidden></div>
			</div>

			<button type="submit" id="rb-btn-save" class="rb-btn rb-btn-primary">
				<span class="rb-spinner" hidden aria-hidden="true"></span>
				<svg class="rb-icon rb-icon-save" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
					<path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/>
					<polyline points="17 21 17 13 7 13 7 21"/>
					<polyline points="7 3 7 8 15 8"/>
				</svg>
				<span id="rb-save-label"><?php echo esc_html__( 'ذخیره تنظیمات', 'resid-ban' ); ?></span>
			</button>
		</footer>
	</form>
</div>
