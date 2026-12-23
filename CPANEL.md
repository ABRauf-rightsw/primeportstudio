# PrimePortStudio on cPanel

Keep the fixed document root for **https://primeportofficial.com**. Use the prebuilt main branch containing this deployment configuration. No domain root change, server build, persistent video worker or storage symlink is required.

```text
$HOME/
  primeportstudio/           private Git checkout, never a domain or alias
    .env                     host only
    app/ bootstrap/ config/ database/ storage/ vendor/ tools/
    artisan composer.json composer.lock
    public/                  original Laravel front controller and build
    deploy/cpanel/           deployment templates and publisher
  public_html/               only this directory is web accessible
    .htaccess index.php      from deploy/cpanel/public_html/
    build/ *.webp mark.svg favicon.ico
```

## Path audit

- The repository root .htaccess is a Laragon guard that denies non-public paths. Never copy it to public_html. The original public/.htaccess strips trailing slashes with a 301 and dispatches missing files to index.php. Neither file redirects to /public. Leave both intact.
- The original public/index.php uses its own parent directory for maintenance mode, Composer and bootstrap. The cPanel wrapper includes that file from the sibling checkout, keeping Laravel public_path() and Blade filemtime() tied to the original release. Republish matching assets after every update.
- build.mjs uses esbuild, with no Vite manifest or dev server dependency. Blade references /build/app.js and /build/app.css. Fonts, module chunks, rank.worker.js, images and same-origin requests assume the domain root. There is no /public prefix or application subdirectory. Keep ASSET_URL unset.
- No storage link is needed. Laravel defines a public disk and optional link, but image files use the private disk and controller routes such as /covers/{file}. This deployment deliberately denies /storage, including framework temporary storage URLs. Do not run storage:link or expose storage through an alias.
- The cPanel rules pass Authorization and X-XSRF-Token through and dispatch requests internally without a 301. They do not rewrite to a different host, force a scheme, or add API or WebSocket routes. The app registers web routes and /up. Sanctum and a realtime server are not configured here.

## Initial deployment

1. Back up any existing site, database and hidden files outside the web root. Start with a dedicated public_html. Move old index files, application copies, nested checkouts, backups and symlinks out of it. Preserve .well-known and cPanel-managed files. The publisher never cleans unrelated files. Check that no addon domain, alias or symlink exposes the private checkout.
2. In cPanel Git Version Control clone main to **$HOME/primeportstudio** (enter the actual home path). Use PHP 8.3+ for the domain and CLI with cURL, OpenSSL, MySQL, GD/WebP and Laravel's extensions. PHP must be able to read the sibling checkout under open_basedir and write storage and bootstrap/cache. Require Apache 2.4 or a compatible server allowing rewrite rules, DirectoryIndex and Options overrides. If Options is forbidden, have the host disable indexes and MultiViews and omit only that directive from the installed file.
3. Enable TLS. Use just one HTTP-to-HTTPS redirect at the host or edge. Remove legacy redirects to /public, index.php or a subfolder, including cPanel Redirects. Do not add a second HTTPS redirect behind a proxy. Confirm Laravel sees HTTPS before allowing sign-in.
4. In File Manager enable **Show Hidden Files**. If public_html/.htaccess exists, retain the host-generated PHP handler blocks and merge the entire deploy/cpanel/public_html/.htaccess including its marker. Remove conflicting application rules. The script installs missing entry files and stops on an unrecognized .htaccess or a different index.php. Review entry file changes manually on future upgrades.
5. Put the production .env in **$HOME/primeportstudio/.env** with owner-only permissions where supported. Keep the existing APP_KEY stable on upgrades. For a fresh install set a unique key, database credentials and initial admin settings per README. Use these production overrides.

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://primeportofficial.com
SESSION_DOMAIN=null
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
SESSION_ENCRYPT=true
DB_CONNECTION=mysql
FILESYSTEM_DISK=local
QUEUE_CONNECTION=sync
CACHE_STORE=database
SESSION_DRIVER=database
```

Leave ASSET_URL and SANCTUM_STATEFUL_DOMAINS unset. Configure production mail for password reset delivery.

Before opening the site, run in cPanel Terminal

```sh
cd "$HOME/primeportstudio"
php artisan migrate --force
php artisan db:seed --force
php artisan optimize:clear
```

Only seed on initial setup or a planned seed update. Remove the initial admin password from .env after seeding.

In Git Version Control use **Deploy HEAD Commit** to run .cpanel.yml. On updates use **Update from Remote**, apply required migrations, clear caches, then **Deploy HEAD Commit**. Pulling alone does not refresh the public files. If the deployment button is unavailable, run `/bin/bash "$HOME/primeportstudio/deploy/cpanel/publish.sh"` or copy only the files listed in the layout via File Manager. Use the two entry templates, never the originals from public/. No npm or Composer install is needed on the host. Keep staging files and rollback copies outside public_html.

## Post-deploy verification

Run these GET requests from a terminal. Responses go to /dev/null so a misconfiguration cannot print secret contents. The first group must show 200, zero redirects and the expected content type. The private paths must give 403 or 404 directly, never a login page, redirect or successful response.

```sh
site=https://primeportofficial.com
for path in / /login /login/ /blog /up /robots.txt /sitemap.xml /build/app.css /build/app.js /build/rank.worker.js /mark.svg /ride.webp; do
  curl -sS -L --max-redirs 3 -o /dev/null -w "$path %{http_code} %{num_redirects} %{content_type}\n" "$site$path"
