/**
 * The editor side of the "morrow/route" block binding.
 *
 * The server registers the source and prints the values on the front end.
 * Here the editor learns how to preview them, and which fields to offer in
 * the "Attributes" panel of a paragraph or heading.
 */
import { registerBlockBindingsSource } from '@wordpress/blocks';
import { store as coreStore } from '@wordpress/core-data';

const { routePostType, facts } = window.morrowBlocks;

registerBlockBindingsSource( {
	name: 'morrow/route',
	usesContext: [ 'postId', 'postType' ],

	getValues( { select, context, bindings } ) {
		const route =
			context.postType === routePostType && context.postId
				? select( coreStore ).getEntityRecord(
						'postType',
						routePostType,
						context.postId
					)
				: null;

		return Object.fromEntries(
			Object.entries( bindings ).map( ( [ attribute, { args } ] ) => [
				attribute,
				// On a route: its value as saved. In a template: the field's name.
				route?.morrow_facts?.[ args?.key ] || facts[ args?.key ] || '',
			] )
		);
	},

	// Facts are worked out from the route's stops and fields, never typed here.
	canUserEditValue: () => false,

	getFieldsList() {
		return Object.entries( facts ).map( ( [ key, label ] ) => ( {
			label,
			type: 'string',
			args: { key },
		} ) );
	},
} );
