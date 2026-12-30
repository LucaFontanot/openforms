// The starting value, asked with the control the field itself would offer.
import { h, __ } from '../wp';
import { Text, Select, Check } from '../ui';
import { choicesOf } from './rules';
import { settingError } from './validate';
import { NUMBERS } from './number';
import { NumberInput } from './number-input';

export function DefaultValue( { field, label, help, onChange } ) {
	const choices = field.type === 'address' ? null : choicesOf( field, '' );
	const value = field.default;
	if ( choices && ( field.type === 'checkboxes' || field.type === 'multiselect' ) ) {
		const list = Array.isArray( value ) ? value : value ? [ value ] : [];
		return (
			<fieldset className="of-field of-checklist">
				<legend>{ label }</legend>
				{ choices.map( ( c ) => <Check key={ c.value } label={ c.label } checked={ list.includes( c.value ) } onChange={ ( on ) => onChange( on ? [ ...list, c.value ] : list.filter( ( v ) => v !== c.value ) ) } /> ) }
			</fieldset>
		);
	}
	if ( choices ) {
		const current = Array.isArray( value ) ? value[ 0 ] || '' : value || '';
		const extra = current && ! choices.some( ( c ) => c.value === current ) ? [ { value: current, label: current } ] : [];
		return <Select label={ label } help={ help } value={ current } onChange={ onChange } options={ [ { value: '', label: __( 'None', 'openforms' ) }, ...choices, ...extra ] } />;
	}
	if ( NUMBERS.includes( field.type ) ) {
		return <NumberInput field={ field } name="default" label={ label } help={ help } value={ value } onChange={ onChange } />;
	}
	const text = Array.isArray( value ) ? value.join( ', ' ) : typeof value === 'object' && value ? '' : value;
	return <Text label={ label } help={ help } error={ settingError( field, 'default', text ) } value={ text } onChange={ onChange } />;
}
