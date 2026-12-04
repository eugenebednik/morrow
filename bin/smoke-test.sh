#!/usr/bin/env bash
# Smoke test for a running Morrow container.
#
#   bin/smoke-test.sh <base-url> [container]
#
#   <base-url>   where the container answers, for example http://localhost:8090
#   [container]  its Docker name. With it the test also checks what needs
#                Docker: the cache purge after a save, a restart that keeps the
#                database and the salts, and three more starts of the same
#                image (without a secret: wp-admin stays closed; with a
#                64-character secret: it opens; with a 2-second cron interval:
#                a scheduled post publishes itself). Those steps WRITE to the
#                database (a draft post and an option, both removed again), so
#                give a container name only for a throwaway container.
#
# The container must have been started with ORIGIN_AUTH_SECRET=test-secret
# (or export ORIGIN_AUTH_SECRET here with the value it was started with).
# Stops at the first failure with a message and a non-zero exit code.
set -euo pipefail

BASE=${1:-}
CONTAINER=${2:-}
SECRET=${ORIGIN_AUTH_SECRET:-test-secret}

if [[ -z $BASE ]]; then
    awk 'NR > 1 && /^#/ { sub(/^# ?/, ""); print; next } NR > 1 { exit }' "$0"
    exit 2
fi
BASE=${BASE%/}

checks=0
ok()   { checks=$((checks + 1)); printf 'ok    %s\n' "$*"; }
fail() { printf 'FAIL  %s\n' "$*" >&2; exit 1; }

# status [curl args...] <url>: the HTTP status code (000 when nothing answered).
status() { curl -s -o /dev/null -w '%{http_code}' --max-time 30 "$@" || true; }
# header <name> [curl args...] <url>: the value of one response header, or nothing.
header() {
    local name=$1; shift
    curl -s -o /dev/null -D - --max-time 30 "$@" \
        | tr -d '\r' | awk -F': ' -v name="$name" 'tolower($1) == tolower(name) { sub(/^[^:]*: /, ""); print; exit }'
}
expect_status() {  # expect_status <code> <label> [curl args...] <url>
    local want=$1 label=$2 got; shift 2
    got=$(status "$@")
    [[ $got == "$want" ]] || fail "$label: expected $want, got $got"
    ok "$label -> $want"
}
auth=(-H "X-Origin-Auth: $SECRET")

# --- the server is up --------------------------------------------------------
for _ in $(seq 1 60); do
    [[ $(status "$BASE/healthz") == 200 ]] && break
    sleep 1
done
expect_status 200 "/healthz" "$BASE/healthz"

# --- the home page -----------------------------------------------------------
body=$(mktemp)
side=
cleanup() {
    rm -f "$body"
    if [[ -n $side ]]; then docker rm -f "$side" > /dev/null 2>&1 || true; fi
}
trap cleanup EXIT
code=$(curl -s -o "$body" -w '%{http_code}' --max-time 60 "$BASE/")
[[ $code == 200 ]] || fail "/: expected 200, got $code"
ok "/ -> 200"
type=$(header Content-Type "$BASE/")
[[ $type == text/html* ]] || fail "/: Content-Type is \"$type\", expected text/html"
grep -qi '<html' "$body" && grep -qi '</html>' "$body" || fail "/: the body is not a complete HTML document"
ok "/ is a complete HTML document ($(wc -c < "$body" | tr -d ' ') bytes)"
if grep -Eiq '(<b>(Warning|Notice|Deprecated|Fatal error|Parse error)</b>:|(PHP )?(Warning|Notice|Deprecated|Fatal error|Parse error): .* on line [0-9]+|There has been a critical error|Error establishing a database connection)' "$body"; then
    fail "/: the page contains PHP error text: $(grep -Eio '(Warning|Notice|Deprecated|Fatal error|Parse error|critical error|database connection)[^<]{0,120}' "$body" | head -n 1)"
