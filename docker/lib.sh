# Paths and helpers shared by entrypoint.sh, build-site.sh, warm-cache.sh, the wp
# wrapper and bin/reseed. Sourced, never executed. POSIX sh (BusyBox ash).

APP_USER=morrow
WEB_ROOT=/var/www/html

DATA_DIR=/data                                # the Fly volume; a plain directory locally
DB_FILE=$DATA_DIR/database/morrow.sqlite      # DB_PATH in docker/wp-config.php
UPLOADS_DIR=$DATA_DIR/uploads                 # wp-content/uploads links here
SALTS_FILE=$DATA_DIR/salts.php                # required by docker/wp-config.php

SEED_DIR=/usr/local/share/morrow/seed         # the seeded database and uploads in the image
PAGE_CACHE_DIR=/var/cache/nginx/pages         # fastcgi_cache_path in nginx.conf, MORROW_PAGE_CACHE_DIR in the mu-plugin
RUN_DIR=/run/morrow                           # files rendered at start

# The address WordPress is installed under while the image is built. It never
# answers; the entrypoint rewrites it to SITE_URL in the database (align_site_url).
BUILD_URL=http://build.morrow.invalid

log() {
    printf '[morrow] %s\n' "$*" >&2
}

die() {
    log "ERROR: $*"
    exit 1
}

# Run a command as the web user, whoever we are.
as_app() {
    if [ "$(id -u)" = 0 ]; then
        su-exec "$APP_USER:$APP_USER" "$@"
    else
        "$@"
    fi
}

# Writes eight random salts. Called once per volume (and once in the build stage,
# whose copy is thrown away).
write_salts() {
    (
        umask 077
        {
            echo "<?php"
            echo "// WordPress keys and salts. Generated on the first start; unique to this volume."
            for name in AUTH_KEY SECURE_AUTH_KEY LOGGED_IN_KEY NONCE_KEY \
                        AUTH_SALT SECURE_AUTH_SALT LOGGED_IN_SALT NONCE_SALT; do
                # 48 random bytes as 64 base64 characters: none of them needs escaping in PHP.
                printf "define( '%s', '%s' );\n" "$name" "$(head -c 48 /dev/urandom | base64 | tr -d '\n')"
            done
        } > "$SALTS_FILE.tmp"
        mv "$SALTS_FILE.tmp" "$SALTS_FILE"
    )
}

# Copies the image's seed (database and uploads) to /data. With "replace" it
# overwrites what is there; without it the caller has checked that nothing is.
# The database goes through SQLite's backup API, so this is safe while php-fpm
# is serving requests (bin/reseed) as well as before it starts (entrypoint).
install_seed() {
    mode=${1:-fresh}
    [ -s "$SEED_DIR/database/morrow.sqlite" ] || die "the image has no seeded database in $SEED_DIR"

    as_app mkdir -p "$UPLOADS_DIR" "$(dirname "$DB_FILE")"
    if [ "$mode" = replace ]; then
        # Uploads first: the database is what marks the seed as installed.
        as_app find "$UPLOADS_DIR" -mindepth 1 -delete
    fi
    if [ -d "$SEED_DIR/uploads" ]; then
        as_app cp -R "$SEED_DIR/uploads/." "$UPLOADS_DIR/"
    fi
    as_app php /usr/local/lib/morrow/install-seed.php "$SEED_DIR/database/morrow.sqlite" "$DB_FILE" "$mode"
}

# The database stores absolute URLs (links and images in post content, home and
# siteurl). When they are not SITE_URL (first start: the build address; later: a
# renamed host or another local port) rewrite them, serialized data included.
align_site_url() {
    db_url=$(as_app php -r '
        $db = new PDO( "sqlite:" . $argv[1] );
        echo (string) $db->query( "SELECT option_value FROM wp_options WHERE option_name = \"home\"" )->fetchColumn();
    ' "$DB_FILE" 2>/dev/null) || db_url=
    if [ -z "$db_url" ]; then
        log "WARNING: could not read the site address from the database; URLs left as they are"
        return 0
    fi
    [ "$db_url" = "$SITE_URL" ] && return 0

    log "site address in the database is $db_url, SITE_URL is $SITE_URL: rewriting"
    # guid is WordPress's permanent id of a post and must not change once feed
    # readers have seen it. The build address was never public, so it may go.
    skip_guid=--skip-columns=guid
    [ "$db_url" = "$BUILD_URL" ] && skip_guid=
    # Second pass: the same address as JSON stores it (global styles, block data).
    old_json=$(printf '%s' "$db_url" | sed 's|/|\\/|g')
    new_json=$(printf '%s' "$SITE_URL" | sed 's|/|\\/|g')
    # --precise: do the replacement in PHP for every column. WP-CLI's faster SQL
    # mode is correct on SQLite too, but counts every row as changed there.
    as_app wp search-replace "$db_url" "$SITE_URL" --all-tables-with-prefix --precise $skip_guid --report-changed-only >&2 \
        && as_app wp search-replace "$old_json" "$new_json" --all-tables-with-prefix --precise $skip_guid --report-changed-only >&2 \
        || log "ERROR: rewriting the site address failed; links in the content may still point to $db_url"
}

# Deletes nginx's cached pages. Files only: nginx owns the directory layout.
empty_page_cache() {
    [ -d "$PAGE_CACHE_DIR" ] || return 0
    find "$PAGE_CACHE_DIR" -type f -delete
}
