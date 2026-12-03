/**
 * The @wordpress/scripts build, plus one extra entry: the editor-only script
 * in src/editor, which is not a block and so has no block.json to find it by.
 */
const [
	scriptConfig,
	moduleConfig,
] = require( '@wordpress/scripts/config/webpack.config' );

module.exports = [
	{
		...scriptConfig,
		entry: {
			...scriptConfig.entry(),
			'editor/index': './src/editor/index.js',
		},
	},
	moduleConfig,
];