fi
ok "/ has no PHP warning, notice or fatal error text"
# The seeded site, not an empty WordPress: its title, the theme's notice bar
# and the plugin's departure board. (Nothing here names a route or a post:
# the demo content is free to change.)
grep -Eq '<title>[^<]*Morrow' "$body" || fail "/: the <title> does not contain the site title \"Morrow\""
grep -q 'Demo site\.' "$body" || fail "/: the notice bar (\"Demo site.\") is missing: is the theme active?"
grep -q 'wp-block-morrow-departure-board' "$body" || fail "/: the departure board block is missing: is the plugin active and the seed run?"
ok "/ is the seeded site (title, notice bar, departure board)"

# --- the other pages ---------------------------------------------------------
for path in /routes/ /cabins/ /journal/ /how-its-built/; do
    expect_status 200 "$path" "$BASE$path"
done
# One route, found on the routes page rather than named here.
route=$(curl -s --max-time 30 "$BASE/routes/" \
    | grep -oE '<a [^>]*href="[^"]*/routes/[a-z0-9-]+/"' \
    | sed -E 's|.*href="||; s|"$||; s|^https?://[^/]+||' \
    | grep -vE '^/routes/(feed|page)/$' | head -n 1 || true)
[[ -n $route ]] || fail "/routes/: no link to a single route found"
expect_status 200 "$route (first route linked from /routes/)" "$BASE$route"
missing="/no-such-page-$RANDOM$RANDOM/"
expect_status 404 "$missing (a page that does not exist)" "$BASE$missing"
grep -q 'Demo site\.' <(curl -s --max-time 30 "$BASE$missing") || fail "$missing: the 404 page is not the theme's"
ok "the 404 page is rendered by the theme"

# --- the page cache ----------------------------------------------------------
cache=$(header X-Cache "$BASE/")
[[ $cache == HIT ]] || fail "/: second request has X-Cache \"$cache\", expected HIT"
ok "/ second request -> X-Cache: HIT"
cc=$(header Cache-Control "$BASE/")
[[ $cc == "public, max-age=0, s-maxage=300, no-transform" ]] || fail "/: Cache-Control is \"$cc\""
ok "/ anonymous -> Cache-Control: $cc"

cache=$(header X-Cache -H "Cookie: wordpress_logged_in_x=1" "$BASE/")
[[ $cache == BYPASS ]] || fail "/ with a wordpress_logged_in_ cookie: X-Cache is \"$cache\", expected BYPASS"
cc=$(header Cache-Control -H "Cookie: wordpress_logged_in_x=1" "$BASE/")
[[ $cc == "private, no-store, no-transform" ]] || fail "/ with a wordpress_logged_in_ cookie: Cache-Control is \"$cc\""
ok "/ with a wordpress_logged_in_ cookie -> X-Cache: BYPASS, Cache-Control: $cc"
for cookie in "wordpress_sec_x=1" "wp-postpass_x=1"; do
    cache=$(header X-Cache -H "Cookie: $cookie" "$BASE/")
    [[ $cache == BYPASS ]] || fail "/ with cookie $cookie: X-Cache is \"$cache\", expected BYPASS"
    ok "/ with cookie $cookie -> X-Cache: BYPASS"
done
cache=$(header X-Cache "$BASE/?preview=true")
[[ $cache == BYPASS ]] || fail "/?preview=true: X-Cache is \"$cache\", expected BYPASS"
ok "/?preview=true -> X-Cache: BYPASS"
cache=$(header X-Cache "$BASE/")
[[ $cache == HIT ]] || fail "/ after the bypassed requests: X-Cache is \"$cache\", expected HIT (a bypass must not disturb the cache)"
ok "/ anonymous again -> X-Cache: HIT"

