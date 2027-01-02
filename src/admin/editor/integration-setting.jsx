// One setting of an integration of another plugin, for the site or for a form.
import { h, __, sprintf } from '../wp';
import { Text, Area, Select, Switch, Button } from '../ui';
import { NumberBox } from './number-box';

// Named addresses, such as the channels of a chat. A stored address is never shown again.
function Channels( { item, value, onChange } ) {
	const rows = Array.isArray( value ) && value.length ? value : [ { id: '', name: '', url: '' } ];
	const set = ( i, patch ) => onChange( rows.map( ( r, n ) => ( n === i ? { ...r, ...patch } : r ) ) );
	return (
		<fieldset className="lbf-a-channels">
			<legend>{ item.label }</legend>
			{ item.help && <p className="lbf-a-field__help">{ item.help }</p> }
			{ rows.map( ( r, i ) => (
				<div key={ i } className="lbf-a-channels__row">
					<Text label={ __( 'Name', 'liberonda-forms' ) } value={ r.name } onChange={ ( v ) => set( i, { name: v } ) } />
					<Text label={ __( 'Address', 'liberonda-forms' ) } type="url" autoComplete="off" value={ r.url } placeholder={ r.host ? sprintf( __( 'Stored: %s', 'liberonda-forms' ), r.host ) : item.placeholder || 'https://' } onChange={ ( v ) => set( i, { url: v } ) } />
					<Button kind="ghost" icon="trash" aria-label={ sprintf( __( 'Remove %s', 'liberonda-forms' ), r.name || __( 'this address', 'liberonda-forms' ) ) } onClick={ () => onChange( rows.filter( ( x, n ) => n !== i ) ) } />
				</div>
			) ) }
			<Button small icon="plus" onClick={ () => onChange( [ ...rows, { id: '', name: '', url: '' } ] ) }>{ __( 'Add an address', 'liberonda-forms' ) }</Button>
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
			<div className="lbf-a-field">
				<span>{ label }</span>
				<NumberBox label={ label } value={ current } onChange={ onChange } />
				{ help && <small className="lbf-a-field__help">{ help }</small> }
			</div>
		);
	}
	if ( type === 'secret' ) {
		const Input = item.large ? Area : Text;
		return (
			<div>
				<Input label={ label } type={ item.large ? undefined : 'password' } rows={ item.large ? 5 : undefined } spellCheck={ false } autoComplete="new-password" help={ [ help, value === null ? __( 'Will be removed when you save.', 'liberonda-forms' ) : stored ? __( 'One is stored and is never shown. Leave empty to keep it.', 'liberonda-forms' ) : __( 'None is stored.', 'liberonda-forms' ) ].filter( Boolean ).join( ' ' ) } value={ value || '' } onChange={ onChange } />
				{ stored && value !== null && <Button small kind="ghost" onClick={ onClear }>{ sprintf( __( 'Remove the stored “%s”', 'liberonda-forms' ), label ) }</Button> }
			</div>
		);
	}
	return <Text label={ label } help={ help } placeholder={ item.placeholder } value={ current } onChange={ onChange } />;
}
