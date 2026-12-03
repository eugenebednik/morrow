<?php
/**
 * Images.
 *
 * An uploaded JPEG keeps its original file. The sizes WordPress cuts from it
 * are saved as WebP, which is what the page loads: about a third smaller at
 * the same look. A server that cannot write WebP falls back to JPEG by itself.
 *
 * @package MorrowBlocks
 */

namespace Morrow\Blocks;

defined( 'ABSPATH' ) || exit;

add_filter( 'image_editor_output_format', __NAMESPACE__ . '\webp_sizes' );
add_filter( 'wp_editor_set_quality', __NAMESPACE__ . '\webp_quality', 10, 2 );
add_filter( 'wp_calculate_image_srcset', __NAMESPACE__ . '\webp_candidates' );

/**
 * Sizes cut from a JPEG are written as WebP.
 *
 * @param array<string, string> $formats Source type => type to write.
 * @return array<string, string>
 */
function webp_sizes( array $formats ): array {
	$formats['image/jpeg'] = 'image/webp';

	return $formats;
}

/**
 * WordPress writes WebP at 86. Photographs here hold up at 78.
 *
 * @param int    $quality   The quality WordPress would use.
 * @param string $mime_type Type of the file being written.
 */
function webp_quality( int $quality, string $mime_type ): int {
	return 'image/webp' === $mime_type ? 78 : $quality;
}

/**
 * Keeps the original JPEG out of the list a browser chooses from.
 *
 * The original is the widest file, so a sharp screen would pick it over a
 * WebP that is almost as wide and a third of the weight. It stays in the list
 * when no WebP comes close to its width.
 *
 * @param array<int, array{url: string, descriptor: string, value: int}>|false $sources Candidates, by width.
 * @return array<int, array{url: string, descriptor: string, value: int}>|false
 */
function webp_candidates( $sources ) {
	if ( ! is_array( $sources ) || ! $sources ) {
		return $sources;
	}

	$webp = array_filter(
		$sources,
		static fn( array $source ): bool => str_ends_with( (string) strtok( $source['url'], '?' ), '.webp' )
	);

	if ( ! $webp || max( array_keys( $webp ) ) < 0.75 * max( array_keys( $sources ) ) ) {
		return $sources;
	}

	return $webp;
}
