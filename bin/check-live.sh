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

checks=0
ok()   { checks=$((checks + 1)); printf 'ok    %s\n' "$*"; }
info() { printf 'info  %s\n' "$*"; }
fail() { printf 'FAIL  %s\n' "$*" >&2; exit 1; }
status() { curl -s -o /dev/null -w '%{http_code}' --max-time 30 "$@" || true; }

# --- the new machine answers ---------------------------------------------------
# A deployment replaces the machine; give it two minutes to come back.
for _ in $(seq 1 60); do
    [[ $(status "$PUBLIC/healthz") == 200 ]] && break
    sleep 2
done
got=$(status "$PUBLIC/healthz")
[[ $got == 200 ]] || fail "$PUBLIC/healthz: expected 200, got $got (after waiting two minutes)"
ok "$PUBLIC/healthz -> 200"

# --- the home page ---------------------------------------------------------------
body=$(mktemp); headers=$(mktemp)
trap 'rm -f "$body" "$headers"' EXIT
read -r code ttfb < <(curl -s -o "$body" -D "$headers" -w '%{http_code} %{time_starttransfer}\n' --max-time 60 "$PUBLIC/")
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
if grep -iq '^X-Powered-By:' "$headers"; then fail "/: X-Powered-By is present"; fi
ok "/ does not say which PHP runs it"
info "time to first byte: ${ttfb}s; X-Cache: $(grep -i '^x-cache:' "$headers" | tr -d '\r' | cut -d' ' -f2- || true); CF-Cache-Status: $(grep -i '^cf-cache-status:' "$headers" | tr -d '\r' | cut -d' ' -f2- || true)"

# --- plain HTTP is redirected ------------------------------------------------------
if [[ $PUBLIC == https://* ]]; then
    plain="http://${PUBLIC#https://}/"
    read -r code location < <(curl -s -o /dev/null -w '%{http_code} %{redirect_url}\n' --max-time 30 "$plain")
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
