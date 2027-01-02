// One control for one setting declared by a field type.
import { h, __ } from '../wp';
import { boot } from '../api';
import { Text, Area, Switch, Select, Choice, Check } from '../ui';
import { ColorButton } from '../ui/color-picker';
import { IconPicker } from '../ui/icon-picker';
import { ImagePick } from '../ui/media';
import { Countries } from './countries';
import { fieldLabel } from './model';
import { settingError } from './validate';
import { NUMBERS } from './number';
import { NumberInput } from './number-input';
import { Rows } from './option-rows';
import { EXTRA } from './settings-extra';
import { Rich } from './mail/rich';

// Whether a setting has a meaning now: show_if is setting => value, or a list of values.
export const applies = ( item, field, settings ) => Object.entries( item.show_if || {} ).every( ( [ key, wanted ] ) => {
	const other = settings.find( ( s ) => s.key === key ) || {};
	const now = field[ key ] === undefined ? other.default : field[ key ];
	const same = ( v ) => ( typeof v === 'boolean' ? !! now === v : String( now ?? '' ) === String( v ) );
	return Array.isArray( wanted ) ? wanted.some( same ) : same( wanted );
} );

const Row = ( { label, help, children } ) => (
	<div className="lbf-a-line">
		<span className="lbf-a-line__name">{ label }</span>
		{ children }
		{ help && <p className="lbf-a-field__help">{ help }</p> }
	</div>
);

export function Setting( { item, value, field = {}, fields = [], doc, error: problem, onChange } ) {
	const { type, label, help } = item;
	const current = value === undefined ? item.default : value;
	const Extra = EXTRA[ type ] || EXTRA[ item.key ];
	if ( Extra ) {
		return <Extra item={ item } value={ current } field={ field } fields={ fields } doc={ doc } onChange={ onChange } />;
	}
	// A setting that names another field is picked from a list, not typed.
	if ( item.key === 'country_field' || type === 'field' ) {
		const kinds = item.types || ( type === 'field' ? null : [ 'address', 'country' ] );
		const places = fields.filter( ( f ) => f.id !== field.id && ( ! kinds || kinds.includes( f.type ) ) );
		return <Select label={ label } help={ help } value={ current } onChange={ onChange } options={ [ { value: '', label: __( 'None', 'liberonda-forms' ) }, ...places.map( ( f ) => ( { value: f.key, label: fieldLabel( f ) } ) ) ] } />;
	}
	if ( type === 'toggle' ) {
		return <Switch label={ label } help={ help } checked={ current } onChange={ onChange } />;
	}
	if ( type === 'textarea' ) {
		return <Area label={ label } help={ help } value={ current } onChange={ onChange } />;
	}
	if ( type === 'select' ) {
		const options = Object.entries( item.choices || {} ).map( ( [ v, l ] ) => ( { value: v, label: l } ) );
		// Two or three short words read better side by side than behind a menu.
		if ( options.length < 4 && options.every( ( o ) => o.value !== '' ) && options.map( ( o ) => o.label ).join( '' ).length < 26 ) {
			return <Choice label={ label } help={ help } value={ String( current ) } onChange={ onChange } options={ options } />;
		}
		return <Select label={ label } help={ help } value={ current } onChange={ onChange } options={ options } />;
	}
	if ( type === 'checks' ) {
		const list = Array.isArray( current ) ? current.map( String ) : [];
		return (
			<fieldset className="lbf-a-field lbf-a-checks">
				<legend>{ label }</legend>
				<div>{ Object.entries( item.choices || {} ).map( ( [ v, l ] ) => <Check key={ v } label={ l } checked={ list.includes( v ) } onChange={ ( on ) => onChange( on ? [ ...list, v ] : list.filter( ( x ) => x !== v ) ) } /> ) }</div>
				{ help && <p className="lbf-a-field__help">{ help }</p> }
			</fieldset>
		);
	}
	if ( type === 'rich' ) {
		return <Rich label={ label } help={ help } value={ current } onChange={ onChange } fields={ fields } />;
	}
	if ( type === 'color' ) {
		return <Row label={ label } help={ help }><ColorButton value={ current } label={ label } onChange={ onChange } onReset={ () => onChange( '' ) } /></Row>;
	}
	if ( type === 'icon' ) {
		return <Row label={ label } help={ help }><IconPicker value={ current } label={ label } onChange={ onChange } /></Row>;
	}
	if ( type === 'image' ) {
		return <Row label={ label } help={ help }><ImagePick value={ current } label={ label } onChange={ ( v ) => onChange( Number( v ) || 0 ) } /></Row>;
	}
	if ( type === 'rows' ) {
		return <Rows label={ label } value={ Array.isArray( current ) ? current : [] } onChange={ onChange } />;
	}
	const error = problem || settingError( field, item.key, current );
	if ( type === 'number' || ( NUMBERS.includes( field.type ) && ( item.key === 'min' || item.key === 'max' ) ) ) {
		return <NumberInput field={ field } name={ item.key } label={ label } help={ help } value={ current } onChange={ onChange } />;
	}
	if ( type === 'countries' ) {
		return <Countries label={ label } help={ help } value={ current || [] } onChange={ onChange } />;
	}
	if ( type === 'page' ) {
		return <Select label={ label } help={ help } value={ current } onChange={ ( v ) => onChange( Number( v ) ) } options={ [ { value: 0, label: __( 'Choose a page', 'liberonda-forms' ) }, ...( boot().pages || [] ).map( ( p ) => ( { value: p.id, label: p.title } ) ) ] } />;
	}
	return <Text label={ label } help={ help } error={ error } value={ Array.isArray( current ) ? current.join( ', ' ) : current } onChange={ onChange } />;
}
