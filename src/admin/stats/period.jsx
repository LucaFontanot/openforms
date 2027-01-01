// Which days the numbers are about.
import { h, Fragment, __, sprintf } from '../wp';
import { boot } from '../api';
import { Select, Text } from '../ui';
import { dayText, shift } from './format';

// Today where the site is, not where the person sits.
const today = () => {
	try {
		const parts = new Intl.DateTimeFormat( 'en-CA', { timeZone: boot().zone, year: 'numeric', month: '2-digit', day: '2-digit' } ).formatToParts( new Date() );
		const part = ( type ) => parts.find( ( p ) => p.type === type ).value;
		return `${ part( 'year' ) }-${ part( 'month' ) }-${ part( 'day' ) }`;
	} catch ( e ) {
		return new Date().toISOString().slice( 0, 10 );
	}
};

const RANGES = [ '7', '30', '90', '365' ];
const isDay = ( v ) => /^\d{4}-\d\d-\d\d$/.test( v ) && ! Number.isNaN( Date.parse( v ) );

// range, from, to, what is wrong, and the days in words.
export function periodOf( filters, all ) {
	const fallback = all ? 'all' : '30';
	const range = RANGES.includes( filters.range ) || filters.range === 'own' || ( all && filters.range === 'all' ) ? filters.range : fallback;
	if ( range === 'all' ) {
		return { range, from: '', to: '', words: __( 'All the time', 'openforms' ) };
	}
	const end = today();
	const from = range === 'own' ? filters.from : shift( end, 1 - Number( range ) );
	const to = range === 'own' ? filters.to : end;
	let error = '';
	if ( ! isDay( from ) || ! isDay( to ) ) {
		error = __( 'Choose the first and the last day.', 'openforms' );
	} else if ( from > to ) {
		error = __( 'The first day comes after the last one.', 'openforms' );
	}
	const style = { day: 'numeric', month: 'short', year: 'numeric' };
	/* translators: 1: first day, 2: last day. */
	return { range, from, to, error, words: error ? '' : sprintf( __( '%1$s to %2$s', 'openforms' ), dayText( from, style ), dayText( to, style ) ) };
}

export function PeriodBar( { filters, period, all, onChange } ) {
	// Own dates begin with those that are shown now.
	const pick = ( range ) => onChange( range === 'own' ? { range, from: period.from || shift( today(), -29 ), to: period.to || today() } : { range, from: '', to: '' } );
	return (
		<Fragment>
			<Select label={ __( 'Period', 'openforms' ) } value={ period.range } onChange={ pick } options={ [
				...( all ? [ { value: 'all', label: __( 'All the time', 'openforms' ) } ] : [] ),
				{ value: '7', label: __( 'Last 7 days', 'openforms' ) },
				{ value: '30', label: __( 'Last 30 days', 'openforms' ) },
				{ value: '90', label: __( 'Last 90 days', 'openforms' ) },
				{ value: '365', label: __( 'Last year', 'openforms' ) },
				{ value: 'own', label: __( 'Own dates', 'openforms' ) },
			] } />
			{ period.range === 'own' && (
				<Fragment>
					<Text type="date" label={ __( 'From', 'openforms' ) } value={ filters.from } max={ filters.to || undefined } onChange={ ( v ) => onChange( { from: v } ) } />
					<Text type="date" label={ __( 'To', 'openforms' ) } value={ filters.to } min={ filters.from || undefined } onChange={ ( v ) => onChange( { to: v } ) } />
				</Fragment>
			) }
		</Fragment>
	);
}
