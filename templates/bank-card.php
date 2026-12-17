<?php defined( 'ABSPATH' ) || exit;
/**
 * Customer BACS modern bank card and payment receipt upload template.
 *
 * @package SirAmirTey\ResidBan
 * @var array $card_data Card, receipt, and permission context passed from Receipt_Handler.
 */

$rb_card = ( isset( $card_data ) && is_array( $card_data ) ) ? $card_data : array();

$rb_order_id        = isset( $rb_card['order_id'] ) ? (int) $rb_card['order_id'] : 0;
$rb_order_key       = isset( $rb_card['order_key'] ) ? (string) $rb_card['order_key'] : '';
$rb_status_label    = isset( $rb_card['status_label'] ) ? (string) $rb_card['status_label'] : '';
$rb_total_formatted = isset( $rb_card['total_formatted'] ) ? (string) $rb_card['total_formatted'] : '';
$rb_accounts        = ( isset( $rb_card['accounts'] ) && is_array( $rb_card['accounts'] ) ) ? $rb_card['accounts'] : array();
$rb_receipt         = ( isset( $rb_card['receipt'] ) && is_array( $rb_card['receipt'] ) && ! empty( $rb_card['receipt']['attachment_id'] ) )
	? $rb_card['receipt']
	: null;
$rb_can_upload      = ! empty( $rb_card['can_upload'] );
$rb_allowed_mimes   = ( isset( $rb_card['allowed_mimes'] ) && is_array( $rb_card['allowed_mimes'] ) && ! empty( $rb_card['allowed_mimes'] ) )
	? array_values( $rb_card['allowed_mimes'] )
	: array( 'jpg', 'png', 'webp', 'pdf' );
$rb_max_size_mb     = isset( $rb_card['max_size_mb'] ) ? max( 1, (int) $rb_card['max_size_mb'] ) : 5;
$rb_nonce           = isset( $rb_card['nonce'] ) ? (string) $rb_card['nonce'] : '';
$rb_notices         = ( isset( $rb_card['notices'] ) && is_array( $rb_card['notices'] ) ) ? $rb_card['notices'] : array();

$rb_accept_map = array(
	'jpg'  => '.jpg,.jpeg,image/jpeg',
	'png'  => '.png,image/png',
	'webp' => '.webp,image/webp',
	'pdf'  => '.pdf,application/pdf',
);
$rb_accept_tokens = array();
$rb_ext_labels    = array();
foreach ( $rb_allowed_mimes as $rb_ext ) {
	$rb_clean_ext = strtolower( (string) $rb_ext );
	if ( isset( $rb_accept_map[ $rb_clean_ext ] ) ) {
		$rb_accept_tokens[] = $rb_accept_map[ $rb_clean_ext ];
		$rb_ext_labels[]    = strtoupper( 'jpg' === $rb_clean_ext ? 'JPG/JPEG' : $rb_clean_ext );
	}
}
$rb_accept_attr = implode( ',', $rb_accept_tokens );
$rb_mimes_label = implode( '، ', $rb_ext_labels );

$rb_config_json = wp_json_encode(
	array(
		'allowedMimes' => $rb_allowed_mimes,
		'maxSizeMb'    => $rb_max_size_mb,
		'i18n'         => array(
			'copied'      => __( 'کپی شد!', 'resid-ban' ),
			'copy'        => __( 'کپی', 'resid-ban' ),
			'badType'     => sprintf(
				/* translators: %s: allowed file extensions */
				__( 'فرمت فایل مجاز نیست. فرمت‌های مجاز: %s', 'resid-ban' ),
				$rb_mimes_label
			),
			'tooLarge'    => sprintf(
				/* translators: %d: maximum file size in MB */
				__( 'حجم فایل نباید بیشتر از %d مگابایت باشد.', 'resid-ban' ),
				$rb_max_size_mb
			),
			'missingFile' => __( 'ابتدا تصویر یا فایل PDF فیش پرداخت را انتخاب کنید.', 'resid-ban' ),
			'uploading'   => __( 'در حال ارسال فیش...', 'resid-ban' ),
		),
	)
);
?>
<section
	id="resid-ban-payment-card"
	class="rb-card-wrap"
	dir="rtl"
	aria-label="<?php echo esc_attr__( 'اطلاعات کارت‌به‌کارت و ارسال فیش پرداخت', 'resid-ban' ); ?>"
	data-rb-config="<?php echo esc_attr( is_string( $rb_config_json ) ? $rb_config_json : '{}' ); ?>"
