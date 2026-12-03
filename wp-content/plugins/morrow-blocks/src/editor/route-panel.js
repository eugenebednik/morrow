/**
 * A "Route details" panel in the document sidebar of a route, for the fields
 * that are single values: the train number, the fare and the distance.
 * (The stops are edited in the journey block.)
 */
import { __ } from '@wordpress/i18n';
import { registerPlugin } from '@wordpress/plugins';
import {
	PluginDocumentSettingPanel,
	store as editorStore,
} from '@wordpress/editor';
import { useEntityProp } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { Flex, TextControl } from '@wordpress/components';

const { routePostType } = window.morrowBlocks;

function Fields() {
	const [ meta, setMeta ] = useEntityProp(
		'postType',
		routePostType,
		'meta'
	);
	const set = ( key, value ) => setMeta( { ...meta, [ key ]: value } );
	const whole = ( value ) => Math.max( 0, parseInt( value, 10 ) || 0 );

	return (
		<Flex direction="column" gap={ 4 }>
			<TextControl
				__nextHasNoMarginBottom
				__next40pxDefaultSize
				label={ __( 'Train number', 'morrow-blocks' ) }
				value={ meta?.morrow_train ?? '' }
				onChange={ ( value ) => set( 'morrow_train', value ) }
			/>
			<TextControl
				__nextHasNoMarginBottom
				__next40pxDefaultSize
				type="number"
				min={ 0 }
				label={ __( 'Lowest fare ($)', 'morrow-blocks' ) }
				value={ meta?.morrow_fare ?? 0 }
				onChange={ ( value ) => set( 'morrow_fare', whole( value ) ) }
			/>
			<TextControl
				__nextHasNoMarginBottom
				__next40pxDefaultSize
				type="number"
				min={ 0 }
				label={ __( 'Distance (miles)', 'morrow-blocks' ) }
				help={ __(
					'Origin, destination, times and journey time come from the stops in the Journey block.',
					'morrow-blocks'
				) }
				value={ meta?.morrow_distance ?? 0 }
				onChange={ ( value ) =>
					set( 'morrow_distance', whole( value ) )
				}
			/>
		</Flex>
	);
}

function RoutePanel() {
	const isRoute = useSelect(
		( select ) =>
			select( editorStore ).getCurrentPostType() === routePostType,
		[]
	);

	if ( ! isRoute ) {
		return null;
	}

	return (
		<PluginDocumentSettingPanel
			name="morrow-route-details"
			title={ __( 'Route details', 'morrow-blocks' ) }
		>
			<Fields />
		</PluginDocumentSettingPanel>
	);
}

registerPlugin( 'morrow-route-details', { render: RoutePanel } );
