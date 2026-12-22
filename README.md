# PrimePortStudio

Laravel 13, PHP 8.3, Blade, ES modules and a portable esbuild-wasm build. Use a recent desktop Chrome or Edge on localhost or HTTPS with WebCodecs H.264 and AAC support. Browser capabilities depend on the device.

## cPanel

The main branch contains production dependencies and browser assets. Follow [the launch checklist](LAUNCH.md). No npm or Composer install is needed on the host. Keep the checkout outside the public web root and point the domain to the public subdirectory. Keep .env on the host only. Browser editing works over HTTPS. For hosted YouTube processing follow [the worker setup](HOSTED-WORKER.md). Users only need a browser.

## Local setup

The local app uses Laragon MySQL on 127.0.0.1:3306 and database `primeportstudio`. Open [phpMyAdmin](http://localhost/phpmyadmin/index.php?route=/database/structure&db=primeportstudio) to inspect the tables. For a fresh checkout, copy .env.example to .env, configure a dedicated MySQL database and set STUDIO_ADMIN_EMAIL and STUDIO_ADMIN_PASSWORD (14 characters minimum) before running these commands.

```sh
composer install
php artisan key:generate
php artisan migrate --seed
npm ci
npm run build
npm start
```

Open [PrimePortStudio](http://127.0.0.1:3131/create). The start script runs Laravel, the asset watcher and the dedicated database queue worker. For an existing web server run `npm run worker` separately. Restart the worker after PHP code changes. Set APP_URL to http://127.0.0.1:3131.

For local YouTube imports install Python with `python -m pip install "yt-dlp[default]"` (including the matching yt-dlp-ejs package), Node, and FFmpeg with ffprobe and drawtext. Set YOUTUBE_PYTHON and YOUTUBE_FFMPEG to the executable paths. For an isolated install use `python -m pip install --target storage/app/private/reel-python --upgrade "yt-dlp[default]"`. Keep the importer and its dependencies on compatible versions. Without a worker token only local loopback accepts desktop jobs. Use public recordings you have permission to process. When access is denied use your original via More options.

Use npm run dev to watch source changes. AdminSeeder creates the initial administrator once. It never resets an existing password. Change the initial password through Settings and remove STUDIO_ADMIN_PASSWORD from .env after initial setup. Customer registration signs in immediately without email confirmation or OTP. Alternatively, promote a trusted account via the server console and sign in again.

```sh
php artisan studio:admin owner@example.com
```

The administrative console is at /admin. Never promote a registration based only on its email address.

## Manual transfers

Open Admin → Accounts. Add a bank or wallet, or edit Meezan Bank, Easypaisa or JazzCash. Save the beneficiary name, account number, optional payment instructions and enable checkout. All methods start disabled. Customers select a plan in Billing and submit a transaction ID or confirmation text after transferring funds. Never ask for passwords, PINs or verification codes.

Open Admin → Payments and verify the reference, amount and recipient against your statement. Check for previous use of the transaction ID. The automated duplicate check covers identical text for the same method after whitespace and case normalization. Different messages can describe the same transfer. Approve or decline with an optional customer-visible note. Declined customers can submit a corrected reference. A pending request leaves existing access unchanged.

## Blog and images

Use /admin/blog to write, publish, unpublish or remove articles. Titles generate permanent slugs on first save. The summary supplies the search description. Use Markdown headings starting at level two and add meaningful cover text. The optional command `php artisan db:seed --class=EditorialSeeder` imports the three starter guides once an administrator exists. Review them before public launch. Contact messages appear at /admin/inbox. Respond using your own email and remove messages after handling.

Enable PHP GD with JPEG, PNG and WebP support. Use the ImageStore validation rule, ImageStore::save and data-image on new image inputs. Store a file path in the record. Only the server-generated WebP is retained in storage/app/private/images. Blog covers target 1600 pixels and 160 KB. Profile photos are separate, resized locally up to 320 pixels and saved only in IndexedDB. Server input limits are 12 MiB, 24 megapixels and 9000 pixels per edge. Browser resizing is optional. Back up this private folder with MySQL. No public storage link is needed. For release checks see [Launch checklist](LAUNCH.md).

## Media and trust boundaries

- Laravel keeps account and session state, manual orders and subscriptions, administrative audit records and daily quotas. Contact inbox messages are explicitly submitted to support. Studio requests send numeric settings, source type, clip count and random access identifiers for validation. Browser-only file and direct imports keep source media and edits on the device. The former projects and clips tables are unused.
- Browser providers accept local files or direct HTTPS video responses with cross-origin permission, a video MIME type and a declared size up to 500 MB. Hosted YouTube jobs use the [owner worker](HOSTED-WORKER.md). In local mode the Laravel queue temporarily holds encrypted work instructions including the video ID. The same PC downloads, analyzes and prepares previews in a private temporary directory. The worker removes files after import or cancellation, with a one-hour cleanup job for abandoned sessions. Keep the worker running for cleanup. Time parameters seek the local preview. Avoid personal credentials in links.
- MediaBunny streams decoded audio and samples small frames. A dedicated worker ranks nonoverlapping windows using energy, changes in level, quiet boundaries and visual differences. The engine has no transcript or semantic understanding. Scores are heuristic. Inspect transitions and subjects before publishing.
- The tab or desktop worker creates 288 × 512 watermarked previews. After server authorization it renders clean center-cropped H.264/AAC MP4 at 30 fps, using the smallest selected cap. Silent inputs can produce silent video. Shared output serves all selected platforms. Local intros and outros persist per account in IndexedDB until removed. Avoid shared browser profiles.
- JSZip builds archives in memory. Export small batches on memory-constrained devices. Navigating away can lose local media. A pending YouTube job can resume on reload in the same tab. Cancellation is cooperative and may wait for a codec or ZIP operation. The browser performs final encoding and ZIP assembly.
- A video counts at preview completion. Download access is granted per distinct clip slot per Pakistan calendar day, including each ZIP entry. Same-day retries of the slot are free, even if the original save failed. Midnight in Asia/Karachi resets both counters. DailyQuota stores one row per account with totals and opaque retry keys. A Laravel encrypted permit held by the browser binds clip count, account and branding permissions for up to seven calendar days. Clearing local storage cannot reset server counts. A browser owner can still modify rendering code and client-reported metadata. Strong control over the actual output bytes would require a trusted rendering service.

## Billing and deployment

Basic includes one source and three distinct downloads per day. Creator costs PKR 1,000 per month for 5 sources and 25 downloads daily. Premium costs PKR 2,500 per month for 15 sources and 100 downloads daily. Edit plans and presets in /admin. Plan 1 is the fallback. ManualGateway creates a pending payment. Independently verify funds before marking paid. No card details, online settlement or recurring charges are handled. Same-plan renewals extend existing access. Cancellation ends access immediately. Expiry is reconciled on membership access. Bind a new PaymentGatewayInterface implementation for a live provider and implement its authenticated, idempotent settlement events separately.

Before public use, configure MySQL, a unique APP_KEY, APP_ENV=production, APP_DEBUG=false, HTTPS APP_URL, SESSION_SECURE_COOKIE=true, SMTP and a monitored MAIL_FROM_ADDRESS. Local reset links use the log mailer. Set the web root to public, restrict trusted hostnames at the web server, protect logs, run migrations with seed data and build static assets. Run php artisan schedule:run every minute to remove stale daily counters hourly. Review pricing, policies, support details and jurisdiction-specific terms before accepting payments. Verify on your hosting, target devices and longest expected recordings.

## Tests

Run php artisan test for isolated SQLite feature tests. For the optional Chrome smoke tests use Node 24, installed Chrome and FFmpeg. From PowerShell in a fresh QA workspace run the following in a separate terminal.

```powershell
New-Item -ItemType Directory -Force storage/qa
$env:DB_CONNECTION = "sqlite"
$env:DB_DATABASE = "$($PWD.Path)\storage\qa\test.sqlite"
New-Item -ItemType File -Path $env:DB_DATABASE
php artisan migrate --seed
php artisan serve --host=127.0.0.1 --port=8020 --no-reload
```

In another terminal run the following. The paid test sets the fixture membership in the isolated database. Laravel tests exercise actual payment approval and refusal.

```sh
ffmpeg -f lavfi -i testsrc2=size=640x360:rate=24:duration=22 -f lavfi -i sine=frequency=600:duration=22 -c:v libx264 -preset ultrafast -c:a aac storage/test.mp4
ffmpeg -i storage/test.mp4 -t 1 -c:v libx264 -c:a aac storage/brand.mp4
node tests/browser.mjs
node tests/browser.mjs --paid
```

Inspect storage/export.zip and storage/branded.mp4. Remove the generated fixtures, screenshots and QA database after testing.

For the end-to-end checkout test use a separate SQLite file under storage/qa, the same test setup on port 8021 and run `node tests/checkout.mjs`. It creates a test receiving account and customer. Never point this test server at your normal database.
