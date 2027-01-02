// Places for each choice of a field, and the waiting list.
import { h, __, sprintf } from '../../wp';
import { Choice, Switch, Text } from '../../ui';
import { fieldLabel, fieldType } from '../model';
import { limitsOf, setter } from './kit';

const TYPES = [ 'radio', 'select', 'checkboxes', 'multiselect' ];
export const hasPlaces = ( field ) => TYPES.includes( field.type ) && ! field.choices_from && !! fieldType( field.type ).is_input;
const fresh = ( key ) => ( { field: key, waiting: 'off', show: true, options: [] } );

export const placesOf = ( doc, key ) => limitsOf( doc.settings ).places.find( ( p ) => p.field === key ) || fresh( key );
export const placeOf = ( doc, key, value ) => ( placesOf( doc, key ).options.find( ( o ) => o.value === value ) || { places: '' } ).places;

// Changes the places of one field. One without any has no row.
const edit = ( change, key, patch, tag ) => setter( change )( ( now ) => {
	const old = now.places.find( ( p ) => p.field === key );
	const next = patch( old || fresh( key ) );
	const places = old ? now.places.map( ( p ) => ( p.field === key ? next : p ) ) : [ ...now.places, next ];
	return { places: places.filter( ( p ) => p.options.length ) };
}, tag );
const setPlace = ( change, key, value, typed ) => edit( change, key, ( p ) => {
	const places = typed.replace( /\D/g, '' ).slice( 0, 7 );
	const one = { value, places: places === '' ? '' : Number( places ) };
	const known = p.options.some( ( o ) => o.value === value );
	return { ...p, options: ( known ? p.options.map( ( o ) => ( o.value === value ? one : o ) ) : [ ...p.options, one ] ).filter( ( o ) => o.places !== '' ) };
}, 'place' + key + value );

// What is set for choices that are no longer there goes with them.
export const withoutGone = ( doc, key, options ) => {
	const now = limitsOf( doc.settings );
	if ( ! now.places.some( ( p ) => p.field === key && p.options.some( ( o ) => ! options.some( ( x ) => x.value === o.value ) ) ) ) {
		return doc;
	}
	const places = now.places.map( ( p ) => ( p.field === key ? { ...p, options: p.options.filter( ( o ) => options.some( ( x ) => x.value === o.value ) ) } : p ) ).filter( ( p ) => p.options.length );
	return { ...doc, settings: { ...doc.settings, limits: { ...now, places } } };
};

// A choice has another stored value.
export const withPlaceRenamed = ( doc, key, from, to ) => {
	const now = limitsOf( doc.settings );
	return now.places.some( ( p ) => p.field === key ) ? { ...doc, settings: { ...doc.settings, limits: { ...now, places: now.places.map( ( p ) => ( p.field === key ? { ...p, options: p.options.map( ( o ) => ( o.value === from ? { ...o, value: to } : o ) ) } : p ) ) } } } : doc;
};

// In the details of a choice.
export function OptionPlaces( { doc, change, field, value } ) {
	return hasPlaces( field ) ? <Text label={ __( 'Places', 'liberonda-forms' ) } help={ __( 'How many people may take this choice. Empty means no limit. The waiting list is in the settings of the form.', 'liberonda-forms' ) } inputMode="numeric" value={ String( placeOf( doc, field.key, value ) ) } onChange={ ( v ) => setPlace( change, field.key, value, v ) } /> : null;
}

export function Places( { doc, change } ) {
	const fields = doc.fields.filter( hasPlaces );
	if ( ! fields.length ) {
		return <p className="lbf-a-muted">{ __( 'Add a field with choices first: a date, a room, a shift. Each choice can then have its places.', 'liberonda-forms' ) }</p>;
	}
	return (
		<div className="lbf-a-stack">
			{ fields.map( ( field ) => {
				const now = placesOf( doc, field.key );
				return (
					<fieldset key={ field.id } className="lbf-a-places">
						<legend>{ fieldLabel( field ) }</legend>
						<ul>
							{ ( field.options || [] ).map( ( o ) => (
								<li key={ o.value }>
									<span>{ o.label || o.value }</span>
									<input className="lbf-a-input" inputMode="numeric" placeholder={ __( 'No limit', 'liberonda-forms' ) } aria-label={ sprintf( __( 'Places for “%s”', 'liberonda-forms' ), o.label || o.value ) } value={ String( placeOf( doc, field.key, o.value ) ) } onChange={ ( e ) => setPlace( change, field.key, o.value, e.target.value ) } />
								</li>
							) ) }
						</ul>
						{ now.options.length > 0 && <Switch label={ __( 'Show how many places are left', 'liberonda-forms' ) } checked={ now.show } onChange={ ( show ) => edit( change, field.key, ( p ) => ( { ...p, show } ) ) } /> }
						{ now.options.length > 0 && <Choice label={ __( 'When a choice is full', 'liberonda-forms' ) } value={ now.waiting } onChange={ ( waiting ) => edit( change, field.key, ( p ) => ( { ...p, waiting } ) ) } options={ [
							{ value: 'off', label: __( 'Nobody else can choose it', 'liberonda-forms' ) },
							{ value: 'hand', label: __( 'Waiting list, I give the places', 'liberonda-forms' ) },
							{ value: 'auto', label: __( 'Waiting list, the next one gets the place', 'liberonda-forms' ) },
						] } help={ now.waiting === 'off' ? '' : __( 'Who waits gets no e-mail of the form yet, except one you write for the waiting list, under E-mails.', 'liberonda-forms' ) } /> }
					</fieldset>
				);
			} ) }
		</div>
	);
}
