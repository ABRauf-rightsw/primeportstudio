# PrimePortStudio launch checklist

## Hosting and URLs

See [the cPanel guide](CPANEL.md) for the on-demand importer and resource limits.

1. Deploy the Laravel application on a PHP 8.3 host with MySQL, GD with WebP support, HTTPS, writable private storage and a dedicated public web root. The [Squarespace site builder](https://support.squarespace.com/hc/en-us/articles/205815928-Ways-to-add-custom-code-to-your-site) does not run PHP or SQL.
2. Follow the [Squarespace domain instructions](https://support.squarespace.com/hc/en-us/articles/215744668-Point-a-Squarespace-domain-to-another-site) using the records supplied by the actual host. Preserve existing mail records. Use the main domain for Laravel when it owns the public content. If a separate Squarespace site occupies that address, use a dedicated subdomain for Laravel and link to it. Avoid publishing copies of articles on both sites.
3. Set APP_URL to the chosen HTTPS origin, APP_ENV to production, APP_DEBUG to false, SESSION_SECURE_COOKIE to true and configure SMTP. Use a host allowlist, redirect alternate hosts and HTTP to the canonical origin with permanent redirects and configure trusted proxies for TLS termination. Add permanent redirects for any previous article URLs. Keep the root private and expose only public assets and the Laravel front controller.
4. The GitHub main branch includes production Composer dependencies and compiled assets. In cPanel use Update from Remote on main. Use Deploy HEAD Commit to publish assets to the fixed public_html directory per [CPANEL.md](CPANEL.md). Place .env in the private checkout with a unique, stable APP_KEY and MySQL settings. Run php artisan migrate --force, php artisan db:seed --force on first install with unique initial administrator credentials, and php artisan optimize:clear. Protect configuration caches as secrets. Move both database and private image files when migrating existing content. Keep paths stable.

## Search

- Confirm /robots.txt lists the public HTTPS sitemap and /sitemap.xml contains the expected article URLs. Open each canonical address without signing in. Inspect article titles, summaries, publication dates and cover accessibility. Verify [BlogPosting markup](https://developers.google.com/search/docs/appearance/structured-data/article) with the [Rich Results Test](https://search.google.com/test/rich-results).
- Verify the domain in [Search Console](https://search.google.com/search-console/), submit the sitemap and check indexing and Core Web Vitals after launch. Review original articles, rights, ownership, support, privacy and payment policies before publication. Test the contact inbox on the public domain.

## AdSense

- Follow Google's [site readiness guidance](https://support.google.com/adsense/answer/7299563). Review each public page for original value, working navigation, rights and quality. Keep advertising off admin, account, authentication, checkout and private video screens. No ad scripts ship in this build.
- Get the publisher ID from your own [AdSense account](https://support.google.com/adsense/answer/12169212). Set ADSENSE_PUBLISHER_ID to pub- followed by the 16 digits and rebuild the Laravel config cache. Verify the homepage account meta tag and /ads.txt. A missing or malformed ID intentionally leaves the tag out and returns 404 for ads.txt. If the main domain serves a separate platform, coordinate ads.txt at the root domain as well. Preserve any existing authorized sellers.
- Before enabling advertising, update the privacy and cookie notice for actual providers, purposes, storage and choices. Configure a [Google-certified consent platform where required](https://support.google.com/adsense/answer/7670013) for the traffic and ad formats served, including applicable EEA, UK and Swiss requirements. Test consent and withdrawal. Integrate approved tags and narrowly adjust BrowserHeaders CSP for the selected services. Never insert an ad near a video control, download or payment button. Reserve layout space to prevent movement.
- Request review through AdSense. Neither this configuration nor a particular article count guarantees approval. No domain, provider credentials, live advertising or consent manager was configured by this local build.
