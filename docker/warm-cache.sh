#!/bin/sh
# Fills nginx's page cache after a start, so the first visitor gets a HIT.
# Started in the background by the entrypoint, as the web user. It requests the
# home page, then every URL in the XML sitemap; when WordPress has no sitemap
# (it has none while "Discourage search engines" is on) it asks WordPress for
# the list instead (docker/list-urls.php).
set -u
. /usr/local/lib/morrow/lib.sh

local_origin=http://127.0.0.1:8080
scheme=${SITE_URL%%://*}
host=${SITE_URL#*://}

# Same Host and scheme as a visitor's request, so the cache key is the same.
fetch() {
    curl -sS -o "${2:-/dev/null}" -w '%{http_code}' --max-time 30 \
        -H "Host: $host" -H "X-Forwarded-Proto: $scheme" "$local_origin$1"
}

# Wait for nginx (the health check does not wait for us).
tries=0
until [ "$(curl -s -o /dev/null -w '%{http_code}' --max-time 2 "$local_origin/healthz")" = 200 ]; do
    tries=$((tries + 1))
    [ "$tries" -ge 60 ] && { log "warm-up: nginx did not come up, giving up"; exit 0; }
    sleep 0.5
done

started=$(date +%s)
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT

locs() {
    # <loc>…</loc> values, with the public origin cut off: /path?query
    grep -o '<loc>[^<]*</loc>' "$1" | sed -e 's|<loc>||' -e 's|</loc>||' -e 's|&amp;|\&|g' -e "s|^$SITE_URL||" | grep '^/'
}

: > "$tmp/paths"
if [ "$(fetch /wp-sitemap.xml "$tmp/index.xml")" = 200 ]; then
    source=sitemap
    for sitemap in $(locs "$tmp/index.xml"); do
        if [ "$(fetch "$sitemap" "$tmp/sub.xml")" = 200 ]; then
            locs "$tmp/sub.xml" >> "$tmp/paths"
        fi
    done
else
    source="WordPress (no sitemap)"
    wp eval-file /usr/local/lib/morrow/list-urls.php 2>/dev/null | sed "s|^$SITE_URL||" | grep '^/' >> "$tmp/paths"
fi

# Home page first, then the rest, each path once, at most 500, one at a time
# (a single shared CPU should not render pages in parallel for a warm-up).
count=0
for path in $( { echo /; cat "$tmp/paths"; } | awk '!seen[$0]++' | head -n 500); do
    code=$(fetch "$path")
    count=$((count + 1))
    case $code in
        2?? | 3??) ;;
        *) log "warm-up: $path answered $code" ;;
    esac
done
log "warm-up: requested $count pages from $source in $(( $(date +%s) - started ))s"
