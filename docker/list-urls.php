<?php
/**
 * Prints the URL of everything a visitor can open, one per line.
 *
 *   wp eval-file /usr/local/lib/morrow/list-urls.php
 *
 * docker/warm-cache.sh uses it when WordPress has no XML sitemap, which is the
 * case while "Discourage search engines" is on: blog_public = 0 switches the
 * sitemap off.
 */

$morrow_types = get_post_types( array( 'public' => true ) );
unset( $morrow_types['attachment'] );

$morrow_urls = array( home_url( '/' ) );

$morrow_posts = get_posts(
	array(
		'post_type'      => array_values( $morrow_types ),
		'post_status'    => 'publish',
		'has_password'   => false,
		'posts_per_page' => 500,
		'orderby'        => 'ID',
		'order'          => 'ASC',
		'fields'         => 'ids',
	)
);
foreach ( $morrow_posts as $morrow_id ) {
	$morrow_urls[] = get_permalink( $morrow_id );
}

foreach ( $morrow_types as $morrow_type ) {
	$morrow_urls[] = get_post_type_archive_link( $morrow_type );
}

foreach ( get_taxonomies( array( 'public' => true ) ) as $morrow_taxonomy ) {
	$morrow_terms = get_terms(
		array(
			'taxonomy'   => $morrow_taxonomy,
			'hide_empty' => true,
		)
	);
	if ( is_wp_error( $morrow_terms ) ) {
		continue;
	}
	foreach ( $morrow_terms as $morrow_term ) {
		$morrow_link = get_term_link( $morrow_term );
		if ( ! is_wp_error( $morrow_link ) ) {
			$morrow_urls[] = $morrow_link;
		}
	}
}

echo implode( "\n", array_unique( array_filter( $morrow_urls, 'is_string' ) ) ), "\n";
