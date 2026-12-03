<?php
/**
 * Loads the demo content: routes, pages, journal posts and site options.
 *
 * Run with: wp eval-file seed/seed.php
 * It needs the Morrow theme and the Morrow Blocks plugin to be active, and
 * can be run again: entries are matched by slug and updated in place.
 *
 * @package Morrow
 */

namespace Morrow\Seed;

use WP_Block_Patterns_Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! post_type_exists( 'morrow_route' ) || 'morrow' !== get_stylesheet() ) {
	fwrite( STDERR, "Activate the Morrow theme and the Morrow Blocks plugin before seeding.\n" );
	exit( 1 );
}

/**
 * Creates the post with this type and slug, or updates it. Returns its ID.
 */
function upsert( array $post ): int {
	$existing = get_posts(
		array(
			'post_type'   => $post['post_type'],
			'name'        => $post['post_name'],
			'post_status' => 'any',
			'numberposts' => 1,
			'fields'      => 'ids',
		)
	);

	$post += array(
		'post_status'    => 'publish',
		'post_author'    => 1,
		'comment_status' => 'closed',
		'ping_status'    => 'closed',
	);

	if ( $existing ) {
		$post['ID'] = $existing[0];
	}

	// Block markup contains characters wp_insert_post expects slashed.
	$id = wp_insert_post( wp_slash( $post ), true );

	if ( is_wp_error( $id ) ) {
		fwrite( STDERR, 'Could not save "' . $post['post_title'] . '": ' . $id->get_error_message() . "\n" );
		exit( 1 );
	}

	return (int) $id;
}

/**
 * The blocks of a theme pattern, with links made relative so that the stored
 * content does not carry the address the site was built on.
 */
function pattern( string $slug ): string {
	$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( $slug );

	if ( ! $pattern ) {
		fwrite( STDERR, "Pattern {$slug} is not registered.\n" );
		exit( 1 );
	}

	return str_replace( untrailingslashit( home_url() ), '', trim( $pattern['content'] ) );
}

/**
 * A file of block markup from seed/content.
 */
function content( string $file ): string {
	$source = defined( 'Morrow\Theme\SOURCE_URL' ) ? \Morrow\Theme\SOURCE_URL : '';

	return str_replace( '{{source}}', $source, trim( (string) file_get_contents( __DIR__ . '/content/' . $file ) ) );
}

// WordPress installs a sample post, a sample page and a draft privacy policy. They are not part of the demo.

foreach ( array( array( 'post', 'hello-world' ), array( 'page', 'sample-page' ), array( 'page', 'privacy-policy' ) ) as list( $type, $slug ) ) {
	foreach ( get_posts( array( 'post_type' => $type, 'name' => $slug, 'post_status' => 'any', 'fields' => 'ids' ) ) as $sample ) {
		wp_delete_post( $sample, true );
	}
}

// Site options -------------------------------------------------------------

update_option( 'blogname', 'Morrow' );
update_option( 'blogdescription', 'Night trains across the eastern United States. A demo site for the WordPress block editor.' );
update_option( 'timezone_string', 'America/New_York' );
update_option( 'date_format', 'F j, Y' );
update_option( 'time_format', 'g:i A' );
update_option( 'posts_per_page', 9 );
update_option( 'default_comment_status', 'closed' );
update_option( 'default_ping_status', 'closed' );

// Images -------------------------------------------------------------------

const LICENSES = array(
	'CC0'       => 'https://creativecommons.org/publicdomain/zero/1.0/',
	'CC BY 2.0' => 'https://creativecommons.org/licenses/by/2.0/',
	'CC BY 3.0' => 'https://creativecommons.org/licenses/by/3.0/',
	'CC BY 4.0' => 'https://creativecommons.org/licenses/by/4.0/',
);

/**
 * The photographs listed in images.php, by file name.
 *
 * @return array<string, array<string, string>>
 */
function images(): array {
	static $list = null;

	$list = $list ?? require __DIR__ . '/images.php';

	return $list;
}

/**
 * Puts a file from seed/images in the media library and returns its ID.
 * The file is stored once: a later run only refreshes its title, description
 * and caption, unless the file itself has changed. Returns 0 for a file that
 * is not listed or not there, so the site still seeds without it.
 */
