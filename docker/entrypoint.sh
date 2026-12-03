#!/bin/sh
# Container entrypoint: prepares /data, then runs php-fpm and nginx.
#
# Who runs as what:
#   this script, php-fpm master, nginx master   root
#   php-fpm workers, nginx workers, WP-CLI      morrow (uid 1000)
# Root is needed twice: a Fly volume is mounted root-owned, and the gate secret
# must stay unreadable for PHP (only nginx's master reads the rendered config).
# Everything that touches a request or the database runs as "morrow".
#
# Environment:
#   SITE_URL            public origin, default http://localhost:8080
#   ORIGIN_AUTH_SECRET  value of the X-Origin-Auth header that opens wp-admin
#   ADMIN_GATE=off      opens wp-admin to everyone (local development only)
#   WARM_CACHE=off      skips the page-cache warm-up
#   CRON_INTERVAL       seconds between runs of WordPress's scheduled events
#                       (default 300; "off" runs none: docker/cron-runner.sh)
set -eu
. /usr/local/lib/morrow/lib.sh

# --- 1. Site address -------------------------------------------------------
SITE_URL=${SITE_URL:-http://localhost:8080}
while [ "${SITE_URL%/}" != "$SITE_URL" ]; do SITE_URL=${SITE_URL%/}; done
case $SITE_URL in
    http://?* | https://?*) ;;
    *) die "SITE_URL must start with http:// or https:// (got: $SITE_URL)" ;;
esac
# An origin only: a path, a query or anything odd would end up in every link.
case ${SITE_URL#*://} in
    *[!A-Za-z0-9.:-]*) die "SITE_URL must be scheme://host[:port] without a path (got: $SITE_URL)" ;;
esac
export SITE_URL

mkdir -p "$RUN_DIR"
# For WP-CLI in a shell that lacks the app's environment (docker/wp).
printf '%s\n' "$SITE_URL" > "$RUN_DIR/site_url"

# --- 2. The data volume ----------------------------------------------------
mkdir -p "$DATA_DIR/database" "$UPLOADS_DIR"
# A new volume belongs to root. Hand it (and anything a root shell left behind)
# to the web user; on later starts this finds nothing to change.
find "$DATA_DIR" ! -user "$APP_USER" -exec chown "$APP_USER:$APP_USER" {} +
chmod 700 "$DATA_DIR/database"

# --- 3. Salts: once per volume ---------------------------------------------
if [ ! -s "$SALTS_FILE" ]; then
    log "no salts on the volume yet: generating them"
    write_salts
    chown "$APP_USER:$APP_USER" "$SALTS_FILE"
fi

# --- 4. Database: the image's seed on the first start, never again ---------
if [ ! -s "$DB_FILE" ]; then
    log "no database on the volume yet: installing the seed from the image"
    install_seed fresh
else
    log "using the database on the volume"
fi

# --- 5. Schema and URLs ----------------------------------------------------
# A newer WordPress in the image migrates the stored database here. A failure
# is logged, not fatal: the public pages usually still work and wp-admin will
# ask for the update.
wp core update-db >&2 || log "ERROR: wp core update-db failed (see above)"
align_site_url

# --- 6. The gate -----------------------------------------------------------
# /wp-login.php, /wp-admin/ and /wp-json/ answer only to requests whose
# X-Origin-Auth header equals ORIGIN_AUTH_SECRET. The secret is written into a
# root-only nginx include and nowhere else; it is never logged.
gate_default=0
case ${ADMIN_GATE:-} in
    off)
        gate_default=1
        log "WARNING: ADMIN_GATE=off, wp-admin is reachable WITHOUT the X-Origin-Auth header. Local development only."
        ;;
    '') ;;
    *) log "WARNING: ADMIN_GATE has an unknown value and is ignored (only \"off\" opens the gate)" ;;
esac

