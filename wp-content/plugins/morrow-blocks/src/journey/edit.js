/**
 * The journey block in the editor.
 *
 * On a route it is an editor for the route's stops. The stops are post meta,
 * not block attributes: they are data about the route that other blocks read
 * too (the departure boards, the bound facts in the template), so they are
 * stored once, on the route.
 */
import { __, sprintf } from '@wordpress/i18n';
import { gmdateI18n, getSettings } from '@wordpress/date';
import { useBlockProps } from '@wordpress/block-editor';
import { useEntityProp } from '@wordpress/core-data';
import { Button, Notice, TextControl } from '@wordpress/components';
import { chevronDown, chevronUp, plus, trash } from '@wordpress/icons';

const ROUTE = 'morrow_route';

// Shown where the block has no route to read: in a template or on a page.
const EXAMPLE = [
	{ station: 'New York', arrive: '', depart: '20:10' },
	{ station: 'Washington', arrive: '23:38', depart: '23:46' },
	{ station: 'Atlanta', arrive: '09:25', depart: '' },
];

// A stored "HH:MM" in the site's time format, as the front end prints it.
function showTime( time ) {
	const [ hours, minutes ] = time.split( ':' ).map( Number );

	return gmdateI18n(
		getSettings().formats.time,
		new Date( Date.UTC( 2000, 0, 1, hours, minutes ) )
	);
}

function Preview( { stops } ) {
	return stops.map( ( stop, index ) => {
		const isFirst = index === 0;
		const isLast = index === stops.length - 1;
		const times = [
			...new Set(
				[
					isFirst ? '' : stop.arrive,
					isLast ? '' : stop.depart,
				].filter( Boolean )
			),
		];

		return (
			<li
				key={ index }
				className={
					'morrow-journey__stop' +
					( isFirst || isLast ? ' is-terminus' : '' )
				}
			>
				<span className="morrow-journey__times">
					{ times.map( ( time ) => (
						<time key={ time }>{ showTime( time ) }</time>
					) ) }
				</span>
				<span className="morrow-journey__place">
					<span className="morrow-journey__station">
						{ stop.station }
					</span>
				</span>
			</li>
		);
	} );
}

function StopEditor( { stops, onChange } ) {
	const update = ( index, changes ) =>
		onChange(
			stops.map( ( stop, at ) =>
				at === index ? { ...stop, ...changes } : stop
			)
		);

	const move = ( index, by ) => {
		const next = [ ...stops ];
		const [ stop ] = next.splice( index, 1 );
		next.splice( index + by, 0, stop );
		onChange( next );
	};

	return (
		<>
			{ stops.map( ( stop, index ) => {
				const isFirst = index === 0;
				const isLast = index === stops.length - 1;
				const position = sprintf(
					/* translators: %d: position of the stop in the route, starting at 1. */
					__( 'Stop %d', 'morrow-blocks' ),
					index + 1
				);

				return (
					<li
						key={ index }
						className={
							'morrow-journey__stop' +
							( isFirst || ( isLast && stops.length > 1 )
								? ' is-terminus'
								: '' )
						}
					>
						<span className="morrow-journey__times">
							{ ! isFirst && (
								<TextControl
									__nextHasNoMarginBottom
									__next40pxDefaultSize
									type="time"
									label={
										position +
										': ' +
										__( 'arrives', 'morrow-blocks' )
									}
									hideLabelFromVision
									value={ stop.arrive }
									onChange={ ( arrive ) =>
										update( index, { arrive } )
									}
								/>
							) }
							{ ( ! isLast || stops.length === 1 ) && (
								<TextControl
									__nextHasNoMarginBottom
									__next40pxDefaultSize
									type="time"
									label={
										position +
										': ' +
										__( 'departs', 'morrow-blocks' )
									}
									hideLabelFromVision
									value={ stop.depart }
									onChange={ ( depart ) =>
										update( index, { depart } )
									}
								/>
							) }
						</span>
						<span className="morrow-journey__place">
							<TextControl
								__nextHasNoMarginBottom
								__next40pxDefaultSize
								className="morrow-journey__station"
								label={
									position +
									': ' +
									__( 'station', 'morrow-blocks' )
								}
								hideLabelFromVision
								placeholder={ __( 'Station', 'morrow-blocks' ) }
								value={ stop.station }
								onChange={ ( station ) =>
									update( index, { station } )
								}
							/>
							<span className="morrow-journey__tools">
								<Button
									size="small"
									icon={ chevronUp }
									label={ __(
										'Move stop up',
										'morrow-blocks'
									) }
									disabled={ isFirst }
									accessibleWhenDisabled
									onClick={ () => move( index, -1 ) }
								/>
								<Button
									size="small"
									icon={ chevronDown }
									label={ __(
										'Move stop down',
										'morrow-blocks'
									) }
									disabled={ isLast }
									accessibleWhenDisabled
									onClick={ () => move( index, 1 ) }
								/>
								<Button
									size="small"
									icon={ trash }
									label={ __(
										'Remove stop',
										'morrow-blocks'
									) }
									isDestructive
									onClick={ () =>
										onChange(
											stops.filter(
												( _, at ) => at !== index
											)
										)
									}
								/>
							</span>
						</span>
					</li>
				);
			} ) }
			<li className="morrow-journey__add">
				<Button
					variant="secondary"
					icon={ plus }
					onClick={ () =>
						onChange( [
							...stops,
							{ station: '', arrive: '', depart: '' },
						] )
					}
				>
					{ __( 'Add stop', 'morrow-blocks' ) }
				</Button>
			</li>
		</>
	);
}

function RouteJourney( { postId, blockProps } ) {
	const [ meta, setMeta ] = useEntityProp(
		'postType',
		ROUTE,
		'meta',
		postId
	);
	const stops = meta?.morrow_stops ?? [];

	return (
		<ol { ...blockProps }>
			<StopEditor
				stops={ stops }
				onChange={ ( next ) =>
					setMeta( { ...meta, morrow_stops: next } )
				}
			/>
		</ol>
	);
}

export default function Edit( { context: { postId, postType } } ) {
	const blockProps = useBlockProps();

	if ( postType === ROUTE && postId ) {
		return <RouteJourney postId={ postId } blockProps={ blockProps } />;
	}

	return (
		<div { ...blockProps }>
			<Notice status="info" isDismissible={ false }>
				{ __(
					'This block shows the stops of the route it appears on. There is no route here, so it shows an example.',
					'morrow-blocks'
				) }
			</Notice>
			<ol className="morrow-journey__example">
				<Preview stops={ EXAMPLE } />
			</ol>
		</div>
	);
}
