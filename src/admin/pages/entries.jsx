import { h, Fragment, useState, useEffect, useRef, __, _n, sprintf } from '../wp';
import { useColumns, answerColumns, ChooseColumns } from './entry-columns';
import { boot, get, post, screen } from '../api';
import { useLoad, errorText } from '../hooks';
import { Drop } from '../ui/popover';
import { Page, Section, Button, Badge, Empty, Confirm, Table, Pager, Loaded, Select, Field, toast, formatDate } from '../ui';
import { ENTRY_STATUS, summary, reasonsOf } from './entry-bits';
import { Unfinished } from './unfinished';
import { PayState, PAY_STATES } from './payment-detail';

const PER_PAGE = 20;
const KEEP = [ 'form_id', 'view', 'status', 'from', 'to', 's', 'payment', 'paged' ];

const readFilters = () => {
	const params = new URLSearchParams( window.location.search );
	return Object.fromEntries( KEEP.map( ( k ) => [ k, params.get( k ) || '' ] ) );
};

export function exportUrl( format, query ) {
	const url = new URL( boot().export, window.location.href );
	url.searchParams.set( 'format', format );
	Object.entries( query ).forEach( ( [ k, v ] ) => v !== '' && url.searchParams.set( k, v ) );
	return url.toString();
}

