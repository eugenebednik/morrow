<?php
/**
 * Title: Header
 * Slug: morrow/header
 * Categories: header
 * Block Types: core/template-part/header
 * Description: The demo notice, the site title and the navigation.
 * Inserter: no
 *
 * @package Morrow
 */

?>
<!-- wp:group {"align":"full","className":"is-style-board morrow-notice","style":{"spacing":{"padding":{"top":"0.5rem","bottom":"0.5rem"}}},"layout":{"type":"constrained","contentSize":"80rem"}} -->
<div class="wp-block-group alignfull is-style-board morrow-notice" style="padding-top:0.5rem;padding-bottom:0.5rem"><!-- wp:paragraph {"fontSize":"small"} -->
<p class="has-small-font-size"><?php esc_html_e( 'Demo site. Morrow is a fictional railroad, built to show the WordPress block editor.', 'morrow' ); ?> <a href="<?php echo esc_url( home_url( '/how-its-built/' ) ); ?>"><?php esc_html_e( 'How it’s built', 'morrow' ); ?></a></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:group {"align":"full","className":"is-style-royal","style":{"spacing":{"padding":{"top":"1.125rem","bottom":"1.125rem"}}},"layout":{"type":"constrained","contentSize":"80rem"}} -->
<div class="wp-block-group alignfull is-style-royal" style="padding-top:1.125rem;padding-bottom:1.125rem"><!-- wp:group {"className":"morrow-masthead","layout":{"type":"flex","flexWrap":"wrap","justifyContent":"space-between"}} -->
<div class="wp-block-group morrow-masthead"><!-- wp:site-title {"level":0} /-->

<!-- wp:navigation {"overlayMenu":"never","ariaLabel":"<?php esc_attr_e( 'Main', 'morrow' ); ?>","layout":{"type":"flex","flexWrap":"nowrap","justifyContent":"left"}} -->
<!-- wp:navigation-link {"label":"<?php esc_attr_e( 'Routes', 'morrow' ); ?>","url":"<?php echo esc_url( home_url( '/routes/' ) ); ?>","kind":"custom"} /-->

<!-- wp:navigation-link {"label":"<?php esc_attr_e( 'Cabins', 'morrow' ); ?>","url":"<?php echo esc_url( home_url( '/cabins/' ) ); ?>","kind":"custom"} /-->

<!-- wp:navigation-link {"label":"<?php esc_attr_e( 'Journal', 'morrow' ); ?>","url":"<?php echo esc_url( home_url( '/journal/' ) ); ?>","kind":"custom"} /-->

<!-- wp:navigation-link {"label":"<?php esc_attr_e( 'How it’s built', 'morrow' ); ?>","url":"<?php echo esc_url( home_url( '/how-its-built/' ) ); ?>","kind":"custom"} /-->
<!-- /wp:navigation --></div>
<!-- /wp:group --></div>
<!-- /wp:group -->