# --- security headers on a public page ---------------------------------------
headers=$(curl -s -o /dev/null -D - --max-time 30 "$BASE/" | tr -d '\r')
want_header() {  # want_header <name> <extended regex for the value>
    echo "$headers" | grep -Eiq "^$1: $2" || fail "/: header $1 is missing or wrong (wanted /$2/)"
    ok "/ has $1"
}
want_header X-Content-Type-Options 'nosniff$'
want_header Referrer-Policy '.+'
want_header X-Frame-Options 'SAMEORIGIN$'
want_header Permissions-Policy '.+'
want_header Content-Security-Policy "default-src 'self'"
echo "$headers" | grep -iq '^X-Powered-By:' && fail "/: X-Powered-By is present"
echo "$headers" | grep -Eiq '^Server: .*[0-9]' && fail "/: the Server header shows a version"
ok "/ hides the PHP and nginx versions"

# --- search engines are told to stay out: pages by tag and header, files by header ---
want_header X-Robots-Tag 'noindex, nofollow$'
# Read from the saved copy of the page, not from a pipe: grep -q stops at the first match, curl
# then fails on the closed pipe, and pipefail reports a page that has the tag as one without it.
grep -Eiq "<meta name=['\"]robots['\"] content=['\"][^'\"]*noindex" "$body" \
    || fail "/: the robots meta tag (noindex) is missing"
ok "/ carries the robots meta tag (noindex)"
robots=$(header X-Robots-Tag "$BASE/wp-content/themes/morrow/style.css")
[[ $robots == "noindex, nofollow" ]] || fail "style.css: X-Robots-Tag is \"$robots\", expected \"noindex, nofollow\" (files have no meta tag)"
ok "a file (the theme's style sheet) has X-Robots-Tag: noindex, nofollow"

# --- static files ------------------------------------------------------------
asset=/wp-content/themes/morrow/style.css
expect_status 200 "$asset" "$BASE$asset"
cc=$(header Cache-Control "$BASE$asset")
[[ $cc == "public, max-age=31536000, immutable" ]] || fail "$asset: Cache-Control is \"$cc\""
ok "$asset -> Cache-Control: $cc"
# A page is gzip whatever else the client takes: Cloudflare asks with "br, gzip"
# and passes a no-transform page on as it got it (docker/nginx/nginx.conf,
# @wordpress). The Via header is what Fly's proxy adds to every request.
for accept in "gzip" "br, gzip" "zstd, br, gzip"; do
    enc=$(header Content-Encoding -H "Via: 2 fly.io" -H "Accept-Encoding: $accept" "$BASE/")
    [[ $enc == gzip ]] || fail "/: Accept-Encoding: $accept got Content-Encoding \"$enc\" (expected gzip)"
done
vary=$(header Vary -H "Via: 2 fly.io" -H "Accept-Encoding: gzip" "$BASE/")
[[ $vary == *Accept-Encoding* ]] || fail "/: Vary is \"$vary\" (expected Accept-Encoding)"
ok "/ is gzip-compressed for gzip, \"br, gzip\" and \"zstd, br, gzip\" clients, and varies on Accept-Encoding"
enc=$(header Content-Encoding -H "Via: 2 fly.io" -H "Accept-Encoding: gzip" "$BASE$asset")
[[ $enc == gzip ]] || fail "$asset: not compressed for Accept-Encoding: gzip (Content-Encoding \"$enc\")"
enc=$(header Content-Encoding -H "Via: 2 fly.io" -H "Accept-Encoding: br, gzip" "$BASE$asset")
[[ $enc == br ]] || fail "$asset: Accept-Encoding: br, gzip got Content-Encoding \"$enc\" (expected br)"
ok "$asset is gzip for a gzip-only client and Brotli for one that takes it"

# --- paths that never answer, with or without the gate header ----------------
blocked=(
    /xmlrpc.php /wp-cron.php /wp-config.php /readme.html /license.txt
    /wp-trackback.php /wp-comments-post.php /wp-signup.php /wp-activate.php
    /.env /.git/config /wp-content/.htaccess
    /wp-content/database/ /wp-content/database/.ht.sqlite
    /wp-content/uploads/shell.php /wp-content/uploads/2026/12/shell.php
    /index.php /wp-includes/version.php /wp-content/plugins/morrow-blocks/morrow-blocks.php
    "/?author=1" "/?autho%72=1" "/?rest_route=/wp/v2/users" "/?rest%5Froute=/wp/v2/users"
)
for path in "${blocked[@]}"; do
    expect_status 404 "$path" "$BASE$path"
    got=$(status "${auth[@]}" "$BASE$path")
    [[ $got == 404 ]] || fail "$path with the gate header: expected 404, got $got"
