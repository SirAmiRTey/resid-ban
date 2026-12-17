/**
 * ResidBan — Customer BACS Bank Card & Standard POST Receipt Upload Interactivity
 * Handles 1-click Copy (with accessible feedback), drag/drop preview, and fast client-side MIME/size pre-checks.
 *
 * @package SirAmirTey\ResidBan
 */
(function () {
	'use strict';

	var root = document.getElementById('resid-ban-payment-card');
	if (!root) {
		return;
	}

	var config = {};
	try {
		config = JSON.parse(root.getAttribute('data-rb-config') || '{}');
	} catch (e) {
		config = {};
	}

	var localized = window.residBanFrontend || {};
	var allowedMimes = Array.isArray(localized.allowedMimes)
		? localized.allowedMimes
		: (Array.isArray(config.allowedMimes) ? config.allowedMimes : ['jpg', 'png', 'webp', 'pdf']);
	var maxSizeMb = Number(localized.maxSizeMb || config.maxSizeMb) > 0
		? Number(localized.maxSizeMb || config.maxSizeMb)
		: 5;
	var i18n = Object.assign({}, config.i18n || {}, localized.i18n || {});

	// 1-click Copy for card number and IBAN
	function copyText(text) {
		if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
			return navigator.clipboard.writeText(text);
		}
		return new Promise(function (resolve, reject) {
			var area = document.createElement('textarea');
			area.value = text;
			area.setAttribute('readonly', 'readonly');
			area.style.position = 'fixed';
			area.style.opacity = '0';
			document.body.appendChild(area);
			area.select();
			try {
				var ok = document.execCommand('copy');
				document.body.removeChild(area);
				if (ok) {
					resolve();
				} else {
					reject(new Error('copy_failed'));
				}
			} catch (err) {
				document.body.removeChild(area);
				reject(err);
			}
		});
	}

	root.addEventListener('click', function (e) {
		var btn = e.target && e.target.closest ? e.target.closest('[data-rb-copy]') : null;
		if (!btn) {
			return;
		}
		var value = btn.getAttribute('data-rb-copy') || '';
		if (!value) {
			return;
		}
		var labelEl = btn.querySelector('.rb-copy-label');
		var original = labelEl ? labelEl.textContent : btn.textContent;

		copyText(value)
			.then(function () {
				btn.classList.add('is-copied');
				if (labelEl) {
					labelEl.textContent = i18n.copied || 'کپی شد!';
				}
				window.setTimeout(function () {
					btn.classList.remove('is-copied');
					if (labelEl) {
						labelEl.textContent = original || i18n.copy || 'کپی';
					}
				}, 1800);
			})
			.catch(function () {});
	});

	// Standard POST form validation & dropzone UX
	var form = document.getElementById('rb-receipt-upload-form');
	var fileInput = document.getElementById('rb-receipt-file');
	var dropzone = document.getElementById('rb-dropzone');
	var selectedFileEl = document.getElementById('rb-selected-file');
	var errorEl = document.getElementById('rb-fe-file-error');
	var submitBtn = document.getElementById('rb-fe-submit');

	function showFileError(msg) {
		if (!errorEl) {
			return;
		}
		errorEl.textContent = msg;
		errorEl.hidden = !msg;
	}

	function validateSelectedFile(file) {
		if (!file) {
			return { ok: false, message: i18n.missingFile || 'ابتدا تصویر یا فایل PDF فیش پرداخت را انتخاب کنید.' };
		}

		var name = String(file.name || '');
		var ext = name.indexOf('.') !== -1 ? name.split('.').pop().toLowerCase() : '';
		if (ext === 'jpeg') {
			ext = 'jpg';
		}

		var mime = String(file.type || '').toLowerCase();
		var mimeAllowed = {
			jpg: ['image/jpeg', 'image/pjpeg'],
			png: ['image/png'],
			webp: ['image/webp'],
			pdf: ['application/pdf']
		};

		var extValid = allowedMimes.indexOf(ext) !== -1;
		var typeValid = !mime || (mimeAllowed[ext] && mimeAllowed[ext].indexOf(mime) !== -1);

		if (!extValid || !typeValid) {
			return { ok: false, message: i18n.badType || i18n.invalidFileType || 'فرمت فایل انتخاب‌شده مجاز نیست.' };
		}

		var maxBytes = maxSizeMb * 1024 * 1024;
		if (file.size > maxBytes) {
			return { ok: false, message: i18n.tooLarge || i18n.fileTooLarge || 'حجم فایل بیشتر از حد مجاز است.' };
		}

		return { ok: true, message: '' };
	}

	function handleFileChange() {
		if (!fileInput) {
			return;
		}
		var file = fileInput.files && fileInput.files[0] ? fileInput.files[0] : null;
		if (!file) {
			if (selectedFileEl) {
				selectedFileEl.hidden = true;
				selectedFileEl.textContent = '';
			}
			showFileError('');
			return;
		}

		var check = validateSelectedFile(file);
		if (!check.ok) {
			if (selectedFileEl) {
				selectedFileEl.hidden = true;
				selectedFileEl.textContent = '';
			}
			showFileError(check.message);
			return;
		}

		showFileError('');
		if (selectedFileEl) {
			var sizeKb = Math.max(1, Math.round(file.size / 1024));
			var sizeText = sizeKb >= 1024 ? (file.size / (1024 * 1024)).toFixed(2) + ' MB' : sizeKb + ' KB';
			selectedFileEl.textContent = file.name + ' (' + sizeText + ')';
			selectedFileEl.hidden = false;
		}
	}

	if (fileInput) {
		fileInput.addEventListener('change', handleFileChange);
	}

	if (dropzone) {
		['dragenter', 'dragover'].forEach(function (evName) {
			dropzone.addEventListener(evName, function (e) {
				e.preventDefault();
				dropzone.classList.add('is-dragover');
			});
		});
		['dragleave', 'drop'].forEach(function (evName) {
			dropzone.addEventListener(evName, function () {
				dropzone.classList.remove('is-dragover');
			});
		});
	}

	if (form) {
		form.addEventListener('submit', function (e) {
			var file = fileInput && fileInput.files && fileInput.files[0] ? fileInput.files[0] : null;
			var check = validateSelectedFile(file);
			if (!check.ok) {
				e.preventDefault();
				showFileError(check.message);
				if (fileInput) {
					fileInput.focus();
				}
				return;
			}
			showFileError('');
			if (submitBtn) {
				submitBtn.disabled = true;
				submitBtn.classList.add('is-loading');
				var spinner = submitBtn.querySelector('.rb-fe-spinner');
				var icon = submitBtn.querySelector('.rb-fe-submit-icon');
				var label = submitBtn.querySelector('.rb-fe-submit-label');
				if (spinner) {
					spinner.hidden = false;
				}
				if (icon) {
					icon.hidden = true;
				}
				if (label) {
					label.textContent = i18n.uploading || 'در حال ارسال فیش...';
				}
			}
		});
	}
})();
