# PrimePortStudio on shared hosting

Customers paste a public YouTube link on the HTTPS site and select Create Shorts. They need no desktop installation. The browser handles edits and final MP4 and ZIP export. The owner runs the video worker on a separate computer with outbound HTTPS access. No inbound port, tunnel, cron job, npm, FFmpeg or persistent PHP worker is required on cPanel.

## First setup

1. Pull the GitHub main branch on cPanel. Set the web root to public, keep the repository and .env outside it and use PHP 8.3 or later with MySQL. Follow [the launch checklist](LAUNCH.md). Use a unique stable APP_KEY, APP_ENV=production, APP_DEBUG=false, the HTTPS APP_URL, and database credentials. Make storage and bootstrap/cache writable by PHP.
2. On the owner's PC, use Node 22 or newer, Python 3.11 or newer with yt-dlp[default], and FFmpeg with ffprobe and drawtext. The local project already has a private .env.worker file. On a fresh worker checkout run `npm run hosted-worker` once to generate it. Keep this file private.
3. In .env.worker set REEL_SITE_URL to the final HTTPS origin, for example https://studio.example.com. Use the canonical address that does not redirect. Copy just the generated REEL_WORKER_TOKEN line into cPanel's .env. Keep the same value on both ends. Never put it in JavaScript or Git. Leave REEL_WORKER_TOKEN out of the local Laravel .env to keep desktop mode. Optional YOUTUBE_PYTHON and YOUTUBE_FFMPEG executable paths in .env.worker override the local .env paths.
4. Run the following on cPanel from the application directory. Seed only on first installation or when planned.

```sh
php artisan migrate --force
php artisan db:seed --force
php artisan optimize:clear
```

5. On the owner's PC run `npm run hosted-worker` from the project folder. Leave the worker online. A separate always-on computer can run the same command. Start with REEL_CONCURRENCY=2. Each slot uses CPU, RAM, temporary disk and upload bandwidth. Restart the worker after updating its scripts or settings.

## Operation

Each account has one YouTube job at a time across browsers and devices. Additional accounts queue when slots are full. The site checks worker availability before accepting jobs. A worker that stops reporting is considered offline after 90 seconds. If a tab is lost, starting a new job offers to cancel the previous one. Credits are checked separately and charged at preview completion.

The worker polls /api/reel-worker/claim over HTTPS. The host must pass the Authorization header to PHP, accept 1 MiB binary POST bodies under /api/reel-worker and allow large authenticated MP4 responses. The worker never receives account passwords or the application key. Public streams can still be unavailable or restricted by the source.

The worker uses a temporary folder per job and removes it when processing and transfer end. The host holds encrypted job instructions and progress in reel_tasks and temporary MP4 files outside public in storage/app/private/reel-transfers. Exclude this directory from backups. Allow disk and bandwidth for both source and previews, up to 500 MB plus 300 MB per job. The browser requests removal after import or cancellation. Queued tasks expire after 30 minutes, interrupted workers after 3 minutes without updates, and completed unclaimed transfers after 15 minutes. Cleanup runs on worker polls, submissions and periodically on site traffic. With no traffic and no worker, expired files remain until cleanup resumes. A forced power-off can also leave temporary PC files.

For troubleshooting check the worker console, HTTPS URL, matching token, database migrations and hosting upload limits. Keep API credentials and private footage out of logs. Rotate the token on both ends if exposed.