export function Entries() {
	const [ filters, setFilters ] = useState( readFilters );
	// The search waits a little before it is applied: it must meet the filters of that moment.
	const latest = useRef( filters );
	const [ search, setSearch ] = useState( filters.s );
	const [ picked, setPicked ] = useState( [] );
	const [ confirm, setConfirm ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ chosen, setChosen ] = useState( '' );
	const [ error, setError ] = useState( '' );
	const [ unfolded, setUnfolded ] = useState( false );
	// Names only: whoever reads entries may not manage forms.
	const forms = useLoad( '/forms/names' );
	const page = Number( filters.paged ) || 1;
	const quarantine = filters.view === 'quarantine';
	const unfinished = filters.view === 'unfinished';
	const status = quarantine ? 'quarantine' : filters.status;
	const waiting = filters.view === 'waiting';
	const query = { form: filters.form_id, status, waiting: waiting ? 1 : '', from: filters.from, to: filters.to, search: filters.s, payment: filters.payment };
	const state = useLoad( '/entries', { ...query, page, per_page: PER_PAGE } );
	const [ answers, setAnswers ] = useColumns( filters.form_id );
	const [ choosing, setChoosing ] = useState( false );

	// Nothing that is no longer shown can be acted on: no ticks while the list changes,
	// and the selection is cut to what the new list holds.
	const shown = ( ( state.data && state.data.items ) || [] ).map( ( i ) => i.id );
	const selected = state.stale ? [] : picked.filter( ( id ) => shown.includes( id ) );
	useEffect( () => {
		setPicked( ( old ) => old.filter( ( id ) => shown.includes( id ) ) );
		if ( ! selected.length ) {
			setConfirm( null );
		}
	}, [ state.data ] );

	const update = ( patch ) => {
		const next = { ...latest.current, paged: '', ...patch };
		latest.current = next;
		setFilters( next );
		setPicked( [] );
		setChosen( '' );
		const url = new URL( window.location.href );
		KEEP.forEach( ( k ) => ( next[ k ] ? url.searchParams.set( k, next[ k ] ) : url.searchParams.delete( k ) ) );
		window.history.replaceState( null, '', url );
	};

	useEffect( () => {
		if ( search === filters.s ) {
			return undefined;
		}
		const timer = window.setTimeout( () => update( { s: search } ), 350 );
		return () => window.clearTimeout( timer );
	}, [ search ] );

	const run = async ( ids, action ) => {
		setBusy( true );
		setError( '' );
		try {
			const result = await post( '/entries/bulk', { ids, action } );
			if ( result && result.done === 0 ) {
				toast( __( 'Nothing changed: these entries cannot take that action, or were already dealt with elsewhere.', 'openforms' ), 'error' );
				setPicked( [] );
				setChosen( '' );
				setConfirm( null );
				await state.reload();
				return;
			}
			const done = {
				release: _n( 'Marked as not spam. Its e-mails are being sent.', 'Marked as not spam. Their e-mails are being sent.', ids.length, 'openforms' ),
				reject: __( 'Marked as spam', 'openforms' ),
				trash: __( 'Moved to the bin', 'openforms' ),
				delete: __( 'Deleted for good', 'openforms' ),
			}[ action ] || __( 'Done', 'openforms' );
			toast( done );
			setPicked( [] );
			setChosen( '' );
			setConfirm( null );
			await state.reload();
		} catch ( e ) {
			setError( errorText( e ) );
			if ( ! confirm ) {
				toast( errorText( e ), 'error' );
			}
		} finally {
			setBusy( false );
		}
	};

	const formList = forms.data ? ( Array.isArray( forms.data ) ? forms.data : forms.data.items || forms.data.forms || [] ) : [];
	const formName = ( id ) => ( formList.find( ( f ) => Number( f.id ) === Number( id ) ) || {} ).title || sprintf( __( 'Form %d', 'openforms' ), id );
	const waitingCount = Number( state.data && state.data.counts && state.data.counts.quarantine ) || 0;

	const actions = [
		{ value: '', label: __( 'Choose an action…', 'openforms' ) },
		...( quarantine || status === 'spam' ? [ { value: 'release', label: __( 'Not spam', 'openforms' ) } ] : [] ),
		...( quarantine ? [ { value: 'reject', label: __( 'Spam', 'openforms' ) } ] : [] ),
		...( status === 'trash' ? [ { value: 'restore', label: __( 'Put back', 'openforms' ) }, { value: 'delete', label: __( 'Delete for good', 'openforms' ) } ] : [] ),
		...( ! quarantine && status !== 'spam' && status !== 'trash' ? [ { value: 'read', label: __( 'Mark as read', 'openforms' ) }, { value: 'unread', label: __( 'Mark as unread', 'openforms' ) }, { value: 'archive', label: __( 'Archive', 'openforms' ) }, { value: 'reject', label: __( 'Spam', 'openforms' ) } ] : [] ),
		...( status !== 'trash' ? [ { value: 'trash', label: __( 'Move to the bin', 'openforms' ) } ] : [] ),
		...( boot().modules?.after?.pdf ? [ { value: 'pdf', label: __( 'Download the PDFs (ZIP)', 'openforms' ) } ] : [] ),
	];
	// The server answers with a file: a form of its own, so that the page stays.
	const download = ( ids ) => {
		const { nonce, post: action } = boot().modules.after.pdf;
		const form = document.createElement( 'form' );
		Object.assign( form, { method: 'post', action } );
		Object.entries( { action: 'opf_pdf_zip', _wpnonce: nonce, ids: ids.join( ',' ) } ).forEach( ( [ name, value ] ) => form.append( Object.assign( document.createElement( 'input' ), { type: 'hidden', name, value } ) ) );
		document.body.append( form );
		form.submit();
		form.remove();
	};

	const remember = ( items ) => window.sessionStorage.setItem( 'openforms-list', JSON.stringify( { ids: items.map( ( i ) => Number( i.id ) ), back: window.location.href } ) );

	const active = [ filters.form_id, quarantine ? '' : filters.status, filters.from, filters.to, filters.payment ].filter( Boolean ).length;
	const views = (
		<div className="of-views" role="group" aria-label={ __( 'Which entries', 'openforms' ) }>
			<button type="button" aria-pressed={ ! quarantine && ! waiting && ! unfinished } onClick={ () => update( { view: '', status: '' } ) }>{ __( 'Inbox', 'openforms' ) }</button>
			<button type="button" aria-pressed={ quarantine } onClick={ () => update( { view: 'quarantine', status: '' } ) }>
				{ __( 'Quarantine', 'openforms' ) }
				{ waitingCount > 0 && <span className="of-count of-count--coral">{ waitingCount }</span> }
			</button>
			<button type="button" aria-pressed={ waiting } onClick={ () => update( { view: 'waiting', status: '' } ) }>{ __( 'Waiting list', 'openforms' ) }</button>
			<button type="button" aria-pressed={ unfinished } onClick={ () => update( { view: 'unfinished', status: '' } ) }>{ __( 'Unfinished', 'openforms' ) }</button>
		</div>
	);
	if ( unfinished ) {
		return (
			<Page title={ __( 'Entries', 'openforms' ) } intro={ __( 'What people began to write and did not send.', 'openforms' ) } wide>
				{ views }
				<Unfinished formId={ filters.form_id } forms={ formList } page={ page } onForm={ ( v ) => update( { form_id: v } ) } onPage={ ( p ) => update( { paged: String( p ) } ) } />
			</Page>
		);
	}
	return (
		<Page
			title={ __( 'Entries', 'openforms' ) }
			intro={ __( 'Everything people have sent, saved on this site.', 'openforms' ) }
			actions={ (
				<Fragment>
					{ answers && ( answers.available || [] ).some( ( a ) => a.type === 'repeater' ) ? (
						<Drop label={ __( 'Export CSV', 'openforms' ) } width={ 300 } button={ ( p ) => <Button icon="inbox" { ...p }>{ __( 'Export CSV', 'openforms' ) }</Button> }>
							{ () => (
								<ul className="of-ready">
									<li><a href={ exportUrl( 'csv', query ) }><b>{ __( 'One line for each entry', 'openforms' ) }</b><small>{ __( 'The rows of a group are together in one cell.', 'openforms' ) }</small></a></li>
									<li><a href={ exportUrl( 'csv', { ...query, rows: 'lines' } ) }><b>{ __( 'One line for each row of a group', 'openforms' ) }</b><small>{ __( 'For example one line for each participant, with the other answers repeated.', 'openforms' ) }</small></a></li>
								</ul>
							) }
						</Drop>
					) : <Button icon="inbox" href={ exportUrl( 'csv', query ) }>{ __( 'Export CSV', 'openforms' ) }</Button> }
					<Button href={ exportUrl( 'json', query ) }>{ __( 'Export JSON', 'openforms' ) }</Button>
				</Fragment>
			) }
			wide
		>
			{ views }
			{ quarantine && <p className="of-lead">{ __( 'These looked like spam, so no e-mail was sent for them. Nothing is thrown away: check them and say which is which. The filter learns from your answer.', 'openforms' ) }</p> }

			{ waiting && <p className="of-lead">{ __( 'People who wait for a place in one of your forms. Open an entry to give it one.', 'openforms' ) }</p> }

			<Section className="of-filters">
				<div className="of-filters__toggle">
					<Button small icon="settings" aria-expanded={ unfolded } onClick={ () => setUnfolded( ! unfolded ) }>
						{ active ? sprintf( __( 'Filters (%d)', 'openforms' ), active ) : __( 'Filters', 'openforms' ) }
					</Button>
				</div>
				<div className={ 'of-filters__more' + ( unfolded ? ' is-open' : '' ) }>
					<Select label={ __( 'Form', 'openforms' ) } value={ filters.form_id } onChange={ ( v ) => update( { form_id: v } ) } options={ [ { value: '', label: __( 'All forms', 'openforms' ) }, ...formList.map( ( f ) => ( { value: String( f.id ), label: f.title } ) ) ] } />
					{ ! quarantine && <Select label={ __( 'Status', 'openforms' ) } value={ filters.status } onChange={ ( v ) => update( { status: v } ) } options={ [ { value: '', label: __( 'All in the inbox', 'openforms' ) }, ...Object.entries( ENTRY_STATUS() ).filter( ( [ k ] ) => k !== 'quarantine' ).map( ( [ k, v ] ) => ( { value: k, label: v.label } ) ) ] } /> }
					{ ( filters.payment || Object.values( boot().modules?.payments?.providers || {} ).some( ( w ) => w.ready ) ) && <Select label={ __( 'Payment', 'openforms' ) } value={ filters.payment } onChange={ ( v ) => update( { payment: v } ) } options={ [ { value: '', label: __( 'All', 'openforms' ) }, ...PAY_STATES() ] } /> }
					<Field label={ __( 'From', 'openforms' ) }>{ ( p ) => <input { ...p } type="date" className="of-input" value={ filters.from } onChange={ ( e ) => update( { from: e.target.value } ) } /> }</Field>
					<Field label={ __( 'To', 'openforms' ) }>{ ( p ) => <input { ...p } type="date" className="of-input" value={ filters.to } onChange={ ( e ) => update( { to: e.target.value } ) } /> }</Field>
				</div>
				<Field label={ __( 'Search', 'openforms' ) }>{ ( p ) => <input { ...p } type="search" className="of-input" value={ search } onChange={ ( e ) => setSearch( e.target.value ) } /> }</Field>
			</Section>

			<Loaded state={ state }>
				{ ( data ) => {
					const items = data.items || [];
					const all = items.length > 0 && items.every( ( i ) => selected.includes( i.id ) );
					// Marked as busy, so that focus waits for the box instead of moving on.
					const held = { disabled: state.stale, 'aria-busy': state.stale || undefined };
					const toggle = ( id, on ) => setPicked( on ? [ ...selected, id ] : selected.filter( ( x ) => x !== id ) );
					if ( ! items.length ) {
						const filtered = filters.form_id || filters.status || filters.from || filters.to || filters.s || filters.payment;
						// Nothing in the inbox, but something was held back: say that, not "none yet".
						if ( ! ( filters.status || filters.from || filters.to || filters.s || filters.payment ) && ! quarantine && ! waiting && waitingCount > 0 ) {
							return (
								<Section>
									<Empty icon="shield" title={ sprintf( _n( '%d entry waits in quarantine', '%d entries wait in quarantine', waitingCount, 'openforms' ), waitingCount ) } action={ <Button kind="primary" onClick={ () => update( { view: 'quarantine', status: '' } ) }>{ __( 'Open the quarantine', 'openforms' ) }</Button> }>
										{ __( 'It looked like spam. Check it: nothing is thrown away.', 'openforms' ) }
									</Empty>
								</Section>
							);
						}
						return (
							<Section>
								<Empty icon={ quarantine ? 'shield' : 'inbox' } title={ filtered ? __( 'Nothing matches these filters', 'openforms' ) : quarantine || waiting ? __( 'Nothing is waiting', 'openforms' ) : __( 'No entries yet', 'openforms' ) } action={ filtered ? <Button onClick={ () => {
									setSearch( '' );
									update( { form_id: '', status: '', from: '', to: '', s: '', payment: '' } );
								} }>{ __( 'Clear the filters', 'openforms' ) }</Button> : null }>
									{ ! filtered && ! quarantine && ! waiting ? __( 'When someone sends one of your forms, it appears here.', 'openforms' ) : null }
								</Empty>
							</Section>
						);
					}
					const columns = [
						{ key: 'pick', label: __( 'Select', 'openforms' ), head: <input type="checkbox" { ...held } aria-label={ __( 'Select all', 'openforms' ) } checked={ all } onChange={ ( e ) => setPicked( e.target.checked ? items.map( ( i ) => i.id ) : [] ) } />, width: 40, render: ( i ) => <input type="checkbox" { ...held } aria-label={ sprintf( __( 'Select entry %d', 'openforms' ), i.id ) } checked={ selected.includes( i.id ) } onChange={ ( e ) => toggle( i.id, e.target.checked ) } /> },
						{ key: 'summary', label: __( 'Entry', 'openforms' ), render: ( i ) => (
							<div>
								<a className={ i.status === 'new' ? 'of-strong' : '' } href={ screen( 'openforms-entries', { entry: i.id } ) } onClick={ () => remember( items ) }>{ ( ! answerColumns( answers ).length && summary( i ) ) || sprintf( __( 'Entry %d', 'openforms' ), i.id ) }</a>
								{ quarantine && reasonsOf( i ).length > 0 && <ul className="of-reasons">{ reasonsOf( i ).map( ( r, n ) => <li key={ n }>{ r }</li> ) }</ul> }
							</div>
						) },
						...answerColumns( answers ),
						...( filters.form_id ? [] : [ { key: 'form', label: __( 'Form', 'openforms' ), render: ( i ) => i.form_title || formName( i.form_id ) } ] ),
						...( quarantine ? [] : [ { key: 'status', label: __( 'Status', 'openforms' ), render: ( i ) => <span className="of-row"><Badge tone={ ( ENTRY_STATUS()[ i.status ] || {} ).tone }>{ ( ENTRY_STATUS()[ i.status ] || { label: i.status } ).label }</Badge>{ i.waiting && <Badge tone="warn">{ __( 'On the waiting list', 'openforms' ) }</Badge> }</span> } ] ),
						...( items.some( ( i ) => i.payment ) ? [ { key: 'payment', label: __( 'Payment', 'openforms' ), render: ( i ) => i.payment && <span className="of-row"><span>{ i.payment.amount }</span><PayState payment={ i.payment } /></span> } ] : [] ),
						{ key: 'date', label: __( 'Sent', 'openforms' ), render: ( i ) => formatDate( i.created_at, true ) },
						...( quarantine ? [ { key: 'verdict', label: __( 'Verdict', 'openforms' ), render: ( i ) => (
							<div className="of-row of-verdict">
								<Button small kind="primary" icon="check" disabled={ busy || state.stale } aria-busy={ state.stale || undefined } onClick={ () => run( [ i.id ], 'release' ) }>{ __( 'Not spam', 'openforms' ) }<span className="screen-reader-text"> { sprintf( __( 'entry %d', 'openforms' ), i.id ) }</span></Button>
								<Button small disabled={ busy || state.stale } aria-busy={ state.stale || undefined } onClick={ () => run( [ i.id ], 'reject' ) }>{ __( 'Spam', 'openforms' ) }<span className="screen-reader-text"> { sprintf( __( 'entry %d', 'openforms' ), i.id ) }</span></Button>
							</div>
						) } ] : [] ),
					];
					return (
						<Section className="of-section--table">
							{ selected.length > 0 && (
								<div className="of-bulk">
									<p role="status">{ sprintf( _n( '%d selected', '%d selected', selected.length, 'openforms' ), selected.length ) }</p>
									<select className="of-input of-select" aria-label={ __( 'Action for the selected entries', 'openforms' ) } value={ chosen } disabled={ busy } onChange={ ( e ) => setChosen( e.target.value ) }>
										{ actions.map( ( a ) => <option key={ a.value } value={ a.value }>{ a.label }</option> ) }
									</select>
									<Button small kind="primary" busy={ busy } disabled={ ! chosen } onClick={ () => {
										if ( chosen === 'delete' || chosen === 'trash' ) {
											setError( '' );
											setConfirm( chosen );
										} else if ( chosen === 'pdf' ) {
											download( selected );
										} else {
											run( selected, chosen );
										}
									} }>{ __( 'Apply', 'openforms' ) }</Button>
								</div>
							) }
							{ answers && (
								<div className="of-row of-columns-bar">
									<Button small icon="settings" onClick={ () => setChoosing( true ) }>{ __( 'Columns', 'openforms' ) }</Button>
								</div>
							) }
							<Table className="of-cards of-cards--entries" columns={ columns } rows={ items } getKey={ ( i ) => i.id } />
							<Pager page={ page } total={ data.total } perPage={ PER_PAGE } onChange={ ( p ) => update( { paged: String( p ) } ) } />
							<p className="of-muted of-total">{ sprintf( _n( '%d entry', '%d entries', data.total, 'openforms' ), data.total ) }</p>
						</Section>
					);
				} }
			</Loaded>
			{ choosing && answers && <ChooseColumns formId={ filters.form_id } data={ answers } onSaved={ setAnswers } onClose={ () => setChoosing( false ) } /> }
			{ confirm && selected.length > 0 && (
				<Confirm title={ confirm === 'delete' ? __( 'Delete for good?', 'openforms' ) : __( 'Move to the bin?', 'openforms' ) } action={ confirm === 'delete' ? __( 'Delete', 'openforms' ) : __( 'Move to the bin', 'openforms' ) } busy={ busy } error={ error } onConfirm={ () => run( selected, confirm ) } onClose={ () => setConfirm( null ) }>
					<p>{ confirm === 'delete' ? sprintf( _n( '%d entry will be deleted. This cannot be undone.', '%d entries will be deleted. This cannot be undone.', selected.length, 'openforms' ), selected.length ) : sprintf( _n( '%d entry will move to the bin. You can put it back.', '%d entries will move to the bin. You can put them back.', selected.length, 'openforms' ), selected.length ) }</p>
				</Confirm>
			) }
		</Page>
	);
}
