// On which pages a form opens, to whom and how often.
import { h, useState, useEffect, useId, __, sprintf } from '../../wp';
import { Text, Select, Switch, Check, Choice, Num, Button } from '../../ui';
import { Fold } from '../../ui/fold';
import { given } from './kit';

const plain = ( html ) => new window.DOMParser().parseFromString( html, 'text/html' ).body.textContent;
const ask = ( query ) => window.wp.apiFetch( { path: '/wp/v2/search?type=post&subtype=any&per_page=8&_fields=id,title&' + query } );

// id => title, asked once.
const titles = {};

// A page of the site, found by its title.
function PagePick( { value, onChange } ) {
	const [ text, setText ] = useState( '' );
	const [ found, setFound ] = useState( null );
	const [ , setLoaded ] = useState( 0 );
	const id = useId();
	useEffect( () => {
		if ( value && ! titles[ value ] ) {
			ask( 'include=' + Number( value ) ).then( ( list ) => {
				titles[ value ] = list[ 0 ] ? plain( list[ 0 ].title ) : sprintf( __( 'Page %s', 'openforms' ), value );
				setLoaded( ( n ) => n + 1 );
			}, () => {} );
		}
	}, [ value ] );
	useEffect( () => {
		if ( ! text.trim() ) {
			setFound( null );
			return undefined;
		}
		let gone = false;
		const timer = window.setTimeout( () => ask( 'search=' + encodeURIComponent( text.trim() ) ).then( ( list ) => ! gone && setFound( list ), () => ! gone && setFound( [] ) ), 250 );
		return () => {
			gone = true;
			window.clearTimeout( timer );
		};
	}, [ text ] );
	if ( value ) {
		return <span className="of-show__page"><strong>{ titles[ value ] || sprintf( __( 'Page %s', 'openforms' ), value ) }</strong><Button small kind="ghost" onClick={ () => onChange( '' ) }>{ __( 'Change', 'openforms' ) }</Button></span>;
	}
	return (
		<div className="of-show__find">
			<input id={ id } type="search" className="of-input" value={ text } placeholder={ __( 'Search by title', 'openforms' ) } aria-label={ __( 'Search a page by its title', 'openforms' ) } onChange={ ( e ) => setText( e.target.value ) } />
			<div role="status">
				{ found && ! found.length && <p className="of-muted">{ __( 'No published page has this title.', 'openforms' ) }</p> }
				{ found && found.length > 0 && <ul>{ found.map( ( p ) => <li key={ p.id }><button type="button" onClick={ () => {
					titles[ p.id ] = plain( p.title );
					onChange( String( p.id ) );
				} }>{ plain( p.title ) }</button></li> ) }</ul> }
			</div>
		</div>
	);
}

const kinds = () => [
	{ value: 'post', label: __( 'This page', 'openforms' ) },
	{ value: 'front', label: __( 'The home page', 'openforms' ) },
	{ value: 'type', label: __( 'Every page of a kind', 'openforms' ) },
	{ value: 'term', label: __( 'What is in a category', 'openforms' ) },
	{ value: 'address', label: __( 'Addresses that match', 'openforms' ) },
];

function Places( { rows, onChange, label } ) {
	const list = ( options ) => [ { value: '', label: __( 'Choose…', 'openforms' ) }, ...options.map( ( [ value, name ] ) => ( { value, label: name } ) ) ];
	const set = ( i, patch ) => onChange( rows.map( ( row, n ) => ( n === i ? { ...row, ...patch } : row ) ) );
	return (
		<fieldset className="of-show__places">
			<legend>{ label }</legend>
			{ rows.map( ( row, i ) => (
				<div key={ i } className="of-show__place">
					<select className="of-input of-select" aria-label={ __( 'Kind', 'openforms' ) } value={ row.kind } onChange={ ( e ) => set( i, { kind: e.target.value, value: '' } ) }>{ kinds().map( ( k ) => <option key={ k.value } value={ k.value }>{ k.label }</option> ) }</select>
					{ row.kind === 'post' && <PagePick value={ row.value } onChange={ ( value ) => set( i, { value } ) } /> }
					{ ( row.kind === 'type' || row.kind === 'term' ) && <select className="of-input of-select" aria-label={ row.kind === 'type' ? __( 'Kind of page', 'openforms' ) : __( 'Category', 'openforms' ) } value={ row.value } onChange={ ( e ) => set( i, { value: e.target.value } ) }>{ list( row.kind === 'type' ? given().types : given().terms ).map( ( o ) => <option key={ o.value } value={ o.value }>{ o.label }</option> ) }</select> }
					{ row.kind === 'address' && <input className="of-input" dir="ltr" placeholder="/shop/*" aria-label={ __( 'Address; * stands for anything', 'openforms' ) } title={ __( 'Address; * stands for anything', 'openforms' ) } value={ row.value } onChange={ ( e ) => set( i, { value: e.target.value } ) } /> }
					{ row.kind === 'front' && <span /> }
					<Button small kind="ghost" icon="close" aria-label={ __( 'Remove', 'openforms' ) } onClick={ () => onChange( rows.filter( ( _, n ) => n !== i ) ) } />
				</div>
			) ) }
			<Button small icon="plus" onClick={ () => onChange( [ ...rows, { kind: 'post', value: '' } ] ) }>{ __( 'Add pages', 'openforms' ) }</Button>
		</fieldset>
	);
}

