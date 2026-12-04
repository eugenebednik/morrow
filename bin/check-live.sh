#!/usr/bin/env bash
# Checks a deployed Morrow site from the outside, the way a visitor (and an
# attacker) sees it. Needs no secret and changes nothing: GET requests only.
#
#   bin/check-live.sh <public-url> [origin-url]
#
#   <public-url>  the address visitors use, for example https://morrow.example.com
#   [origin-url]  the same machine without the CDN in front of it, for example
#                 https://<app>.fly.dev. There the admin paths must answer 404:
#                 the origin's own gate, whatever the CDN is set up to do.
#
# A CDN's bot protection can refuse a checker that runs in a data center. With
# Bot Fight Mode on, Cloudflare answers GitHub's runners with 403, and the only
# exception it offers is by address, which for hosted runners would mean a whole
# cloud. When <public-url> answers 403 and [origin-url] is given, the same
# questions go to the origin machine under the public host name (same address,
# same Host header, the CDN left out), and the last line says that the CDN
# itself was not checked. Run it from a home or office network to check that.
#
# deploy.yml runs it after every deployment. Unlike bin/smoke-test.sh it asserts
# nothing that depends on the CDN's cache or on the demo content beyond the
# site title, the notice bar and the departure board.
# Stops at the first failure with a message and a non-zero exit code.
set -euo pipefail

PUBLIC=${1:-}
ORIGIN=${2:-}
if [[ -z $PUBLIC ]]; then
    awk 'NR > 1 && /^#/ { sub(/^# ?/, ""); print; next } NR > 1 { exit }' "$0"
    exit 2