done
for path in /.env /.env.example /.git/config /.htaccess /storage/logs/laravel.log /storage/app/private/secret.txt /storage/framework/sessions/test /vendor/autoload.php /artisan /composer.json /composer.lock /public/index.php /primeportstudio/.env; do
  curl -sS -o /dev/null -w "$path %{http_code}\n" "$site$path"
done
for url in http://primeportofficial.com/ "$site/dashboard"; do
  curl -sS -L --max-redirs 3 -o /dev/null -w '%{http_code} %{num_redirects} %{url_effective}\n' "$url"
done
curl -sS -H 'Accept: application/json' -o /dev/null -w '%{http_code}\n' "$site/dashboard"
curl -sS -X POST -o /dev/null -w '%{http_code}\n' "$site/login"
```

Expect HTTP to finish on the HTTPS homepage after one redirect. The signed-out dashboard should finish on /login after one redirect. JSON requests should get 401 and a login POST without a CSRF token should get 419. A curl redirect-limit error fails verification. In a browser, sign in, refresh /dashboard, open /create and sign out. Check DevTools for JS, CSS, fonts and images loading with correct MIME types and no mixed content. Verify a published cover loads via /covers/ and an unpublished cover is unavailable when signed out. If a private URL returns content, take the site offline and remove the exposed files or alias before continuing.

## Hosting requirements for public YouTube links

The importer prefers the bundled Python zipapp when the domain has Python 3.11+ with SSL and zlib. No pip install, daemon or background worker is required. Otherwise it selects the standalone Linux executable. Both paths need proc_open. QuickJS should be executable. The .pyz is read as data and needs no execute permission.

On CloudLinux the importer also checks versioned Python 3.11–3.14 installations under /opt/alt, even if python3 defaults to 3.9. Only an interpreter that passes the version, SSL and zlib checks is selected. To prefer a particular interpreter, set YOUTUBE_PYTHON to its verified absolute path (for example /opt/alt/python312/bin/python3.12) in .env, run php artisan config:clear and check for "Python zipapp selected" in the admin overview and CLI. If neither runtime works, ask the host to investigate library mapping permissions and account memory limits. Do not change system mount options.

Check **Admin → YouTube import** on the overview page after deployment. This check uses the domain's PHP handler, which may differ from the terminal. If it reports direct streams only, check that YOUTUBE_PHP_ONLY is false, the two bundled files exist and are executable, and the host allows proc_open for this domain. With the provider's permission, restore missing execute bits on the original bundled files from the checkout with `chmod 755 tools/linux-x64/2026.12.12/yt-dlp tools/linux-x64/0.18.0/qjs`. Never change permissions recursively.

Run `php artisan studio:youtube-check VIDEO_ID` from the checkout with the 11-character ID of a public recording to test resolution and the first block of each track. This uses no account quota and saves no recording. A successful terminal test does not establish web PHP permissions. A sign-in request from YouTube can affect public links. If the provider disallows execution and YouTube offers no direct stream, users can still use local files or accessible direct media URLs.

The importer needs Linux x86-64, a compatible glibc environment, PHP proc_open, permission to run the two files under tools/linux-x64 and a writable executable temporary directory for the standalone importer. The repository sets the executable bits. Hosting restrictions, network access to YouTube and Google Video, IP restrictions, stream availability and HTTP timeouts may prevent imports. Verify the hosting provider permits this usage. When execution is unavailable, the PHP-only path can use direct public MP4 tracks exposed on the watch page. Set YOUTUBE_PHP_ONLY=true to select it explicitly. This fallback cannot resolve all watch links. Local file and permitted direct link editing work independently.

No video uploads to Laravel are needed for local files. For YouTube, Laravel resolves the selected recording on demand, issues a short-lived encrypted transfer ticket and forwards authenticated 1 MiB parts without retaining a video library. The browser handles audio and scene analysis, preview encoding, editing and ZIP export. Keep the tab open and use Chrome or Edge with H.264/AAC support. The account lock expires after three minutes without a heartbeat and normally releases immediately after preview creation or cancellation.

## Capacity

Concurrent users consume CPU and memory on their own devices. Each YouTube transfer still uses hosting traffic in both directions. A 300 MB source at 100 simultaneous downloads represents roughly 30 GB inbound and 30 GB outbound. Limits on PHP processes, outbound network, bandwidth and timeouts still apply. Measure representative concurrent workloads on the actual host before increasing traffic. The project does not claim unlimited concurrency.

## Included tools

The Linux executables are unmodified standalone programs, invoked only to obtain public recording metadata. They are separate from the PHP application. Versions, checksums, licensing information and upstream source are listed in [tools/linux-x64/NOTICE.md](tools/linux-x64/NOTICE.md).
