// The tab "Visits": one period beside the one before it.
import { h, Fragment, useState, __, _n, sprintf } from '../wp';
import { boot, screen } from '../api';
import { Section, Notice, Empty, Button, Check } from '../ui';
import { Lines, AsTable } from './plot';
import { Bars, Sources, Steps, Hours } from './bars';
import { num, dayText, duration, percent } from './format';

// The same colour for the same thing everywhere on the page.
const SERIES = () => [
	{ id: 'views', name: __( 'Views', 'liberonda-forms' ), tone: 'var(--lbf-a-views)' },
	{ id: 'starts', name: __( 'Started', 'liberonda-forms' ), tone: 'var(--lbf-a-starts)' },
	{ id: 'sent', name: __( 'Sent', 'liberonda-forms' ), tone: 'var(--lbf-a-sent)' },
];

// Too many days make a line nobody can read: then weeks, then months.
function grouped( days ) {
	if ( days.length <= 92 ) {
		return days.map( ( d ) => ( { ...d, label: dayText( d.day, { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' } ), tick: dayText( d.day ) } ) );
	}
	const months = days.length > 400;
	const out = [];
	days.forEach( ( d, i ) => {
		const fresh = months ? ! i || d.day.endsWith( '-01' ) : i % 7 === 0;
		if ( fresh ) {
			out.push( {
				label: months ? dayText( d.day, { month: 'long', year: 'numeric' } ) : sprintf( __( 'Week from %s', 'liberonda-forms' ), dayText( d.day, { day: 'numeric', month: 'short', year: 'numeric' } ) ),
				tick: months ? dayText( d.day, { month: 'short', year: '2-digit' } ) : dayText( d.day ),
				views: 0,
				starts: 0,
				sent: 0,
				before: [ 0, 0, 0 ],
			} );
		}
		const last = out[ out.length - 1 ];
		[ 'views', 'starts', 'sent' ].forEach( ( k, n ) => {
			last[ k ] += d[ k ];
			last.before[ n ] += d.before[ n ];
		} );
	} );
	return out;
}

function Tile( { label, value, now, past, points, help, tone } ) {
	let text = __( 'Nothing to compare with yet', 'liberonda-forms' );
	let way = '';
	if ( past && now !== null && now !== undefined ) {
		const change = points ? now - past : ( 100 * ( now - past ) ) / past;
		const size = num( Math.abs( change ), Math.abs( change ) < 10 ? 1 : 0 );
		if ( size === num( 0 ) ) {
			text = __( 'As in the period before', 'liberonda-forms' );
		} else {
			way = change > 0 ? 'up' : 'down';
			if ( points ) {
				text = change > 0 ? sprintf( __( '%s points more than before', 'liberonda-forms' ), size ) : sprintf( __( '%s points less than before', 'liberonda-forms' ), size );
			} else {
				text = change > 0 ? sprintf( __( '%s%% more than before', 'liberonda-forms' ), size ) : sprintf( __( '%s%% less than before', 'liberonda-forms' ), size );
			}
		}
	}
	return (
		<li>
			<span className="lbf-a-tile__name">{ tone && <i style={ { background: tone } } aria-hidden="true" /> }{ label }</span>
			<strong>{ value }</strong>
			<small>{ way && <span aria-hidden="true">{ way === 'up' ? '↑' : '↓' } </span> }{ text }</small>
			{ help && <small>{ help }</small> }
		</li>
	);
}

function Status( { data } ) {
	if ( ! data.site ) {
		return <Notice tone="warn" action={ boot().can.manage_settings && <Button small href={ screen( 'liberonda-forms-settings', {}, 'privacy' ) }>{ __( 'Open the settings', 'liberonda-forms' ) }</Button> }>{ __( 'Counting is switched off for the whole site. What you see was counted before.', 'liberonda-forms' ) }</Notice>;
	}
	if ( ! data.counted ) {
		return <Notice tone="warn" action={ boot().can.manage_forms && <Button small href={ screen( 'liberonda-forms', { form: data.form }, 'settings' ) }>{ __( 'Open the settings of the form', 'liberonda-forms' ) }</Button> }>{ __( 'This form is not counted. What you see was counted before.', 'liberonda-forms' ) }</Notice>;
	}
	return null;
}

export function Visits( { data } ) {
	const [ before, setBefore ] = useState( false );
	const { totals, past } = data;
	const any = totals.views || totals.starts || totals.sent;
	const entries = data.hours.flat().some( Boolean );
	if ( ! any && ! entries ) {
		return (
			<Fragment>
				<Status data={ data } />
				<Section>
					<Empty icon="chart" title={ __( 'No visits in this period', 'liberonda-forms' ) } action={ data.form && data.status !== 'published' && boot().can.manage_forms ? <Button kind="primary" href={ screen( 'liberonda-forms', { form: data.form } ) }>{ __( 'Open the form', 'liberonda-forms' ) }</Button> : null }>
						{ data.form && data.status !== 'published' ? __( 'This form is not published, so nobody can see it. Publish it and put it on a page: the numbers come by themselves.', 'liberonda-forms' ) : __( 'The numbers come by themselves when people open a page with a form. Your own visits are not counted while you are logged in: to try it, open the page in a private window. Programs and previews are not counted either.', 'liberonda-forms' ) }
					</Empty>
				</Section>
			</Fragment>
		);
	}
	const points = grouped( data.days );
	const series = SERIES().map( ( s, n ) => ( { ...s, values: points.map( ( p ) => p[ s.id ] ), before: points.map( ( p ) => p.before[ n ] ) } ) );
	const leaves = ( data.left || [] ).reduce( ( a, l ) => a + l.n, 0 );
	const places = [
		{ id: 'device', title: __( 'Devices', 'liberonda-forms' ), first: __( 'Device', 'liberonda-forms' ) },
		{ id: 'source', title: __( 'Pages with the form', 'liberonda-forms' ), first: __( 'Page', 'liberonda-forms' ) },
		{ id: 'ref', title: __( 'Where people came from', 'liberonda-forms' ), first: __( 'Site', 'liberonda-forms' ) },
		{ id: 'lang', title: __( 'Languages', 'liberonda-forms' ), first: __( 'Language', 'liberonda-forms' ) },
	].filter( ( p ) => data[ p.id ].length );
	return (
		<Fragment>
			<Status data={ data } />
			<ul className="lbf-a-tiles">
				<Tile label={ __( 'Views', 'liberonda-forms' ) } tone="var(--lbf-a-views)" value={ num( totals.views ) } now={ totals.views } past={ past.views } />
				<Tile label={ __( 'Started', 'liberonda-forms' ) } tone="var(--lbf-a-starts)" value={ num( totals.starts ) } now={ totals.starts } past={ past.starts } />
				<Tile label={ __( 'Sent', 'liberonda-forms' ) } tone="var(--lbf-a-sent)" value={ num( totals.sent ) } now={ totals.sent } past={ past.sent } />
				<Tile points label={ __( 'Conversion', 'liberonda-forms' ) } value={ totals.rate === null ? '–' : percent( totals.rate, 100 ) } now={ totals.rate } past={ past.rate } help={ __( 'Sent, out of the views', 'liberonda-forms' ) } />
				<Tile label={ __( 'Time to fill in', 'liberonda-forms' ) } value={ duration( totals.time ) } now={ totals.time } past={ past.time } help={ __( 'Half of the people need less', 'liberonda-forms' ) } />
			</ul>
			<Section title={ __( 'Over time', 'liberonda-forms' ) } actions={ <div className="lbf-a-noprint"><Check label={ __( 'Show the period before, dashed', 'liberonda-forms' ) } checked={ before } onChange={ setBefore } /></div> }>
				<ul className="lbf-a-legend">{ series.map( ( s ) => <li key={ s.id }><i style={ { background: s.tone } } aria-hidden="true" />{ s.name }</li> ) }</ul>
				<Lines label={ __( 'Views, started and sent forms over time. Use the arrow keys to read each point.', 'liberonda-forms' ) } days={ points.map( ( { label, tick } ) => ( { label, tick } ) ) } series={ series } before={ before } />
				<AsTable caption={ __( 'Views, started and sent forms over time', 'liberonda-forms' ) } head={ [ __( 'When', 'liberonda-forms' ), ...series.map( ( s ) => s.name ) ] } rows={ points.map( ( p ) => [ p.label, num( p.views ), num( p.starts ), num( p.sent ) ] ) } />
			</Section>
			{ data.steps && totals.views > 0 && (
				<div className="lbf-a-stats-pair">
					<Section title={ __( 'From seeing to sending', 'liberonda-forms' ) }>
						<Steps steps={ data.steps } />
					</Section>
					<Section title={ __( 'Where people leave', 'liberonda-forms' ) } intro={ __( 'The last field people touched before they went away without sending.', 'liberonda-forms' ) }>
						{ leaves ? (
							<Bars caption={ __( 'Last field before leaving', 'liberonda-forms' ) } unit={ __( 'People', 'liberonda-forms' ) } of={ leaves } rows={ data.left.map( ( l ) => ( { label: l.gone ? sprintf( __( '%s (not in the form any more)', 'liberonda-forms' ), l.label ) : l.label, n: l.n, tone: 'var(--lbf-a-starts)' } ) ) } />
						) : <p className="lbf-a-muted">{ __( 'Nobody who started has left without sending.', 'liberonda-forms' ) }</p> }
						{ leaves > 0 && data.left_pages && (
							<details className="lbf-a-more lbf-a-mt">
								<summary>{ __( 'By page', 'liberonda-forms' ) }</summary>
								<Bars caption={ __( 'Page where people left', 'liberonda-forms' ) } unit={ __( 'People', 'liberonda-forms' ) } of={ data.left_pages.reduce( ( a, l ) => a + l.n, 0 ) } rows={ data.left_pages.map( ( l ) => ( { ...l, tone: 'var(--lbf-a-starts)' } ) ) } />
							</details>
						) }
					</Section>
				</div>
			) }
			{ ! data.form && <p className="lbf-a-muted lbf-a-stats-hint">{ __( 'Choose one form to see where people leave it.', 'liberonda-forms' ) }</p> }
			<div className="lbf-a-stats-pair">
				{ places.map( ( p ) => <Section key={ p.id } title={ p.title }><Sources caption={ p.title } first={ p.first } rows={ data[ p.id ] } /></Section> ) }
			</div>
			{ entries && (
				<Section title={ __( 'When forms are sent', 'liberonda-forms' ) } intro={ __( 'All the entries of the period, in the time of the site.', 'liberonda-forms' ) }>
					<Hours hours={ data.hours } />
				</Section>
			) }
			<p className="lbf-a-muted lbf-a-stats-hint">{ sprintf( _n( 'Counted without cookies and without anything about a single person. People who manage forms and known programs are left out. Period: %d day.', 'Counted without cookies and without anything about a single person. People who manage forms and known programs are left out. Period: %d days.', data.days.length, 'liberonda-forms' ), data.days.length ) }</p>
		</Fragment>
	);
}
