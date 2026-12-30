// One control for one setting declared by a field type.
import { h, useState, __ } from '../wp';
import { boot } from '../api';
import { Text, Area, Switch, Select, Field } from '../ui';
import { Countries } from './countries';
import { fieldLabel } from './model';
import { settingError } from './validate';
import { NUMBERS } from './number';
import { NumberInput } from './number-input';

export function Setting( { item, value, field = {}, fields = [], error: problem, onChange } ) {
	const { type, label, help } = item;
	const current = value === undefined ? item.default : value;
	// A setting that names another field is picked from a list, not typed.
	if ( item.key === 'country_field' ) {
		const places = fields.filter( ( f ) => f.type === 'address' || f.type === 'country' );
		return <Select label={ label } help={ help } value={ current } onChange={ onChange } options={ [ { value: '', label: __( 'None', 'openforms' ) }, ...places.map( ( f ) => ( { value: f.key, label: fieldLabel( f ) } ) ) ] } />;
	}
	if ( type === 'toggle' ) {
		return <Switch label={ label } help={ help } checked={ current } onChange={ onChange } />;
	}
	if ( type === 'textarea' ) {
		return <Area label={ label } help={ help } value={ current } onChange={ onChange } />;
	}
	if ( type === 'select' ) {
		return <Select label={ label } help={ help } value={ current } onChange={ onChange } options={ Object.entries( item.choices || {} ).map( ( [ v, l ] ) => ( { value: v, label: l } ) ) } />;
	}
	const error = problem || settingError( field, item.key, current );
	if ( type === 'number' || ( NUMBERS.includes( field.type ) && ( item.key === 'min' || item.key === 'max' ) ) ) {
		return <NumberInput field={ field } name={ item.key } label={ label } help={ help } value={ current } onChange={ onChange } />;
	}
	if ( type === 'countries' ) {
		return <Countries label={ label } help={ help } value={ current || [] } onChange={ onChange } />;
	}
	if ( type === 'page' ) {
		return <Select label={ label } help={ help } value={ current } onChange={ ( v ) => onChange( Number( v ) ) } options={ [ { value: 0, label: __( 'Choose a page', 'openforms' ) }, ...( boot().pages || [] ).map( ( p ) => ( { value: p.id, label: p.title } ) ) ] } />;
	}
	return <Text label={ label } help={ help } error={ error } value={ Array.isArray( current ) ? current.join( ', ' ) : current } onChange={ onChange } />;
}
