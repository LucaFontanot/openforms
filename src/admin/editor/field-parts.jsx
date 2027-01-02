// The boxes of a field made of more than one: their names, their examples, and which are asked for.
import { h, __, sprintf } from '../wp';
import { Icon, cx } from '../ui';
import { fieldType } from './model';
import { applies } from './setting';

// The setting that switches a box of a type on and off: address and name write it in their own way.
const switchOf = ( field, part, settings ) => settings.find( ( s ) => [ 'show_' + part, 'ask_' + part, part, part + '_mode' ].includes( s.key ) && ( s.type === 'toggle' || ( s.type === 'select' && s.choices && 'off' in s.choices ) ) );
const isOn = ( field, s ) => {
	const now = field[ s.key ] === undefined ? s.default : field[ s.key ];
	return s.type === 'toggle' ? !! now : now !== 'off';
};
// Keys of the settings this editor shows by itself.
export const partSettings = ( field ) => {
	const t = fieldType( field.type );
	return Object.keys( t.parts || {} ).map( ( p ) => switchOf( field, p, t.settings || [] ) ).filter( Boolean ).map( ( s ) => s.key );
};

export function Parts( { field, set } ) {
	const t = fieldType( field.type );
	const settings = t.settings || [];
	const boxes = Object.entries( { ...( t.parts || {} ), ...( t.boxes || {} ) } );
	const text = ( key, part, value ) => {
		const next = { ...( field[ key ] || {} ), [ part ]: value };
		if ( ! value ) {
			delete next[ part ];
		}
		set( { [ key ]: next }, key + part );
	};
	return (
		<ul className="lbf-a-parts">
			{ boxes.map( ( [ part, name ] ) => {
				const s = switchOf( field, part, settings );
				// One box for the full name has no last name beside it.
				if ( ( s && ! applies( s, field, settings ) ) || ( field.type === 'name' && field.name_format === 'full' && part !== 'first' ) ) {
					return null;
				}
				const switched = s && part in ( t.parts || {} );
				const on = ! s || isOn( field, s );
				if ( ! switched && ! on ) {
					return null;
				}
				return (
					<li key={ part } className={ cx( ! on && 'is-off' ) }>
						<div className="lbf-a-parts__head">
							<strong>{ name }</strong>
							{ switched && s.type === 'toggle' && <input type="checkbox" role="switch" checked={ on } aria-label={ sprintf( __( 'Ask for: %s', 'liberonda-forms' ), name ) } onChange={ ( e ) => set( { [ s.key ]: e.target.checked } ) } /> }
							{ switched && s.type === 'select' && (
								<select className="lbf-a-input lbf-a-select" aria-label={ sprintf( __( 'Ask for: %s', 'liberonda-forms' ), name ) } value={ field[ s.key ] === undefined ? s.default : field[ s.key ] } onChange={ ( e ) => set( { [ s.key ]: e.target.value } ) }>
									{ Object.entries( s.choices ).map( ( [ v, l ] ) => <option key={ v } value={ v }>{ l }</option> ) }
								</select>
							) }
						</div>
						{ on && (
							<div className="lbf-a-parts__texts">
								<label><Icon name="text" size={ 14 } /><input className="lbf-a-input" value={ ( field.part_labels || {} )[ part ] || '' } placeholder={ name } aria-label={ sprintf( __( 'Label of: %s', 'liberonda-forms' ), name ) } onChange={ ( e ) => text( 'part_labels', part, e.target.value ) } /></label>
								<label><Icon name="mask" size={ 14 } /><input className="lbf-a-input" value={ ( field.part_placeholders || {} )[ part ] || '' } placeholder={ __( 'Example inside the box', 'liberonda-forms' ) } aria-label={ sprintf( __( 'Placeholder of: %s', 'liberonda-forms' ), name ) } onChange={ ( e ) => text( 'part_placeholders', part, e.target.value ) } /></label>
							</div>
						) }
					</li>
				);
			} ) }
		</ul>
	);
}
