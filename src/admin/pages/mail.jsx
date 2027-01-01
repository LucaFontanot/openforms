import { h, Fragment, useState, useEffect, __, _n, _x, sprintf } from '../wp';
import { boot, post, screen } from '../api';
import { MailView } from './mail-view';
import { useLoad, errorText } from '../hooks';
import { Page, Section, Button, Badge, Empty, Table, Pager, Loaded, Select, Text, toast, formatDate } from '../ui';

const PER_PAGE = 20;

// The mailer marks two outcomes at the start of the error it records.
const UNSURE = '[may have been delivered] ';
const PARTLY = '[partly delivered] ';

export function MailStatus( { mail } ) {
	const map = {
		queued: [ 'info', __( 'Waiting to be sent', 'openforms' ) ],
		held: [ 'warn', __( 'Held until you release the entry', 'openforms' ) ],
		sending: [ 'info', __( 'Being sent', 'openforms' ) ],
		sent: [ 'ok', _x( 'Sent', 'status of an e-mail', 'openforms' ) ],
		failed: [ 'fail', __( 'Failed', 'openforms' ) ],
	};
	const unsure = mail.status === 'failed' && String( mail.last_error || '' ).startsWith( UNSURE );
	// One that waits for its hour is not late.
	const later = mail.status === 'queued' && mail.next_at && ! mail.attempts && new Date( mail.next_at.replace( ' ', 'T' ) + 'Z' ) - Date.now() > 60000;
	if ( later ) {
		return <Badge tone="info">{ sprintf( __( 'Leaves %s', 'openforms' ), formatDate( mail.next_at, true ) ) }</Badge>;
	}
	const [ tone, label ] = unsure ? [ 'warn', __( 'May have been delivered', 'openforms' ) ] : map[ mail.status ] || [ 'neutral', mail.status ];
	return <Badge tone={ tone }>{ label }</Badge>;
}

/** What was recorded about the sending: a sent mail with a note is a warning, not a failure. */
export function MailNote( { mail } ) {
	const text = String( mail.last_error || '' );
	if ( ! text ) {
		return null;
	}
	const soft = mail.status === 'sent' || text.startsWith( UNSURE );
	const plain = text.replace( UNSURE, '' ).replace( PARTLY, '' );
	const look = soft ? 'of-mailerror is-warn' : 'of-mailerror';
	// What to do first, the words of the server after it.
	return mail.explain ? (
		<div className={ look }>
			<p>{ mail.explain }</p>
			<small dir="auto">{ plain }</small>
		</div>
	) : <p className={ look } dir="auto">{ plain }</p>;
}

const KINDS = () => ( { notification: __( 'Notification', 'openforms' ), copy: __( 'Copy to the sender', 'openforms' ), confirm: __( 'Address confirmation', 'openforms' ), digest: __( 'Quarantine summary', 'openforms' ), test: __( 'Test', 'openforms' ), custom: __( 'Sent by code', 'openforms' ), download: __( 'Download', 'openforms' ), account: __( 'Account', 'openforms' ), approved: __( 'Approved', 'openforms' ), rejected: __( 'Refused', 'openforms' ), draft: __( 'Link to continue', 'openforms' ), reminder: __( 'Reminder', 'openforms' ) } );

const formList = ( data ) => ( Array.isArray( data ) ? data : ( data || {} ).items || [] );

