// Opening hours of the week, and the days when the form stays closed.
import { h, useState, __, sprintf } from '../../wp';
import { Button, Check, Switch, Text } from '../../ui';
import { kit, week, dayName } from './kit';

const OFFICE = [ { from: '09:00', to: '18:00' } ];

function Day( { day, ranges, set, copy } ) {
	const name = dayName( day );
	const edit = ( i, patch ) => set( ranges.map( ( r, n ) => ( n === i ? { ...r, ...patch } : r ) ) );
	return (
		<fieldset className="of-hours__day">
			<legend>{ name }</legend>
			{ ! ranges.length && <p className="of-muted">{ __( 'Closed', 'openforms' ) }</p> }
			{ ranges.map( ( r, i ) => (
				<div key={ i } className="of-hours__range">
					<input type="time" className="of-input" aria-label={ sprintf( __( '%s, opens at', 'openforms' ), name ) } value={ r.from } onChange={ ( e ) => edit( i, { from: e.target.value } ) } />
					<span aria-hidden="true">–</span>
					<input type="time" className="of-input" aria-label={ sprintf( __( '%s, closes at', 'openforms' ), name ) } value={ r.to } onChange={ ( e ) => edit( i, { to: e.target.value } ) } />
					<Button small kind="ghost" icon="close" aria-label={ sprintf( __( 'Remove these hours of %s', 'openforms' ), name ) } onClick={ () => set( ranges.filter( ( x, n ) => n !== i ) ) } />
					{ r.from && r.to && r.to <= r.from && <small>{ __( 'until the day after', 'openforms' ) }</small> }
				</div>
			) ) }
			<div className="of-row">
				<Button small icon="plus" onClick={ () => set( [ ...ranges, ranges.length ? { from: '', to: '' } : OFFICE[ 0 ] ] ) }>{ ranges.length ? __( 'More hours', 'openforms' ) : __( 'Open', 'openforms' ) }</Button>
				{ ranges.length > 0 && <Button small kind="ghost" icon="paste" onClick={ copy }>{ __( 'Same for every day', 'openforms' ) }</Button> }
			</div>
		</fieldset>
	);
}

function ClosedDays( { list, set } ) {
	const [ day, setDay ] = useState( '' );
	const [ yearly, setYearly ] = useState( false );
	const show = ( date ) => {
		const every = date.length === 5;
		const text = new Date( `${ every ? '2000-' + date : date }T12:00:00` ).toLocaleDateString( document.documentElement.lang || undefined, every ? { day: 'numeric', month: 'long' } : { day: 'numeric', month: 'long', year: 'numeric' } );
		return every ? sprintf( __( '%s, every year', 'openforms' ), text ) : text;
	};
	return (
		<fieldset className="of-hours__closed">
			<legend>{ __( 'Closed on these days', 'openforms' ) }</legend>
			{ list.length > 0 && <ul>{ list.map( ( date ) => <li key={ date }><span>{ show( date ) }</span><Button small kind="ghost" icon="close" aria-label={ sprintf( __( 'Remove %s', 'openforms' ), show( date ) ) } onClick={ () => set( list.filter( ( d ) => d !== date ) ) } /></li> ) }</ul> }
			<div className="of-row">
				<Text label={ __( 'Day', 'openforms' ) } type="date" value={ day } onChange={ setDay } />
				<Check label={ __( 'Every year', 'openforms' ) } checked={ yearly } onChange={ setYearly } />
				<Button small icon="plus" disabled={ ! day } onClick={ () => {
					const date = yearly ? day.slice( 5 ) : day;
					set( [ ...list.filter( ( d ) => d !== date ), date ].sort() );
					setDay( '' );
				} }>{ __( 'Add the day', 'openforms' ) }</Button>
			</div>
		</fieldset>
	);
}

export function Hours( { limits, set } ) {
	const { hours, countdown } = limits;
	const put = ( patch ) => set( ( now ) => ( { hours: { ...now.hours, ...patch } } ) );
	const on = ( enabled ) => {
		const empty = ! Object.values( hours.days ).some( ( d ) => d.length );
		// Something to start from: nobody wants a form that never opens.
		put( { enabled, ...( enabled && empty ? { days: { mon: OFFICE, tue: OFFICE, wed: OFFICE, thu: OFFICE, fri: OFFICE, sat: [], sun: [] } } : {} ) } );
	};
	return (
		<div className="of-stack">
			<Switch label={ __( 'Open only at some hours', 'openforms' ) } help={ sprintf( __( 'In the time of the site: %s.', 'openforms' ), kit().zone ) } checked={ hours.enabled } onChange={ on } />
			{ hours.enabled && (
				<div className="of-hours">
					{ week().map( ( day ) => <Day key={ day } day={ day } ranges={ hours.days[ day ] || [] } set={ ( ranges ) => put( { days: { ...hours.days, [ day ]: ranges } } ) } copy={ () => put( { days: Object.fromEntries( week().map( ( d ) => [ d, hours.days[ day ] ] ) ) } ) } /> ) }
				</div>
			) }
			{ hours.enabled && <ClosedDays list={ hours.closed } set={ ( closed ) => put( { closed } ) } /> }
			<Switch label={ __( 'Show how long until it opens', 'openforms' ) } checked={ countdown.opens } onChange={ ( opens ) => set( ( now ) => ( { countdown: { ...now.countdown, opens } } ) ) } />
			<Switch label={ __( 'Show how long until it closes', 'openforms' ) } checked={ countdown.closes } onChange={ ( closes ) => set( ( now ) => ( { countdown: { ...now.countdown, closes } } ) ) } />
		</div>
	);
}
