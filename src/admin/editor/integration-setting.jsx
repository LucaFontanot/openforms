// One setting of an integration of another plugin, for the site or for a form.
import { h, __, sprintf } from '../wp';
import { Text, Area, Select, Switch, Button } from '../ui';
import { NumberBox } from './number-box';

// Named addresses, such as the channels of a chat. A stored address is never shown again.
function Channels( { item, value, onChange } ) {
	const rows = Array.isArray( value ) && value.length ? value : [ { id: '', name: '', url: '' } ];
	const set = ( i, patch ) => onChange( rows.map( ( r, n ) => ( n === i ? { ...r, ...patch } : r ) ) );
	return (
		<fieldset className="of-channels">
			<legend>{ item.label }</legend>
			{ item.help && <p className="of-field__help">{ item.help }</p> }
			{ rows.map( ( r, i ) => (
				<div key={ i } className="of-channels__row">
					<Text label={ __( 'Name', 'openforms' ) } value={ r.name } onChange={ ( v ) => set( i, { name: v } ) } />
					<Text label={ __( 'Address', 'openforms' ) } type="url" autoComplete="off" value={ r.url } placeholder={ r.host ? sprintf( __( 'Stored: %s', 'openforms' ), r.host ) : item.placeholder || 'https://' } onChange={ ( v ) => set( i, { url: v } ) } />
					<Button kind="ghost" icon="trash" aria-label={ sprintf( __( 'Remove %s', 'openforms' ), r.name || __( 'this address', 'openforms' ) ) } onClick={ () => onChange( rows.filter( ( x, n ) => n !== i ) ) } />
				</div>
			) ) }
			<Button small icon="plus" onClick={ () => onChange( [ ...rows, { id: '', name: '', url: '' } ] ) }>{ __( 'Add an address', 'openforms' ) }</Button>
		</fieldset>
	);
}

export function IntegrationSetting( { item, value, onChange, stored, onClear } ) {
	const { type, label, help } = item;
	if ( type === 'channels' ) {
		return <Channels item={ item } value={ value } onChange={ onChange } />;
	}
	const current = value ?? item.default ?? ( type === 'toggle' ? false : '' );
	if ( type === 'toggle' ) {
		return <Switch label={ label } help={ help } checked={ !! current } onChange={ onChange } />;
	}
	if ( type === 'textarea' ) {
		return <Area label={ label } help={ help } value={ current } onChange={ onChange } />;
	}
	if ( type === 'select' ) {
		return <Select label={ label } help={ help } value={ current } onChange={ onChange } options={ Object.entries( item.choices || {} ).map( ( [ v, l ] ) => ( { value: v, label: l } ) ) } />;
	}
	if ( type === 'number' ) {
		return (
			<div className="of-field">
				<span>{ label }</span>
				<NumberBox label={ label } value={ current } onChange={ onChange } />
				{ help && <small className="of-field__help">{ help }</small> }
			</div>
		);
	}
	if ( type === 'secret' ) {
		const Input = item.large ? Area : Text;
		return (
			<div>
				<Input label={ label } type={ item.large ? undefined : 'password' } rows={ item.large ? 5 : undefined } spellCheck={ false } autoComplete="new-password" help={ [ help, value === null ? __( 'Will be removed when you save.', 'openforms' ) : stored ? __( 'One is stored and is never shown. Leave empty to keep it.', 'openforms' ) : __( 'None is stored.', 'openforms' ) ].filter( Boolean ).join( ' ' ) } value={ value || '' } onChange={ onChange } />
				{ stored && value !== null && <Button small kind="ghost" onClick={ onClear }>{ sprintf( __( 'Remove the stored “%s”', 'openforms' ), label ) }</Button> }
			</div>
		);
	}
	return <Text label={ label } help={ help } placeholder={ item.placeholder } value={ current } onChange={ onChange } />;
}
