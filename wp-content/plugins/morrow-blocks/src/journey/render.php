<?php
/**
 * Front-end markup of the journey block: the route's stops, in order.
 *
 * The block stores nothing itself. It reads the stops of the route it is
 * rendered for, which it gets from block context, so it works in a route's
 * content, in the route template and inside a query loop.
 *
 * @var array     $attributes Block attributes.
 * @var string    $content    Inner content (none).
 * @var \WP_Block $block      Block instance.
 *
 * @package MorrowBlocks
 */

namespace Morrow\Blocks;

defined( 'ABSPATH' ) || exit;

$post_id = (int) ( $block->context['postId'] ?? 0 );

if ( ROUTE_POST_TYPE !== get_post_type( $post_id ) ) {
	return;
}

$timeline = Schedule::timeline( get_stops( $post_id ) );
$last     = count( $timeline ) - 1;

if ( $last < 1 ) {
	return;
}

$day = 0;
?>
<ol <?php echo get_block_wrapper_attributes( array( 'aria-label' => __( 'Stops', 'morrow-blocks' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by core. ?>>
	<?php foreach ( $timeline as $index => $stop ) : ?>
		<?php
		$is_end  = 0 === $index || $index === $last;
		$times   = array_unique( array_filter( array( 0 === $index ? '' : $stop['arrive'], $index === $last ? '' : $stop['depart'] ) ) );
		$new_day = $stop['day'] > $day;
		$day     = $stop['day'];
		?>
		<li class="morrow-journey__stop<?php echo $is_end ? ' is-terminus' : ''; ?>">
			<span class="morrow-journey__times">
				<?php foreach ( $times as $time ) : ?>
					<time datetime="<?php echo esc_attr( $time ); ?>"><?php echo esc_html( show_time( $time ) ); ?></time>
				<?php endforeach; ?>
			</span>
			<span class="morrow-journey__place">
				<span class="morrow-journey__station"><?php echo esc_html( $stop['station'] ); ?></span>
				<?php if ( $new_day ) : ?>
					<span class="morrow-journey__note"><?php esc_html_e( 'Next day', 'morrow-blocks' ); ?></span>
				<?php endif; ?>
				<?php if ( $index === $last ) : ?>
					<span class="morrow-journey__note">
						<?php
						/* translators: %s: journey time, for example "13 h 15 min". */
						echo esc_html( sprintf( __( '%s after departure', 'morrow-blocks' ), Schedule::duration_label( $stop['elapsed'] ) ) );
						?>
					</span>
				<?php endif; ?>
			</span>
		</li>
	<?php endforeach; ?>
</ol>
