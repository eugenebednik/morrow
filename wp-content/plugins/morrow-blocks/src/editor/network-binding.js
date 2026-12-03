/**
 * The editor side of the "morrow/network" block binding: totals over the
 * whole timetable, such as the number of trains.
 *
 * The values are counted on the server when the editor loads, so they are as
 * fresh as the page. A route published in another tab shows after a reload.
 */
import { registerBlockBindingsSource } from '@wordpress/blocks';

const { labels, values } = window.morrowBlocks.network;

registerBlockBindingsSource( {
	name: 'morrow/network',

	getValues( { bindings } ) {
		return Object.fromEntries(
			Object.entries( bindings ).map( ( [ attribute, { args } ] ) => [
				attribute,
				values[ args?.key ] ?? '',
			] )
		);
	},

	// Totals are counted from the routes, never typed here.
	canUserEditValue: () => false,

	getFieldsList() {
		return Object.entries( labels ).map( ( [ key, label ] ) => ( {
			label,
			type: 'string',
			args: { key },
		} ) );
	},
} );
