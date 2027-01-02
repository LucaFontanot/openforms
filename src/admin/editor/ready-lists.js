// Lists of choices nobody should have to type.
import { __ } from '../wp';
import { boot } from '../api';
import { countryList } from './countries';

const tongue = () => String( boot().locale || 'en' ).replace( /_/g, '-' ).split( '-' ).slice( 0, 2 ).join( '-' );
const names = ( count, make, options ) => {
	const format = new Intl.DateTimeFormat( tongue(), { timeZone: 'UTC', ...options } );
	return Array.from( { length: count }, ( _, i ) => {
		const text = format.format( make( i ) );
		return text.charAt( 0 ).toLocaleUpperCase() + text.slice( 1 );
	} );
};

export const readyLists = () => [
	{ id: 'yesno', name: __( 'Yes and no', 'liberonda-forms' ), items: [ __( 'Yes', 'liberonda-forms' ), __( 'No', 'liberonda-forms' ), __( 'Not sure', 'liberonda-forms' ) ] },
	{ id: 'satisfaction', name: __( 'Satisfaction', 'liberonda-forms' ), items: [ __( 'Very satisfied', 'liberonda-forms' ), __( 'Satisfied', 'liberonda-forms' ), __( 'Neither satisfied nor dissatisfied', 'liberonda-forms' ), __( 'Dissatisfied', 'liberonda-forms' ), __( 'Very dissatisfied', 'liberonda-forms' ) ] },
	{ id: 'agreement', name: __( 'Agreement', 'liberonda-forms' ), items: [ __( 'Strongly agree', 'liberonda-forms' ), __( 'Agree', 'liberonda-forms' ), __( 'Neither agree nor disagree', 'liberonda-forms' ), __( 'Disagree', 'liberonda-forms' ), __( 'Strongly disagree', 'liberonda-forms' ) ] },
	{ id: 'likelihood', name: __( 'Likelihood', 'liberonda-forms' ), items: [ __( 'Very likely', 'liberonda-forms' ), __( 'Likely', 'liberonda-forms' ), __( 'Maybe', 'liberonda-forms' ), __( 'Unlikely', 'liberonda-forms' ), __( 'Very unlikely', 'liberonda-forms' ) ] },
	{ id: 'frequency', name: __( 'How often', 'liberonda-forms' ), items: [ __( 'Every day', 'liberonda-forms' ), __( 'Every week', 'liberonda-forms' ), __( 'Every month', 'liberonda-forms' ), __( 'A few times a year', 'liberonda-forms' ), __( 'Never', 'liberonda-forms' ) ] },
	{ id: 'found', name: __( 'How they found you', 'liberonda-forms' ), items: [ __( 'Search engine', 'liberonda-forms' ), __( 'Social networks', 'liberonda-forms' ), __( 'A friend or colleague', 'liberonda-forms' ), __( 'Advertising', 'liberonda-forms' ), __( 'An event', 'liberonda-forms' ), __( 'Somewhere else', 'liberonda-forms' ) ] },
	{ id: 'ages', name: __( 'Age groups', 'liberonda-forms' ), items: [ __( 'Under 18', 'liberonda-forms' ), '18–24', '25–34', '35–44', '45–54', '55–64', __( '65 or over', 'liberonda-forms' ) ] },
	{ id: 'sizes', name: __( 'Clothing sizes', 'liberonda-forms' ), items: [ 'XS', 'S', 'M', 'L', 'XL', 'XXL' ] },
	{ id: 'company', name: __( 'Company size', 'liberonda-forms' ), items: [ __( 'Only me', 'liberonda-forms' ), '2–10', '11–50', '51–250', '251–1000', __( 'More than 1000', 'liberonda-forms' ) ] },
	{ id: 'days', name: __( 'Days of the week', 'liberonda-forms' ), items: names( 7, ( i ) => new Date( Date.UTC( 2024, 0, 7 + ( ( i + Number( boot().first_day || 0 ) ) % 7 ) ) ), { weekday: 'long' } ) },
	{ id: 'months', name: __( 'Months', 'liberonda-forms' ), items: names( 12, ( i ) => new Date( Date.UTC( 2024, i, 15 ) ), { month: 'long' } ) },
	{ id: 'hours', name: __( 'Hours of the day', 'liberonda-forms' ), items: Array.from( { length: 11 }, ( _, i ) => String( i + 8 ).padStart( 2, '0' ) + ':00' ) },
	{ id: 'continents', name: __( 'Continents', 'liberonda-forms' ), items: [ __( 'Africa', 'liberonda-forms' ), __( 'Antarctica', 'liberonda-forms' ), __( 'Asia', 'liberonda-forms' ), __( 'Europe', 'liberonda-forms' ), __( 'North America', 'liberonda-forms' ), __( 'Oceania', 'liberonda-forms' ), __( 'South America', 'liberonda-forms' ) ] },
	{ id: 'countries', name: __( 'Countries', 'liberonda-forms' ), items: countryList().map( ( [ code, name ] ) => ( { value: code, label: name } ) ) },
];
