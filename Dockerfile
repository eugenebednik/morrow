# syntax=docker/dockerfile:1

# Morrow: a WordPress demo site in one small container.
# nginx + php-fpm on Alpine, SQLite instead of MySQL, the seeded site built in.
#
#   plugin   Node: builds wp-content/plugins/morrow-blocks
#   base     Alpine, PHP 8.5, nginx, WP-CLI (shared by the two stages below)
#   build    downloads WordPress, installs it and runs the seed into SQLite
#   runtime  what runs: code read-only, database and uploads on /data
#
# Versions are pinned in this file and nowhere else, and each has a watcher
# that opens a pull request when a newer one is out (neither merges anything):
#   the two image tags (Node, Alpine)       Dependabot, .github/dependabot.yml
#   WP_VERSION, SQLITE_PLUGIN_*, WP_CLI_*   .github/workflows/update-check.yml,
#                                           which runs bin/update-versions.py
# The image tags are written out in the FROM lines, not kept in ARGs: Dependabot
# reads a tag only where it is spelled out.

# ---------------------------------------------------------------------------
# plugin: build the blocks plugin and keep only what it needs at runtime
# ---------------------------------------------------------------------------
# Debian, not Alpine: the same C library as the CI runner, so a native npm
# dependency behaves the same in both. Nothing of this stage is shipped.
# The Node line (26) is chosen by hand; .github/workflows/ci.yml uses the same one.
FROM node:26-slim AS plugin
WORKDIR /plugin
ENV NPM_CONFIG_FUND=false \
    NPM_CONFIG_AUDIT=false \
    NPM_CONFIG_UPDATE_NOTIFIER=false \
    PUPPETEER_SKIP_DOWNLOAD=1

# Dependencies first: this layer is reused until package.json or the lock file changes.
# With a lock file the install is exact (npm ci); without one it is not reproducible.
COPY wp-content/plugins/morrow-blocks/package.json wp-content/plugins/morrow-blocks/package-lock.json* ./
RUN --mount=type=cache,target=/root/.npm \
    if [ -f package-lock.json ]; then npm ci; else npm install; fi

COPY wp-content/plugins/morrow-blocks/ ./