function image( string $file ): int {
	$about  = images()[ $file ] ?? null;
	$source = __DIR__ . '/images/' . $file;

	if ( ! $about || ! is_readable( $source ) ) {
		return 0;
	}

	$hash     = md5_file( $source );
	$existing = get_posts(
		array(
			'post_type'   => 'attachment',
			'post_status' => 'inherit',
			'meta_key'    => '_morrow_seed_image', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- A handful of rows, at seed time.
			'meta_value'  => $file, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			'numberposts' => 1,
			'fields'      => 'ids',
		)
	);
	$id       = $existing ? (int) $existing[0] : 0;

	if ( $id && get_post_meta( $id, '_morrow_seed_hash', true ) !== $hash ) {
		wp_delete_attachment( $id, true );
		$id = 0;
	}

	if ( ! $id ) {
		require_once ABSPATH . 'wp-admin/includes/image.php';

		// A fixed month, so a seeded picture has the same address on every build.
		// The name carries a piece of the file's hash: pictures are cached for
		// a year, so a replaced one needs a new address.
		$name   = pathinfo( $file, PATHINFO_FILENAME ) . '-' . substr( $hash, 0, 8 ) . '.' . pathinfo( $file, PATHINFO_EXTENSION );
		$upload = wp_upload_bits( $name, null, (string) file_get_contents( $source ), '2026/11' );

		if ( ! empty( $upload['error'] ) ) {
			fwrite( STDERR, "Could not store {$file}: {$upload['error']}\n" );
			exit( 1 );
		}

		$id = (int) wp_insert_attachment(
			array(
				'post_title'     => $about['title'],
				'post_mime_type' => $upload['type'],
				'post_status'    => 'inherit',
				'post_author'    => 1,
			),
			$upload['file']
		);

		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $upload['file'] ) );
		update_post_meta( $id, '_morrow_seed_image', $file );
		update_post_meta( $id, '_morrow_seed_hash', $hash );
	}

	wp_update_post(
		wp_slash(
			array(
				'ID'           => $id,
				'post_title'   => $about['title'],
				'post_excerpt' => sprintf( 'Photo: %1$s, %2$s', $about['author'], $about['license'] ),
			)
		)
	);
	update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( $about['alt'] ) );

	return $id;
}

/**
 * Sets or clears the featured image of a post.
 */
function feature( int $post_id, int $image_id ): void {
	if ( $image_id ) {
		set_post_thumbnail( $post_id, $image_id );
	} else {
		delete_post_thumbnail( $post_id );
	}
}

/**
 * The credits of every photograph, as a heading, a paragraph and a list.
 */
function credits(): string {
	$items = '';

	foreach ( images() as $about ) {
		$items .= sprintf(
			"<!-- wp:list-item -->\n<li><a href=\"%1\$s\">%2\$s</a> by %3\$s, <a href=\"%4\$s\">%5\$s</a></li>\n<!-- /wp:list-item -->",
			esc_url( $about['source'] ),
			esc_html( $about['title'] ),
			esc_html( $about['author'] ),
			esc_url( LICENSES[ $about['license'] ] ),
			esc_html( $about['license'] )
		);
	}

	return "\n\n<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">Photographs</h2>\n<!-- /wp:heading -->\n\n"
		. "<!-- wp:paragraph -->\n<p>The photographs are free to reuse: some are in the public domain (CC0), the others ask for a credit (CC BY). Each one was cropped and resized for this site and is shown in 2 tones of blue. The originals:</p>\n<!-- /wp:paragraph -->\n\n"
		. "<!-- wp:list -->\n<ul class=\"wp-block-list\">" . $items . "</ul>\n<!-- /wp:list -->";
}

// Routes -------------------------------------------------------------------

foreach ( require __DIR__ . '/routes.php' as $route ) {
	$id = upsert(
		array(
			'post_type'    => 'morrow_route',
			'post_name'    => $route['slug'],
			'post_title'   => $route['title'],
			'post_excerpt' => $route['excerpt'],
			'post_content' => "<!-- wp:morrow/journey /-->\n\n<!-- wp:paragraph -->\n<p>" . esc_html( $route['text'] ) . "</p>\n<!-- /wp:paragraph -->",
		)
	);

	// The picture of a route is where its train arrives.
	$last = end( $route['stops'] );
	feature( $id, image( 'city-' . sanitize_title( $last[0] ) . '.jpg' ) );

	update_post_meta( $id, 'morrow_train', $route['train'] );
	update_post_meta( $id, 'morrow_fare', $route['fare'] );
	update_post_meta( $id, 'morrow_distance', $route['distance'] );
	update_post_meta(
		$id,
		'morrow_stops',
		array_map(
			static fn( array $stop ): array => array(
				'station' => $stop[0],
				'arrive'  => $stop[1],
				'depart'  => $stop[2],
			),
			$route['stops']
		)
	);
}