done
ok "the same ${#blocked[@]} paths are 404 with the gate header too"

# --- the gate ----------------------------------------------------------------
for path in /wp-login.php /wp-admin/ /wp-admin/admin-ajax.php /wp-json/ /wp-json/wp/v2/users; do
    expect_status 404 "$path without the header" "$BASE$path"
    expect_status 404 "$path with a wrong header" -H "X-Origin-Auth: wrong-$SECRET" "$BASE$path"
done
# The login form is rate-limited (10 a minute). A run right after another one
# may find the bucket empty: wait once for it to refill.
got=$(status "${auth[@]}" "$BASE/wp-login.php")
if [[ $got == 429 ]]; then sleep 8; got=$(status "${auth[@]}" "$BASE/wp-login.php"); fi
[[ $got == 200 ]] || fail "/wp-login.php with the header: expected 200, got $got"
ok "/wp-login.php with the header -> 200"
expect_status 200 "/wp-json/ with the header" "${auth[@]}" "$BASE/wp-json/"
# The plugin's own endpoint (the block editor's preview reads it).
expect_status 404 "/wp-json/morrow/v1/schedule without the header" "$BASE/wp-json/morrow/v1/schedule"
expect_status 200 "/wp-json/morrow/v1/schedule with the header" "${auth[@]}" "$BASE/wp-json/morrow/v1/schedule"
expect_status 302 "/wp-admin/ with the header (redirect to the login form)" "${auth[@]}" "$BASE/wp-admin/"

gated=$(curl -s -o /dev/null -D - --max-time 30 "${auth[@]}" "$BASE/wp-json/" | tr -d '\r')
echo "$gated" | grep -iq '^Content-Security-Policy:' && fail "/wp-json/: a gated path must not carry the public Content-Security-Policy"
echo "$gated" | grep -Eiq '^X-Frame-Options: SAMEORIGIN$' || fail "/wp-json/: X-Frame-Options: SAMEORIGIN is missing"
[[ $(echo "$gated" | grep -Eic '^X-Frame-Options:') == 1 ]] || fail "/wp-json/: X-Frame-Options is sent more than once"
echo "$gated" | grep -Eiq '^X-Content-Type-Options: nosniff$' || fail "/wp-json/: X-Content-Type-Options is missing"
echo "$gated" | grep -Eiq '^X-Cache: BYPASS$' || fail "/wp-json/: X-Cache: BYPASS is missing"
ok "gated paths: basic headers, no public CSP, X-Cache: BYPASS"

# --- methods -----------------------------------------------------------------
for method in POST PUT PATCH DELETE; do
    expect_status 405 "$method /" -X "$method" "$BASE/"
done
expect_status 405 "POST / with the gate header (not a gated path)" -X POST "${auth[@]}" "$BASE/"
expect_status 404 "POST /wp-login.php without the header" -X POST -d 'log=x&pwd=y' "$BASE/wp-login.php"
expect_status 404 "POST /wp-json/wp/v2/posts without the header" -X POST "$BASE/wp-json/wp/v2/posts"
# Through the gate a POST reaches WordPress, which then asks for a login.
expect_status 401 "POST /wp-json/wp/v2/posts with the header (WordPress: not logged in)" \
    -X POST "${auth[@]}" -H 'Content-Type: application/json' -d '{"title":"x"}' "$BASE/wp-json/wp/v2/posts"

