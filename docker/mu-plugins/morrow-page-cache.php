<?php
/**
 * Plugin Name: Morrow page cache
 * Description: Empties nginx's page cache when something a visitor can see changes.
 *
 * nginx keeps every anonymous page until it is told otherwise
 * (docker/nginx/nginx.conf, "Page cache"). This file is the "otherwise": after a
 * change it deletes the cached files, and the next request for each page is
 * rendered again. Works the same from wp-admin, the REST API and WP-CLI.
 *
 * @package Morrow
 */

defined( 'ABSPATH' ) || exit;

/**
 * The one directory this file deletes from. It must be the path given to
 * fastcgi_cache_path in docker/nginx/nginx.conf (PAGE_CACHE_DIR in docker/lib.sh).
 */
const MORROW_PAGE_CACHE_DIR = '/var/cache/nginx/pages';

/**
 * Deletes nginx's cached pages.
 *
 * Only regular files whose names look like nginx cache entries (32 hex digits,
 * or that plus a numeric suffix while nginx is still writing one), only below
 * MORROW_PAGE_CACHE_DIR, never through a symbolic link. Directories stay: they
 * are nginx's.
 *
 * @return int Number of files deleted.
 */
function morrow_page_cache_purge(): int {
	$dir = MORROW_PAGE_CACHE_DIR;
	if ( is_link( $dir ) || ! is_dir( $dir ) ) {
		return 0;
	}

	$deleted = 0;
	try {
		// RecursiveDirectoryIterator does not follow links unless asked to.
		$entries = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS )
		);
		foreach ( $entries as $entry ) {
			if ( $entry->isLink() || ! $entry->isFile() ) {
				continue;
			}
			if ( ! preg_match( '/^[0-9a-f]{32}(\.\d+)?$/', $entry->getFilename() ) ) {
				continue;
			}
			if ( @unlink( $entry->getPathname() ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- nginx may have removed it first.
				++$deleted;
			}
		}
	} catch ( Throwable $e ) {
		// A directory vanished while we walked it: the next change tries again.
		error_log( 'Morrow page cache: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}

	return $deleted;
}

/**
 * Asks for one purge at the end of this request.
 *
 * Saving a post fires several of the hooks below; the files are deleted on
 * shutdown, when everything the request wanted to write is in the database.
 */
function morrow_page_cache_purge_later(): void {
	static $scheduled = false;

	/*
	 * WP-CLI may be in the middle of a batch: the cron runner executes every
	 * due event in one process, and another event in the batch can take
	 * seconds (WordPress's update checks call api.wordpress.org). A post that
	 * was just published should not wait for that, so on the command line the
	 * files go now, and once more on shutdown like everywhere else.
	 */
	if ( 'cli' === PHP_SAPI ) {
		morrow_page_cache_purge();
	}

	if ( $scheduled ) {
		return;
	}
	$scheduled = true;
	add_action( 'shutdown', 'morrow_page_cache_purge', 0 );
}

/**
 * Posts of every type: pages, posts, routes, and also templates, template
 * parts, navigation menus and global styles, which are posts too.
 *
 * Revisions and the editor's placeholder drafts are skipped: saving one changes
 * nothing a visitor sees, and the editor saves them every minute.
 *
 * @param int     $post_id Post ID.
 * @param WP_Post $post    Post object.
 */
function morrow_page_cache_on_save_post( $post_id, $post ): void {
	if ( wp_is_post_revision( $post_id ) || 'auto-draft' === $post->post_status ) {
		return;
	}
	morrow_page_cache_purge_later();
}
add_action( 'save_post', 'morrow_page_cache_on_save_post', 10, 2 );

// Everything else simply purges.
foreach (
	array(
		'deleted_post',
		'switch_theme',
		'update_option_blogname',
		'update_option_blogdescription',
		// Not posts, but on public pages all the same.
		'edit_attachment',            // alt text and captions (attachments do not fire save_post)
		'created_term',
		'edited_term',
		'delete_term',
		'wp_insert_comment',
		'edit_comment',
		'deleted_comment',
		'transition_comment_status',
		'profile_update',             // author names
		'permalink_structure_changed',
		'update_option_show_on_front',
		'update_option_page_on_front',
		'update_option_page_for_posts',
		'update_option_posts_per_page',
		'update_option_date_format',
		'update_option_time_format',
		'update_option_timezone_string',
		'update_option_site_icon',
		'update_option_site_logo',
		'update_option_blog_public',
	) as $morrow_hook
) {
	add_action( $morrow_hook, 'morrow_page_cache_purge_later', 10, 0 );
}
unset( $morrow_hook );
