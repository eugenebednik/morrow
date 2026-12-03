<?php
/**
 * Title: Ticket call to action
 * Slug: morrow/ticket-cta
 * Categories: morrow, call-to-action
 * Description: A full-width band holding one ticket, over the featured image of the page it is on.
 * Keywords: ticket, fare, call to action
 *
 * @package Morrow
 */

?>
<!-- wp:cover {"useFeaturedImage":true,"dimRatio":30,"overlayColor":"board","isUserOverlayColor":true,"align":"full","style":{"color":{"duotone":"var:preset|duotone|midnight"},"spacing":{"padding":{"top":"var:preset|spacing|70","bottom":"var:preset|spacing|70"}}},"layout":{"type":"constrained","contentSize":"80rem"}} -->
<div class="wp-block-cover alignfull" style="padding-top:var(--wp--preset--spacing--70);padding-bottom:var(--wp--preset--spacing--70)"><span aria-hidden="true" class="wp-block-cover__background has-board-background-color has-background-dim-30 has-background-dim"></span><div class="wp-block-cover__inner-container"><!-- wp:morrow/ticket -->
<div class="wp-block-morrow-ticket"><div class="morrow-ticket__main"><p class="morrow-ticket__route"><?php esc_html_e( 'New York – Atlanta', 'morrow' ); ?></p><p class="morrow-ticket__detail"><?php esc_html_e( 'Leaves at 8:10 PM, arrives at 9:25 AM. A reclining seat in coach, and a blanket if you ask for one.', 'morrow' ); ?></p></div><div class="morrow-ticket__stub"><p class="morrow-ticket__price"><span class="morrow-ticket__fare-label"><?php esc_html_e( 'from', 'morrow' ); ?></span> <span class="morrow-ticket__fare">$79</span></p><div class="morrow-ticket__action"><!-- wp:buttons -->
<div class="wp-block-buttons"><!-- wp:button -->
<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="<?php echo esc_url( home_url( '/routes/new-york-atlanta/' ) ); ?>"><?php esc_html_e( 'See the route', 'morrow' ); ?></a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div></div></div>
<!-- /wp:morrow/ticket --></div></div>
<!-- /wp:cover -->
