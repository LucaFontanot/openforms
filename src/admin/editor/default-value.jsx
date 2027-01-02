// The starting value, asked with the control the field itself would offer.
import { h, __ } from '../wp';
import { Text, Select, Check } from '../ui';
import { choicesOf } from './rules';
import { settingError } from './validate';
import { NUMBERS } from './number';
import { NumberInput } from './number-input';
import { catalogue } from './tags';

export function DefaultValue( { field, label, help, onChange } ) {
	const choices = field.type === 'address' ? null : choicesOf( field, '' );
	const value = field.default;
	if ( choices && ( field.type === 'checkboxes' || field.type === 'multiselect' ) ) {
		const list = Array.isArray( value ) ? value : value ? [ value ] : [];
		return (
			<fieldset className="lbf-a-field lbf-a-checklist">
				<legend>{ label }</legend>
				{ choices.map( ( c ) => <Check key={ c.value } label={ c.label } checked={ list.includes( c.value ) } onChange={ ( on ) => onChange( on ? [ ...list, c.value ] : list.filter( ( v ) => v !== c.value ) ) } /> ) }
			</fieldset>
		);
	}
	if ( choices ) {
		const current = Array.isArray( value ) ? value[ 0 ] || '' : value || '';
		const extra = current && ! choices.some( ( c ) => c.value === current ) ? [ { value: current, label: current } ] : [];
		return <Select label={ label } help={ help } value={ current } onChange={ onChange } options={ [ { value: '', label: __( 'None', 'liberonda-forms' ) }, ...choices, ...extra ] } />;
	}
	if ( NUMBERS.includes( field.type ) ) {
		return <NumberInput field={ field } name="default" label={ label } help={ help } value={ value } onChange={ onChange } />;
	}
	const text = Array.isArray( value ) ? value.join( ', ' ) : typeof value === 'object' && value ? '' : value;
	const automatic = catalogue( 'start' );
	return (
		<div className="lbf-a-tagtext">
			<Text label={ label } help={ help } error={ /\{[a-z]+(:[^{}]+)?\}/.test( text || '' ) ? '' : settingError( field, 'default', text ) } value={ text } onChange={ onChange } />
			{ field.type !== 'address' && (
				<select className="lbf-a-input lbf-a-select" value="" aria-label={ __( 'Automatic value to insert', 'liberonda-forms' ) } onChange={ ( e ) => onChange( `${ field.type === 'date' ? '' : text || '' }${ e.target.value }` ) }>
					<option value="">{ __( 'Insert an automatic value…', 'liberonda-forms' ) }</option>
					{ automatic.map( ( g ) => <optgroup key={ g.group } label={ g.group }>{ g.items.map( ( i ) => <option key={ i.tag } value={ i.tag }>{ i.label }</option> ) }</optgroup> ) }
				</select>
			) }
		</div>
	);
}
