<?php
/**
 * Title: Cabins
 * Slug: morrow/cabins
 * Categories: morrow
 * Description: A navy section comparing the ways to travel.
 * Keywords: cabins, prices, columns
 *
 * @package Morrow
 */

$morrow_cabins = array(
	array(
		__( 'Coach', 'morrow' ),
		__( 'A reclining seat in an open car. The lights dim at 10 PM, and the seat beside you is yours if the train is quiet.', 'morrow' ),
		array( __( 'Reclines to 140 degrees', 'morrow' ), __( 'Outlet and reading light', 'morrow' ), __( 'Blanket on request', 'morrow' ) ),
		'$59',
	),
	array(
		__( 'Roomette', 'morrow' ),
		__( 'A room for 1 or 2. Facing seats in the evening, an upper and a lower bed at night, and a door that locks from the inside.', 'morrow' ),
		array( __( '2 beds, a door that locks', 'morrow' ), __( 'Sheets, pillow and blanket', 'morrow' ), __( 'Breakfast and coffee', 'morrow' ) ),
		'$129',
	),
	array(
		__( 'Bedroom', 'morrow' ),
		__( 'A larger room with a proper bed, a sink, a shower and an armchair by the window. You will not hear the hallway.', 'morrow' ),
		array( __( 'Private room, 1 or 2 beds', 'morrow' ), __( 'Sink, shower and towels', 'morrow' ), __( 'Breakfast served in the room', 'morrow' ) ),
		'$219',
	),
);
?>
<!-- wp:group {"align":"full","className":"is-style-navy","style":{"spacing":{"padding":{"top":"var:preset|spacing|60","bottom":"var:preset|spacing|60"}}},"layout":{"type":"constrained","contentSize":"80rem"}} -->
<div class="wp-block-group alignfull is-style-navy" style="padding-top:var(--wp--preset--spacing--60);padding-bottom:var(--wp--preset--spacing--60)"><!-- wp:heading -->
<h2 class="wp-block-heading"><?php esc_html_e( 'Choose how you spend the night', 'morrow' ); ?></h2>
<!-- /wp:heading -->

<!-- wp:columns {"className":"morrow-cabins","style":{"spacing":{"blockGap":{"left":"var:preset|spacing|50"},"margin":{"top":"var:preset|spacing|50"}}}} -->
<div class="wp-block-columns morrow-cabins" style="margin-top:var(--wp--preset--spacing--50)"><?php foreach ( $morrow_cabins as list( $morrow_name, $morrow_text, $morrow_points, $morrow_price ) ) : ?><!-- wp:column -->
<div class="wp-block-column"><!-- wp:heading {"level":3} -->
<h3 class="wp-block-heading"><?php echo esc_html( $morrow_name ); ?></h3>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p><?php echo esc_html( $morrow_text ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:list -->
<ul class="wp-block-list"><?php foreach ( $morrow_points as $morrow_point ) : ?><!-- wp:list-item -->
<li><?php echo esc_html( $morrow_point ); ?></li>
<!-- /wp:list-item --><?php endforeach; ?></ul>
<!-- /wp:list -->

<!-- wp:paragraph {"className":"morrow-price"} -->
<p class="morrow-price"><?php echo esc_html( $morrow_price ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"fontSize":"small"} -->
<p class="has-small-font-size"><?php esc_html_e( 'Lowest one-way fare', 'morrow' ); ?></p>
<!-- /wp:paragraph --></div>
<!-- /wp:column --><?php endforeach; ?></div>
<!-- /wp:columns --></div>
<!-- /wp:group -->
