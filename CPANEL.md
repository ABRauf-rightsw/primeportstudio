# PrimePortStudio on cPanel

Deploy GitHub main with the application outside the web root. Set the domain document root to public. The repository includes production Composer dependencies, compiled assets and the standalone Linux x86-64 importer. No desktop bridge, persistent queue listener, scheduled command, Node install, Python install or FFmpeg server is required for this deployment.

## Initial deployment

Use PHP 8.3 or later with cURL, OpenSSL, MySQL, GD, and the extensions required by Laravel. Enable HTTPS. Give the PHP account write access to storage and bootstrap/cache. Supply your production .env outside public. Use APP_ENV=production, APP_DEBUG=false, a stable APP_KEY, APP_URL, MySQL credentials, and secure session cookies. The old REEL_WORKER_TOKEN is unused and can be removed.

Run from the checkout:

```sh
php artisan migrate --force
php artisan db:seed --force
php artisan optimize:clear
```

Only seed on initial setup or a planned seed update. Use the initial admin credentials described in README. Pull main for updates and run migrations and optimize:clear as needed.

## Hosting requirements for public YouTube links

The importer needs Linux x86-64, a compatible glibc environment, PHP proc_open, permission to run the two files under tools/linux-x64 and a writable executable temporary directory for the standalone importer. The repository sets the executable bits. Hosting restrictions, network access to YouTube and Google Video, IP restrictions, stream availability and HTTP timeouts may prevent imports. Verify the hosting provider permits this usage. When execution is unavailable, the PHP-only path can use direct public MP4 tracks exposed on the watch page. Set YOUTUBE_PHP_ONLY=true to select it explicitly. This fallback cannot resolve all watch links. Local file and permitted direct link editing work independently.

No video uploads to Laravel are needed for local files. For YouTube, Laravel resolves the selected recording on demand, issues a short-lived encrypted transfer ticket and forwards authenticated 1 MiB parts without retaining a video library. The browser handles audio and scene analysis, preview encoding, editing and ZIP export. Keep the tab open and use Chrome or Edge with H.264/AAC support. The account lock expires after three minutes without a heartbeat and normally releases immediately after preview creation or cancellation.

## Capacity

Concurrent users consume CPU and memory on their own devices. Each YouTube transfer still uses hosting traffic in both directions. A 300 MB source at 100 simultaneous downloads represents roughly 30 GB inbound and 30 GB outbound. Limits on PHP processes, outbound network, bandwidth and timeouts still apply. Measure representative concurrent workloads on the actual host before increasing traffic. The project does not claim unlimited concurrency.

## Included tools

The Linux executables are unmodified standalone programs, invoked only to obtain public recording metadata. They are separate from the PHP application. Versions, checksums, licensing information and upstream source are listed in [tools/linux-x64/NOTICE.md](tools/linux-x64/NOTICE.md).
