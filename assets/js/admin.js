/**
 * ResidBan — Admin 4-Tab Panel Interactivity
 * Vanilla ES6+, zero external runtime dependencies, strict XSS-safe DOM updates.
 *
 * @package SirAmirTey\ResidBan
 */
(function () {
	'use strict';

	var app = document.getElementById('rb-admin-app');
	if (!app) {
		return;
	}

	var config = window.residBanAdmin || {};
	var settings = config.settings || {};
	var restUrl = typeof config.restUrl === 'string' ? config.restUrl.replace(/\/+$/, '') : '';
	var nonce = typeof config.nonce === 'string' ? config.nonce : '';
	var defaultTemplate = typeof settings.default_template === 'string' ? settings.default_template : '';

	// Form & Core Controls
	var form = document.getElementById('rb-settings-form');
	var tabButtons = Array.prototype.slice.call(app.querySelectorAll('[data-rb-tab]'));
	var tabPanels = Array.prototype.slice.call(app.querySelectorAll('.rb-tab-panel'));

	// Tab 1: BACS & Receipt
	var bacsSourceInputs = Array.prototype.slice.call(app.querySelectorAll('input[name="bacs_source"]'));
	var wcBacsPreview = document.getElementById('rb-wc-bacs-preview');
	var customBacsFields = document.getElementById('rb-custom-bacs-fields');

	// Tab 2: Channels
	var tokenInput = document.getElementById('rb-telegram-bot-token');
	var toggleTokenBtn = document.getElementById('rb-toggle-token-vis');
	var clearTokenBtn = document.getElementById('rb-btn-clear-token');
	var tokenSavedBadge = document.getElementById('rb-token-saved-badge');
	var chatIdsInput = document.getElementById('rb-telegram-chat-ids');
	var deliveryInputs = Array.prototype.slice.call(app.querySelectorAll('input[name="delivery_mode"]'));
	var proxyInput = document.getElementById('rb-telegram-proxy-url');
	var proxyError = document.getElementById('rb-proxy-error');
	var modeBadge = document.getElementById('rb-mode-badge');
	var modeBadgeText = document.getElementById('rb-mode-badge-text');
	var copyWorkerBtn = document.getElementById('rb-btn-copy-worker');
	var copyWorkerLabel = document.getElementById('rb-copy-worker-label');
	var workerCodeEl = document.getElementById('rb-worker-code');

	var testConnBtn = document.getElementById('rb-btn-test-conn');
	var getUpdatesBtn = document.getElementById('rb-btn-get-updates');
	var sendTestBtn = document.getElementById('rb-btn-send-test');
	var diagOutput = document.getElementById('rb-diag-output');

	// Tab 3: Templates & Preview
	var templateTextarea = document.getElementById('rb-message-template');
	var sendMediaCheckbox = document.getElementById('rb-send-receipt-media');
	var previewMediaMock = document.getElementById('rb-preview-media-mock');
	var livePreviewEl = document.getElementById('rb-live-preview');
	var resetTemplateBtn = document.getElementById('rb-btn-reset-template');

	// Tab 4: Logs
	var clearLogsBtn = document.getElementById('rb-btn-clear-logs');
	var clearConfirmBox = document.getElementById('rb-clear-confirm');
	var confirmClearBtn = document.getElementById('rb-btn-confirm-clear');
	var cancelClearBtn = document.getElementById('rb-btn-cancel-clear');
	var logsContainer = document.getElementById('rb-logs-container');
	var logsTabCount = document.getElementById('rb-logs-tab-count');

	// Save Bar
	var saveBtn = document.getElementById('rb-btn-save');
	var saveLabel = document.getElementById('rb-save-label');
	var dirtyIndicator = document.getElementById('rb-dirty-indicator');
	var toastEl = document.getElementById('rb-toast');

	var isDirty = false;
	var clearTokenFlag = false;
	var toastTimer = null;

	// Build Sample Map defensively from localized sampleData
	var sampleMap = {};
	var rawSample = config.sampleData && typeof config.sampleData === 'object' ? config.sampleData : {};
	var fallbackSample = {
		order_id: '1042',
		status: 'در حال انجام',
		customer_name: 'سارا محمدی',
		phone: '09120000000',
		city: 'تهران',
		total: '۱,۲۵۰,۰۰۰ تومان',
		payment_method: 'انتقال بانکی مستقیم (کارت‌به‌کارت)',
		items: '• کالای نمونه فروشگاه × ۱',
		customer_note: 'لطفاً پیش از ارسال هماهنگ شود.',
		tracking_code: '98451230',
		receipt_url: 'https://example.com/wp-content/uploads/receipt-sample.jpg',
		order_url: 'https://example.com/wp-admin/admin.php?page=wc-orders&action=edit&id=1042'
	};
	Object.keys(fallbackSample).forEach(function (k) {
		var val = rawSample[k] !== undefined ? rawSample[k] : (rawSample['{' + k + '}'] !== undefined ? rawSample['{' + k + '}'] : fallbackSample[k]);
		sampleMap['{' + k + '}'] = String(val);
	});
	Object.keys(rawSample).forEach(function (k) {
		var wrapped = k.charAt(0) === '{' ? k : '{' + k + '}';
		sampleMap[wrapped] = String(rawSample[k]);
	});

	// =========================================================================
	// Helpers
	// =========================================================================

	function setDirty(dirty) {
		isDirty = Boolean(dirty);
		if (dirtyIndicator) {
			dirtyIndicator.hidden = !isDirty;
		}
	}

	function showToast(message, type) {
		if (!toastEl) {
			return;
		}
		if (toastTimer) {
			window.clearTimeout(toastTimer);
		}
		toastEl.className = 'rb-toast ' + (type === 'danger' ? 'rb-toast-danger' : (type === 'success' ? 'rb-toast-success' : ''));
		toastEl.textContent = message;
		toastEl.hidden = false;
		toastTimer = window.setTimeout(function () {
			toastEl.hidden = true;
		}, 5000);
	}

	function setButtonLoading(btn, loading) {
		if (!btn) {
			return;
		}
		btn.disabled = Boolean(loading);
		var spinner = btn.querySelector('.rb-spinner');
		var saveIcon = btn.querySelector('.rb-icon-save');
		if (spinner) {
			spinner.hidden = !loading;
		}
		if (saveIcon) {
			saveIcon.hidden = Boolean(loading);
		}
	}

	function apiRequest(endpoint, options) {
		var opts = options || {};
		var headers = Object.assign(
			{
				'Content-Type': 'application/json; charset=utf-8',
				'X-WP-Nonce': nonce
			},
			opts.headers || {}
		);

		return fetch(restUrl + '/' + endpoint.replace(/^\/+/, ''), {
			method: opts.method || 'GET',
			credentials: 'same-origin',
			headers: headers,
			body: opts.body !== undefined ? JSON.stringify(opts.body) : undefined
		}).then(function (res) {
			return res.text().then(function (txt) {
				var data = {};
				try {
					data = txt ? JSON.parse(txt) : {};
				} catch (err) {
					data = { message: txt || 'پاسخ نامعتبر از سرور' };
				}
				if (!res.ok) {
					var errMsg = data.message || data.error || ('خطای سرور (' + res.status + ')');
					throw new Error(errMsg);
				}
				return data;
			});
		});
	}

	function updateSwitchLabels() {
		var switches = app.querySelectorAll('.rb-switch input[type="checkbox"]');
		Array.prototype.forEach.call(switches, function (input) {
			var wrap = input.closest('.rb-switch');
			var txt = wrap ? wrap.querySelector('.rb-switch-text') : null;
			if (txt) {
				txt.textContent = input.checked ? 'فعال' : 'غیرفعال';
			}
		});
	}

	function updateRadioCards() {
		[bacsSourceInputs, deliveryInputs].forEach(function (group) {
			group.forEach(function (radio) {
				var card = radio.closest('.rb-radio-card');
				if (card) {
					card.classList.toggle('is-selected', radio.checked);
				}
			});
		});
	}

	// =========================================================================
	// 4-Tab Switching (ARIA + Keyboard Arrows + Hash Deep-Linking)
	// =========================================================================

	function activateTab(tabName, updateHash) {
		var matched = false;
		tabButtons.forEach(function (btn) {
			var isTarget = btn.getAttribute('data-rb-tab') === tabName;
			if (isTarget) {
				matched = true;
			}
			btn.setAttribute('aria-selected', isTarget ? 'true' : 'false');
			btn.setAttribute('tabindex', isTarget ? '0' : '-1');
		});

		if (!matched && tabButtons.length > 0) {
			tabName = tabButtons[0].getAttribute('data-rb-tab');
			tabButtons[0].setAttribute('aria-selected', 'true');
			tabButtons[0].setAttribute('tabindex', '0');
		}

		tabPanels.forEach(function (panel) {
			panel.hidden = panel.id !== 'rb-panel-' + tabName;
		});

		if (updateHash && window.history && window.history.replaceState) {
			window.history.replaceState(null, '', '#tab-' + tabName);
		}
	}

	tabButtons.forEach(function (btn, idx) {
		btn.addEventListener('click', function () {
			activateTab(btn.getAttribute('data-rb-tab'), true);
		});

		btn.addEventListener('keydown', function (e) {
			var nextIdx = null;
			if (e.key === 'ArrowLeft') {
				nextIdx = (idx + 1) % tabButtons.length;
			} else if (e.key === 'ArrowRight') {
				nextIdx = (idx - 1 + tabButtons.length) % tabButtons.length;
			} else if (e.key === 'Home') {
				nextIdx = 0;
			} else if (e.key === 'End') {
				nextIdx = tabButtons.length - 1;
			}
			if (nextIdx !== null) {
				e.preventDefault();
				var targetBtn = tabButtons[nextIdx];
				activateTab(targetBtn.getAttribute('data-rb-tab'), true);
				targetBtn.focus();
			}
		});
	});

	if (window.location.hash && window.location.hash.indexOf('#tab-') === 0) {
		activateTab(window.location.hash.slice(5), false);
	}

	// =========================================================================
	// Tab 1: BACS Source Toggle
	// =========================================================================

	function syncBacsSourceVisibility() {
		var selected = 'wc_bacs';
		bacsSourceInputs.forEach(function (radio) {
			if (radio.checked) {
				selected = radio.value;
			}
		});
		var isCustom = selected === 'custom_override';
		if (wcBacsPreview) {
			wcBacsPreview.hidden = isCustom;
		}
		if (customBacsFields) {
			customBacsFields.hidden = !isCustom;
		}
		updateRadioCards();
	}

	bacsSourceInputs.forEach(function (radio) {
		radio.addEventListener('change', syncBacsSourceVisibility);
	});

	deliveryInputs.forEach(function (radio) {
		radio.addEventListener('change', updateRadioCards);
	});

	// =========================================================================
	// Tab 2: Token, Proxy Validation, Worker Copy & Diagnostics
	// =========================================================================

	if (toggleTokenBtn && tokenInput) {
		toggleTokenBtn.addEventListener('click', function () {
			var show = tokenInput.type === 'password';
			tokenInput.type = show ? 'text' : 'password';
			toggleTokenBtn.setAttribute('aria-pressed', show ? 'true' : 'false');
			var span = toggleTokenBtn.querySelector('span');
			if (span) {
				span.textContent = show ? 'مخفی' : 'نمایش';
			}
		});
	}

	if (clearTokenBtn && tokenInput) {
		clearTokenBtn.addEventListener('click', function () {
			clearTokenFlag = true;
			tokenInput.value = '';
			if (tokenSavedBadge) {
				tokenSavedBadge.hidden = true;
			}
			clearTokenBtn.hidden = true;
			setDirty(true);
		});
	}

	if (tokenInput) {
		tokenInput.addEventListener('input', function () {
			if (tokenInput.value.trim().length > 0) {
				clearTokenFlag = false;
			}
		});
	}

	function validateProxyClientSide(value) {
		var trimmed = String(value || '').trim();
		if (!trimmed) {
			if (proxyError) {
				proxyError.hidden = true;
				proxyError.textContent = '';
			}
			return true;
		}
		var msg = '';
		try {
			var parsed = new URL(trimmed);
			if (parsed.protocol !== 'https:') {
				msg = 'آدرس سرور واسط باید حتماً با https:// شروع شود.';
			} else if (parsed.username || parsed.password || parsed.search || parsed.hash) {
				msg = 'آدرس سرور واسط نباید شامل نام کاربری، پارامتر کوئری یا هشتگ باشد.';
			} else {
				var host = parsed.hostname.toLowerCase();
				if (
					host === 'localhost' ||
					host.endsWith('.local') ||
					host.endsWith('.internal') ||
					host === '127.0.0.1' ||
					host === '::1' ||
					/^10\./.test(host) ||
					/^192\.168\./.test(host) ||
					/^169\.254\./.test(host) ||
					/^172\.(1[6-9]|2\d|3[0-1])\./.test(host)
				) {
					msg = 'استفاده از آدرس‌های داخلی یا لوکال برای سرور واسط مجاز نیست.';
				}
			}
		} catch (e) {
			msg = 'فرمت آدرس سرور واسط معتبر نیست (مثال: https://tg-relay.yourname.workers.dev).';
		}

		if (proxyError) {
			proxyError.textContent = msg;
			proxyError.hidden = !msg;
		}
		return !msg;
	}

	function updateModeBadge() {
		if (!modeBadge || !modeBadgeText || !proxyInput) {
			return;
		}
		var hasProxy = proxyInput.value.trim().length > 0;
		modeBadge.className = 'rb-pill ' + (hasProxy ? 'rb-pill-info' : 'rb-pill-accent');
		modeBadgeText.textContent = hasProxy ? 'تلگرام: سرور واسط (Worker)' : 'تلگرام: اتصال مستقیم';
	}

	if (proxyInput) {
		proxyInput.addEventListener('input', function () {
			validateProxyClientSide(proxyInput.value);
			updateModeBadge();
		});
	}

	if (copyWorkerBtn && workerCodeEl) {
		copyWorkerBtn.addEventListener('click', function () {
			var code = workerCodeEl.textContent || '';
			if (!navigator.clipboard || typeof navigator.clipboard.writeText !== 'function') {
				return;
			}
			navigator.clipboard.writeText(code).then(function () {
				if (copyWorkerLabel) {
					var old = copyWorkerLabel.textContent;
					copyWorkerLabel.textContent = 'کپی شد!';
					window.setTimeout(function () {
						copyWorkerLabel.textContent = old || 'کپی کد Worker';
					}, 1800);
				}
			});
		});
	}

	function parseChatIdList(raw) {
		return String(raw || '')
			.split(/[\s,;،\n\r]+/)
			.map(function (item) {
				return item.trim();
			})
			.filter(function (item, idx, arr) {
				return item.length > 0 && arr.indexOf(item) === idx;
			});
	}

	function appendChatId(newId) {
		if (!chatIdsInput || !newId) {
			return false;
		}
		var current = parseChatIdList(chatIdsInput.value);
		if (current.indexOf(newId) !== -1) {
			return false;
		}
		current.push(newId);
		chatIdsInput.value = current.join(', ');
		setDirty(true);
		return true;
	}

	function buildDiagnosticPayload() {
		var payload = {};
		if (tokenInput) {
			var t = tokenInput.value.trim();
			if (t && t.indexOf('••••') === -1) {
				payload.telegram_bot_token = t;
				payload.bot_token = t;
			}
		}
		if (proxyInput) {
			var p = proxyInput.value.trim();
			payload.telegram_proxy_url = p;
			payload.proxy_url = p;
		}
		if (chatIdsInput) {
			var c = chatIdsInput.value.trim();
			payload.telegram_chat_ids = c;
			payload.chat_ids = c;
		}
		if (templateTextarea) {
			payload.message_template = templateTextarea.value;
		}
		return payload;
	}

	function renderDiagMessage(stateClass, titleText, detailText, extraNode) {
		if (!diagOutput) {
			return;
		}
		diagOutput.textContent = '';
		diagOutput.className = 'rb-diag-output ' + (stateClass || '');
		var strong = document.createElement('strong');
		strong.textContent = titleText;
		diagOutput.appendChild(strong);
		if (detailText) {
			diagOutput.appendChild(document.createTextNode(' — ' + detailText));
		}
		if (extraNode) {
			diagOutput.appendChild(extraNode);
		}
		diagOutput.hidden = false;
	}

	if (testConnBtn) {
		testConnBtn.addEventListener('click', function () {
			if (proxyInput && !validateProxyClientSide(proxyInput.value)) {
				proxyInput.focus();
				return;
			}
			setButtonLoading(testConnBtn, true);
			apiRequest('diagnostics/test-connection', {
				method: 'POST',
				body: buildDiagnosticPayload()
			})
				.then(function (data) {
					if (data && data.ok) {
						var bot = data.bot || data.data || {};
						var handle = bot.username ? '@' + bot.username : (bot.first_name || 'ربات تایید شده');
						var latency = data.latency_ms ? ' (' + data.latency_ms + ' میلی‌ثانیه)' : '';
						renderDiagMessage('is-success', 'اتصال برقرار است', handle + latency);
					} else {
						renderDiagMessage('is-danger', 'خطا در اتصال', (data && data.error) || 'پاسخ ناموفق از سرور تلگرام');
					}
				})
				.catch(function (err) {
					renderDiagMessage('is-danger', 'خطای ارتباطی', err.message);
				})
				.finally(function () {
					setButtonLoading(testConnBtn, false);
				});
		});
	}

	if (getUpdatesBtn) {
		getUpdatesBtn.addEventListener('click', function () {
			if (proxyInput && !validateProxyClientSide(proxyInput.value)) {
				proxyInput.focus();
				return;
			}
			setButtonLoading(getUpdatesBtn, true);
			apiRequest('diagnostics/get-updates', {
				method: 'POST',
				body: buildDiagnosticPayload()
			})
				.then(function (data) {
					if (!data || !data.ok) {
						renderDiagMessage('is-danger', 'خطا در دریافت چت‌ها', (data && data.error) || 'امکان خواندن getUpdates وجود ندارد.');
						return;
					}
					var chats = Array.isArray(data.chats) ? data.chats : [];
					if (chats.length === 0) {
						renderDiagMessage(
							'is-warning',
							'چت جدیدی یافت نشد',
							'ابتدا در تلگرام به ربات پیام /start بفرستید و دوباره کلیک کنید.'
						);
						return;
					}

					var picker = document.createElement('div');
					picker.className = 'rb-chat-picker';
					chats.forEach(function (chat) {
						var idStr = String(chat.id || chat.chat_id || '');
						if (!idStr) {
							return;
						}
						var title = chat.title || chat.username || chat.type || 'Chat';
						var chip = document.createElement('button');
						chip.type = 'button';
						chip.className = 'rb-chat-chip rb-num';
						chip.textContent = title + ' (' + idStr + ')';
						chip.addEventListener('click', function () {
							var added = appendChatId(idStr);
							showToast(added ? 'شناسه ' + idStr + ' اضافه شد.' : 'شناسه ' + idStr + ' قبلاً ثبت شده است.', 'success');
						});
						picker.appendChild(chip);
					});

					renderDiagMessage(
						'is-success',
						chats.length + ' چت یافت شد',
						'برای افزودن هر شناسه روی آن کلیک کنید:',
						picker
					);
				})
				.catch(function (err) {
					renderDiagMessage('is-danger', 'خطای ارتباطی', err.message);
				})
				.finally(function () {
					setButtonLoading(getUpdatesBtn, false);
				});
		});
	}

	if (sendTestBtn) {
		sendTestBtn.addEventListener('click', function () {
			if (proxyInput && !validateProxyClientSide(proxyInput.value)) {
				proxyInput.focus();
				return;
			}
			setButtonLoading(sendTestBtn, true);
			apiRequest('diagnostics/send-test', {
				method: 'POST',
				body: buildDiagnosticPayload()
			})
				.then(function (data) {
					if (data && data.ok) {
						var sent = Number(data.sent_count || 0);
						var total = Number(data.total_targets || data.total_chats || sent);
						renderDiagMessage('is-success', 'پیام تستی ارسال شد', sent + ' از ' + total + ' گیرنده با موفقیت دریافت کردند.');
					} else {
						renderDiagMessage('is-danger', 'ارسال تستی ناموفق بود', (data && data.error) || 'لطفاً توکن و Chat ID را بررسی کنید.');
					}
					return refreshLogs();
				})
				.catch(function (err) {
					renderDiagMessage('is-danger', 'خطای ارسال تستی', err.message);
				})
				.finally(function () {
					setButtonLoading(sendTestBtn, false);
				});
		});
	}

	// =========================================================================
	// Tab 3: Template Chips & Live XSS-Safe Telegram Preview
	// =========================================================================

	function escapeHtml(str) {
		return String(str)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#039;');
	}

	function renderSafeTelegramHtml(rawTemplate) {
		var text = String(rawTemplate || '');
		Object.keys(sampleMap).forEach(function (tag) {
			text = text.split(tag).join(escapeHtml(sampleMap[tag]));
		});

		var parser = new DOMParser();
		var doc = parser.parseFromString('<div>' + text + '</div>', 'text/html');
		var root = doc.body.firstChild;
		var allowedTags = {
			B: 'b',
			STRONG: 'strong',
			I: 'i',
			EM: 'em',
			U: 'u',
			INS: 'ins',
			S: 's',
			STRIKE: 's',
			DEL: 'del',
			CODE: 'code',
			PRE: 'pre',
			A: 'a',
			BR: 'br'
		};

		function sanitizeNode(node, parent) {
			if (node.nodeType === Node.TEXT_NODE) {
				var lines = node.nodeValue.split('\n');
				lines.forEach(function (line, idx) {
					if (idx > 0) {
						parent.appendChild(document.createElement('br'));
					}
					if (line.length > 0) {
						parent.appendChild(document.createTextNode(line));
					}
				});
				return;
			}
			if (node.nodeType !== Node.ELEMENT_NODE) {
				return;
			}
			var tagName = allowedTags[node.tagName];
			if (!tagName) {
				Array.prototype.forEach.call(node.childNodes, function (child) {
					sanitizeNode(child, parent);
				});
				return;
			}
			var el = document.createElement(tagName);
			if (tagName === 'a') {
				var href = node.getAttribute('href') || '';
				if (/^https?:\/\//i.test(href)) {
					el.setAttribute('href', href);
					el.setAttribute('target', '_blank');
					el.setAttribute('rel', 'noopener noreferrer');
				} else {
					el.setAttribute('href', '#');
				}
			}
			Array.prototype.forEach.call(node.childNodes, function (child) {
				sanitizeNode(child, el);
			});
			parent.appendChild(el);
		}

		var fragment = document.createDocumentFragment();
		if (root) {
			Array.prototype.forEach.call(root.childNodes, function (child) {
				sanitizeNode(child, fragment);
			});
		}
		return fragment;
	}

	function updateLivePreview() {
		if (livePreviewEl && templateTextarea) {
			livePreviewEl.textContent = '';
			livePreviewEl.appendChild(renderSafeTelegramHtml(templateTextarea.value));
		}
		if (previewMediaMock && sendMediaCheckbox) {
			previewMediaMock.hidden = !sendMediaCheckbox.checked;
		}
	}

	function insertTagAtCursor(tag) {
		if (!templateTextarea) {
			return;
		}
		var start = typeof templateTextarea.selectionStart === 'number' ? templateTextarea.selectionStart : templateTextarea.value.length;
		var end = typeof templateTextarea.selectionEnd === 'number' ? templateTextarea.selectionEnd : templateTextarea.value.length;
		var current = templateTextarea.value;
		templateTextarea.value = current.slice(0, start) + tag + current.slice(end);
		templateTextarea.focus();
		var pos = start + tag.length;
		templateTextarea.setSelectionRange(pos, pos);
		updateLivePreview();
		setDirty(true);
	}

	app.addEventListener('click', function (e) {
		var chip = e.target && e.target.closest ? e.target.closest('[data-rb-tag]') : null;
		if (!chip) {
			return;
		}
		insertTagAtCursor(chip.getAttribute('data-rb-tag') || '');
	});

	if (templateTextarea) {
		templateTextarea.addEventListener('input', updateLivePreview);
	}

	if (sendMediaCheckbox) {
		sendMediaCheckbox.addEventListener('change', updateLivePreview);
	}

	if (resetTemplateBtn && templateTextarea) {
		resetTemplateBtn.addEventListener('click', function () {
			if (defaultTemplate) {
				templateTextarea.value = defaultTemplate;
				updateLivePreview();
				setDirty(true);
				showToast('قالب پیام به حالت پیش‌فرض بازگردانده شد.', 'success');
			}
		});
	}

	updateLivePreview();

	// =========================================================================
	// Tab 4: Logs Rendering & 2-Step Clear Confirmation
	// =========================================================================

	function renderLogs(logs) {
		var list = Array.isArray(logs) ? logs : [];
		if (logsTabCount) {
			logsTabCount.textContent = String(list.length);
		}
		if (clearLogsBtn) {
			clearLogsBtn.hidden = list.length === 0;
		}
		if (clearConfirmBox) {
			clearConfirmBox.hidden = true;
		}
		if (!logsContainer) {
			return;
		}

		logsContainer.textContent = '';

		if (list.length === 0) {
			var empty = document.createElement('div');
			empty.className = 'rb-empty-state';
			var pTitle = document.createElement('p');
			pTitle.className = 'rb-empty-state-title';
			pTitle.textContent = 'هنوز اعلانی ثبت نشده است';
			var pDesc = document.createElement('p');
			pDesc.className = 'rb-help';
			pDesc.textContent = 'پس از اولین تست ارسال یا تغییر وضعیت سفارش و ثبت فیش، جزئیات پاسخ سرور در اینجا نمایش داده می‌شود.';
			empty.appendChild(pTitle);
			empty.appendChild(pDesc);
			logsContainer.appendChild(empty);
			return;
		}

		var table = document.createElement('table');
		table.className = 'rb-logs-table';
		var thead = document.createElement('thead');
		var headRow = document.createElement('tr');
		var headers = ['زمان', 'سفارش', 'رویداد', 'کانال / نوع', 'گیرنده', 'وضعیت', 'تاخیر / جزئیات'];
		headers.forEach(function (h) {
			var th = document.createElement('th');
			th.textContent = h;
			headRow.appendChild(th);
		});
		thead.appendChild(headRow);
		table.appendChild(thead);

		var tbody = document.createElement('tbody');
		list.forEach(function (row) {
			var tr = document.createElement('tr');
			var orderId = Number(row.order_id || 0);
			var orderNum = row.order_number ? String(row.order_number) : String(orderId);
			var cells = [
				{ label: 'زمان', val: String(row.timestamp || row.time || '—'), dir: 'ltr', cls: 'rb-num' },
				{ label: 'سفارش', val: orderId > 0 ? '#' + orderNum : 'تست', cls: 'rb-num' },
				{ label: 'رویداد', val: String(row.event_label || row.event || row.status || '—') },
				{ label: 'کانال / نوع', val: String(row.channel || 'telegram') + ' / ' + String(row.media_mode || 'text'), dir: 'ltr' },
				{ label: 'گیرنده', val: String(row.target || '—'), dir: 'ltr', cls: 'rb-num' }
			];

			cells.forEach(function (c) {
				var td = document.createElement('td');
				td.setAttribute('data-label', c.label);
				if (c.dir) {
					td.setAttribute('dir', c.dir);
				}
				if (c.cls) {
					td.className = c.cls;
				}
				td.textContent = c.val;
				tr.appendChild(td);
			});

			var tdStatus = document.createElement('td');
			tdStatus.setAttribute('data-label', 'وضعیت');
			var pill = document.createElement('span');
			var isOk = Boolean(row.ok);
			pill.className = 'rb-pill ' + (isOk ? 'rb-pill-success' : 'rb-pill-danger');
			pill.textContent = isOk ? 'موفق' : 'ناموفق';
			tdStatus.appendChild(pill);
			tr.appendChild(tdStatus);

			var tdDetail = document.createElement('td');
			tdDetail.setAttribute('data-label', 'تاخیر / جزئیات');
			tdDetail.className = 'rb-num';
			tdDetail.textContent = row.error ? String(row.error) : (Number(row.latency_ms || 0) + ' میلی‌ثانیه');
			tr.appendChild(tdDetail);

			tbody.appendChild(tr);
		});

		table.appendChild(tbody);
		logsContainer.appendChild(table);
	}

	function refreshLogs() {
		return apiRequest('logs', { method: 'GET' })
			.then(function (data) {
				if (data && Array.isArray(data.logs)) {
					renderLogs(data.logs);
				}
			})
			.catch(function () {});
	}

	if (clearLogsBtn && clearConfirmBox) {
		clearLogsBtn.addEventListener('click', function () {
			clearLogsBtn.hidden = true;
			clearConfirmBox.hidden = false;
		});
	}

	if (cancelClearBtn && clearConfirmBox && clearLogsBtn) {
		cancelClearBtn.addEventListener('click', function () {
			clearConfirmBox.hidden = true;
			clearLogsBtn.hidden = false;
		});
	}

	if (confirmClearBtn) {
		confirmClearBtn.addEventListener('click', function () {
			setButtonLoading(confirmClearBtn, true);
			apiRequest('logs', { method: 'DELETE' })
				.then(function (data) {
					renderLogs((data && data.logs) || []);
					showToast((data && data.message) || 'گزارش ارسال‌ها پاک شد.', 'success');
				})
				.catch(function (err) {
					showToast(err.message || 'خطا در پاک‌سازی گزارش‌ها.', 'danger');
				})
				.finally(function () {
					setButtonLoading(confirmClearBtn, false);
				});
		});
	}

	// =========================================================================
	// Save Settings
	// =========================================================================

	function collectPayload() {
		var getCheckedValues = function (name) {
			var list = [];
			var nodes = app.querySelectorAll('input[name="' + name + '"]:checked');
			Array.prototype.forEach.call(nodes, function (n) {
				list.push(n.value);
			});
			return list;
		};

		var getRadioValue = function (name, fallback) {
			var checked = app.querySelector('input[name="' + name + '"]:checked');
			return checked ? checked.value : fallback;
		};

		var payload = {
			bacs_card_enabled: Boolean(document.getElementById('rb-bacs-card-enabled') && document.getElementById('rb-bacs-card-enabled').checked),
			bacs_source: getRadioValue('bacs_source', 'wc_bacs'),
			custom_bank_name: (document.getElementById('rb-custom-bank-name') || {}).value || '',
			custom_account_name: (document.getElementById('rb-custom-account-name') || {}).value || '',
			custom_card_number: (document.getElementById('rb-custom-card-number') || {}).value || '',
			custom_iban: (document.getElementById('rb-custom-iban') || {}).value || '',
			allowed_mimes: getCheckedValues('allowed_mimes[]'),
			max_file_size_mb: Number((document.getElementById('rb-max-file-size') || {}).value || 5),
			upload_allowed_statuses: getCheckedValues('upload_allowed_statuses[]'),
			show_order_column_badge: Boolean(document.getElementById('rb-show-column-badge') && document.getElementById('rb-show-column-badge').checked),
			show_admin_pending_notice: Boolean(document.getElementById('rb-show-pending-notice') && document.getElementById('rb-show-pending-notice').checked),
			notifications_enabled: Boolean(document.getElementById('rb-notifications-enabled') && document.getElementById('rb-notifications-enabled').checked),
			active_channel: 'telegram',
			telegram_chat_ids: chatIdsInput ? chatIdsInput.value : '',
			telegram_proxy_url: proxyInput ? proxyInput.value.trim() : '',
			delivery_mode: getRadioValue('delivery_mode', 'async'),
			trigger_statuses: getCheckedValues('trigger_statuses[]'),
			notify_on_receipt_upload: Boolean(document.getElementById('rb-notify-on-receipt') && document.getElementById('rb-notify-on-receipt').checked),
			send_receipt_media: Boolean(sendMediaCheckbox && sendMediaCheckbox.checked),
			message_template: templateTextarea ? templateTextarea.value : ''
		};

		if (clearTokenFlag) {
			payload.clear_telegram_bot_token = true;
			payload.telegram_bot_token = '';
		} else if (tokenInput) {
			payload.telegram_bot_token = tokenInput.value.trim();
		}

		return payload;
	}

	if (form) {
		form.addEventListener('input', function () {
			setDirty(true);
		});
		form.addEventListener('change', function () {
			updateSwitchLabels();
			setDirty(true);
		});

		form.addEventListener('submit', function (e) {
			e.preventDefault();
			if (proxyInput && !validateProxyClientSide(proxyInput.value)) {
				activateTab('channels', true);
				proxyInput.focus();
				return;
			}

			setButtonLoading(saveBtn, true);
			if (saveLabel) {
				saveLabel.textContent = 'در حال ذخیره...';
			}

			apiRequest('settings', {
				method: 'POST',
				body: collectPayload()
			})
				.then(function (data) {
					var saved = (data && data.settings) || {};
					if (tokenInput && typeof saved.telegram_bot_token_masked === 'string') {
						tokenInput.value = saved.telegram_bot_token_masked;
					}
					if (tokenSavedBadge) {
						tokenSavedBadge.hidden = !saved.has_telegram_bot_token;
					}
					if (clearTokenBtn) {
						clearTokenBtn.hidden = !saved.has_telegram_bot_token;
					}
					clearTokenFlag = false;
					updateModeBadge();
					setDirty(false);
					showToast((data && data.message) || 'تنظیمات با موفقیت ذخیره شد.', 'success');
				})
				.catch(function (err) {
					showToast(err.message || 'ذخیره تنظیمات با خطا مواجه شد.', 'danger');
				})
				.finally(function () {
					setButtonLoading(saveBtn, false);
					if (saveLabel) {
						saveLabel.textContent = 'ذخیره تنظیمات';
					}
				});
		});
	}

	window.addEventListener('beforeunload', function (e) {
		if (isDirty) {
			e.preventDefault();
			e.returnValue = '';
		}
	});
})();
