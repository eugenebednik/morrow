<?php
/**
 * Registers the blocks and the editor-only script.
 *
 * @package MorrowBlocks
 */

namespace Morrow\Blocks;

defined( 'ABSPATH' ) || exit;

add_action( 'init', __NAMESPACE__ . '\register_blocks' );
add_action( 'enqueue_block_editor_assets', __NAMESPACE__ . '\enqueue_editor_script' );
add_filter( 'block_categories_all', __NAMESPACE__ . '\add_block_category' );

/**
 * Registers every block in build/ from the manifest the build writes, so no
 * block.json is read from disk on a request.
 */
function register_blocks(): void {
	$manifest = DIR . '/build/blocks-manifest.php';

	if ( ! file_exists( $manifest ) ) {
		return;
	}

	wp_register_block_types_from_metadata_collection( DIR . '/build', $manifest );
}

/**
 * The editor script: the route details panel, the route list variation of the
 * query loop, and the editor side of the "morrow/route" binding.
 */
function enqueue_editor_script(): void {
	$asset_file = DIR . '/build/editor/index.asset.php';

	if ( ! file_exists( $asset_file ) ) {
		return;
	}

	$asset = require $asset_file;

	wp_enqueue_script(
		'morrow-blocks-editor',
		plugins_url( 'build/editor/index.js', DIR . '/morrow-blocks.php' ),
		$asset['dependencies'],
		$asset['version'],
		array( 'in_footer' => true )
	);

	wp_add_inline_script(
		'morrow-blocks-editor',
		'window.morrowBlocks = ' . wp_json_encode(
			array(
				'routePostType' => ROUTE_POST_TYPE,
				'facts'         => route_fact_labels(),
				'network'       => array(
					'labels' => network_fact_labels(),
					'values' => network_facts(),
				),
			)
		) . ';',
		'before'
	);

	wp_set_script_translations( 'morrow-blocks-editor', 'morrow-blocks' );
}

/**
 * Groups the blocks under their own heading in the inserter.
 *
 * @param array<int, array<string, mixed>> $categories Block categories.
 * @return array<int, array<string, mixed>>
 */
function add_block_category( array $categories ): array {
	array_unshift(
		$categories,
		array(
			'slug'  => 'morrow',
			'title' => __( 'Morrow', 'morrow-blocks' ),
		)
	);

	return $categories;
}
