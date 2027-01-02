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
		queued: [ 'info', __( 'Waiting to be sent', 'liberonda-forms' ) ],
		held: [ 'warn', __( 'Held until you release the entry', 'liberonda-forms' ) ],
		sending: [ 'info', __( 'Being sent', 'liberonda-forms' ) ],
		sent: [ 'ok', _x( 'Sent', 'status of an e-mail', 'liberonda-forms' ) ],
		failed: [ 'fail', __( 'Failed', 'liberonda-forms' ) ],
	};
	const unsure = mail.status === 'failed' && String( mail.last_error || '' ).startsWith( UNSURE );
	// One that waits for its hour is not late.
	const later = mail.status === 'queued' && mail.next_at && ! mail.attempts && new Date( mail.next_at.replace( ' ', 'T' ) + 'Z' ) - Date.now() > 60000;
	if ( later ) {
		return <Badge tone="info">{ sprintf( __( 'Leaves %s', 'liberonda-forms' ), formatDate( mail.next_at, true ) ) }</Badge>;
	}
	const [ tone, label ] = unsure ? [ 'warn', __( 'May have been delivered', 'liberonda-forms' ) ] : map[ mail.status ] || [ 'neutral', mail.status ];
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
	const look = soft ? 'lbf-a-mailerror is-warn' : 'lbf-a-mailerror';
	// What to do first, the words of the server after it.
	return mail.explain ? (
		<div className={ look }>
			<p>{ mail.explain }</p>
			<small dir="auto">{ plain }</small>
		</div>
	) : <p className={ look } dir="auto">{ plain }</p>;
}

const KINDS = () => ( { notification: __( 'Notification', 'liberonda-forms' ), copy: __( 'Copy to the sender', 'liberonda-forms' ), confirm: __( 'Address confirmation', 'liberonda-forms' ), digest: __( 'Quarantine summary', 'liberonda-forms' ), test: __( 'Test', 'liberonda-forms' ), custom: __( 'Sent by code', 'liberonda-forms' ), download: __( 'Download', 'liberonda-forms' ), account: __( 'Account', 'liberonda-forms' ), approved: __( 'Approved', 'liberonda-forms' ), rejected: __( 'Refused', 'liberonda-forms' ), draft: __( 'Link to continue', 'liberonda-forms' ), reminder: __( 'Reminder', 'liberonda-forms' ) } );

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
			toast( __( 'Queued to be sent again', 'liberonda-forms' ) );
			await state.reload();
		} catch ( e ) {
			toast( errorText( e ), 'error' );
		} finally {
			setBusy( 0 );
		}
	};

	const columns = [
		{ key: 'subject', label: __( 'Subject', 'liberonda-forms' ), render: ( m ) => <button type="button" className="lbf-a-link lbf-a-subject" dir="auto" onClick={ () => setReading( m ) }>{ m.subject || __( '(no subject)', 'liberonda-forms' ) }<span className="screen-reader-text">, { m.recipient }</span></button> },
		{ key: 'recipient', label: __( 'To', 'liberonda-forms' ), render: ( m ) => ( m.recipient ? <span className="lbf-a-address">{ m.recipient }</span> : <span className="lbf-a-muted">{ __( 'No recipient', 'liberonda-forms' ) }</span> ) },
		{ key: 'kind', label: __( 'Kind', 'liberonda-forms' ), render: ( m ) => KINDS()[ m.kind ] || m.kind },
		{ key: 'status', label: __( 'Status', 'liberonda-forms' ), render: ( m ) => (
			<div>
				<MailStatus mail={ m } />
				<MailNote mail={ m } />
			</div>
		) },
		{ key: 'date', label: __( 'Date', 'liberonda-forms' ), render: ( m ) => formatDate( m.sent_at || m.created_at, true ) },
		{ key: 'do', label: __( 'Actions', 'liberonda-forms' ), head: <span className="screen-reader-text">{ __( 'Actions', 'liberonda-forms' ) }</span>, render: ( m ) => (
			<div className="lbf-a-row">
				{ Number( m.entry_id ) > 0 && boot().can.read_entries && <a href={ screen( 'liberonda-forms-entries', { entry: m.entry_id } ) }>{ __( 'Entry', 'liberonda-forms' ) }<span className="screen-reader-text"> { m.entry_id }</span></a> }
				{ ( m.status === 'sent' || m.status === 'failed' ) && !! m.recipient && <Button small busy={ busy === m.id } onClick={ () => resend( m.id ) }>{ __( 'Send again', 'liberonda-forms' ) }<span className="screen-reader-text"> { m.recipient }</span></Button> }
			</div>
		) },
	];

	return (
		<Page title={ __( 'Mail log', 'liberonda-forms' ) } intro={ __( 'Every e-mail Liberonda Forms sends. Open one to read it and to see what happened to it.', 'liberonda-forms' ) } wide>
			<div className="lbf-a-mailfilter" role="search" aria-label={ __( 'Find e-mails', 'liberonda-forms' ) }>
				<Text label={ __( 'Search', 'liberonda-forms' ) } type="search" placeholder={ __( 'Address or subject', 'liberonda-forms' ) } value={ typed } onChange={ setTyped } />
				<Select label={ __( 'Status', 'liberonda-forms' ) } value={ filter.status } onChange={ choose( 'status' ) } options={ [ { value: '', label: __( 'Every status', 'liberonda-forms' ) }, { value: 'sent', label: _x( 'Sent', 'status of an e-mail', 'liberonda-forms' ) }, { value: 'failed', label: __( 'Failed', 'liberonda-forms' ) }, { value: 'queued', label: __( 'Waiting', 'liberonda-forms' ) }, { value: 'held', label: __( 'Held', 'liberonda-forms' ) } ] } />
				<Select label={ __( 'Kind', 'liberonda-forms' ) } value={ filter.kind } onChange={ choose( 'kind' ) } options={ [ { value: '', label: __( 'Every kind', 'liberonda-forms' ) }, ...Object.entries( KINDS() ).map( ( [ value, label ] ) => ( { value, label } ) ) ] } />
				{ formList( forms.data ).length > 0 && <Select label={ __( 'Form', 'liberonda-forms' ) } value={ filter.form } onChange={ choose( 'form' ) } options={ [ { value: '', label: __( 'Every form', 'liberonda-forms' ) }, ...formList( forms.data ).map( ( f ) => ( { value: f.id, label: f.title || sprintf( __( 'Form %d', 'liberonda-forms' ), f.id ) } ) ) ] } /> }
			</div>
			<Loaded state={ state }>
				{ ( data ) => {
					const items = Array.isArray( data ) ? data : data.items || [];
					const total = data.total ?? items.length;
					return (
						<Section className="lbf-a-section--table">
							{ reading && <MailView mail={ reading } onClose={ () => setReading( null ) } /> }
							{ items.length ? (
								<Fragment>
									<Table className="lbf-a-cards lbf-a-cards--mail" columns={ columns } rows={ items } getKey={ ( m ) => m.id } />
									<Pager page={ page } total={ total } perPage={ PER_PAGE } onChange={ setPage } />
								</Fragment>
							) : filtered ? <Empty icon="search" title={ __( 'No e-mail matches', 'liberonda-forms' ) } action={ <Button onClick={ clear }>{ __( 'Show all', 'liberonda-forms' ) }</Button> } /> : <Empty icon="mail" title={ __( 'No e-mails yet', 'liberonda-forms' ) }>{ __( 'They appear here as soon as a form sends one.', 'liberonda-forms' ) }</Empty> }
						</Section>
					);
				} }
			</Loaded>
		</Page>
	);
}
