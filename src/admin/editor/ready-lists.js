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
	{ id: 'yesno', name: __( 'Yes and no', 'openforms' ), items: [ __( 'Yes', 'openforms' ), __( 'No', 'openforms' ), __( 'Not sure', 'openforms' ) ] },
	{ id: 'satisfaction', name: __( 'Satisfaction', 'openforms' ), items: [ __( 'Very satisfied', 'openforms' ), __( 'Satisfied', 'openforms' ), __( 'Neither satisfied nor dissatisfied', 'openforms' ), __( 'Dissatisfied', 'openforms' ), __( 'Very dissatisfied', 'openforms' ) ] },
	{ id: 'agreement', name: __( 'Agreement', 'openforms' ), items: [ __( 'Strongly agree', 'openforms' ), __( 'Agree', 'openforms' ), __( 'Neither agree nor disagree', 'openforms' ), __( 'Disagree', 'openforms' ), __( 'Strongly disagree', 'openforms' ) ] },
	{ id: 'likelihood', name: __( 'Likelihood', 'openforms' ), items: [ __( 'Very likely', 'openforms' ), __( 'Likely', 'openforms' ), __( 'Maybe', 'openforms' ), __( 'Unlikely', 'openforms' ), __( 'Very unlikely', 'openforms' ) ] },
	{ id: 'frequency', name: __( 'How often', 'openforms' ), items: [ __( 'Every day', 'openforms' ), __( 'Every week', 'openforms' ), __( 'Every month', 'openforms' ), __( 'A few times a year', 'openforms' ), __( 'Never', 'openforms' ) ] },
	{ id: 'found', name: __( 'How they found you', 'openforms' ), items: [ __( 'Search engine', 'openforms' ), __( 'Social networks', 'openforms' ), __( 'A friend or colleague', 'openforms' ), __( 'Advertising', 'openforms' ), __( 'An event', 'openforms' ), __( 'Somewhere else', 'openforms' ) ] },
	{ id: 'ages', name: __( 'Age groups', 'openforms' ), items: [ __( 'Under 18', 'openforms' ), '18–24', '25–34', '35–44', '45–54', '55–64', __( '65 or over', 'openforms' ) ] },
	{ id: 'sizes', name: __( 'Clothing sizes', 'openforms' ), items: [ 'XS', 'S', 'M', 'L', 'XL', 'XXL' ] },
	{ id: 'company', name: __( 'Company size', 'openforms' ), items: [ __( 'Only me', 'openforms' ), '2–10', '11–50', '51–250', '251–1000', __( 'More than 1000', 'openforms' ) ] },
	{ id: 'days', name: __( 'Days of the week', 'openforms' ), items: names( 7, ( i ) => new Date( Date.UTC( 2024, 0, 7 + ( ( i + Number( boot().first_day || 0 ) ) % 7 ) ) ), { weekday: 'long' } ) },
	{ id: 'months', name: __( 'Months', 'openforms' ), items: names( 12, ( i ) => new Date( Date.UTC( 2024, i, 15 ) ), { month: 'long' } ) },
	{ id: 'hours', name: __( 'Hours of the day', 'openforms' ), items: Array.from( { length: 11 }, ( _, i ) => String( i + 8 ).padStart( 2, '0' ) + ':00' ) },
	{ id: 'continents', name: __( 'Continents', 'openforms' ), items: [ __( 'Africa', 'openforms' ), __( 'Antarctica', 'openforms' ), __( 'Asia', 'openforms' ), __( 'Europe', 'openforms' ), __( 'North America', 'openforms' ), __( 'Oceania', 'openforms' ), __( 'South America', 'openforms' ) ] },
	{ id: 'countries', name: __( 'Countries', 'openforms' ), items: countryList().map( ( [ code, name ] ) => ( { value: code, label: name } ) ) },
];