export function Pages( { where, put } ) {
	return (
		<div className="of-stack">
			{ where.pages === 'some' && <Places label={ __( 'It opens on', 'openforms' ) } rows={ where.only } onChange={ ( only ) => put( 'where', { only }, 'only' ) } /> }
			<Fold id="show-not" title={ __( 'Except on some pages', 'openforms' ) } note={ where.not.length ? String( where.not.length ) : undefined } open={ where.not.length > 0 }>
				<Places label={ __( 'It never opens on', 'openforms' ) } rows={ where.not } onChange={ ( not ) => put( 'where', { not }, 'not' ) } />
			</Fold>
		</div>
	);
}

export function Often( { stops, put } ) {
	const set = ( patch, tag ) => put( 'stops', patch, tag );
	return (
		<div className="of-stack">
			<Choice label={ __( 'To the same visitor it opens by itself', 'openforms' ) } value={ stops.again } onChange={ ( again ) => set( { again } ) } options={ [
				{ value: 'days', label: __( 'Once in some days', 'openforms' ) },
				{ value: 'visit', label: __( 'Once per visit', 'openforms' ) },
				{ value: 'always', label: __( 'Every time', 'openforms' ) },
			] } />
			{ stops.again === 'days' && <Num label={ __( 'Days', 'openforms' ) } inline value={ stops.days } onChange={ ( v ) => set( { days: v }, 'days' ) } /> }
			<Switch label={ __( 'Never again after sending', 'openforms' ) } checked={ stops.sent } onChange={ ( sent ) => set( { sent } ) } />
			<Num label={ __( 'Stop after it was closed this many times', 'openforms' ) } help={ __( '0 means no limit. The browser of the visitor remembers this; no cookie is used.', 'openforms' ) } value={ stops.closed } onChange={ ( v ) => set( { closed: v }, 'closed' ) } />
		</div>
	);
}

export function People( { who, stops, put } ) {
	const set = ( patch, tag ) => put( 'who', patch, tag );
	const device = ( name, label ) => {
		const on = who.devices.includes( name );
		// With none it would open to nobody.
		return <Check label={ label } checked={ on } disabled={ on && who.devices.length === 1 } onChange={ ( v ) => set( { devices: [ 'desktop', 'tablet', 'phone' ].filter( ( d ) => ( d === name ? v : who.devices.includes( d ) ) ) } ) } />;
	};
	const rows = who.from;
	const row = ( i, patch ) => set( { from: rows.map( ( r, n ) => ( n === i ? { ...r, ...patch } : r ) ) }, 'from' );
	const chosen = who.people !== 'all' || who.devices.length < 3 || rows.length > 0 || stops.from || stops.until;
	return (
		<Fold id="show-people" title={ __( 'To whom and when', 'openforms' ) } note={ chosen ? __( 'In use', 'openforms' ) : __( 'Everybody, always', 'openforms' ) } open={ false }>
			<div className="of-stack">
				<Choice label={ __( 'Visitors', 'openforms' ) } value={ who.people } onChange={ ( people ) => set( { people } ) } options={ [
					{ value: 'all', label: __( 'Everybody', 'openforms' ) },
					{ value: 'out', label: __( 'Not logged in', 'openforms' ) },
					{ value: 'in', label: __( 'Logged in', 'openforms' ) },
				] } />
				<fieldset className="of-show__places">
					<legend>{ __( 'Devices', 'openforms' ) }</legend>
					<div className="of-row">{ device( 'desktop', __( 'Computer', 'openforms' ) ) }{ device( 'tablet', __( 'Tablet', 'openforms' ) ) }{ device( 'phone', __( 'Phone', 'openforms' ) ) }</div>
				</fieldset>
				<div className="of-show__pair">
					<Text label={ __( 'From', 'openforms' ) } optional type="datetime-local" value={ when( stops.from ) } onChange={ ( from ) => put( 'stops', { from } ) } />
					<Text label={ __( 'Until', 'openforms' ) } optional type="datetime-local" value={ when( stops.until, '23:59' ) } onChange={ ( until ) => put( 'stops', { until } ) } />
				</div>
				<fieldset className="of-show__places">
					<legend>{ __( 'Only who arrives from', 'openforms' ) }</legend>
					{ rows.map( ( r, i ) => (
						<div key={ i } className="of-show__place">
							<select className="of-input of-select" aria-label={ __( 'Kind', 'openforms' ) } value={ r.kind } onChange={ ( e ) => row( i, { kind: e.target.value } ) }>
								<option value="site">{ __( 'A site', 'openforms' ) }</option>
								<option value="utm_source">{ __( 'Campaign: source', 'openforms' ) }</option>
								<option value="utm_medium">{ __( 'Campaign: medium', 'openforms' ) }</option>
								<option value="utm_campaign">{ __( 'Campaign: name', 'openforms' ) }</option>
							</select>
							<input className="of-input" dir="ltr" placeholder={ r.kind === 'site' ? 'google' : 'newsletter' } aria-label={ __( 'Value', 'openforms' ) } value={ r.value } onChange={ ( e ) => row( i, { value: e.target.value } ) } />
							<Button small kind="ghost" icon="close" aria-label={ __( 'Remove', 'openforms' ) } onClick={ () => set( { from: rows.filter( ( _, n ) => n !== i ) } ) } />
						</div>
					) ) }
					<Button small icon="plus" onClick={ () => set( { from: [ ...rows, { kind: 'site', value: '' } ] } ) }>{ __( 'Add a site or a campaign', 'openforms' ) }</Button>
				</fieldset>
			</div>
		</Fold>
	);
}

// What is stored has a space, or only the day; the box of the browser wants a T and an hour.
const when = ( value, hour = '00:00' ) => ( value ? ( value.length === 10 ? value + 'T' + hour : value.replace( ' ', 'T' ) ) : '' );
