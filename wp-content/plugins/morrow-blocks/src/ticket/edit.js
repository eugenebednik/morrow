/**
 * The ticket in the editor: four text fields edited in place, and a core
 * Buttons block for the action, so the button keeps every control an editor
 * already knows (link, style, width).
 */
import { __ } from '@wordpress/i18n';
import {
	RichText,
	useBlockProps,
	useInnerBlocksProps,
} from '@wordpress/block-editor';

const BUTTON_TEMPLATE = [
	[
		'core/buttons',
		{},
		[
			[
				'core/button',
				{ placeholder: __( 'Add a link', 'morrow-blocks' ) },
			],
		],
	],
];

export default function Edit( { attributes, setAttributes } ) {
	const { route, detail, fareLabel, fare } = attributes;
	const blockProps = useBlockProps();
	const stubProps = useInnerBlocksProps(
		{ className: 'morrow-ticket__action' },
		{
			template: BUTTON_TEMPLATE,
			// One row of buttons, always: the ticket has a single action area.
			templateLock: 'all',
		}
	);

	return (
		<div { ...blockProps }>
			<div className="morrow-ticket__main">
				<RichText
					tagName="p"
					className="morrow-ticket__route"
					value={ route }
					onChange={ ( value ) => setAttributes( { route: value } ) }
					placeholder={ __( 'From – to', 'morrow-blocks' ) }
					allowedFormats={ [] }
				/>
				<RichText
					tagName="p"
					className="morrow-ticket__detail"
					value={ detail }
					onChange={ ( value ) => setAttributes( { detail: value } ) }
					placeholder={ __(
						'What the fare includes',
						'morrow-blocks'
					) }
					allowedFormats={ [ 'core/bold', 'core/italic' ] }
				/>
			</div>
			<div className="morrow-ticket__stub">
				<p className="morrow-ticket__price">
					<RichText
						tagName="span"
						className="morrow-ticket__fare-label"
						value={ fareLabel }
						onChange={ ( value ) =>
							setAttributes( { fareLabel: value } )
						}
						placeholder={ __( 'from', 'morrow-blocks' ) }
						allowedFormats={ [] }
					/>{ ' ' }
					<RichText
						tagName="span"
						className="morrow-ticket__fare"
						value={ fare }
						onChange={ ( value ) =>
							setAttributes( { fare: value } )
						}
						placeholder={ __( '$0', 'morrow-blocks' ) }
						allowedFormats={ [] }
					/>
				</p>
				<div { ...stubProps } />
			</div>
		</div>
	);
}
