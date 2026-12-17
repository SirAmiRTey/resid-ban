# Security Policy — ResidBan (`resid-ban`)

## Supported Versions

Security fixes and hardening updates are provided for the latest `1.x` release line:

| Version | Supported          |
| ------- | ------------------ |
| 1.1.x   | :white_check_mark: |
| < 1.1.0 | :x:                |

## Built-In Security Architecture

ResidBan is designed around strict WordPress & WooCommerce defensive practices:

- **Receipt Upload Hardening:** Ownership verification (`order_key` + `user_id` match for registered orders), CSRF nonce enforcement, locked completed-order protection, pixel-flood bounds (`<= 4096×4096`, `<= 16M` pixels), full GD pixel re-baking (`JPG`/`PNG`/`WebP`) to strip EXIF/polyglot payloads, PDF binary dangerous-token scanning (`/JavaScript`, `/JS`, `/Launch`, `/OpenAction`, `/AA`, `/EmbeddedFile`, `/RichMedia`, `<?php`), and randomized filenames.
- **SSRF & Proxy Protection:** Optional Cloudflare Worker URLs enforce `https://`, reject credentials/private/reserved IPs via DNS/IP filtering, disable HTTP redirects (`redirection => 0`), and keep `sslverify => true`.
- **Capability & Escaping Discipline:** All admin & REST actions enforce `manage_woocommerce` + WordPress REST nonces, strict output escaping (`esc_html`, `esc_attr`, `esc_url`), and `ABSPATH` direct-access guards.

## Reporting a Vulnerability

**Please do not report security vulnerabilities through public GitHub Issues.**

Instead, please contact the maintainer privately:

- **Maintainer:** AmiR (`SirAmiRTey`)
- **Email / Contact:** `siramirtey@gmail.com` or via [siramirtey.ir](https://siramirtey.ir)

Please include:
1. Affected version of ResidBan, WordPress, WooCommerce, and PHP.
2. Clear reproduction steps or a proof-of-concept description.
3. Potential impact scope (e.g., upload bypass, SSRF, privilege escalation).

You will receive an acknowledgment as soon as possible, and a verified fix will be prioritized before public disclosure.
