<?php
/**
 * Title: Questions and answers
 * Slug: morrow/faq
 * Categories: morrow, text
 * Description: Common questions as expandable rows, built from the core Details block.
 * Keywords: faq, questions, details
 *
 * @package Morrow
 */

$morrow_questions = array(
	__( 'When should I be at the station?', 'morrow' ) => __( 'Boarding opens 20 minutes before departure. The attendant for your car checks tickets at the door, so there is no gate to line up at.', 'morrow' ),
	__( 'Can I bring a bicycle?', 'morrow' )           => __( 'Yes. Every train has a baggage car with 12 bicycle racks behind the locomotive. Reserve a rack with your ticket.', 'morrow' ),
	__( 'Is there food on board?', 'morrow' )          => __( 'The café car is open until 11 PM, with soup, sandwiches and drinks. Breakfast is included with a roomette or a bedroom and can be bought in coach.', 'morrow' ),
	__( 'What if I miss my stop?', 'morrow' )          => __( 'You will not. The attendant wakes every passenger 30 minutes before their station, with coffee if you asked for it.', 'morrow' ),
);
?>
<!-- wp:group {"align":"full","style":{"spacing":{"padding":{"top":"var:preset|spacing|60","bottom":"var:preset|spacing|60"}}},"layout":{"type":"constrained","contentSize":"80rem"}} -->
<div class="wp-block-group alignfull" style="padding-top:var(--wp--preset--spacing--60);padding-bottom:var(--wp--preset--spacing--60)"><!-- wp:heading -->
<h2 class="wp-block-heading"><?php esc_html_e( 'Before you board', 'morrow' ); ?></h2>
<!-- /wp:heading -->

<?php foreach ( $morrow_questions as $morrow_question => $morrow_answer ) : ?>
<!-- wp:details -->
<details class="wp-block-details"><summary><?php echo esc_html( $morrow_question ); ?></summary><!-- wp:paragraph {"placeholder":"<?php esc_attr_e( 'Type / to add a hidden block', 'morrow' ); ?>"} -->
<p><?php echo esc_html( $morrow_answer ); ?></p>
<!-- /wp:paragraph --></details>
<!-- /wp:details -->

<?php endforeach; ?></div>
<!-- /wp:group -->
