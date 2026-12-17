> **ResidBan (رسیدبان)** — Modern WooCommerce BACS card-to-card checkout UX, secure receipt image/PDF sanitization (GD pixel re-encoding & PDF payload guard), and automated Telegram alerts via Action Scheduler or an SSRF-hardened Cloudflare Worker relay.  
> **Case Study & Architecture:** [siramirtey.ir/projects/resid-ban](https://siramirtey.ir/projects/resid-ban) · **License:** GPL-2.0-or-later

<div dir="rtl" align="right">

# رسیدبان (ResidBan)

**کارت‌به‌کارت مدرن، دریافت و ضدعفونی امن فیش بانکی و اطلاع‌رسانی خودکار سفارش‌ها در تلگرام برای ووکامرس**

[![وضعیت CI](https://github.com/SirAmiRTey/resid-ban/actions/workflows/ci.yml/badge.svg)](https://github.com/SirAmiRTey/resid-ban/actions/workflows/ci.yml)
[![آخرین نسخه](https://img.shields.io/github/v/release/SirAmiRTey/resid-ban?label=نسخه)](https://github.com/SirAmiRTey/resid-ban/releases/latest)
[![نسخه PHP](https://img.shields.io/badge/PHP-7.4%20--%208.3-777BB4.svg)](https://www.php.net/)
[![ووکامرس](https://img.shields.io/badge/WooCommerce-8.0%20--%2011.x%20%7C%20HPOS-96588A.svg)](https://woocommerce.com/)
[![مجوز](https://img.shields.io/badge/License-GPL--2.0--or--later-blue.svg)](LICENSE)

**رسیدبان (ResidBan)** یک افزونه رایگان، عمومی و متن‌باز برای وردپرس و ووکامرس است که در منوی پیشخوان، دقیقاً زیر بخش **پرداخت‌ها (Payments)** قرار می‌گیرد. این افزونه صفحه پرداخت کارت‌به‌کارت (`BACS`) را به یک کارت بانکی مدرن با دکمه‌های کپی فوری و فرم استاندارد بارگذاری فیش تبدیل می‌کند، فایل‌های ارسالی مشتریان را در برابر تهدیدهای امنیتی بازپخت و پالایش می‌نماید و اعلان سفارش به‌همراه فایل تصویر یا PDF فیش را به تلگرام (مستقیم یا از طریق `Cloudflare Worker`) ارسال می‌کند.

</div>

---

<div dir="rtl" align="right">

## پیش‌نمایش رابط کاربری

</div>

| کارت بانکی مدرن مشتری (دسکتاپ) | نمای واکنش‌گرای مشتری (موبایل ۳۹۰px) |
| :---: | :---: |
| ![کارت بانکی مدرن مشتری](docs/screenshots/customer-bank-card-desktop.png) | ![نمای موبایل کارت بانکی](docs/screenshots/customer-bank-card-mobile.png) |

| تب ۱: کارت‌به‌کارت و آپلود فیش | تب ۲: پیام‌رسان‌ها و Worker کلادفلر |
| :---: | :---: |
| ![تنظیمات کارت‌به‌کارت و آپلود فیش](docs/screenshots/tab1-bacs-receipt.png) | ![تنظیمات پیام‌رسان‌ها](docs/screenshots/tab2-channels.png) |

| تب ۳: قالب پیام و پیش‌نمایش زنده تلگرام | تب ۴: گزارش ۲۰ ارسال اخیر |
| :---: | :---: |
| ![قالب پیام و پیش‌نمایش زنده](docs/screenshots/tab3-templates-preview.png) | ![گزارش ارسال‌ها در دسکتاپ](docs/screenshots/tab4-logs-desktop.png) |

| گزارش ارسال‌ها در موبایل |
| :---: |
| ![گزارش ارسال‌ها در موبایل](docs/screenshots/tab4-logs-mobile.png) |

---

<div dir="rtl" align="right">

## ویژگی‌های کلیدی

- **کارت‌به‌کارت مدرن بدون وابستگی برندی:** خواندن خودکار حساب‌های بانکی از تنظیمات ووکامرس (`woocommerce_bacs_accounts`) همراه با امکان تعریف شماره کارت، شبا و نام صاحب حساب جایگزین در تنظیمات رسیدبان، کپی تک‌کلیکی کارت و شبا و ارسال فرم فیش با `POST` استاندارد وردپرس (PRG) بدون قفل شدن صفحه تسویه‌حساب.
- **سخت‌گیری کامل امنیتی در دریافت فیش واریزی:**
  - احراز مالکیت قطعی سفارش با تطابق `order_key` و کنترل شناسه کاربر لاگین‌شده (`user_id > 0`) برای جلوگیری از `IDOR`.
  - بررسی توکن CSRF (`wp_verify_nonce`)، کنترل وضعیت‌های مجاز سفارش و جلوگیری از بازنویسی فیش سفارش‌های تکمیل‌شده.
  - محافظت در برابر بمب ابعادی (`4096×4096` پیکسل و سقف `16,000,000` پیکسل)، بازپخت پیکسل‌به‌پیکسل تصاویر (`JPG`، `PNG`، `WebP`) با کتابخانه `GD` برای پاک‌سازی کامل متادیتای EXIF و فایل‌های Polyglot، بررسی باینری PDF در برابر کلیدواژه‌های خطرناک (`/JavaScript`, `/JS`, `/Launch`, `/OpenAction`, `/AA`, `/EmbeddedFile`, `/RichMedia`, `<?php`) و تصادفی‌سازی نام فایل (`receipt-{order_id}-{hex}.{ext}`).
- **مدیریت فیش در پیشخوان ووکامرس (سازگار با HPOS و کلاسیک):**
  - متاباکس اختصاصی در صفحه ویرایش سفارش با پیش‌نمایش تصویر/PDF فیش، کد پیگیری، دکمه‌های تایید سریع وضعیت (`در حال انجام` / `تکمیل‌شده`) و دکمه ارسال مجدد یک‌کلیکی به پیام‌رسان.
  - ستون نشانگر وضعیت رسید در جدول سفارش‌ها و اعلان شمارنده فیش‌های در انتظار بررسی با کش ۵ دقیقه‌ای.
- **ارسال تصویر یا PDF فیش به تلگرام همراه با Fallback هوشمند:**
  - ارسال مستقیم تصویر با `sendPhoto` (تا ۱۰ مگابایت) و سند PDF با `sendDocument` (تا ۲۰ مگابایت) در قالب استاندارد `multipart/form-data`.
  - بازگشت خودکار (Fallback) به ارسال پیام متنی `sendMessage` همراه با لینک فیش در صورت بزرگ‌تر بودن حجم یا نبود دسترسی محلی به فایل.
  - جداسازی کلید رویدادهای ضدتکرار (`status_*` و `receipt_uploaded_*`) تا ارسال اعلان اولیه سفارش مانع ارسال تصویر فیش نشود.
- **بهینه‌سازی‌شده برای هاست‌های ایران و توسعه آینده:**
  - پشتیبانی از `Cloudflare Worker` برای عبور از محدودیت‌های شبکه با اعتبارسنجی ضد `SSRF` (`https://` اجباری، مسدودسازی IPهای خصوصی و لوکال، `redirection => 0` و `sslverify => true`).
  - صف غیرهمزمان `Action Scheduler` برای لحظه ثبت سفارش تا صفحه `/checkout/` هرگز منتظر پاسخ تلگرام نماند، به همراه گزینه ارسال فوری ۶ ثانیه‌ای و تلاش مجدد خودکار.
  - ابزارهای تشخیصی فوری داخل پنل: تست اتصال سرور (`getMe`)، دریافت خودکار `Chat ID` (`getUpdates`) و ارسال پیام تستی.
  - معماری کانال‌محور (`Channel_Interface`) آماده افزودن پیام‌رسان‌های بومی (مانند بله و روبیکا) در نسخه‌های آینده.

---

## نصب در وردپرس

1. آخرین فایل نصبی **`resid-ban.zip`** را از بخش [انتشارها (Releases)](https://github.com/SirAmiRTey/resid-ban/releases/latest) دانلود کنید.
2. در پیشخوان وردپرس به مسیر **افزونه‌ها ← افزودن افزونه ← بارگذاری افزونه** بروید.
3. فایل `resid-ban.zip` را بارگذاری و افزونه را فعال کنید.
4. از منوی **رسیدبان** (درست زیر منوی **پرداخت‌ها** در پیشخوان) تنظیمات کارت بانکی، توکن ربات تلگرام و قالب پیام را پیکربندی و اتصال سرور را با یک کلیک تست کنید.

> **نکته مهم هنگام دانلود:** برای نصب مستقیم روی وردپرس حتماً فایل آماده **`resid-ban.zip`** را از صفحه **Releases** دریافت کنید؛ فایل سورس مخزن شامل پوشه تست‌ها و اسکرین‌شات‌های مستندات است.

---

## راهنمای سریع Cloudflare Worker (برای هاست‌های ایران)

اگر هاست فروشگاه شما به صورت مستقیم به `api.telegram.org` دسترسی ندارد، در تب **پیام‌رسان‌ها** کد آماده `Cloudflare Worker` قرار داده شده است که تنها مسیرهای مجاز `/bot<token>/<method>` را با متد و بدنه کامل (`arrayBuffer` برای سازگاری کامل با آپلود `multipart/form-data` تصاویر و PDF) به سرور تلگرام منتقل می‌کند.

---

## متغیرهای قابل استفاده در قالب پیام

| متغیر | توضیح | متغیر | توضیح |
| :--- | :--- | :--- | :--- |
| `{order_id}` | شماره سفارش | `{payment_method}` | روش پرداخت |
| `{status}` | وضعیت فعلی سفارش | `{items}` | فهرست اقلام سفارش |
| `{customer_name}` | نام و نام خانوادگی مشتری | `{customer_note}` | یادداشت مشتری |
| `{phone}` | شماره تماس مشتری | `{tracking_code}` | کد پیگیری فیش بانکی |
| `{city}` | شهر مقصد | `{receipt_url}` | لینک فایل فیش بارگذاری‌شده |
| `{total}` | مبلغ کل (پاک‌سازی‌شده از تگ‌های HTML) | `{order_url}` | لینک مدیریت سفارش در پیشخوان |

---

## معماری فنی و ساختار فایل‌ها

- **بدون ابزار بیلد و بدون بار اضافی روی فروشگاه:** فایل‌های CSS/JS پنل فقط در صفحه تنظیمات و ویرایش سفارش بارگذاری می‌شوند و فایل‌های بخش مشتری **فقط** در صفحات `order-received` و `view-order` لود می‌گردند.
- **سیستم رنگ معنایی (`tokens.css`):** تمام استایل‌ها بر پایه توکن‌های معنایی `--rb-color-*` در فضای رنگی `OKLCH` طراحی شده و با پوسته پیش‌فرض قالب‌ها (از جمله Hello Elementor) تداخل استایل ندارد.
- **ایمنی داده‌های مالی هنگام حذف (`uninstall.php`):** با حذف افزونه فقط تنظیمات، کش‌ها و صف‌های زمان‌بندی پاک می‌شوند و فایل‌ها و متادیتای فیش‌های مالی سفارش‌ها دست‌نخورده باقی می‌مانند.

```text
resid-ban/
├── resid-ban.php                        # فایل اصلی بوتسترپ، گارد ووکامرس و اعلام سازگاری HPOS
├── uninstall.php                        # پاکسازی ایمن تنظیمات بدون حذف فیش‌های مالی مشتریان
├── includes/
│   ├── class-plugin.php                 # هماهنگ‌کننده سرویس‌ها و میانبر صفحه افزونه‌ها
│   ├── class-settings.php               # مدیریت تنظیمات، ماسک توکن و گارد SSRF برای پروکسی
│   ├── class-admin-page.php             # ثبت منوی رسیدبان زیر پرداخت‌ها و بارگذاری محدود Assetها
│   ├── class-rest-controller.php        # اندپوینت‌های REST برای تست اتصال، Chat ID و ذخیره تنظیمات
│   ├── class-receipt-handler.php        # نمایش کارت بانکی و دریافت/بازپخت/ضدعفونی فیش (POST)
│   ├── class-order-admin.php            # متاباکس سفارش (HPOS)، تایید سریع و ستون وضعیت رسید
│   ├── class-message-formatter.php      # جایگزینی متغیرها، پاکسازی HTML مبلغ و Escape تلگرام
│   ├── class-dispatcher.php             # صف Action Scheduler، ضدتکرار رویدادها و ثبت گزارش ارسال
│   └── channels/
│       ├── interface-channel.php        # قرارداد استاندارد کانال‌های اطلاع‌رسانی
│       └── class-telegram-channel.php   # پیاده‌سازی تلگرام (sendMessage، sendPhoto و sendDocument)
├── templates/
│   ├── admin-page.php                   # رابط تنظیمات ۴تبه‌ با راهنمای Cloudflare Worker
│   └── bank-card.php                    # کارت بانکی مدرن مشتری و فرم استاندارد بارگذاری فیش
├── assets/
│   ├── css/                             # tokens.css، admin.css، frontend.css و order-metabox.css
│   └── js/                              # admin.js، frontend.js و order-metabox.js
├── languages/
│   └── resid-ban.pot                    # فایل الگوی ترجمه
└── tests/
    └── run_tests.php                    # مجموعه تست واحد، امنیت آپلود، SSRF و قالب پیام
```

---

## تست و بررسی کیفیت (CLI)

برای اجرای بررسی نحوی PHP، بررسی فایل‌های جاوااسکریپت و اجرای مجموعه تست واحد (`run_tests.php`):

```bash
find . -name '*.php' -not -path './.git/*' -exec php -l {} +
node --check assets/js/*.js
php tests/run_tests.php
```

---

## امنیت و گزارش آسیب‌پذیری

در صورت مشاهده هرگونه باگ امنیتی، لطفاً از ثبت آن در Issue عمومی خودداری کرده و مطابق راهنمای فایل [SECURITY.md](SECURITY.md) گزارش دهید.

## مجوز انتشار

این افزونه تحت مجوز **GPL-2.0-or-later** منتشر شده است — برای جزئیات بیشتر فایل [LICENSE](LICENSE) را ببینید.

ساخته‌شده توسط [AmiR (SirAmiRTey)](https://siramirtey.ir)

</div>
