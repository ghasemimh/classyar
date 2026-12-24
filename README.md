# Classyar (Overview)

## What This Project Is
Classyar is a custom PHP web application for school/class management integrated with Moodle.
Main capabilities include categories, rooms, courses, teachers, terms, scheduling/program, and enrollment management.

## Tech Structure
- Entry point: `index.php`
- Core routing: `app/core/router.php`, `app/core/routes.php`
- App layers:
  - Controllers: `app/controllers`
  - Models: `app/models`
  - Views: `app/views`
- Services:
  - Moodle API integration: `app/services/moodleAPI.php`
  - Update utility: `app/services/updater.php`
- Database schema/data: `data/*.sql`

## Auth & Session Flow
- ورود فقط با **LTI 1.3** است. مودل = Platform، کلاسیار = Tool. کلاسیار به فایل یا سشن مودل وابسته نیست و می‌تواند روی هر هاست اجرا شود.
- کاربر در مودل روی ابزار «کلاسیار» کلیک می‌کند ← مودل او را به `/lti/login` می‌فرستد ← کلاسیار به مودل `/mod/lti/auth.php` درخواست احراز می‌دهد ← مودل `id_token` امضاشده را به `/lti/launch` POST می‌کند ← کلاسیار امضا را با کلید عمومی مودل بررسی و سشن خودش (`$CFG->sessionname`) را می‌سازد.
- هویت (`sub` = شناسه‌ی کاربر در مودل) از LTI می‌آید؛ نقش از جدول `users` کلاسیار؛ اطلاعات پروفایل از وب‌سرویس مودل (و کش محلی `user_profiles` برای زمان قطعی؛ ورود اضطراری مدیر: `/login/emergency`).
- اگر کاربر مودل در دیتابیس کلاسیار نباشد: با `$LTI->autocreate_students = true` دانش‌آموز ساخته می‌شود، وگرنه ورود رد می‌شود.

## Main Modules (Routes)
- Category management
- Room management
- Course management
- Teacher management
- Term management
- Program/Scheduling
- Enrollment (student/admin modes)
- Settings

## Setup
1. PHP 8+ با `curl`, `openssl`, `pdo_mysql`, `mbstring`, `zip` و MySQL/MariaDB.
2. یک دیتابیس خالی بساز (`utf8mb4_unicode_ci`)، فایل‌ها را آپلود کن و آدرس سایت را باز کن؛ **نصب‌کننده‌ی وبی** مراحل را راهنمایی می‌کند و `app/config.php` را می‌سازد.
3. (دستی) به‌جای نصب‌کننده: `app/config.sample.php` را به `app/config.php` کپی و پر کن؛ جدول‌ها (`app/schema/schema.sql`) و مهاجرت‌ها (`app/migrations/`) خودکار ساخته می‌شوند.
4. پوشه‌ی `data/` باید برای وب‌سرور قابل نوشتن باشد.

## لایه‌های تنظیمات
`app/config.php` (اسرار هر نصب) ← `app/defaults.php` (پیش‌فرض کد) ← جدول `settings` (از صفحه‌ی تنظیمات).

## روش‌های ورود
در «تنظیمات ← ورود» یکی یا هر دو روش را فعال کن:
- **LTI 1.3**: کلیک روی ابزار «کلاسیار» داخل مودل (بخش «نصب (مودل)» پایین).
- **نام‌کاربری و رمز مودل**: صفحه‌ی `/login`؛ نیاز به سرویس `moodle_mobile_app` (یا `$MDL->login_service`) در مودل. فقط روی HTTPS استفاده کن.

راه نجات: در `app/config.php` بنویس `$CFG->authmethods_force = 'lti,password';` و بعد برش دار.

## نصب (مودل)
1. در مودل: Site administration ← Plugins ← Activity modules ← External tool ← Manage tools ← configure a tool manually.
2. مقادیر فرم:

   | فیلد | مقدار |
   |---|---|
   | Tool URL | `{wwwroot}/` |
   | LTI version | LTI 1.3 |
   | Public key type | RSA key (محتوای `lti-public-key.pem`) |
   | Initiate login URL | `{wwwroot}/lti/login` |
   | Redirection URI(s) | `{wwwroot}/lti/launch` |
   | Tool configuration usage | Show in activity chooser and as a preconfigured tool |
   | Default launch container | New window |
   | Services / Privacy | همه Do not use / Never |

3. از «View configuration details»، `Client ID` و `Deployment ID` را در `app/config.php` (بلوک `$LTI`) بگذار.
4. در صفحه‌ی اول مودل (یا یک درس) یک فعالیت External tool بساز تا کاربران از آنجا وارد شوند.
5. روی هاست ویندوز/XAMPP اگر مودل خطای `openssl.cnf` داد، در `config.php` مودل `putenv('OPENSSL_CONF=...')` بگذار.