# What ships: *.php plus the directories in RUNTIME_DIRS. Directories in DEV_DIRS
# are known to be build-only (vendor/ holds Composer's dev tools: PHPUnit). Any
# other directory stops the build, so that a new runtime folder cannot go
# missing from the image without anyone noticing.
RUN set -eu; \
    RUNTIME_DIRS="includes build"; \
    DEV_DIRS="src node_modules tests vendor bin docs"; \
    if [ -d src ] && [ -n "$(find src -type f -print -quit)" ]; then \
        npm run build; \
    else \
        echo "morrow-blocks: src/ has no files yet, nothing to build"; \
    fi; \
    for dir in */; do \
        dir="${dir%/}"; \
        [ -d "$dir" ] || continue; \
        case " $RUNTIME_DIRS $DEV_DIRS " in *" $dir "*) continue ;; esac; \
        echo "morrow-blocks/$dir/ is neither in RUNTIME_DIRS nor in DEV_DIRS (see Dockerfile, stage plugin)." >&2; \
        exit 1; \
    done; \
    mkdir /out; \
    cp ./*.php /out/; \
    for dir in $RUNTIME_DIRS; do \
        if [ -d "$dir" ]; then cp -R "$dir" /out/; fi; \
    done; \
    echo "morrow-blocks runtime files:"; find /out -type f | sort

# ---------------------------------------------------------------------------
# base: PHP, nginx and WP-CLI
# ---------------------------------------------------------------------------
# The full patch version: a new Alpine patch release then arrives as a pull
# request, and merging it rebuilds the layer below with the packages of that day.
FROM alpine:3.24.4 AS base

# PHP from Alpine's packages: only the extensions WordPress uses, no compiler.
#   pdo_sqlite            the database (SQLite Database Integration plugin)
#   sqlite3               the online backup API, used to install the seed (docker/install-seed.php)
#   gd exif fileinfo zip  media uploads and the theme export in wp-admin
#   dom xml simplexml xmlreader mbstring ctype iconv curl openssl sodium   WordPress core
#   phar posix tokenizer  WP-CLI
# OPcache (speed) needs no package: since PHP 8.5 it is part of PHP itself.
# nginx-mod-http-brotli: brotli is one package away on Alpine, so it is on.
# su-exec: the entrypoint starts as root (the volume is root-owned) and drops to "morrow".
RUN apk add --no-cache \
        php85 php85-fpm \
        php85-pdo_sqlite php85-sqlite3 \
        php85-gd php85-exif php85-fileinfo php85-zip \
        php85-dom php85-xml php85-simplexml php85-xmlreader \
        php85-mbstring php85-ctype php85-iconv php85-curl php85-openssl php85-sodium \
        php85-phar php85-posix php85-tokenizer \
        nginx nginx-mod-http-brotli \
        curl su-exec \
    && ln -sf /usr/bin/php85 /usr/local/bin/php \
    && rm -f /etc/php85/php-fpm.d/www.conf /etc/nginx/http.d/default.conf

# One unprivileged user for nginx workers, php-fpm workers and WP-CLI. They share
# it so that PHP can delete nginx's cache files. The id is fixed: files on the
# volume keep their owner across image rebuilds.
RUN addgroup -g 1000 morrow \
    && adduser -u 1000 -G morrow -h /home/morrow -s /sbin/nologin -D morrow

# WP-CLI, pinned and checked. It stays in the runtime image: it is how the owner
# sets a password, the entrypoint uses it to migrate the database, and it runs
# WordPress's scheduled events (docker/cron-runner.sh).
# Version and checksum change together: bin/update-versions.py --apply wp-cli
ARG WP_CLI_VERSION=3.0.1
ARG WP_CLI_SHA256=9fa301a5a49818abc77f5a0c70656978487cefc53150c1abc3ac2562d733a161
RUN curl -fsSL -o /usr/local/lib/wp-cli.phar \
        "https://github.com/wp-cli/wp-cli/releases/download/v${WP_CLI_VERSION}/wp-cli-${WP_CLI_VERSION}.phar" \
    && echo "${WP_CLI_SHA256}  /usr/local/lib/wp-cli.phar" | sha256sum -c -

COPY docker/php/php.ini      /etc/php85/conf.d/90-morrow.ini
COPY docker/php/php-fpm.conf /etc/php85/php-fpm.conf
COPY docker/lib.sh           /usr/local/lib/morrow/lib.sh
COPY docker/install-seed.php /usr/local/lib/morrow/install-seed.php
COPY --chmod=755 docker/wp   /usr/local/bin/wp

# /data is the Fly volume in production and a plain directory everywhere else.
# wp-content/uploads is a link into it, in the build stage too, so that media
# created by the seed lands where the runtime expects it.
RUN mkdir -p /var/www/html /data \
    && chown morrow:morrow /var/www /var/www/html /data

# ---------------------------------------------------------------------------
# build: WordPress + SQLite plugin + theme + plugin + seed -> a seeded database
# ---------------------------------------------------------------------------
FROM base AS build

ARG WP_VERSION=7.1.5
ARG SQLITE_PLUGIN_VERSION=3.1.3
# sha256 of sqlite-database-integration.<version>.zip from downloads.wordpress.org.
# Version and checksum change together: bin/update-versions.py --apply sqlite
ARG SQLITE_PLUGIN_SHA256=f6ce35e8419d0b9326221a907627d905e25c2a5ba2afc86492811f14c851efe0

# Where build-site.sh leaves the seeded database for the runtime stage.
RUN install -d -o morrow -g morrow /seed-out

USER morrow
WORKDIR /var/www/html

# WordPress core without the bundled themes and plugins (no Akismet, no Hello
# Dolly, no Twenty-* themes), then checked against WordPress.org's checksums.
RUN wp core download --version="${WP_VERSION}" --locale=en_US --skip-content \
    && wp core verify-checksums --version="${WP_VERSION}" --locale=en_US \
    && mkdir -p wp-content/themes wp-content/plugins wp-content/mu-plugins \
    && ln -s /data/uploads wp-content/uploads

# SQLite Database Integration, and its drop-in wired up the way the plugin does
# it on activation (the two placeholders in db.copy).
RUN curl -fsSL -o /tmp/sqlite.zip \
        "https://downloads.wordpress.org/plugin/sqlite-database-integration.${SQLITE_PLUGIN_VERSION}.zip" \
    && echo "${SQLITE_PLUGIN_SHA256}  /tmp/sqlite.zip" | sha256sum -c - \
    && unzip -q /tmp/sqlite.zip -d wp-content/plugins/ \
    && rm /tmp/sqlite.zip \
    && sed -e "s|{SQLITE_IMPLEMENTATION_FOLDER_PATH}|/var/www/html/wp-content/plugins/sqlite-database-integration|" \
           -e "s|{SQLITE_PLUGIN}|sqlite-database-integration/load.php|g" \
           wp-content/plugins/sqlite-database-integration/db.copy > wp-content/db.php

# wp-config.php sits one level above the web root (WordPress looks there itself).
COPY --chown=morrow:morrow docker/wp-config.php /var/www/wp-config.php
COPY --chown=morrow:morrow docker/mu-plugins/   wp-content/mu-plugins/
COPY --chown=morrow:morrow wp-content/themes/morrow/ wp-content/themes/morrow/
COPY --chown=morrow:morrow --from=plugin /out/  wp-content/plugins/morrow-blocks/

# Install, activate, seed. seed/ is bind-mounted read-only at /seed for this one
# step; it is not part of any image layer. See docker/build-site.sh for the order.
COPY docker/build-site.sh /usr/local/lib/morrow/build-site.sh
RUN --mount=type=bind,source=seed,target=/seed \
    sh /usr/local/lib/morrow/build-site.sh

# ---------------------------------------------------------------------------
# runtime
# ---------------------------------------------------------------------------
FROM base AS runtime

# Code is owned by root and read-only for the web user: WordPress cannot change
# its own files (DISALLOW_FILE_MODS says the same thing from the inside).
COPY --from=build --chown=root:root /var/www/ /var/www/
# The seeded database and the seed's uploads. The entrypoint copies them to
# /data on the first start; bin/reseed copies them again on request.
COPY --from=build --chown=root:root /seed-out/ /usr/local/share/morrow/seed/

COPY docker/nginx/nginx.conf           /etc/nginx/nginx.conf
COPY docker/nginx/gate.conf.template   /etc/nginx/gate.conf.template
COPY docker/nginx/snippets/            /etc/nginx/snippets/
COPY docker/list-urls.php              /usr/local/lib/morrow/list-urls.php
COPY --chmod=755 docker/entrypoint.sh  /usr/local/bin/entrypoint.sh
COPY --chmod=755 docker/warm-cache.sh  /usr/local/bin/warm-cache
COPY --chmod=755 docker/cron-runner.sh /usr/local/bin/cron-runner
COPY --chmod=755 bin/reseed            /usr/local/bin/reseed

# nginx's page cache and temp files: not on the volume, gone with the container.
RUN mkdir -p /var/cache/nginx/pages /var/cache/nginx/tmp /run/morrow \
    && chown -R morrow:morrow /var/cache/nginx \
    && chmod 700 /var/cache/nginx/pages \
    && chown root:root /var/www /var/www/html

WORKDIR /var/www/html
EXPOSE 8080
# Stays root on purpose; see docker/entrypoint.sh for what runs as which user.
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
