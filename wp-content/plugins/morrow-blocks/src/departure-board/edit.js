/**
 * The departure board in the editor.
 *
 * It previews real rows: the timetable comes from the same REST endpoint
 * (built by the same PHP) that feeds the front end, so there is one
 * implementation of "which trains call here, in what order".
 */
import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { useEffect, useState } from '@wordpress/element';
import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import {
	FormTokenField,
	PanelBody,
	Placeholder,
	RangeControl,
	SelectControl,
	Spinner,
	ToggleControl,
} from '@wordpress/components';

function Flaps( { length, text, said = text } ) {
	const chars = text.toUpperCase().slice( 0, length ).padEnd( length, ' ' );

	return (
		<>
			<span className="morrow-board__flaps" aria-hidden="true">
				{ [ ...chars ].map( ( char, index ) => (
					<span key={ index } className="morrow-board__flap">
						{ char }
					</span>
				) ) }
			</span>
			<span className="morrow-board__text">{ said }</span>
		</>
	);
}

export default function Edit( { attributes, setAttributes } ) {
	const { station, stations, mode, rows } = attributes;
	const [ schedule, setSchedule ] = useState( null );
	const blockProps = useBlockProps();

	useEffect( () => {
		let canceled = false;

		apiFetch( { path: '/morrow/v1/schedule' } )
			.then( ( data ) => ! canceled && setSchedule( data ) )
			.catch(
				() => ! canceled && setSchedule( { stations: {}, order: [] } )
			);

		return () => {
			canceled = true;
		};
	}, [] );

	if ( ! schedule ) {
		return (
			<div { ...blockProps }>
				<Placeholder label={ __( 'Departure board', 'morrow-blocks' ) }>
					<Spinner />
				</Placeholder>
			</div>
		);
	}

	const keys = schedule.order;

	if ( ! keys.length ) {
		return (
			<div { ...blockProps }>
				<Placeholder
					icon="clock"
					label={ __( 'Departure board', 'morrow-blocks' ) }
					instructions={ __(
						'The board fills in from the routes. Add a route with at least two stops to see it.',
						'morrow-blocks'
					) }
				/>
			</div>
		);
	}

	// How many flaps each column has: the server decides, from the time format.
	const { columns } = schedule;
	const nameOf = ( key ) => schedule.stations[ key ]?.name ?? key;
	const keyOf = ( name ) =>
		keys.find( ( key ) => nameOf( key ) === name ) ?? name;
	const offered = stations.filter( ( key ) => schedule.stations[ key ] );
	const buttons = offered.length ? offered : keys.slice( 0, 5 );
	const current = schedule.stations[ station ] ? station : buttons[ 0 ];
	const trains = schedule.stations[ current ][ mode ];
	// Always the same number of rows; one without a train is blank.
	const board = Array.from(
		{ length: rows },
		( _, index ) => trains[ index ]
	);

	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Board', 'morrow-blocks' ) }>
					<SelectControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'Station shown first', 'morrow-blocks' ) }
						value={ current }
						options={ keys.map( ( key ) => ( {
							value: key,
							label: nameOf( key ),
						} ) ) }
						onChange={ ( value ) =>
							setAttributes( { station: value } )
						}
					/>
					<FormTokenField
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __(
							'Stations visitors can switch to',
							'morrow-blocks'
						) }
						value={ offered.map( nameOf ) }
						suggestions={ keys.map( nameOf ) }
						onChange={ ( names ) =>
							setAttributes( { stations: names.map( keyOf ) } )
						}
						__experimentalExpandOnFocus
						__experimentalShowHowTo={ false }
					/>
					<p className="description">
						{ __(
							'Leave empty to offer the 5 busiest stations.',
							'morrow-blocks'
						) }
					</p>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Start on arrivals', 'morrow-blocks' ) }
						checked={ mode === 'arr' }
						onChange={ ( checked ) =>
							setAttributes( { mode: checked ? 'arr' : 'dep' } )
						}
					/>
					<RangeControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'Rows', 'morrow-blocks' ) }
						value={ rows }
						min={ 1 }
						max={ 12 }
						onChange={ ( value ) =>
							setAttributes( { rows: value } )
						}
					/>
				</PanelBody>
			</InspectorControls>

			<div { ...blockProps }>
				<div className="morrow-board__head">
					<div className="morrow-board__modes">
						{ [
							[ 'dep', __( 'Departures', 'morrow-blocks' ) ],
							[ 'arr', __( 'Arrivals', 'morrow-blocks' ) ],
						].map( ( [ value, label ] ) => (
							<span
								key={ value }
								className="morrow-board__button"
								aria-pressed={ mode === value }
							>
								{ label }
							</span>
						) ) }
					</div>
					<p className="morrow-board__clock">--:--</p>
				</div>
				<div className="morrow-board__stations">
					{ buttons.map( ( key ) => (
						<span
							key={ key }
							className="morrow-board__button"
							aria-pressed={ key === current }
						>
							{ nameOf( key ) }
						</span>
					) ) }
				</div>
				<table className="morrow-board__table">
					<thead>
						<tr>
							<th scope="col">
								{ __( 'Time', 'morrow-blocks' ) }
							</th>
							<th scope="col">
								{ mode === 'arr'
									? __( 'From', 'morrow-blocks' )
									: __( 'To', 'morrow-blocks' ) }
							</th>
							<th scope="col" data-column="train">
								{ __( 'Train', 'morrow-blocks' ) }
							</th>
							<th scope="col" data-column="status">
								{ __( 'Status', 'morrow-blocks' ) }
							</th>
						</tr>
					</thead>
					<tbody>
						{ board.map( ( row, index ) => (
							<tr key={ index } className="morrow-board__row">
								<td data-column="time">
									<Flaps
										length={ columns.time }
										text={ row?.shown ?? '' }
										said={ row?.said ?? '' }
									/>
								</td>
								<td data-column="place">
									<Flaps
										length={ columns.place }
										text={ row?.place ?? '' }
									/>
								</td>
								<td data-column="train">
									<Flaps
										length={ columns.train }
										text={ row?.train ?? '' }
									/>
								</td>
								<td data-column="status">
									<Flaps
										length={ columns.status }
										text={
											row
												? __(
														'On time',
														'morrow-blocks'
													)
												: ''
										}
									/>
								</td>
							</tr>
						) ) }
					</tbody>
				</table>
			</div>
		</>
	);
}
