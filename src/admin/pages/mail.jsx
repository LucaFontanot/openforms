import { h, Fragment, useState, __, _n, sprintf } from '../wp';
import { boot, post, screen } from '../api';
import { MailView } from './mail-view';
import { useLoad, errorText } from '../hooks';
import { Page, Section, Button, Badge, Empty, Table, Pager, Loaded, toast, formatDate } from '../ui';

const PER_PAGE = 20;

// The mailer marks two outcomes at the start of the error it records.
const UNSURE = '[may have been delivered] ';
const PARTLY = '[partly delivered] ';

export function MailStatus( { mail } ) {
	const map = {
		queued: [ 'info', __( 'Waiting to be sent', 'openforms' ) ],
		held: [ 'warn', __( 'Held until you release the entry', 'openforms' ) ],
		sending: [ 'info', __( 'Being sent', 'openforms' ) ],
		sent: [ 'ok', __( 'Accepted by the site', 'openforms' ) ],
		failed: [ 'fail', __( 'Failed', 'openforms' ) ],
	};
	const unsure = mail.status === 'failed' && String( mail.last_error || '' ).startsWith( UNSURE );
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
	return <p className={ soft ? 'of-mailerror is-warn' : 'of-mailerror' } dir="auto">{ text.replace( UNSURE, '' ).replace( PARTLY, '' ) }</p>;
}

const KINDS = () => ( { notification: __( 'Notification', 'openforms' ), copy: __( 'Copy to the sender', 'openforms' ), digest: __( 'Quarantine summary', 'openforms' ), test: __( 'Test', 'openforms' ), custom: __( 'Sent by code', 'openforms' ) } );

export function MailLog() {
	const [ page, setPage ] = useState( 1 );
	const [ busy, setBusy ] = useState( 0 );
	const [ reading, setReading ] = useState( null );
	const state = useLoad( '/mail', { page, per_page: PER_PAGE } );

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
		<Page title={ __( 'Mail log', 'openforms' ) } intro={ __( 'Every e-mail OpenForms sends. “Accepted” means your site took it over for delivery; it cannot know whether it reached the inbox.', 'openforms' ) } wide>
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
							) : <Empty icon="mail" title={ __( 'No e-mails yet', 'openforms' ) }>{ __( 'They appear here as soon as a form sends one.', 'openforms' ) }</Empty> }
						</Section>
					);
				} }
			</Loaded>
		</Page>
	);
}
