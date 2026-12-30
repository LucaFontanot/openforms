const { __, sprintf } = window.wp.i18n;
const { useState } = window.wp.element;
const { Button, SelectControl, Placeholder, Notice, ExternalLink, PanelBody, TextControl, ColorPalette, BaseControl } = window.wp.components;

import { tokens, presets, forms, manageUrl, formById, canManage } from './data';

export function FormSelect( { value, onChange } ) {
	return (
		<SelectControl
			__nextHasNoMarginBottom
			label={ __( 'Form', 'openforms' ) }
			value={ String( value || '' ) }
			options={ [
				{ value: '', label: __( 'Choose a form…', 'openforms' ) },
				...forms.map( ( form ) => ( {
					value: String( form.id ),
					label: 'published' === form.status ? form.title : sprintf( /* translators: %s: form title. */ __( '%s (not published)', 'openforms' ), form.title ),
				} ) ),
			] }
			onChange={ ( id ) => onChange( Number( id ) ) }
		/>
	);
}

export function Picker( { label, value, onChange } ) {
	let instructions = forms.length ? __( 'Choose which form to show here.', 'openforms' ) : __( 'There is no form yet.', 'openforms' );
	if ( value && ! formById( value ) ) {
		// Who cannot manage forms is only told about the published ones.
		instructions = canManage
			? __( 'The form shown here was deleted. Visitors see nothing. Choose another one, or remove this block.', 'openforms' )
			: __( 'The form shown here was deleted or is not published. Visitors see nothing.', 'openforms' );
	}
	return (
		<Placeholder icon="feedback" label={ label } instructions={ instructions }>
			<div style={ { width: '100%' } }>
				{ forms.length > 0 && <FormSelect value={ value } onChange={ onChange } /> }
				{ manageUrl && <ExternalLink href={ manageUrl }>{ __( 'Create a form', 'openforms' ) }</ExternalLink> }
			</div>
		</Placeholder>
	);
}

export function Problem( { children, action, onClick, status = 'warning' } ) {
	return (
		<Notice status={ status } isDismissible={ false } actions={ action ? [ { label: action, onClick, variant: 'secondary' } ] : [] }>
			{ children }
		</Notice>
	);
}

// The table of the server, in parts: a page of a hundred controls helps nobody.
const GROUPS = [
	[ 'form', () => __( 'Form', 'openforms' ) ],
	[ 'label', () => __( 'Labels', 'openforms' ) ],
	[ 'help', () => __( 'Help and tooltips', 'openforms' ) ],
	[ 'box', () => __( 'Boxes', 'openforms' ) ],
	[ 'focus', () => __( 'Box in use', 'openforms' ) ],
	[ 'icon', () => __( 'Icons in boxes', 'openforms' ) ],
	[ 'choice', () => __( 'Choices', 'openforms' ) ],
	[ 'button', () => __( 'Buttons', 'openforms' ) ],
	[ 'button_hover', () => __( 'Buttons under the pointer', 'openforms' ) ],
	[ 'progress', () => __( 'Progress', 'openforms' ) ],
	[ 'section', () => __( 'Titles of sections and pages', 'openforms' ) ],
	[ 'error', () => __( 'Errors', 'openforms' ) ],
	[ 'message', () => __( 'Messages after sending', 'openforms' ) ],
];

function Control( { row, value, onChange } ) {
	if ( 'color' === row.type ) {
		return (
			<BaseControl __nextHasNoMarginBottom>
				<BaseControl.VisualLabel>{ row.label }</BaseControl.VisualLabel>
				<ColorPalette enableAlpha value={ value } onChange={ onChange } />
			</BaseControl>
		);
	}
	if ( row.choices.length ) {
		const known = ! value || row.choices.some( ( [ id ] ) => id === value );
		return (
			<SelectControl
				__nextHasNoMarginBottom
				label={ row.label }
				value={ value || '' }
				options={ [ [ '', __( 'As the form says', 'openforms' ) ], ...row.choices, ...( known ? [] : [ [ value, value ] ] ) ].map( ( [ id, label ] ) => ( { value: id, label } ) ) }
				onChange={ onChange }
			/>
		);
	}
	return <TextControl __nextHasNoMarginBottom label={ row.label } value={ value || '' } placeholder={ row.placeholder } onChange={ onChange } />;
}

export function DesignPanel( { design = {}, onChange } ) {
	const [ group, setGroup ] = useState( 'form' );
	const set = ( key, value ) => {
		const next = { ...design };
		if ( value ) {
			next[ key ] = value;
		} else {
			delete next[ key ];
		}
		onChange( next );
	};
	const changed = ( id ) => tokens.filter( ( row ) => row.group === id && design[ row.key ] ).length;
	return (
		<PanelBody title={ __( 'Look', 'openforms' ) } initialOpen={ false }>
			<SelectControl
				__nextHasNoMarginBottom
				label={ __( 'Style', 'openforms' ) }
				value={ design.preset || '' }
				options={ [ { value: '', label: __( 'As the form says', 'openforms' ) }, ...presets.map( ( [ value, label ] ) => ( { value, label } ) ) ] }
				onChange={ ( value ) => set( 'preset', value ) }
			/>
			<SelectControl
				__nextHasNoMarginBottom
				label={ __( 'Change the look of', 'openforms' ) }
				value={ group }
				options={ GROUPS.map( ( [ value, label ] ) => ( { value, label: changed( value ) ? `${ label() } (${ changed( value ) })` : label() } ) ) }
				onChange={ setGroup }
			/>
			{ tokens.filter( ( row ) => row.group === group ).map( ( row ) => (
				<Control key={ row.key } row={ row } value={ design[ row.key ] } onChange={ ( value ) => set( row.key, value ) } />
			) ) }
			{ Object.keys( design ).length > 0 && <Button variant="secondary" isDestructive onClick={ () => onChange( {} ) }>{ __( 'Back to the look of the form', 'openforms' ) }</Button> }
		</PanelBody>
	);
}
