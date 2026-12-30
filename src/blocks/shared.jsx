const { __, sprintf } = window.wp.i18n;
const { SelectControl, Placeholder, Notice, ExternalLink, PanelBody, TextControl, ColorPalette, BaseControl } = window.wp.components;

import { forms, manageUrl, formById, canManage } from './data';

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

const COLORS = [
	[ 'accent', () => __( 'Accent', 'openforms' ) ],
	[ 'text', () => __( 'Text', 'openforms' ) ],
	[ 'background', () => __( 'Background', 'openforms' ) ],
	[ 'field_background', () => __( 'Field background', 'openforms' ) ],
	[ 'border', () => __( 'Field border', 'openforms' ) ],
	[ 'error', () => __( 'Errors', 'openforms' ) ],
	[ 'button_background', () => __( 'Button', 'openforms' ) ],
	[ 'button_text', () => __( 'Button text', 'openforms' ) ],
];

const LENGTHS = [
	[ 'radius', () => __( 'Corner radius', 'openforms' ) ],
	[ 'border_width', () => __( 'Border width', 'openforms' ) ],
	[ 'gap', () => __( 'Space between fields', 'openforms' ) ],
	[ 'field_padding', () => __( 'Space inside fields', 'openforms' ) ],
	[ 'font_size', () => __( 'Text size', 'openforms' ) ],
	[ 'button_radius', () => __( 'Button corner radius', 'openforms' ) ],
];

export function DesignPanel( { design = {}, onChange } ) {
	const set = ( key, value ) => {
		const next = { ...design };
		if ( value ) {
			next[ key ] = value;
		} else {
			delete next[ key ];
		}
		onChange( next );
	};
	const select = ( key, label, options ) => (
		<SelectControl
			__nextHasNoMarginBottom
			label={ label }
			value={ design[ key ] || '' }
			options={ [ { value: '', label: __( 'As the form says', 'openforms' ) }, ...options.map( ( [ value, name ] ) => ( { value, label: name } ) ) ] }
			onChange={ ( value ) => set( key, value ) }
		/>
	);
	return (
		<PanelBody title={ __( 'Look', 'openforms' ) } initialOpen={ false }>
			{ select( 'preset', __( 'Style', 'openforms' ), [
				[ 'theme', __( 'As the theme', 'openforms' ) ],
				[ 'clean', __( 'Clean', 'openforms' ) ],
				[ 'soft', __( 'Soft', 'openforms' ) ],
				[ 'contrast', __( 'High contrast', 'openforms' ) ],
			] ) }
			{ select( 'scheme', __( 'Light or dark', 'openforms' ), [
				[ 'auto', __( 'As the page', 'openforms' ) ],
				[ 'light', __( 'Light', 'openforms' ) ],
				[ 'dark', __( 'Dark', 'openforms' ) ],
			] ) }
			{ select( 'button_width', __( 'Button width', 'openforms' ), [
				[ 'auto', __( 'As wide as its text', 'openforms' ) ],
				[ 'full', __( 'Full width', 'openforms' ) ],
			] ) }
			{ select( 'label_weight', __( 'Label weight', 'openforms' ), [
				[ '400', __( 'Normal', 'openforms' ) ],
				[ '600', __( 'Semibold', 'openforms' ) ],
				[ '700', __( 'Bold', 'openforms' ) ],
			] ) }
			{ LENGTHS.map( ( [ key, label ] ) => (
				<TextControl __nextHasNoMarginBottom key={ key } label={ label() } value={ design[ key ] || '' } placeholder="8px" onChange={ ( value ) => set( key, value ) } />
			) ) }
			{ COLORS.map( ( [ key, label ] ) => (
				<BaseControl __nextHasNoMarginBottom key={ key }>
					<BaseControl.VisualLabel>{ label() }</BaseControl.VisualLabel>
					<ColorPalette value={ design[ key ] } onChange={ ( value ) => set( key, value ) } />
				</BaseControl>
			) ) }
		</PanelBody>
	);
}
