// Every payment of every form: what arrived, what is still awaited.
import { h, useState, useEffect, useRef, __, _n, sprintf } from '../wp';
import { boot, screen } from '../api';
import { useLoad } from '../hooks';
import { Page, Section, Button, Badge, Empty, Field, Loaded, Modal, Notice, Pager, Select, Table, formatDate } from '../ui';
import { PaymentDetail, PayState, PAY_STATES, KIND } from './payment-detail';

const PER_PAGE = 20;
const KEEP = [ 'form', 'state', 'provider', 'mode', 'search', 'from', 'to', 'paged' ];

const readFilters = () => {
	const params = new URLSearchParams( window.location.search );
	return Object.fromEntries( KEEP.map( ( k ) => [ k, params.get( k ) || '' ] ) );
};

const Totals = ( { totals } ) => ( totals.length ? (
	<ul className="lbf-a-tiles">
		{ totals.map( ( t ) => (
			<li key={ t.currency }>
				<span>{ sprintf( __( 'Arrived in %s', 'liberonda-forms' ), t.currency ) }</span>
				<strong>{ t.net }</strong>
				<small>{ sprintf( _n( '%d payment', '%d payments', t.number, 'liberonda-forms' ), t.number ) }{ t.refunded && ' · ' + sprintf( __( '%s given back', 'liberonda-forms' ), t.refunded ) }{ t.awaited && ' · ' + sprintf( __( '%s still to arrive', 'liberonda-forms' ), t.awaited ) }</small>
			</li>
		) ) }
	</ul>
) : null );