# --- inside the container ----------------------------------------------------
if [[ -n $CONTAINER ]]; then
    wp() { docker exec "$CONTAINER" wp "$@"; }

    name=$(wp user get eugene --field=display_name)
    [[ $name == "Eugene Bednik" ]] || fail "user eugene: display name is \"$name\""
    ok "WP-CLI works in the container: user eugene is \"$name\""

    # Saving a post empties the page cache.
    [[ $(header X-Cache "$BASE/") == HIT ]] || fail "/ should be cached before the purge test"
    post_id=$(wp post create --post_type=post --post_status=draft --post_title="Smoke test $$" --porcelain)
    cache=$(header X-Cache "$BASE/")
    [[ $cache == MISS ]] || fail "/ after saving post $post_id with WP-CLI: X-Cache is \"$cache\", expected MISS"
    ok "saving a post with WP-CLI emptied the page cache (next request: MISS)"
    [[ $(header X-Cache "$BASE/") == HIT ]] || fail "/ was not cached again after the purge"
    wp post delete "$post_id" --force > /dev/null
    cache=$(header X-Cache "$BASE/")
    [[ $cache == MISS ]] || fail "/ after deleting post $post_id: X-Cache is \"$cache\", expected MISS"
    ok "deleting it emptied the cache again"

    # A restart keeps the database and the salts.
    marker="smoke-$$-$RANDOM"
    wp option update morrow_smoke_marker "$marker" > /dev/null
    salts_before=$(docker exec "$CONTAINER" sha256sum /data/salts.php | cut -d' ' -f1)
    docker restart "$CONTAINER" > /dev/null
    for _ in $(seq 1 60); do
        [[ $(status "$BASE/healthz") == 200 ]] && break
        sleep 1
    done
    [[ $(status "$BASE/healthz") == 200 ]] || fail "the container did not come back after a restart"
    [[ $(wp option get morrow_smoke_marker) == "$marker" ]] || fail "the database did not survive a restart"
    salts_after=$(docker exec "$CONTAINER" sha256sum /data/salts.php | cut -d' ' -f1)
    [[ $salts_before == "$salts_after" ]] || fail "the salts changed across a restart"
    wp option delete morrow_smoke_marker > /dev/null
    ok "a restart kept the database and the salts"
    expect_status 200 "/ after the restart" "$BASE/"
    if docker logs "$CONTAINER" 2>&1 | grep -Fq "$SECRET"; then
        fail "the gate secret appears in the container log"
    fi
    ok "the gate secret is not in the container log"

    # --- the same image, started differently ---------------------------------
    image=$(docker inspect --format '{{.Image}}' "$CONTAINER")
    side="$CONTAINER-smoke-side"
    start_side() {  # start_side <what> [docker run options...]: sets SIDE to its base URL
        local what=$1 port; shift
        docker rm -f "$side" > /dev/null 2>&1 || true
        docker run -d --name "$side" -p 127.0.0.1::8080 -e WARM_CACHE=off "$@" "$image" > /dev/null
        port=$(docker port "$side" 8080/tcp | head -n 1 | sed 's/.*://')
        SIDE="http://127.0.0.1:$port"
        for _ in $(seq 1 60); do
            [[ $(status "$SIDE/healthz") == 200 ]] && return 0
            sleep 0.5
        done
        docker logs "$side" 2>&1 | tail -n 20 >&2
        fail "a container started $what did not come up (its log is above)"
    }

    # No secret at all: the server runs, and nothing opens the gate.
    start_side "without ORIGIN_AUTH_SECRET"
    for path in /wp-login.php /wp-admin/ /wp-json/; do
        # "Name;" is how curl sends a header with an empty value.
        for header in "X-Origin-Auth: $SECRET" "X-Origin-Auth;" "X-Origin-Auth: 0" "X-Origin-Auth: 1"; do
            got=$(status -H "$header" "$SIDE$path")
            [[ $got == 404 ]] || fail "without ORIGIN_AUTH_SECRET, $path with the header \"$header\": expected 404, got $got"
        done
        expect_status 404 "without ORIGIN_AUTH_SECRET: $path stays closed, whatever the header says" "$SIDE$path"
    done

    # A long secret (64 characters, what `openssl rand -hex 32` prints) works.
    long=$(od -An -tx1 -N32 /dev/urandom | tr -d ' \n')
    start_side "with a 64-character secret" -e "ORIGIN_AUTH_SECRET=$long"
    expect_status 404 "64-character secret: /wp-json/ without the header" "$SIDE/wp-json/"
    expect_status 200 "64-character secret: /wp-json/ with the header" -H "X-Origin-Auth: $long" "$SIDE/wp-json/"

    # Scheduled posts. Nothing calls wp-cron.php here; the container's own
    # runner (docker/cron-runner.sh) must publish a post when its time comes
    # and the page cache must be emptied when it does. The runner normally
    # looks every five minutes; this container looks every two seconds.
    start_side "with CRON_INTERVAL=2" -e CRON_INTERVAL=2
    # Requests from inside use the container's own address, the default SITE_URL.
    side_cache() { docker exec "$side" curl -s -o /dev/null -D - http://localhost:8080/ | tr -d '\r' | awk 'tolower($1) == "x-cache:" { print $2 }'; }
    scheduled=$(docker exec -i "$side" wp eval-file - <<'PHP'
<?php
// WordPress publishes a post at once when its date is less than a minute away,
// so a post cannot simply be scheduled "in five seconds". Schedule it for in
// an hour, then put the clock forward: its date and its publish event move to
// five seconds from now, which is the state it would be in an hour later.
global $wpdb;
$dates = static function ( int $time ): array {
	$gmt = gmdate( 'Y-m-d H:i:s', $time );
	return array(
		'post_date_gmt' => $gmt,
		'post_date'     => get_date_from_gmt( $gmt ),
	);
};
$id    = wp_insert_post(
	array(
		'post_type'   => 'post',
		'post_title'  => 'Smoke test: scheduled post',
		'post_status' => 'future',
	) + $dates( time() + HOUR_IN_SECONDS )
);
$due = time() + 5;
$wpdb->update( $wpdb->posts, $dates( $due ), array( 'ID' => $id ) );
clean_post_cache( $id );
wp_clear_scheduled_hook( 'publish_future_post', array( $id ) );
wp_schedule_single_event( $due, 'publish_future_post', array( $id ) );
echo $id, ' ', get_post_status( $id );
PHP
)
    read -r post_id post_status <<< "$scheduled" || true
    [[ $post_id =~ ^[1-9][0-9]*$ ]] || fail "could not schedule a post in the second container (got \"$scheduled\")"
    [[ $post_status == future ]] || fail "post $post_id should be waiting for its time (status \"future\"), but its status is \"$post_status\""
    side_cache > /dev/null
    [[ $(side_cache) == HIT ]] || fail "the home page of the second container should be cached before the post is due"
    for _ in $(seq 1 30); do
        post_status=$(docker exec "$side" wp post get "$post_id" --field=post_status)
        [[ $post_status == publish ]] && break
        sleep 1
    done
    [[ $post_status == publish ]] || fail "post $post_id, due five seconds after it was scheduled, was not published within 30 seconds (status: $post_status)"
    ok "a scheduled post was published by the container's cron runner when it came due"
    cache=$(side_cache)
    [[ $cache == MISS ]] || fail "after the scheduled post was published the home page is still served from the cache (X-Cache: $cache)"
    ok "publishing it emptied the page cache (next request: MISS)"
    expect_status 404 "/wp-cron.php stays closed" "$SIDE/wp-cron.php"
    if docker logs "$side" 2>&1 | grep -F '[morrow] cron'; then
        fail "the cron runner wrote to the log although nothing failed (lines above)"
    fi
    ok "the cron runner is silent when nothing fails"
    docker rm -f "$side" > /dev/null 2>&1 || true
    side=
fi

# --- the login rate limit (last: it uses up the allowance) -------------------
limited=no
for _ in $(seq 1 25); do
    if [[ $(status "${auth[@]}" "$BASE/wp-login.php") == 429 ]]; then limited=yes; break; fi
done
[[ $limited == yes ]] || fail "/wp-login.php: 25 requests in a row and none was answered 429"
ok "/wp-login.php is rate-limited (429 after a burst)"

printf '\nAll %d checks passed.\n' "$checks"
