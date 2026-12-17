/**
 * ResidBan — WooCommerce Order Metabox Interactivity (HPOS & Classic)
 * Handles 1-click Resend Notification via REST API without page reload.
 *
 * @package SirAmirTey\ResidBan
 */
(function () {
	'use strict';

	var cfg = window.residBanMetabox || {};

	document.addEventListener('click', function (e) {
		var btn = e.target && e.target.closest
			? e.target.closest('#rb-metabox-resend, .rb-metabox-resend-btn')
			: null;
		if (!btn) {
			return;
		}

		e.preventDefault();

		var box = btn.closest('.rb-metabox-wrap') || btn.closest('.rb-metabox') || document.getElementById('resid-ban-order-metabox');
		var orderId = btn.getAttribute('data-order-id') || (box && box.getAttribute('data-order-id')) || cfg.orderId;
		var restUrl = (cfg.restUrl || '').replace(/\/+$/, '');
		var nonce = cfg.nonce || '';
		var i18n = cfg.i18n || {};

		if (!orderId || !restUrl) {
			return;
		}

		var feedbackEl = box ? box.querySelector('.rb-metabox-feedback') : null;
		var badgesEl = box ? box.querySelector('.rb-metabox-badges') : null;
		var lastResultEl = box ? box.querySelector('.rb-metabox-last-result') : null;
		var originalLabel = btn.textContent;

		btn.disabled = true;
		btn.textContent = i18n.sending || 'در حال ارسال مجدد...';
		if (feedbackEl) {
			feedbackEl.hidden = true;
			feedbackEl.textContent = '';
		}

		fetch(restUrl + '/orders/' + encodeURIComponent(String(orderId)) + '/resend', {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json; charset=utf-8',
				'X-WP-Nonce': nonce
			},
			body: JSON.stringify({ force: true })
		})
			.then(function (res) {
				return res.text().then(function (txt) {
					var data = {};
					try {
						data = txt ? JSON.parse(txt) : {};
					} catch (err) {
						data = { message: txt || 'پاسخ نامعتبر از سرور' };
					}
					if (!res.ok) {
						throw new Error(data.message || data.error || ('خطای سرور (' + res.status + ')'));
					}
					return data;
				});
			})
			.then(function (data) {
				var ok = Boolean(data && data.ok);
				var events = Array.isArray(data.notified_events)
					? data.notified_events
					: (Array.isArray(data.notified_statuses) ? data.notified_statuses : null);

				if (badgesEl && Array.isArray(events)) {
					badgesEl.textContent = '';
					if (events.length === 0) {
						var noneBadge = document.createElement('span');
						noneBadge.className = 'rb-metabox-badge rb-metabox-badge-muted';
						noneBadge.textContent = 'هنوز ارسالی ثبت نشده';
						badgesEl.appendChild(noneBadge);
					} else {
						events.forEach(function (ev) {
							var b = document.createElement('span');
							b.className = 'rb-metabox-badge rb-metabox-badge-ok';
							b.textContent = String(ev);
							badgesEl.appendChild(b);
						});
					}
				}

				if (lastResultEl && data.last_result) {
					var lr = data.last_result;
					var sent = Number(lr.sent_count || data.sent_count || 0);
					var total = Number(lr.total_targets || data.total_targets || 0);
					var timeStr = lr.timestamp || lr.time || '';
					lastResultEl.textContent = 'آخرین ارسال: ' + sent + ' از ' + total + ' مقصد' + (timeStr ? ' (' + timeStr + ')' : '');
					lastResultEl.hidden = false;
				}

				if (feedbackEl) {
					feedbackEl.className = 'rb-metabox-feedback ' + (ok ? 'rb-metabox-feedback-success' : 'rb-metabox-feedback-danger');
					feedbackEl.textContent = (data && (data.message || data.error)) || (ok ? (i18n.sent || 'اطلاع‌رسانی با موفقیت ارسال شد.') : (i18n.error || 'خطا در ارسال مجدد اطلاع‌رسانی.'));
					feedbackEl.hidden = false;
				}
			})
			.catch(function (err) {
				if (feedbackEl) {
					feedbackEl.className = 'rb-metabox-feedback rb-metabox-feedback-danger';
					feedbackEl.textContent = err.message || i18n.error || 'خطا در ارتباط با سرور سایت.';
					feedbackEl.hidden = false;
				}
			})
			.finally(function () {
				btn.disabled = false;
				btn.textContent = originalLabel;
			});
	});
})();