export function MailLog() {
	const [ page, setPage ] = useState( 1 );
	const [ busy, setBusy ] = useState( 0 );
	const [ reading, setReading ] = useState( null );
	const [ filter, setFilter ] = useState( { status: '', kind: '', form: '' } );
	const [ typed, setTyped ] = useState( '' );
	const [ search, setSearch ] = useState( '' );
	const wanted = Object.fromEntries( Object.entries( { ...filter, search } ).filter( ( [ , v ] ) => v ) );
	const filtered = Object.keys( wanted ).length > 0;
	const state = useLoad( '/mail', { page, per_page: PER_PAGE, ...wanted } );
	// Whoever may not read entries has no list of forms to choose from.
	const forms = useLoad( '/forms/names' );
	useEffect( () => {
		const wait = window.setTimeout( () => {
			if ( typed.trim() !== search ) {
				setSearch( typed.trim() );
				setPage( 1 );
			}
		}, 300 );
		return () => window.clearTimeout( wait );
	}, [ typed ] );
	const choose = ( key ) => ( value ) => {
		setFilter( ( f ) => ( { ...f, [ key ]: value } ) );
		setPage( 1 );
	};
	const clear = () => {
		setFilter( { status: '', kind: '', form: '' } );
		setTyped( '' );
		setSearch( '' );
		setPage( 1 );
	};

	const resend = async ( id ) => {
		setBusy( id );
		try {
			await post( `/mail/${ id }/resend` );
			toast( __( 'Queued to be sent again', 'openforms' ) );
			await state.reload();
		} catch ( e ) {
			toast( errorText( e ), 'error' );
		} finally {
			setBusy( 0 );
		}
	};

	const columns = [
		{ key: 'subject', label: __( 'Subject', 'openforms' ), render: ( m ) => <button type="button" className="of-link of-subject" dir="auto" onClick={ () => setReading( m ) }>{ m.subject || __( '(no subject)', 'openforms' ) }<span className="screen-reader-text">, { m.recipient }</span></button> },
		{ key: 'recipient', label: __( 'To', 'openforms' ), render: ( m ) => ( m.recipient ? <span className="of-address">{ m.recipient }</span> : <span className="of-muted">{ __( 'No recipient', 'openforms' ) }</span> ) },
		{ key: 'kind', label: __( 'Kind', 'openforms' ), render: ( m ) => KINDS()[ m.kind ] || m.kind },
		{ key: 'status', label: __( 'Status', 'openforms' ), render: ( m ) => (
			<div>
				<MailStatus mail={ m } />
				<MailNote mail={ m } />
			</div>
		) },
		{ key: 'date', label: __( 'Date', 'openforms' ), render: ( m ) => formatDate( m.sent_at || m.created_at, true ) },
		{ key: 'do', label: __( 'Actions', 'openforms' ), head: <span className="screen-reader-text">{ __( 'Actions', 'openforms' ) }</span>, render: ( m ) => (
			<div className="of-row">
				{ Number( m.entry_id ) > 0 && boot().can.read_entries && <a href={ screen( 'openforms-entries', { entry: m.entry_id } ) }>{ __( 'Entry', 'openforms' ) }<span className="screen-reader-text"> { m.entry_id }</span></a> }
				{ ( m.status === 'sent' || m.status === 'failed' ) && !! m.recipient && <Button small busy={ busy === m.id } onClick={ () => resend( m.id ) }>{ __( 'Send again', 'openforms' ) }<span className="screen-reader-text"> { m.recipient }</span></Button> }
			</div>
		) },
	];

	return (
		<Page title={ __( 'Mail log', 'openforms' ) } intro={ __( 'Every e-mail OpenForms sends. Open one to read it and to see what happened to it.', 'openforms' ) } wide>
			<div className="of-mailfilter" role="search" aria-label={ __( 'Find e-mails', 'openforms' ) }>
				<Text label={ __( 'Search', 'openforms' ) } type="search" placeholder={ __( 'Address or subject', 'openforms' ) } value={ typed } onChange={ setTyped } />
				<Select label={ __( 'Status', 'openforms' ) } value={ filter.status } onChange={ choose( 'status' ) } options={ [ { value: '', label: __( 'Every status', 'openforms' ) }, { value: 'sent', label: _x( 'Sent', 'status of an e-mail', 'openforms' ) }, { value: 'failed', label: __( 'Failed', 'openforms' ) }, { value: 'queued', label: __( 'Waiting', 'openforms' ) }, { value: 'held', label: __( 'Held', 'openforms' ) } ] } />
				<Select label={ __( 'Kind', 'openforms' ) } value={ filter.kind } onChange={ choose( 'kind' ) } options={ [ { value: '', label: __( 'Every kind', 'openforms' ) }, ...Object.entries( KINDS() ).map( ( [ value, label ] ) => ( { value, label } ) ) ] } />
				{ formList( forms.data ).length > 0 && <Select label={ __( 'Form', 'openforms' ) } value={ filter.form } onChange={ choose( 'form' ) } options={ [ { value: '', label: __( 'Every form', 'openforms' ) }, ...formList( forms.data ).map( ( f ) => ( { value: f.id, label: f.title || sprintf( __( 'Form %d', 'openforms' ), f.id ) } ) ) ] } /> }
			</div>
			<Loaded state={ state }>
				{ ( data ) => {
					const items = Array.isArray( data ) ? data : data.items || [];
					const total = data.total ?? items.length;
					return (
						<Section className="of-section--table">
							{ reading && <MailView mail={ reading } onClose={ () => setReading( null ) } /> }
							{ items.length ? (
								<Fragment>
									<Table className="of-cards of-cards--mail" columns={ columns } rows={ items } getKey={ ( m ) => m.id } />
									<Pager page={ page } total={ total } perPage={ PER_PAGE } onChange={ setPage } />
								</Fragment>
							) : filtered ? <Empty icon="search" title={ __( 'No e-mail matches', 'openforms' ) } action={ <Button onClick={ clear }>{ __( 'Show all', 'openforms' ) }</Button> } /> : <Empty icon="mail" title={ __( 'No e-mails yet', 'openforms' ) }>{ __( 'They appear here as soon as a form sends one.', 'openforms' ) }</Empty> }
						</Section>
					);
				} }
			</Loaded>
		</Page>
	);
}
