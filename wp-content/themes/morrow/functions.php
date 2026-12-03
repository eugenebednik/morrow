<?php
/**
 * Morrow: theme setup.
 *
 * A block theme needs very little PHP. What is here either registers something
 * the editor offers (pattern category, block styles) or takes work off the
 * front end (one inlined stylesheet, a preloaded font, no emoji script).
 *
 * @package Morrow
 */

namespace Morrow\Theme;

defined( 'ABSPATH' ) || exit;

/** Where the source lives. Printed in the footer and on "How it's built". */
const SOURCE_URL = 'https://github.com/eugenebednik/morrow';
const AUTHOR_URL = 'https://eugenebednik.com';

add_action( 'after_setup_theme', __NAMESPACE__ . '\setup' );
add_action( 'init', __NAMESPACE__ . '\register_editor_options' );
add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\enqueue_styles' );
add_filter( 'styles_inline_size_limit', __NAMESPACE__ . '\inline_style_budget' );
add_action( 'wp_head', __NAMESPACE__ . '\print_head_links', 1 );
add_action( 'init', __NAMESPACE__ . '\trim_front_end' );
add_filter( 'wp_omit_loading_attr_threshold', __NAMESPACE__ . '\eager_pictures' );
add_filter( 'post_thumbnail_size', __NAMESPACE__ . '\featured_picture_size' );
add_filter( 'max_srcset_image_width', __NAMESPACE__ . '\widest_picture' );
add_filter( 'render_block_core/post-featured-image', __NAMESPACE__ . '\picture_widths', 10, 2 );

/**
 * Editor styles: the editor canvas loads the same stylesheet as the front end.
 */
function setup(): void {
	add_editor_style( 'style.css' );
}

/**
 * A pattern category and two block styles for the editor.
 *
 * The section styles (royal, navy, board) are not here: they are JSON files
 * in styles/sections, which WordPress registers by itself.
 */
function register_editor_options(): void {
	register_block_pattern_category(
		'morrow',
		array(
			'label'       => __( 'Morrow', 'morrow' ),
			'description' => __( 'Sections of the Morrow site.', 'morrow' ),
		)
	);

	foreach ( array( 'core/paragraph', 'core/heading' ) as $block ) {
		register_block_style(
			$block,
			array(
				'name'  => 'timetable',
				'label' => __( 'Timetable', 'morrow' ),
			)
		);
	}
}

/**
 * The theme stylesheet, inlined.
 *
 * Giving WordPress the file's path lets it print a small stylesheet in the
 * page instead of linking to it: one request fewer before first paint.
 */
function enqueue_styles(): void {
	wp_enqueue_style( 'morrow', get_stylesheet_uri(), array(), wp_get_theme()->get( 'Version' ) );
	wp_style_add_data( 'morrow', 'path', get_stylesheet_directory() . '/style.css' );
}

/**
 * Lets WordPress print every block stylesheet in the page.
 *
 * Past its default budget WordPress links to the remaining stylesheets, and
 * each link holds up the first paint. The largest page here carries about
 * 70 KB of styles, which compress to a few KB inside the HTML.
 */
function inline_style_budget(): int {
	return 120000;
}

/**
 * Preloads the one webfont, and links the icon and the description.
 */
function print_head_links(): void {
	printf(
		'<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n",
		esc_url( get_theme_file_uri( 'assets/fonts/archivo-morrow.woff2' ) )
	);
	// Browsers keep an icon for a long time. The address changes when the file does.
	printf(
		'<link rel="icon" href="%s" type="image/svg+xml">' . "\n",
		esc_url(
			add_query_arg(
				'v',
				substr( (string) md5_file( get_theme_file_path( 'assets/favicon.svg' ) ), 0, 8 ),
				get_theme_file_uri( 'assets/favicon.svg' )
			)
		)
	);
	// The strip at the top of every page is the board color; phones tint their own bar to match.
	echo '<meta name="theme-color" content="#040714">' . "\n";

	$description = is_singular() ? get_the_excerpt() : get_bloginfo( 'description' );

	if ( $description ) {
		printf( '<meta name="description" content="%s">' . "\n", esc_attr( wp_strip_all_tags( $description ) ) );
	}
}

/**
 * Removes what this site does not use from every page: the emoji script and
 * its styles, and head links to services that are switched off.
 */
function trim_front_end(): void {
	remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
	remove_action( 'wp_print_styles', 'print_emoji_styles' );
	remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
	remove_action( 'wp_head', 'wp_generator' );
	remove_action( 'wp_head', 'rsd_link' );
	remove_action( 'wp_head', 'wp_shortlink_wp_head' );
	remove_action( 'wp_head', 'rest_output_link_wp_head' );
	remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
	remove_action( 'template_redirect', 'rest_output_link_header', 11 );
	remove_action( 'template_redirect', 'wp_shortlink_header', 11 );
	add_filter( 'feed_links_show_comments_feed', '__return_false' );
}

/**
 * How many pictures at the top of a page load at once, not when scrolled to.
 *
 * WordPress loads the first 3 of any page at once. The home page opens with
 * the departure board, which has no picture, so there every picture can wait.
 *
 * @param int $count The number WordPress would use.
 */
function eager_pictures( int $count ): int {
	return is_front_page() ? 0 : $count;
}

/**
 * A featured image with no size of its own uses the 1536-pixel file.
 *
 * @param string|int[] $size The size asked for.
 * @return string|int[]
 */
function featured_picture_size( $size ) {
	return 'post-thumbnail' === $size ? '1536x1536' : $size;
}

/**
 * The widest file a browser may choose. Without this a sharp screen takes the
 * 1920-pixel file for a band, at about twice the weight of the 1536-pixel one.
 */
function widest_picture(): int {
	return 1600;
}

/**
 * Tells the browser how wide a picture is drawn, so it takes the right file.
 *
 * WordPress assumes a picture fills the screen up to its own width. A card
 * in the journal is a third of the page, and the picture of a post is one
 * column wide, so both would load a file about twice as wide as needed.
 *
 * @param string               $html  The block as HTML.
 * @param array<string, mixed> $block The block, with its attributes.
 */
function picture_widths( string $html, array $block ): string {
	$widths = array(
		'medium_large' => '(min-width: 64rem) 26rem, (min-width: 36rem) 50vw, 100vw',
		'large'        => '(min-width: 48rem) 44rem, 100vw',
	);
	$size   = $block['attrs']['sizeSlug'] ?? '';

	if ( ! isset( $widths[ $size ] ) ) {
		return $html;
	}

	$tags = new \WP_HTML_Tag_Processor( $html );

	if ( $tags->next_tag( 'img' ) && $tags->get_attribute( 'srcset' ) ) {
		$auto = 'lazy' === $tags->get_attribute( 'loading' ) ? 'auto, ' : '';
		$tags->set_attribute( 'sizes', $auto . $widths[ $size ] );
	}

	return $tags->get_updated_html();
}
