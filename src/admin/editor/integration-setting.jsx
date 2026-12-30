// One setting of an integration of another plugin, for the site or for a form.
import { h, __, sprintf } from '../wp';
import { Text, Area, Select, Switch, Button } from '../ui';
import { NumberBox } from './number-box';

export function IntegrationSetting( { item, value, onChange, stored, onClear } ) {
	const { type, label, help } = item;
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
		return (
			<div>
				<Text label={ label } type="password" autoComplete="new-password" help={ [ help, value === null ? __( 'Will be removed when you save.', 'openforms' ) : stored ? __( 'One is stored and is never shown. Leave empty to keep it.', 'openforms' ) : __( 'None is stored.', 'openforms' ) ].filter( Boolean ).join( ' ' ) } value={ value || '' } onChange={ onChange } />
				{ stored && value !== null && <Button small kind="ghost" onClick={ onClear }>{ sprintf( __( 'Remove the stored “%s”', 'openforms' ), label ) }</Button> }
			</div>
		);
	}
	return <Text label={ label } help={ help } value={ current } onChange={ onChange } />;
}