export function PaymentsPage() {
	const [ filters, setFilters ] = useState( readFilters );
	// The search waits a little before it is applied: it must meet the filters of that moment.
	const latest = useRef( filters );
	const [ search, setSearch ] = useState( filters.search );
	const [ unfolded, setUnfolded ] = useState( false );
	const [ open, setOpen ] = useState( () => Number( new URLSearchParams( window.location.search ).get( 'payment' ) ) || 0 );
	const forms = useLoad( '/forms/names' );
	const shop = ( boot().modules || {} ).payments || { providers: {}, export: '' };
	const page = Number( filters.paged ) || 1;
	const { paged, ...query } = filters;
	const state = useLoad( '/payments', { ...query, page, per_page: PER_PAGE } );

	const show = ( id ) => {
		setOpen( id );
		const url = new URL( window.location.href );
		if ( id ) {
			url.searchParams.set( 'payment', id );
		} else {
			url.searchParams.delete( 'payment' );
		}
		window.history.replaceState( null, '', url );
	};
	const update = ( patch ) => {
		const next = { ...latest.current, paged: '', ...patch };
		latest.current = next;
		setFilters( next );
		const url = new URL( window.location.href );
		KEEP.forEach( ( k ) => ( next[ k ] ? url.searchParams.set( k, next[ k ] ) : url.searchParams.delete( k ) ) );
		window.history.replaceState( null, '', url );
	};
	useEffect( () => {
		if ( search === filters.search ) {
			return undefined;
		}
		const timer = window.setTimeout( () => update( { search } ), 350 );
		return () => window.clearTimeout( timer );
	}, [ search ] );

	const file = () => {
		const url = new URL( shop.export, window.location.href );
		Object.entries( query ).forEach( ( [ k, v ] ) => v !== '' && url.searchParams.set( k, v ) );
		return url.toString();
	};
	const formList = forms.data ? ( Array.isArray( forms.data ) ? forms.data : forms.data.items || forms.data.forms || [] ) : [];
	const ways = Object.values( shop.providers );
	const filtered = KEEP.some( ( k ) => k !== 'paged' && k !== 'mode' && filters[ k ] );
	const active = [ 'form', 'state', 'provider', 'mode', 'from', 'to' ].filter( ( k ) => filters[ k ] ).length;
	const columns = [
		{ key: 'amount', label: __( 'Amount', 'liberonda-forms' ), render: ( i ) => <div><button type="button" className="lbf-a-link" onClick={ () => show( i.id ) }>{ i.shown }<span className="screen-reader-text"> { i.reference }</span></button>{ i.refunded && <small className="lbf-a-pay__back">{ sprintf( __( '%s given back', 'liberonda-forms' ), i.refunded ) }</small> }</div> },
		{ key: 'state', label: __( 'Status', 'liberonda-forms' ), render: ( i ) => <span className="lbf-a-row"><PayState payment={ i } />{ KIND()[ i.kind ] && <Badge>{ KIND()[ i.kind ] }</Badge> }</span> },
		{ key: 'who', label: __( 'Who', 'liberonda-forms' ), render: ( i ) => ( i.entry_id ? <a href={ screen( 'liberonda-forms-entries', { entry: i.entry_id } ) }>{ i.who || sprintf( __( 'Entry %d', 'liberonda-forms' ), i.entry_id ) }</a> : __( 'The entry was deleted', 'liberonda-forms' ) ) },
		{ key: 'form', label: __( 'Form', 'liberonda-forms' ), render: ( i ) => <span dir="auto">{ i.form_title }</span> },
		{ key: 'method', label: __( 'Way', 'liberonda-forms' ), render: ( i ) => i.method },
		{ key: 'date', label: __( 'Date', 'liberonda-forms' ), render: ( i ) => formatDate( i.paid_at || i.created_at, true ) },
	];
	return (
		<Page title={ __( 'Payments', 'liberonda-forms' ) } intro={ __( 'What people paid with your forms, and what is still to arrive.', 'liberonda-forms' ) } wide actions={ <Button icon="download" href={ file() }>{ __( 'Export CSV', 'liberonda-forms' ) }</Button> }>
			{ filters.mode === 'test' && <Notice tone="warn">{ __( 'These are tries: no money moved.', 'liberonda-forms' ) }</Notice> }
			<Section className="lbf-a-filters">
				<div className="lbf-a-filters__toggle">
					<Button small icon="settings" aria-expanded={ unfolded } onClick={ () => setUnfolded( ! unfolded ) }>{ active ? sprintf( __( 'Filters (%d)', 'liberonda-forms' ), active ) : __( 'Filters', 'liberonda-forms' ) }</Button>
				</div>
				<div className={ 'lbf-a-filters__more' + ( unfolded ? ' is-open' : '' ) }>
					<Select label={ __( 'Form', 'liberonda-forms' ) } value={ filters.form } onChange={ ( form ) => update( { form } ) } options={ [ { value: '', label: __( 'All forms', 'liberonda-forms' ) }, ...formList.map( ( f ) => ( { value: String( f.id ), label: f.title } ) ) ] } />
					<Select label={ __( 'Status', 'liberonda-forms' ) } value={ filters.state } onChange={ ( v ) => update( { state: v } ) } options={ [ { value: '', label: __( 'All', 'liberonda-forms' ) }, ...PAY_STATES() ] } />
					<Select label={ __( 'Way to pay', 'liberonda-forms' ) } value={ filters.provider } onChange={ ( provider ) => update( { provider } ) } options={ [ { value: '', label: __( 'All', 'liberonda-forms' ) }, ...ways.map( ( w ) => ( { value: w.id, label: w.name } ) ) ] } />
					<Select label={ __( 'Money', 'liberonda-forms' ) } value={ filters.mode } onChange={ ( mode ) => update( { mode } ) } options={ [ { value: '', label: __( 'Real payments', 'liberonda-forms' ) }, { value: 'test', label: __( 'Tests', 'liberonda-forms' ) }, { value: 'all', label: __( 'Both', 'liberonda-forms' ) } ] } />
					<Field label={ __( 'From', 'liberonda-forms' ) }>{ ( p ) => <input { ...p } type="date" className="lbf-a-input" value={ filters.from } onChange={ ( e ) => update( { from: e.target.value } ) } /> }</Field>
					<Field label={ __( 'To', 'liberonda-forms' ) }>{ ( p ) => <input { ...p } type="date" className="lbf-a-input" value={ filters.to } onChange={ ( e ) => update( { to: e.target.value } ) } /> }</Field>
				</div>
				<Field label={ __( 'Search', 'liberonda-forms' ) }>{ ( p ) => <input { ...p } type="search" className="lbf-a-input" placeholder={ __( 'E-mail, reference or code', 'liberonda-forms' ) } value={ search } onChange={ ( e ) => setSearch( e.target.value ) } /> }</Field>
			</Section>
			<Loaded state={ state }>
				{ ( data ) => ( data.items.length ? (
					<div>
						<Totals totals={ data.totals } />
						<Section className="lbf-a-section--table">
							<Table className="lbf-a-cards lbf-a-cards--payments" columns={ columns } rows={ data.items } getKey={ ( i ) => i.id } onRow={ ( i ) => show( i.id ) } />
							<Pager page={ page } total={ data.total } perPage={ PER_PAGE } onChange={ ( p ) => update( { paged: String( p ) } ) } />
							<p className="lbf-a-muted lbf-a-total">{ sprintf( _n( '%d payment', '%d payments', data.total, 'liberonda-forms' ), data.total ) }</p>
						</Section>
					</div>
				) : (
					<Section>
						<Empty icon="payment" title={ filtered ? __( 'Nothing matches these filters', 'liberonda-forms' ) : __( 'No payments yet', 'liberonda-forms' ) } action={ filtered
							? <Button onClick={ () => {
								setSearch( '' );
								update( { form: '', state: '', provider: '', search: '', from: '', to: '' } );
							} }>{ __( 'Clear the filters', 'liberonda-forms' ) }</Button>
							: ! ways.some( ( w ) => w.ready ) && boot().can.manage_settings ? <Button kind="primary" href={ screen( 'liberonda-forms-integrations' ) }>{ __( 'Connect a way to pay', 'liberonda-forms' ) }</Button> : null }>
							{ ! filtered && __( 'Open a form, go to Payments and switch them on. What people pay then appears here.', 'liberonda-forms' ) }
						</Empty>
					</Section>
				) ) }
			</Loaded>
			{ open > 0 && <Modal title={ __( 'Payment', 'liberonda-forms' ) } size="drawer" onClose={ () => show( 0 ) }><PaymentDetail key={ open } id={ open } onChange={ state.reload } /></Modal> }
		</Page>
	);
}