## آپدیت
- از «تنظیمات ← آپدیت»: بررسی، نصب، آپلود دستی zip (با SHA-256 اختیاری)، حالت تعمیر، بازگشت به نسخه‌ی قبل و دیدن تغییرات نسخه‌ها.
- آپدیت از **Release گیت‌هاب** انجام می‌شود و فقط با **checksum** درست نصب می‌شود؛ پیش از نصب: manifest فایل‌ها، سینتکس PHP، حالت تعمیر و پشتیبان دیتابیس و فایل‌ها. اگر در ۱۵ دقیقهٔ اول چند خطای بحرانی رخ دهد، خودکار به نسخهٔ قبل برمی‌گردد.
- فایل‌های `app/config.php` و پوشه‌ی `data` توسط آپدیتر دست‌نخورده می‌مانند.
- `$CFG->updater_repo` / `$CFG->updater_branch` (فورک‌ها) و `$CFG->updater_require_checksum = true` (فقط Release دارای checksum) در `config.php` قابل تنظیم است.

## پشتیبان و سلامت
- **پشتیبان‌ها** (`/backups`): پشتیبان دستی، روزانهٔ خودکار (اجرای تنبل یا `php tools/backup-cron.php` با cron)، دانلود، بازیابی امن با پشتیبان ایمنی و برگشت خودکار.
- **سلامت سامانه** (`/health`): بررسی دیتابیس، پوشه‌ها، مجوزها، منابع PHP، پشتیبان‌ها و نمایش و فیلتر لاگ‌ها.

## سرعت و استقلال از مودل (3.9.0)
- **کش محلی کاربران** (`user_profiles`) با همگام‌سازی پس‌زمینه؛ روی سرور بدون `fastcgi_finish_request` یک cron بگذارید: `php tools/user-sync-cron.php` (برای پر کردن اولیه `--all`).
- **ورود اضطراری مدیر** هنگام قطعی مودل: پیش‌فرض خاموش؛ با `php tools/local-admin.php` (`create`، `mode outage`، `ips`) تنظیم می‌شود، فقط از خط فرمان.
- **سشن و فشرده‌سازی:** قفل سشن پیش از کنترلر آزاد می‌شود و پاسخ‌ها gzip می‌شوند (خاموش‌کردن gzip: `$CFG->compress = false`).

## ظاهر و برند از پنل (3.10.0)
- **تنظیمات ← ظاهر** (مدیر): لوگو و favicon (با پیش‌نمایش پیش از آپلود)، رنگ اصلی، قالب‌های آماده، سبک **شیشهٔ مایع** (Liquid Glass) و **تم پیش‌فرض** نام‌دار. کاربران از «ظاهر من» همین قالب‌ها و تم‌ها را انتخاب می‌کنند.
- **تم دلخواه** (تا ۱۲): «ذخیره به‌عنوان تم» از مقدارهای فعلی کنترل‌ها؛ تغییر نام، حذف و «تعیین به‌عنوان پیش‌فرض سایت».
- **فونت‌ها** (WOFF2/WOFF/TTF/OTF، تا ۱ مگابایت و ۶ فونت): آپلود و حذف از همین صفحه. فایل‌ها در `data/fonts` می‌مانند (در پشتیبان پایگاه‌داده نیستند، از آپدیت سالم می‌مانند) و از مسیر `font/{id}` سرو می‌شوند.
- پیش‌نیازی ندارد: جدول یا مهاجرت جدید نیست و فقط تنظیم‌های پنهان به `settings` اضافه می‌شود.

## کاربران و ردپای کارها (3.11.0)
- **لاگ فعالیت** و **ورود به‌جای کاربر** فقط برای مدیر است؛ دکمهٔ ورود به‌جای کاربر در صفحهٔ «کاربران» است.
- **خطاهای سینک** در منوی «مدیریت»؛ **پیش‌نیازها** در «سلامت سامانه».

## اعلان‌ها، پیام‌ها و راهنما (3.12.0)
- **اعلان‌ها:** زنگوله و صفحهٔ `notifications`؛ ارسال همگانی با قابلیت `notifications.send`.
- **پیام‌ها:** صفحهٔ `messages`. **جستجو:** Ctrl+K. **تور:** از منوی کاربر دوباره دیده می‌شود.
- دریافت لحظه‌ای با polling سبک است و سرویس یا cron تازه‌ای نمی‌خواهد.

## انتشار (برای توسعه‌دهنده)
1. `app/version.json`، `CHANGELOG.md` (ورودی `## [X.Y.Z] — تاریخ`) و `ROADMAP.md` (✅) را همگام کن.
2. `php tools/build-release.php` را محلی اجرا کن (همگامی، لینت، manifest، zip، `.sha256` در `dist/`).
3. `git tag vX.Y.Z && git push origin vX.Y.Z` → Workflow «Release» تست‌ها را می‌گذراند و Release را با zip و `.sha256` منتشر می‌کند؛ آپدیتر پنل همین را می‌گیرد.
- تغییرات هر نسخه و اقدام‌های لازم در `CHANGELOG.md` است؛ برنامه‌ی نسخه‌های بعد در `ROADMAP.md`.

## Current Priorities
See `tasks.md` for confirmed, later, and design-phase tasks.