secret=${ORIGIN_AUTH_SECRET:-}
secret_problem=
case $secret in
    '') secret_problem="is not set" ;;
    # Anything else could break out of the quoted string in gate.conf.
    *[!A-Za-z0-9._+/=-]*) secret_problem="has characters other than A-Z a-z 0-9 . _ + / = -" ;;
esac
# nginx.conf sizes its map buckets for keys up to about 250 bytes.
[ "${#secret}" -le 128 ] || secret_problem="is longer than 128 characters"
if [ -n "$secret_problem" ]; then
    # Fail closed: a random value nobody knows (64 hex digits), so no request can match.
    secret=$(head -c 32 /dev/urandom | od -An -tx1 | tr -d ' \n')
    [ "$gate_default" = 1 ] || log "WARNING: ORIGIN_AUTH_SECRET $secret_problem: wp-admin, wp-login.php and the REST API answer 404 to everyone"
elif [ "${#secret}" -lt 16 ]; then
    log "WARNING: ORIGIN_AUTH_SECRET is shorter than 16 characters"
fi
(
    umask 077
    sed -e "s|__GATE_DEFAULT__|$gate_default|" -e "s|__ORIGIN_AUTH_SECRET__|$secret|" \
        /etc/nginx/gate.conf.template > "$RUN_DIR/gate.conf"
)
unset secret ORIGIN_AUTH_SECRET

# --- 7. Run ----------------------------------------------------------------
# Every start begins with an empty page cache: whatever a previous run of this
# container left behind may describe a database that has been updated since.
empty_page_cache

# A clean environment: php-fpm passes only what docker/php/php-fpm.conf names.
env -i PATH="$PATH" SITE_URL="$SITE_URL" php-fpm84 --nodaemonize --fpm-config /etc/php84/php-fpm.conf &
fpm_pid=$!
env -i PATH="$PATH" nginx -e /dev/stderr -g 'daemon off;' &
nginx_pid=$!

# In the background: /healthz answers as soon as nginx is up, warm or not.
if [ "${WARM_CACHE:-on}" != off ]; then
    env -i PATH="$PATH" SITE_URL="$SITE_URL" su-exec "$APP_USER:$APP_USER" /usr/local/bin/warm-cache &
fi

# Scheduled posts and WordPress's other timed events: nothing else runs them
# (wp-cron.php is closed), see docker/cron-runner.sh.
cron_pid=
case ${CRON_INTERVAL:-300} in
    off) ;;
    *)
        env -i PATH="$PATH" SITE_URL="$SITE_URL" CRON_INTERVAL="${CRON_INTERVAL:-300}" \
            su-exec "$APP_USER:$APP_USER" /usr/local/bin/cron-runner &
        cron_pid=$!
        ;;
esac

stop() {
    trap '' TERM INT QUIT
    log "stopping"
    # First the event runner, so that no new WP-CLI run starts during the shutdown.
    [ -z "$cron_pid" ] || kill -TERM "$cron_pid" 2>/dev/null || true
    kill -QUIT "$nginx_pid" 2>/dev/null || true   # nginx: finish open requests
    kill -QUIT "$fpm_pid" 2>/dev/null || true     # php-fpm: finish open requests
    wait "$nginx_pid" "$fpm_pid" 2>/dev/null || true
    exit 0
}
trap stop TERM INT QUIT

# Both must stay up. If either exits, stop the other and exit non-zero so the
# platform restarts the machine.
while kill -0 "$fpm_pid" 2>/dev/null && kill -0 "$nginx_pid" 2>/dev/null; do
    wait -n "$fpm_pid" "$nginx_pid" 2>/dev/null || true
done
trap '' TERM INT QUIT
log "ERROR: php-fpm or nginx exited; shutting down"
[ -z "$cron_pid" ] || kill -TERM "$cron_pid" 2>/dev/null || true
kill -TERM "$nginx_pid" "$fpm_pid" 2>/dev/null || true
wait "$nginx_pid" "$fpm_pid" 2>/dev/null || true
exit 1
