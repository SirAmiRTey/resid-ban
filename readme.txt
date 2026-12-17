=== ResidBan — Modern WooCommerce BACS Card, Receipt Upload & Telegram Notifier ===
Contributors: siramirtey
Tags: woocommerce, bacs, receipt, telegram, iran, hpos, bank-transfer
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Modern WooCommerce card-to-card (BACS) payment display, secure bank receipt upload with tracking code, and automatic Telegram order/media notifications.

== Description ==

**ResidBan (رسیدبان)** upgrades WooCommerce's default bank transfer (BACS) thank-you and order-details sections into a modern card-to-card UI with one-click copy buttons, secure customer receipt upload (JPG, PNG, WebP, PDF), and instant Telegram notifications with receipt photo/document delivery.

= Key Features =
* **Dynamic BACS Integration**: Automatically reads your configured WooCommerce BACS accounts (`woocommerce_bacs_accounts`) or lets you configure a custom override card/IBAN.
* **Hardened Receipt Upload**: Strict `order_key` + logged-in `user_id` ownership verification (anti-IDOR), CSRF nonce checks, allowed status enforcement, MIME/extension validation, image dimension check (`getimagesize`), and PDF magic-byte (`%PDF-`) validation.
* **HPOS & Classic Compatible**: Native WooCommerce High-Performance Order Storage (HPOS) compatibility, receipt preview metabox, 1-click Quick Approve buttons, order list receipt badge, and cached pending-receipt notice.
* **Channel-Agnostic Telegram Delivery**: Sends receipt images via `sendPhoto` (<= 10 MB) and PDFs via `sendDocument` (<= 20 MB) with automatic fallback to full-text `sendMessage` if media fails or exceeds limits.
* **Cloudflare Worker Relay Ready**: Built-in SSRF validation on proxy URLs, `redirection => 0` on every HTTP call, and a 10-line Worker pass-through script for restricted hosting networks.

== Installation ==

1. Upload the `resid-ban` folder to `/wp-content/plugins/` or install the ZIP file via Plugins -> Add New.
2. Activate **ResidBan** through the Plugins menu in WordPress (requires WooCommerce).
3. Navigate to **WooCommerce -> رسیدبان** to configure BACS card display, receipt upload limits, and Telegram bot credentials.

== Frequently Asked Questions ==

= Does ResidBan work with WooCommerce HPOS? =
Yes. ResidBan explicitly declares compatibility with `custom_order_tables` (HPOS) and uses WooCommerce CRUD APIs exclusively.

= Are customer receipt files deleted when the plugin is uninstalled? =
No. Uninstalling ResidBan removes only plugin configuration options, temporary cache transients, and scheduled notification jobs while keeping all customer receipt attachments and WooCommerce order metadata intact.

== Changelog ==

= 1.1.0 =
* Security hardening: pixel-flood dimension guard (<= 4096px / 16M pixels), pixel-by-pixel GD image re-encoding to strip EXIF/polyglot malware, strict PDF dangerous-token scanning (`/JavaScript`, `/JS`, `/Launch`, `/OpenAction`, `/AA`, `/EmbeddedFile`, `/RichMedia`, `<?php`), and randomized filenames (`receipt-{order_id}-{hex}.{ext}`).
* Non-blocking checkout: checkout order creation and status hooks always queue asynchronously via Action Scheduler even in `sync_fallback` mode.
* Fixed Cloudflare Worker multipart `sendPhoto` buffering (`await request.arrayBuffer()` + exact byte `Content-Length` + `Expect: ''`).
* Standard WordPress POST + PRG upload flow with isolated button CSS against theme overrides (e.g. Hello Elementor), top-level menu below WooCommerce Payments, and unconfigured-bot log entries.

= 1.0.0 =
* Initial public release with dynamic BACS card UI, hardened receipt upload, HPOS order metabox, channel-agnostic Telegram dispatcher, media upload with text fallback, and Cloudflare Worker relay support.
