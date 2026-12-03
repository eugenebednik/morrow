/**
 * "Route list": a variation of the core Query Loop, preset to list routes as
 * timetable rows. No new block: the row is core blocks, and the facts in it
 * come through the "morrow/route" binding.
 */
import { __ } from '@wordpress/i18n';
import { registerBlockVariation } from '@wordpress/blocks';

const { routePostType } = window.morrowBlocks;

const fact = ( key, className ) => [
	'core/paragraph',
	{
		className,
		metadata: {
			bindings: { content: { source: 'morrow/route', args: { key } } },
		},
	},
];

registerBlockVariation( 'core/query', {
	name: 'morrow/route-list',
	title: __( 'Route list', 'morrow-blocks' ),
	description: __(
		'Lists the routes as timetable rows: train, name, times, journey time and fare.',
		'morrow-blocks'
	),
	icon: 'location-alt',
	category: 'morrow',
	attributes: {
		namespace: 'morrow/route-list',
		className: 'morrow-route-list',
		query: {
			perPage: 20,
			pages: 0,
			offset: 0,
			postType: routePostType,
			order: 'asc',
			orderBy: 'title',
			inherit: false,
		},
	},
	isActive: [ 'namespace' ],
	scope: [ 'inserter' ],
	allowedControls: [ 'order', 'search' ],
	innerBlocks: [
		[
			'core/post-template',
			{},
			[
				[
					'core/group',
					{
						className: 'morrow-route-row',
						layout: { type: 'default' },
					},
					[
						fact( 'train', 'morrow-route-row__train' ),
						[ 'core/post-title', { level: 3, isLink: true } ],
						fact( 'times', 'morrow-route-row__times' ),
						fact( 'duration', 'morrow-route-row__duration' ),
						fact( 'fare', 'morrow-route-row__fare' ),
					],
				],
			],
		],
	],
} );
