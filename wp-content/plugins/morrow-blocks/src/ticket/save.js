import {
	RichText,
	useBlockProps,
	useInnerBlocksProps,
} from '@wordpress/block-editor';

export default function save( { attributes } ) {
	const { route, detail, fareLabel, fare } = attributes;
	const stubProps = useInnerBlocksProps.save( {
		className: 'morrow-ticket__action',
	} );

	return (
		<div { ...useBlockProps.save() }>
			<div className="morrow-ticket__main">
				<RichText.Content
					tagName="p"
					className="morrow-ticket__route"
					value={ route }
				/>
				<RichText.Content
					tagName="p"
					className="morrow-ticket__detail"
					value={ detail }
				/>
			</div>
			<div className="morrow-ticket__stub">
				<p className="morrow-ticket__price">
					<RichText.Content
						tagName="span"
						className="morrow-ticket__fare-label"
						value={ fareLabel }
					/>{ ' ' }
					<RichText.Content
						tagName="span"
						className="morrow-ticket__fare"
						value={ fare }
					/>
				</p>
				<div { ...stubProps } />
			</div>
		</div>
	);
}