// Pages --------------------------------------------------------------------

$home = upsert(
	array(
		'post_type'    => 'page',
		'post_name'    => 'home',
		'post_title'   => 'Home',
		'post_content' => implode(
			"\n\n",
			array_map(
				__NAMESPACE__ . '\pattern',
				array( 'morrow/hero-board', 'morrow/route-list', 'morrow/cabins', 'morrow/journal-latest', 'morrow/ticket-cta' )
			)
		),
	)
);

// The band around the ticket shows the featured image of its page.
feature( $home, image( 'night-tracks.jpg' ) );

$cabins = upsert(
	array(
		'post_type'    => 'page',
		'post_name'    => 'cabins',
		'post_title'   => 'Cabins',
		'post_excerpt' => 'Coach, a roomette or a bedroom: what each one is, and what it costs.',
		'post_content' => pattern( 'morrow/cabins' ) . "\n\n" . pattern( 'morrow/faq' ),
	)
);

feature( $cabins, image( 'cabin-coach.jpg' ) );

upsert(
	array(
		'post_type'    => 'page',
		'post_name'    => 'how-its-built',
		'post_title'   => 'How it’s built',
		'post_excerpt' => 'How this demo site is put together: a block theme, 3 custom blocks, and what was done to make it fast.',
		'post_content' => "<!-- wp:group {\"style\":{\"spacing\":{\"padding\":{\"top\":\"var:preset|spacing|60\",\"bottom\":\"var:preset|spacing|60\"}}},\"layout\":{\"type\":\"constrained\"}} -->\n<div class=\"wp-block-group\" style=\"padding-top:var(--wp--preset--spacing--60);padding-bottom:var(--wp--preset--spacing--60)\">" . content( 'how-its-built.html' ) . credits() . "</div>\n<!-- /wp:group -->",
	)
);

$journal = upsert(
	array(
		'post_type'    => 'page',
		'post_name'    => 'journal',
		'post_title'   => 'Journal',
		'post_content' => '',
	)
);

update_option( 'show_on_front', 'page' );
update_option( 'page_on_front', $home );
update_option( 'page_for_posts', $journal );

// Journal ------------------------------------------------------------------

$posts = array(
	array( 'breakfast-is-served-after-charlotte', 'Breakfast is served after Charlotte', '2026-11-18 07:30:00', 'post-breakfast.html', 'post-breakfast.webp', 'Why breakfast on the Atlanta train waits for Charlotte, and what is on the tray.' ),
	array( 'why-the-810-leaves-at-810', 'Why the 8:10 leaves at 8:10', '2026-10-29 09:00:00', 'post-timing.html', 'post-timing.jpg', 'A timetable is built backward from its tightest point. Ours is 4 minutes at Washington.' ),
	array( 'what-to-pack-for-a-night-on-a-train', 'What to pack for a night on a train', '2026-10-07 09:00:00', 'post-pack.html', 'post-pack.jpg', 'Less than for a flight, with more thought: what to keep within reach of your seat or your bed.' ),
);

foreach ( $posts as list( $slug, $title, $date, $file, $picture, $excerpt ) ) {
	$id = upsert(
		array(
			'post_type'     => 'post',
			'post_name'     => $slug,
			'post_title'    => $title,
			'post_date'     => $date,
			'post_date_gmt' => get_gmt_from_date( $date ),
			'post_excerpt'  => $excerpt,
			'post_content'  => content( $file ),
		)
	);

	feature( $id, image( $picture ) );
}

echo 'Seeded ' . count( require __DIR__ . '/routes.php' ) . ' routes, 4 pages, ' . count( $posts ) . ' posts and ' . count( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'meta_key' => '_morrow_seed_image', 'numberposts' => -1, 'fields' => 'ids' ) ) ) . " photographs.\n"; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
