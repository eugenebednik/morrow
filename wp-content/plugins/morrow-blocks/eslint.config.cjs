/**
 * The @wordpress/scripts lint rules, with one change.
 *
 * `@wordpress/*` packages are not installed here: WordPress provides them at
 * run time and the build marks them as externals. The import rules would
 * report every one of them as missing, so they skip that namespace.
 * (`@wordpress/icons` is the exception: it is bundled, and installed.)
 */
const defaultConfig = require( '@wordpress/scripts/config/eslint.config.cjs' );

module.exports = [
	...defaultConfig,
	{
		rules: {
			'import/no-unresolved': [ 'error', { ignore: [ '^@wordpress/' ] } ],
			'import/no-extraneous-dependencies': 'off',
		},
	},
];
