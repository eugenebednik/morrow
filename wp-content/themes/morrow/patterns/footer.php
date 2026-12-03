<?php
/**
 * Title: Footer
 * Slug: morrow/footer
 * Categories: footer
 * Block Types: core/template-part/footer
 * Description: What this site is, where its source is, and the main links.
 * Inserter: no
 *
 * @package Morrow
 */

?>
<!-- wp:group {"align":"full","className":"is-style-board morrow-footer","style":{"spacing":{"padding":{"top":"var:preset|spacing|60","bottom":"var:preset|spacing|50"}}},"layout":{"type":"constrained","contentSize":"80rem"}} -->
<div class="wp-block-group alignfull is-style-board morrow-footer" style="padding-top:var(--wp--preset--spacing--60);padding-bottom:var(--wp--preset--spacing--50)"><!-- wp:columns {"style":{"spacing":{"blockGap":{"left":"var:preset|spacing|50"}}}} -->
<div class="wp-block-columns"><!-- wp:column {"width":"50%"} -->
<div class="wp-block-column" style="flex-basis:50%"><!-- wp:site-title {"level":0} /-->

<!-- wp:paragraph -->
<p><?php esc_html_e( 'Morrow is not a real railroad and sells no tickets. It is a demonstration site: a block theme and 3 custom blocks for the WordPress block editor.', 'morrow' ); ?></p>
<!-- /wp:paragraph --></div>
<!-- /wp:column -->

<!-- wp:column -->
<div class="wp-block-column"><!-- wp:heading {"level":2,"fontSize":"medium"} -->
<h2 class="wp-block-heading has-medium-font-size"><?php esc_html_e( 'The site', 'morrow' ); ?></h2>
<!-- /wp:heading -->

<!-- wp:list -->
<ul class="wp-block-list"><!-- wp:list-item -->
<li><a href="<?php echo esc_url( home_url( '/routes/' ) ); ?>"><?php esc_html_e( 'Routes', 'morrow' ); ?></a></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="<?php echo esc_url( home_url( '/cabins/' ) ); ?>"><?php esc_html_e( 'Cabins', 'morrow' ); ?></a></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="<?php echo esc_url( home_url( '/journal/' ) ); ?>"><?php esc_html_e( 'Journal', 'morrow' ); ?></a></li>
<!-- /wp:list-item --></ul>
<!-- /wp:list --></div>
<!-- /wp:column -->

<!-- wp:column -->
<div class="wp-block-column"><!-- wp:heading {"level":2,"fontSize":"medium"} -->
<h2 class="wp-block-heading has-medium-font-size"><?php esc_html_e( 'The build', 'morrow' ); ?></h2>
<!-- /wp:heading -->

<!-- wp:list -->
<ul class="wp-block-list"><!-- wp:list-item -->
<li><a href="<?php echo esc_url( home_url( '/how-its-built/' ) ); ?>"><?php esc_html_e( 'How it’s built', 'morrow' ); ?></a></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="<?php echo esc_url( \Morrow\Theme\SOURCE_URL ); ?>"><?php esc_html_e( 'Source on GitHub', 'morrow' ); ?></a></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="<?php echo esc_url( \Morrow\Theme\AUTHOR_URL ); ?>"><?php esc_html_e( 'Built by Eugene Bednik', 'morrow' ); ?></a></li>
<!-- /wp:list-item --></ul>
<!-- /wp:list --></div>
<!-- /wp:column --></div>
<!-- /wp:columns --></div>
<!-- /wp:group -->
