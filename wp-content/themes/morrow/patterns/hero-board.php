<?php
/**
 * Title: Hero with departure board
 * Slug: morrow/hero-board
 * Categories: morrow, featured
 * Description: A royal blue opening section: a headline, a short introduction and the live departure board.
 * Keywords: hero, board, departures
 *
 * @package Morrow
 */

?>
<!-- wp:group {"align":"full","className":"is-style-royal","style":{"spacing":{"padding":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|60"}}},"layout":{"type":"constrained","contentSize":"80rem"}} -->
<div class="wp-block-group alignfull is-style-royal" style="padding-top:var(--wp--preset--spacing--50);padding-bottom:var(--wp--preset--spacing--60)"><!-- wp:heading {"level":1} -->
<h1 class="wp-block-heading"><?php esc_html_e( 'Sleep here.', 'morrow' ); ?><br><?php esc_html_e( 'Wake up there.', 'morrow' ); ?></h1>
<!-- /wp:heading -->

<!-- wp:paragraph {"className":"morrow-lede","fontSize":"large"} -->
<p class="morrow-lede has-large-font-size"><?php esc_html_e( 'Night trains between Boston and Miami. Board after dinner, sleep through the night, and step off in the morning.', 'morrow' ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:morrow/departure-board {"station":"washington","stations":["washington","new-york","philadelphia","pittsburgh","atlanta"],"align":"wide","style":{"spacing":{"margin":{"top":"var:preset|spacing|50"}}}} /-->

<!-- wp:paragraph {"fontSize":"small"} -->
<p class="has-small-font-size"><?php esc_html_e( 'Times are Eastern. The board follows the clock: trains show as boarding 20 minutes before they leave.', 'morrow' ); ?></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->