>
	<header class="rb-fe-header">
		<div>
			<h2 class="rb-fe-title"><?php echo esc_html__( 'پرداخت کارت‌به‌کارت و ثبت فیش واریزی', 'resid-ban' ); ?></h2>
			<p class="rb-fe-subtitle rb-num">
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: order ID, 2: status label */
						__( 'سفارش #%1$d%2$s', 'resid-ban' ),
						$rb_order_id,
						'' !== $rb_status_label ? ' · ' . $rb_status_label : ''
					)
				);
				?>
			</p>
		</div>

		<?php if ( '' !== $rb_total_formatted ) : ?>
			<div class="rb-total-pill rb-num">
				<span><?php echo esc_html__( 'مبلغ قابل پرداخت:', 'resid-ban' ); ?></span>
				<span><?php echo wp_kses_post( $rb_total_formatted ); ?></span>
			</div>
		<?php endif; ?>
	</header>

	<div id="rb-fe-notices" class="rb-fe-notices" role="status" aria-live="polite" <?php echo empty( $rb_notices ) ? 'hidden' : ''; ?>>
		<?php if ( ! empty( $rb_notices ) ) : ?>
			<?php foreach ( $rb_notices as $rb_notice ) : ?>
				<?php
				if ( ! is_array( $rb_notice ) ) {
					continue;
				}
				$rb_n_type = isset( $rb_notice['type'] ) ? (string) $rb_notice['type'] : 'success';
				$rb_n_msg  = isset( $rb_notice['message'] ) ? (string) $rb_notice['message'] : '';
				if ( '' === $rb_n_msg ) {
					continue;
				}
				$rb_n_cls = 'error' === $rb_n_type || 'danger' === $rb_n_type
					? 'rb-fe-notice-danger'
					: ( 'warning' === $rb_n_type ? 'rb-fe-notice-warning' : 'rb-fe-notice-success' );
				?>
				<div class="rb-fe-notice <?php echo esc_attr( $rb_n_cls ); ?>">
					<svg class="rb-fe-notice-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<?php if ( 'rb-fe-notice-danger' === $rb_n_cls || 'rb-fe-notice-warning' === $rb_n_cls ) : ?>
							<circle cx="12" cy="12" r="9"/>
							<line x1="12" y1="8" x2="12" y2="12"/>
							<line x1="12" y1="16" x2="12.01" y2="16"/>
						<?php else : ?>
							<circle cx="12" cy="12" r="9"/>
							<polyline points="8.5 12.5 11 15 15.5 9.5"/>
						<?php endif; ?>
					</svg>
					<span><?php echo esc_html( $rb_n_msg ); ?></span>
				</div>
			<?php endforeach; ?>
		<?php endif; ?>
	</div>

	<?php if ( ! empty( $rb_accounts ) ) : ?>
		<div class="rb-accounts-grid">
			<?php foreach ( $rb_accounts as $rb_acc ) : ?>
				<?php
				if ( ! is_array( $rb_acc ) ) {
					continue;
				}
				$rb_bank_name      = isset( $rb_acc['bank_name'] ) ? trim( (string) $rb_acc['bank_name'] ) : '';
				$rb_account_name   = isset( $rb_acc['account_name'] ) ? trim( (string) $rb_acc['account_name'] ) : '';
				$rb_card_raw       = isset( $rb_acc['card_number'] ) && '' !== trim( (string) $rb_acc['card_number'] )
					? trim( (string) $rb_acc['card_number'] )
					: ( isset( $rb_acc['account_number'] ) ? trim( (string) $rb_acc['account_number'] ) : '' );
				$rb_card_formatted = isset( $rb_acc['card_formatted'] ) && '' !== trim( (string) $rb_acc['card_formatted'] )
					? trim( (string) $rb_acc['card_formatted'] )
					: $rb_card_raw;
				$rb_iban           = isset( $rb_acc['iban'] ) ? trim( (string) $rb_acc['iban'] ) : '';
				?>
				<article class="rb-bank-card">
					<div class="rb-bank-card-top">
						<span class="rb-bank-name">
							<?php echo esc_html( '' !== $rb_bank_name ? $rb_bank_name : __( 'کارت بانکی مقصد', 'resid-ban' ) ); ?>
						</span>
						<svg class="rb-bank-chip" viewBox="0 0 36 26" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
							<rect x="1.5" y="1.5" width="33" height="23" rx="4"/>
							<line x1="12" y1="1.5" x2="12" y2="24.5"/>
							<line x1="24" y1="1.5" x2="24" y2="24.5"/>
							<line x1="1.5" y1="9" x2="12" y2="9"/>
							<line x1="1.5" y1="17" x2="12" y2="17"/>
							<line x1="24" y1="9" x2="34.5" y2="9"/>
							<line x1="24" y1="17" x2="34.5" y2="17"/>
						</svg>
					</div>

					<?php if ( '' !== $rb_card_raw ) : ?>
						<div class="rb-card-number-row">
							<span class="rb-card-number rb-num" dir="ltr"><?php echo esc_html( $rb_card_formatted ); ?></span>
							<button
								type="button"
								class="rb-copy-btn"
								data-rb-copy="<?php echo esc_attr( $rb_card_raw ); ?>"
								aria-label="<?php echo esc_attr__( 'کپی شماره کارت', 'resid-ban' ); ?>"
							>
								<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
									<rect x="9" y="9" width="13" height="13" rx="2"/>
									<path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>
								</svg>
								<span class="rb-copy-label"><?php echo esc_html__( 'کپی', 'resid-ban' ); ?></span>
							</button>
						</div>
					<?php endif; ?>

					<div class="rb-card-meta">
						<?php if ( '' !== $rb_account_name ) : ?>
							<div class="rb-card-holder">
								<span class="rb-card-meta-label"><?php echo esc_html__( 'به نام:', 'resid-ban' ); ?></span>
								<span class="rb-card-meta-value"><?php echo esc_html( $rb_account_name ); ?></span>
							</div>
						<?php endif; ?>

						<?php if ( '' !== $rb_iban ) : ?>
							<div class="rb-iban-row">
								<span class="rb-card-meta-label"><?php echo esc_html__( 'شماره شبا:', 'resid-ban' ); ?></span>
								<div class="rb-iban-value-wrap">
									<span class="rb-iban-code rb-num" dir="ltr"><?php echo esc_html( $rb_iban ); ?></span>
									<button
										type="button"
										class="rb-copy-btn"
										data-rb-copy="<?php echo esc_attr( $rb_iban ); ?>"
										aria-label="<?php echo esc_attr__( 'کپی شماره شبا', 'resid-ban' ); ?>"
									>
										<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
											<rect x="9" y="9" width="13" height="13" rx="2"/>
											<path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>
										</svg>
										<span class="rb-copy-label"><?php echo esc_html__( 'کپی', 'resid-ban' ); ?></span>
									</button>
								</div>
							</div>
						<?php endif; ?>
					</div>
				</article>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

	<div class="rb-receipt-card">
		<div class="rb-receipt-head">
			<h3 class="rb-receipt-title"><?php echo esc_html__( 'ثبت تصویر یا فایل فیش واریزی', 'resid-ban' ); ?></h3>
			<span id="rb-receipt-status-badge" class="rb-status-badge <?php echo $rb_receipt ? 'rb-status-badge-success' : ''; ?>">
				<?php if ( $rb_receipt ) : ?>
					<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<polyline points="20 6 9 17 4 12"/>
					</svg>
					<span><?php echo esc_html__( 'فیش ثبت شده است', 'resid-ban' ); ?></span>
				<?php else : ?>
					<span><?php echo esc_html__( 'در انتظار ارسال فیش', 'resid-ban' ); ?></span>
				<?php endif; ?>
			</span>
		</div>

		<div id="rb-submitted-container" <?php echo $rb_receipt ? '' : 'hidden'; ?>>
		<?php if ( $rb_receipt ) : ?>
			<?php
			$rb_rec_url      = isset( $rb_receipt['attachment_url'] ) ? (string) $rb_receipt['attachment_url'] : '';
			$rb_rec_is_image = ! empty( $rb_receipt['is_image'] );
			$rb_rec_name     = isset( $rb_receipt['filename'] ) && '' !== $rb_receipt['filename']
				? (string) $rb_receipt['filename']
				: __( 'فیش واریزی', 'resid-ban' );
			$rb_rec_tracking = isset( $rb_receipt['tracking_code'] ) ? (string) $rb_receipt['tracking_code'] : '';
			$rb_rec_time     = isset( $rb_receipt['uploaded_at'] ) ? (string) $rb_receipt['uploaded_at'] : '';
			?>
			<div class="rb-submitted-box">
				<?php if ( $rb_rec_is_image && '' !== $rb_rec_url ) : ?>
					<a href="<?php echo esc_url( $rb_rec_url ); ?>" target="_blank" rel="noopener noreferrer" class="rb-submitted-thumb-wrap">
						<img src="<?php echo esc_url( $rb_rec_url ); ?>" alt="<?php echo esc_attr__( 'تصویر فیش واریزی', 'resid-ban' ); ?>" class="rb-submitted-thumb" />
					</a>
				<?php else : ?>
					<div class="rb-submitted-file-icon" aria-hidden="true">
						<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
							<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
							<polyline points="14 2 14 8 20 8"/>
							<line x1="8" y1="13" x2="16" y2="13"/>
							<line x1="8" y1="17" x2="13" y2="17"/>
						</svg>
					</div>
				<?php endif; ?>

				<div class="rb-submitted-details">
					<div class="rb-submitted-filename rb-num"><?php echo esc_html( $rb_rec_name ); ?></div>
					<?php if ( '' !== $rb_rec_tracking ) : ?>
						<div class="rb-submitted-meta rb-num">
							<?php
							echo esc_html(
								sprintf(
									/* translators: %s: bank tracking code */
									__( 'کد پیگیری بانکی: %s', 'resid-ban' ),
									$rb_rec_tracking
								)
							);
							?>
						</div>
					<?php endif; ?>
					<?php if ( '' !== $rb_rec_time ) : ?>
						<div class="rb-submitted-meta rb-num">
							<?php
							echo esc_html(
								sprintf(
									/* translators: %s: upload timestamp */
									__( 'زمان ثبت: %s', 'resid-ban' ),
									$rb_rec_time
								)
							);
							?>
						</div>
					<?php endif; ?>
					<?php if ( '' !== $rb_rec_url ) : ?>
						<a href="<?php echo esc_url( $rb_rec_url ); ?>" target="_blank" rel="noopener noreferrer" class="rb-submitted-link">
							<span><?php echo esc_html__( 'مشاهده فایل فیش', 'resid-ban' ); ?></span>
						</a>
					<?php endif; ?>
				</div>
			</div>
		<?php endif; ?>
		</div>

		<?php if ( $rb_can_upload ) : ?>
			<form method="post" enctype="multipart/form-data" class="rb-upload-form" id="rb-receipt-upload-form" novalidate>
				<input type="hidden" name="resid_ban_action" value="upload_receipt" />
				<input type="hidden" name="resid_ban_order_id" value="<?php echo esc_attr( (string) $rb_order_id ); ?>" />
				<input type="hidden" name="resid_ban_order_key" value="<?php echo esc_attr( $rb_order_key ); ?>" />
				<?php if ( '' !== $rb_nonce ) : ?>
					<input type="hidden" name="resid_ban_nonce" value="<?php echo esc_attr( $rb_nonce ); ?>" />
				<?php else : ?>
					<?php wp_nonce_field( 'resid_ban_upload_receipt_' . $rb_order_id, 'resid_ban_nonce' ); ?>
				<?php endif; ?>

				<div class="rb-dropzone" id="rb-dropzone">
					<input
						type="file"
						id="rb-receipt-file"
						name="resid_ban_receipt_file"
						class="rb-file-input"
						accept="<?php echo esc_attr( $rb_accept_attr ); ?>"
						required
					/>
					<svg class="rb-dropzone-icon" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
						<polyline points="17 8 12 3 7 8"/>
						<line x1="12" y1="3" x2="12" y2="15"/>
					</svg>
					<span id="rb-dropzone-title" class="rb-dropzone-title">
						<?php
						echo $rb_receipt
							? esc_html__( 'انتخاب فایل جدید برای جایگزینی فیش', 'resid-ban' )
							: esc_html__( 'فایل فیش پرداخت را اینجا بکشید یا کلیک کنید', 'resid-ban' );
						?>
					</span>
					<span class="rb-dropzone-hint rb-num">
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: allowed extensions, 2: max size in MB */
								__( 'فرمت‌های مجاز: %1$s · حداکثر حجم: %2$d مگابایت', 'resid-ban' ),
								$rb_mimes_label,
								$rb_max_size_mb
							)
						);
						?>
					</span>
					<span id="rb-selected-file" class="rb-selected-file rb-num" hidden></span>
				</div>

				<div id="rb-fe-file-error" class="rb-fe-error" role="alert" hidden></div>

				<div class="rb-fe-field">
					<label for="rb-tracking-code" class="rb-fe-label">
						<?php echo esc_html__( 'کد پیگیری / شماره ارجاع بانکی (اختیاری)', 'resid-ban' ); ?>
					</label>
					<input
						type="text"
						id="rb-tracking-code"
						name="resid_ban_tracking_code"
						class="rb-fe-input rb-num"
						dir="ltr"
						maxlength="64"
						placeholder="1234567890"
						value="<?php echo esc_attr( $rb_receipt && isset( $rb_receipt['tracking_code'] ) ? (string) $rb_receipt['tracking_code'] : '' ); ?>"
					/>
				</div>

				<div class="rb-fe-actions">
					<button type="submit" id="rb-fe-submit" class="rb-fe-submit-btn">
						<span class="rb-fe-spinner" hidden aria-hidden="true"></span>
						<svg class="rb-fe-submit-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
							<polyline points="20 6 9 17 4 12"/>
						</svg>
						<span class="rb-fe-submit-label"><?php echo esc_html__( 'ثبت و ارسال فیش پرداخت', 'resid-ban' ); ?></span>
					</button>
				</div>
			</form>
		<?php elseif ( ! $rb_receipt ) : ?>
			<p class="rb-fe-locked">
				<?php echo esc_html__( 'امکان بارگذاری فیش در وضعیت فعلی این سفارش فعال نیست.', 'resid-ban' ); ?>
			</p>
		<?php endif; ?>
	</div>
</section>
