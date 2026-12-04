#!/bin/sh
# Builds the seeded site. Runs once, inside `docker build` (Dockerfile, stage
# "build"), as the user "morrow", with seed/ mounted read-only at /seed.
#
# The contract for seed/seed.php is the `wp eval-file` line below:
#   working directory  /var/www/html
#   OS user            morrow (uid 1000)
#   WordPress user     eugene (administrator): posts get an author, and
#                      WordPress does not filter the HTML an administrator saves
#   home_url()         http://build.morrow.invalid (rewritten to SITE_URL at the first start)
#   already done       pretty permalinks, theme and plugin active, sample content gone
set -eu
. /usr/local/lib/morrow/lib.sh
cd "$WEB_ROOT"

export SITE_URL="$BUILD_URL"

mkdir -p "$(dirname "$DB_FILE")" "$UPLOADS_DIR"
# Salts for this build only. They stay in this stage; every volume gets its own.
write_salts

# The password is random, passed straight to WP-CLI and kept nowhere. The owner
# sets a real one on the running site: wp user update eugene --prompt=user_pass
wp core install \
    --url="$SITE_URL" \
    --title="Morrow" \
    --admin_user=eugene \
    --admin_email=owner@morrow.invalid \
    --admin_password="$(head -c 32 /dev/urandom | base64)" \
    --skip-email
wp user update eugene --display_name="Eugene Bednik" --first_name=Eugene --last_name=Bednik

# Settings the seed should already see.
wp rewrite structure '/%postname%/'
# "Discourage search engines": a demo should not be indexed. WordPress then puts a robots meta
# tag (noindex, nofollow) on every page; nginx adds the same as a header to every response, files
# included (docker/nginx/snippets/headers-basic.conf).
wp option update blog_public 0
# No avatars: they are loaded from gravatar.com, an outside request nobody needs.
wp option update show_avatars 0
# No pingbacks: publishing a post should not make the server call every site
# the post links to. (The scheduled events do run: docker/cron-runner.sh.)
wp option update default_pingback_flag 0

# "Hello world!", "Sample Page", the privacy policy draft and the sample comment.
sample_posts=$(wp post list --post_type=post,page --post_status=any --format=ids)
if [ -n "$sample_posts" ]; then
    # shellcheck disable=SC2086  # a list of ids
    wp post delete $sample_posts --force
fi

wp theme activate morrow
wp plugin activate sqlite-database-integration morrow-blocks

wp eval-file /seed/seed.php --user=eugene

# The plugin may have registered post types since the rules were first written.
wp rewrite flush
wp transient delete --all
# WordPress marks every new post for an "enclosure" check: on its first cron run
# it would request each link in the seeded posts. The seed's links need no check.
wp eval 'delete_post_meta_by_key( "_encloseme" ); delete_post_meta_by_key( "_pingme" );'

# One compact file for the image: fold the write-ahead log back in and vacuum.
# At runtime the plugin switches the copy on the volume to WAL again.
php -r '
    $db = new PDO( "sqlite:" . $argv[1] );
    $db->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION );
    $db->exec( "PRAGMA wal_checkpoint(TRUNCATE)" );
    $db->query( "PRAGMA journal_mode = DELETE" )->fetchAll();
    $db->exec( "VACUUM" );
    $check = $db->query( "PRAGMA integrity_check" )->fetchColumn();
    if ( "ok" !== $check ) {
        fwrite( STDERR, "integrity_check: $check\n" );
        exit( 1 );
    }
' "$DB_FILE"

# What the runtime stage copies (Dockerfile: /seed-out -> /usr/local/share/morrow/seed).
mkdir -p /seed-out/database /seed-out/uploads
cp "$DB_FILE" /seed-out/database/morrow.sqlite
cp -R "$UPLOADS_DIR/." /seed-out/uploads/
# The plugin creates its database 0600. In the image the seed belongs to root,
# and the web user must be able to read it to copy it.
chmod 0644 /seed-out/database/morrow.sqlite

echo "Seeded database: $(wc -c < /seed-out/database/morrow.sqlite) bytes, $(find /seed-out/uploads -type f | wc -l) uploaded files"
wp post list --post_type=any --post_status=any --fields=ID,post_type,post_status,post_name --format=table || true
