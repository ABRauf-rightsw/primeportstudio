#!/bin/bash
set -euo pipefail
umask 022
cd "$HOME/primeportstudio"
web="$HOME/public_html"
entry=deploy/cpanel/public_html
fail() { echo "$1" >&2; exit 1; }

[[ -d "$web" && ! -L "$web" && ! -L "$web/build" ]] || fail "Expected a real public_html and no build symlink."
[[ -f vendor/autoload.php && -f public/index.php && -f public/build/app.js && -f public/build/app.css && -f public/build/rank.worker.js ]] || fail "Incomplete checkout. Use the prebuilt main branch."
[[ ! -L public && ! -L public/build ]] || fail "Refusing linked asset directories."
for path in .env .git storage vendor artisan composer.json composer.lock index.html; do
    [[ ! -e "$web/$path" && ! -L "$web/$path" ]] || fail "Review public_html/$path before deployment."
done

# Install the entry files once. Preserve cPanel's PHP handler on later releases.
for name in .htaccess index.php; do
    target="$web/$name"
    [[ ! -L "$target" ]] || fail "Refusing linked $target"
    if [[ -e "$target" ]]; then
        [[ -f "$target" ]] || fail "Expected a file at $target"
        if [[ "$name" == .htaccess ]]; then
            grep -Fqx '# PrimePortStudio cPanel rules' "$target" || fail "Merge the supplied .htaccess with cPanel handlers first."
        else
            cmp -s "$entry/$name" "$target" || fail "Review the existing public_html/index.php first."
        fi
    fi
done

mkdir -p "$web/build"
publish() {
    local src="$1" dest="$2"
    [[ -f "$src" && ! -L "$src" && ! -L "$dest" && ! -d "$dest" ]] || fail "Unexpected file: $src or $dest"
    local temp
    temp=$(mktemp "${dest%/*}/.publish.XXXXXX")
    install -m 0644 "$src" "$temp"
    mv -f "$temp" "$dest"
}
[[ -f "$web/.htaccess" ]] || publish "$entry/.htaccess" "$web/.htaccess"
for src in public/*.webp public/mark.svg public/favicon.ico public/build/*.{woff2,js,css}; do
    [[ "$src" == public/build/app.js ]] || publish "$src" "$web/${src#public/}"
done
publish public/build/app.js "$web/build/app.js"
[[ -f "$web/index.php" ]] || publish "$entry/index.php" "$web/index.php"