fi
PUBLIC=${PUBLIC%/}
ORIGIN=${ORIGIN%/}
public_host=${PUBLIC#*://}; public_host=${public_host%%[:/]*}
origin_host=${ORIGIN#*://}; origin_host=${origin_host%%[:/]*}

checks=0
# Extra curl options for requests to the public address. Empty, unless the CDN
# turns this checker away (below).
via=()
not_checked=
ok()   { checks=$((checks + 1)); printf 'ok    %s\n' "$*"; }
info() { printf 'info  %s\n' "$*"; }
fail() { printf 'FAIL  %s\n' "$*" >&2; exit 1; }
status() { curl -s -o /dev/null -w '%{http_code}' --max-time 30 ${via[@]+"${via[@]}"} "$@" || true; }

# --- the new machine answers ---------------------------------------------------
# A deployment replaces the machine; give it two minutes to come back.
wait_for_health() {
    for _ in $(seq 1 60); do
        got=$(status "$PUBLIC/healthz")
        # 200: it is up. 403 is not the site's answer, which refuses nobody at
        # /healthz: something in front of it does, and waiting does not help.
        [[ $got == 200 || $got == 403 ]] && return 0
        sleep 2
    done
}
wait_for_health
if [[ $got == 403 ]]; then
    [[ -n $ORIGIN && $PUBLIC == https://* ]] \
        || fail "$PUBLIC/healthz: got 403. The site refuses nobody there, so a CDN's bot protection is turning this checker away. Give the origin address as the second argument to check the machine behind the CDN."
    mitigated=$(curl -s -o /dev/null -D - --max-time 30 "$PUBLIC/healthz" | tr -d '\r' | awk 'tolower($1) == "cf-mitigated:" { print $2 }')
    not_checked="it answered this checker with 403${mitigated:+, cf-mitigated: $mitigated}"
    info "the CDN in front of $public_host turned this checker away: $not_checked."
    info "asking $origin_host the same questions under the name $public_host instead."
    via=(--connect-to "$public_host:443:$origin_host:443" --connect-to "$public_host:80:$origin_host:80")
    wait_for_health
fi
[[ $got == 200 ]] || fail "$PUBLIC/healthz: expected 200, got $got (after waiting up to two minutes)"
ok "$PUBLIC/healthz -> 200"

# --- the home page ---------------------------------------------------------------
body=$(mktemp); headers=$(mktemp)
trap 'rm -f "$body" "$headers"' EXIT
read -r code ttfb < <(curl -s -o "$body" -D "$headers" -w '%{http_code} %{time_starttransfer}\n' --max-time 60 ${via[@]+"${via[@]}"} "$PUBLIC/")
[[ $code == 200 ]] || fail "$PUBLIC/: expected 200, got $code"
ok "$PUBLIC/ -> 200"
grep -Eiq '^content-type: text/html' "$headers" || fail "/: not served as text/html"
grep -Eq '<title>[^<]*Morrow' "$body" || fail "/: the <title> does not contain the site title \"Morrow\""
grep -q 'Demo site\.' "$body" || fail "/: the notice bar (\"Demo site.\") is missing"
grep -q 'wp-block-morrow-departure-board' "$body" || fail "/: the departure board block is missing"
ok "/ is the Morrow home page (title, notice bar, departure board; $(wc -c < "$body" | tr -d ' ') bytes)"
if grep -Eiq '(<b>(Warning|Notice|Deprecated|Fatal error|Parse error)</b>:|There has been a critical error|Error establishing a database connection)' "$body"; then
    fail "/: the page contains PHP or WordPress error text"
fi
ok "/ has no PHP or WordPress error text"
for header in Content-Security-Policy X-Content-Type-Options X-Frame-Options Referrer-Policy; do
    grep -iq "^$header:" "$headers" || fail "/: the $header header is missing"
done
ok "/ has the security headers (CSP, nosniff, frame options, referrer policy)"
grep -Eiq '^X-Robots-Tag: .*noindex' "$headers" || fail "/: X-Robots-Tag: noindex is missing (a demo site stays out of search indexes)"
grep -Eiq "<meta name=['\"]robots['\"] content=['\"][^'\"]*noindex" "$body" || fail "/: the robots meta tag (noindex) is missing"
ok "/ tells search engines not to index it (header and meta tag)"
if grep -iq '^X-Powered-By:' "$headers"; then fail "/: X-Powered-By is present"; fi
ok "/ does not say which PHP runs it"
# Compressed for every client, also one that takes gzip but not Brotli. Behind a
# CDN this only holds when the origin sends pages as gzip (see @wordpress in
# docker/nginx/nginx.conf).
for accept in "gzip" "br, gzip"; do
    enc=$(curl -s -o /dev/null -D - --max-time 60 ${via[@]+"${via[@]}"} -H "Accept-Encoding: $accept" "$PUBLIC/" \
        | tr -d '\r' | awk 'tolower($1) == "content-encoding:" { print $2; exit }')
    [[ $enc == gzip ]] || fail "/: asked with Accept-Encoding: $accept, got Content-Encoding \"${enc:-none}\" (expected gzip)"
done
ok "/ is gzip-compressed, for a gzip-only client too"
info "time to first byte: ${ttfb}s; X-Cache: $(grep -i '^x-cache:' "$headers" | tr -d '\r' | cut -d' ' -f2- || true); CF-Cache-Status: $(grep -i '^cf-cache-status:' "$headers" | tr -d '\r' | cut -d' ' -f2- || true)"

# --- plain HTTP is redirected ------------------------------------------------------
if [[ $PUBLIC == https://* ]]; then
    plain="http://${PUBLIC#https://}/"
    read -r code location < <(curl -s -o /dev/null -w '%{http_code} %{redirect_url}\n' --max-time 30 ${via[@]+"${via[@]}"} "$plain")
    [[ $code == 30[1278] && $location == https://* ]] \
        || fail "$plain: expected a redirect to https, got $code ${location:-(no Location)}"
    ok "$plain redirects to https ($code)"
fi

# --- what must stay closed -----------------------------------------------------------
# Through the CDN the answer may be the origin's 404 or the CDN's own login
# wall or block (3xx, 401, 403). It must never be the page itself.
for path in /wp-login.php /wp-admin/ /wp-json/ /wp-json/wp/v2/users; do
    got=$(status "$PUBLIC$path")
    [[ $got == 2?? || $got == 000 ]] && fail "$PUBLIC$path: answered $got to an anonymous request (expected 404, or the CDN's login or block)"
    ok "$path is closed to an anonymous visitor ($got)"
done
for path in /xmlrpc.php /wp-config.php /wp-cron.php /readme.html "/?author=1"; do
    got=$(status "$PUBLIC$path")
    [[ $got == 404 || $got == 403 ]] || fail "$PUBLIC$path: expected 404 (or the CDN's 403), got $got"
    ok "$path -> $got"
done

# --- the origin, without the CDN ---------------------------------------------------------
if [[ -n $ORIGIN ]]; then
    got=$(status "$ORIGIN/healthz")
    [[ $got == 200 ]] || fail "$ORIGIN/healthz: expected 200, got $got"
    ok "$ORIGIN/healthz -> 200"
    for path in /wp-login.php /wp-admin/ /wp-json/ /xmlrpc.php; do
        got=$(status "$ORIGIN$path")
        [[ $got == 404 ]] || fail "$ORIGIN$path: expected 404 from the origin's gate, got $got"
        ok "origin: $path -> 404"
    done
fi

printf '\nAll %d checks passed.\n' "$checks"
if [[ -n $not_checked ]]; then
    printf 'Not checked: the CDN in front of %s (%s).\n' "$public_host" "$not_checked"
fi
