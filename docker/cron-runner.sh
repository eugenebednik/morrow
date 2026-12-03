#!/bin/sh
# Runs WordPress's scheduled events: a post set to publish at nine publishes
# at nine, trash is emptied after thirty days, and so on.
#
# WordPress normally does this on page views, through wp-cron.php. Here both
# are off on purpose: every public page comes from nginx's cache, so there may
# be no page view for hours, and /wp-cron.php answers 404 to everyone
# (docker/nginx/nginx.conf, docker/wp-config.php). This loop is the one thing
# that runs the events instead: WP-CLI, as the web user, every CRON_INTERVAL
# seconds (300 by default). Started in the background by the entrypoint.
#
#  - One run at a time: the next pause starts when a run has finished, and a
#    run that hangs is ended after four minutes.
#  - Quiet: a run that works prints nothing. Anything WP-CLI or PHP does say,
#    and a failed run, goes to the container log.
#  - Stops at once on SIGTERM, also in the middle of a pause.
#
# A published post empties the page cache the same way a save in wp-admin does
# (docker/mu-plugins/morrow-page-cache.php).
set -u
. /usr/local/lib/morrow/lib.sh

interval=${CRON_INTERVAL:-300}
case $interval in
    '' | *[!0-9]* | 0)
        log "cron: CRON_INTERVAL must be a number of seconds, at least 1 (got: $interval); using 300"
        interval=300
        ;;
esac
run_limit=240

child=
stop() {
    [ -n "$child" ] && kill "$child" 2>/dev/null
    exit 0
}
trap stop TERM INT QUIT

# sleep in the background and wait for it: the shell handles a signal during
# "wait" immediately, but not while a foreground command runs.
pause() {
    sleep "$1" &
    child=$!
    wait "$child"
    child=
}

out=$(mktemp)
trap 'rm -f "$out"' EXIT

# The first run comes soon after the start, for events that came due while the
# machine was down; then one every interval.
first=$interval
[ "$first" -gt 30 ] && first=30
pause "$first"

while :; do
    timeout "$run_limit" wp cron event run --due-now --quiet > "$out" 2>&1 &
    child=$!
    wait "$child"
    status=$?
    child=
    case $status in
        0) ;;
        # 128 + 15: ended by SIGTERM, which is what "timeout" sends.
        143) log "cron: the run was ended by a signal; one run may take $run_limit seconds at most" ;;
        *) log "cron: the run failed (exit code $status)" ;;
    esac
    if [ -s "$out" ]; then
        sed 's/^/[morrow] cron: /' "$out" >&2
    fi
    pause "$interval"
done
