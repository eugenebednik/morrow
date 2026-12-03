<?php
/**
 * Title: Route list
 * Slug: morrow/route-list
 * Categories: morrow, query
 * Description: Routes as timetable rows. Each fact is bound to the route's data, and the totals are counted from the routes.
 * Keywords: routes, timetable, query
 *
 * @package Morrow
 */

?>
<!-- wp:group {"align":"full","style":{"spacing":{"padding":{"top":"var:preset|spacing|60","bottom":"var:preset|spacing|60"}}},"layout":{"type":"constrained","contentSize":"80rem"}} -->
<div class="wp-block-group alignfull" style="padding-top:var(--wp--preset--spacing--60);padding-bottom:var(--wp--preset--spacing--60)"><!-- wp:heading -->
<h2 class="wp-block-heading"><?php esc_html_e( 'Every line, both ways, every night', 'morrow' ); ?></h2>
<!-- /wp:heading -->

<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"morrow/network","args":{"key":"summary"}}}},"className":"morrow-lede"} -->
<p class="morrow-lede"><?php esc_html_e( 'Every line runs a train in each direction, every night.', 'morrow' ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:query {"queryId":1,"query":{"perPage":6,"pages":0,"offset":0,"postType":"morrow_route","order":"asc","orderBy":"title","inherit":false},"namespace":"morrow/route-list","className":"morrow-route-list"} -->
<div class="wp-block-query morrow-route-list"><!-- wp:post-template -->
<!-- wp:group {"className":"morrow-route-row","layout":{"type":"default"}} -->
<div class="wp-block-group morrow-route-row"><!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"morrow/route","args":{"key":"train"}}}},"className":"morrow-route-row__train"} -->
<p class="morrow-route-row__train"></p>
<!-- /wp:paragraph -->

<!-- wp:post-title {"level":3,"isLink":true} /-->

<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"morrow/route","args":{"key":"times"}}}},"className":"morrow-route-row__times"} -->
<p class="morrow-route-row__times"></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"morrow/route","args":{"key":"duration"}}}},"className":"morrow-route-row__duration"} -->
<p class="morrow-route-row__duration"></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"morrow/route","args":{"key":"fare"}}}},"className":"morrow-route-row__fare"} -->
<p class="morrow-route-row__fare"></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->
<!-- /wp:post-template --></div>
<!-- /wp:query -->

<!-- wp:buttons {"style":{"spacing":{"margin":{"top":"var:preset|spacing|40"}}}} -->
<div class="wp-block-buttons" style="margin-top:var(--wp--preset--spacing--40)"><!-- wp:button {"metadata":{"bindings":{"text":{"source":"morrow/network","args":{"key":"all_trains"}}}}} -->
<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="<?php echo esc_url( home_url( '/routes/' ) ); ?>"><?php esc_html_e( 'See all trains', 'morrow' ); ?></a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div>
<!-- /wp:group -->
