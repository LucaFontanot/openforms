// What the groups of "Opening and limits" share.
import { h, __, _n, sprintf } from '../../wp';
import { boot } from '../../api';
import { Text } from '../../ui';

export const kit = () => ( boot().modules || {} ).restrictions || { roles: [], zone: '', start: 1, countries: false };

const WEEK = [ 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' ];
// In the order of the site, where 0 is Sunday.
export const week = () => {
	const first = ( kit().start + 6 ) % 7;
	return [ ...WEEK.slice( first ), ...WEEK.slice( 0, first ) ];
};
export const dayName = ( day ) => ( {
	mon: __( 'Monday', 'liberonda-forms' ),
	tue: __( 'Tuesday', 'liberonda-forms' ),
	wed: __( 'Wednesday', 'liberonda-forms' ),
	thu: __( 'Thursday', 'liberonda-forms' ),
	fri: __( 'Friday', 'liberonda-forms' ),
	sat: __( 'Saturday', 'liberonda-forms' ),
	sun: __( 'Sunday', 'liberonda-forms' ),
}[ day ] );

const EMPTY = {
	hours: { enabled: false, days: Object.fromEntries( WEEK.map( ( d ) => [ d, [] ] ) ), closed: [] },
	counts: { day: 0, week: 0, month: 0 },
	person: { by: 'none', field: '', times: 1, every: 'ever' },
	age: { field: '', min: 0, max: 0 },
	access: { who: 'all', roles: [] },
	password: { enabled: false, hash: '' },
	emails: { mode: 'none', field: '', list: [] },
	countries: { mode: 'none', list: [] },
	places: [],
	countdown: { opens: false, closes: false },
	links: {},
};
export const limitsOf = ( settings ) => ( { ...EMPTY, ...( settings || {} ).limits } );

// Changes one group. It starts from the newest document: two changes may come in one moment.
export const setter = ( change ) => ( patch, tag ) => change( ( doc ) => {
	const now = limitsOf( doc.settings );
	return { ...doc, settings: { ...doc.settings, limits: { ...now, ...( typeof patch === 'function' ? patch( now ) : patch ) } } };
}, tag );

const counts = ( v ) => Number( v ) > 0;

// "Mon-Fri 9:00-18:00" for the days in a row that have the same hours.
function openDays( hours ) {
	const days = week();
	const text = ( day ) => ( hours.days[ day ] || [] ).map( ( r ) => `${ r.from }–${ r.to }` ).join( ', ' );
	const runs = [];
	days.forEach( ( day ) => {
		const last = runs[ runs.length - 1 ];
		if ( last && last.text === text( day ) ) {
			last.to = day;
		} else {
			runs.push( { from: day, to: day, text: text( day ) } );
		}
	} );
	const open = runs.filter( ( r ) => r.text );
	if ( ! open.length ) {
		return __( 'never open', 'liberonda-forms' );
	}
	return sprintf( __( 'open %s', 'liberonda-forms' ), open.map( ( r ) => `${ r.from === r.to ? dayName( r.from ) : `${ dayName( r.from ) }–${ dayName( r.to ) }` } ${ r.text }` ).join( '; ' ) );
}

// What is active, as short sentences.
export function summary( settings ) {
	const l = limitsOf( settings );
	const limit = settings.limit || {};
	const per = { ever: __( '%d for each person', 'liberonda-forms' ), day: __( '%d for each person in a day', 'liberonda-forms' ), week: __( '%d for each person in a week', 'liberonda-forms' ), month: __( '%d for each person in a month', 'liberonda-forms' ), year: __( '%d for each person in a year', 'liberonda-forms' ) };
	const places = l.places.filter( ( p ) => p.options.length ).length;
	return [
		limit.from && sprintf( __( 'from %s', 'liberonda-forms' ), limit.from ),
		limit.until && sprintf( __( 'until %s', 'liberonda-forms' ), limit.until ),
		l.hours.enabled && openDays( l.hours ),
		counts( limit.entries ) && sprintf( _n( '%d entry in all', '%d entries in all', Number( limit.entries ), 'liberonda-forms' ), Number( limit.entries ) ),
		counts( l.counts.day ) && sprintf( __( '%d in a day', 'liberonda-forms' ), Number( l.counts.day ) ),
		counts( l.counts.week ) && sprintf( __( '%d in a week', 'liberonda-forms' ), Number( l.counts.week ) ),
		counts( l.counts.month ) && sprintf( __( '%d in a month', 'liberonda-forms' ), Number( l.counts.month ) ),
		l.person.by !== 'none' && sprintf( per[ l.person.every ], Number( l.person.times ) || 1 ),
		l.access.who === 'in' && __( 'only who is logged in', 'liberonda-forms' ),
		l.access.who === 'out' && __( 'only who is not logged in', 'liberonda-forms' ),
		l.access.who === 'roles' && __( 'only some roles', 'liberonda-forms' ),
		l.password.enabled && __( 'with a password', 'liberonda-forms' ),
		( counts( l.age.min ) || counts( l.age.max ) ) && __( 'a limit of age', 'liberonda-forms' ),
		l.emails.mode !== 'none' && __( 'some e-mail addresses only', 'liberonda-forms' ),
		l.countries.mode !== 'none' && __( 'some countries only', 'liberonda-forms' ),
		places > 0 && sprintf( _n( 'places in %d field', 'places in %d fields', places, 'liberonda-forms' ), places ),
	].filter( Boolean );
}

// A day, and a time only for who wants one.
export function Moment( { label, timeLabel, value, onChange } ) {
	const [ day = '', time = '' ] = String( value ).split( ' ' );
	return (
		<div className="lbf-a-moment">
			<Text label={ label } type="date" value={ day } onChange={ ( v ) => onChange( v && time ? `${ v } ${ time }` : v ) } />
			<Text label={ timeLabel } type="time" value={ time } disabled={ ! day } onChange={ ( v ) => onChange( v ? `${ day } ${ v }` : day ) } />
		</div>
	);
}
