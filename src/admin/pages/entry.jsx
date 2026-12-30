import { h, Fragment, useState, useEffect, useRef, __, sprintf, _x } from '../wp';
import { Runs } from './entry-runs';
import { boot, post, patch, screen } from '../api';
import { useLoad, errorText, useLeaveWarning } from '../hooks';
import { Page, Section, Button, Badge, Loaded, Confirm, Notice, Area, Empty, toast, formatDate } from '../ui';
import { ENTRY_STATUS, asText, reasonsOf } from './entry-bits';
import { MailStatus, MailNote } from './mail';
import { languageName } from '../editor/languages';
import { EditAnswers } from './entry-edit';
import { MailView } from './mail-view';

function Value( { field } ) {
	const [ shown, setShown ] = useState( false );
	const text = field.text || asText( field.value );
	if ( ! text ) {
		return <span className="of-muted">{ __( 'No answer', 'openforms' ) }</span>;
	}
	// A password is stored as bullets: there is nothing to show.
	if ( field.type === 'password' ) {
		return <span aria-label={ __( 'Hidden', 'openforms' ) }>••••••</span>;
	}
	if ( field.sensitive && ! shown ) {
		return (
			<span className="of-row">
				<span aria-label={ __( 'Hidden', 'openforms' ) }>••••••</span>
				<Button small onClick={ () => setShown( true ) }>{ __( 'Show', 'openforms' ) }<span className="screen-reader-text"> { field.label }</span></Button>
			</span>
		);
	}
	return (
		<span className="of-answer" dir="auto">
			{ field.type === 'email' ? <a href={ 'mailto:' + text }>{ text }</a> : text }
			{ field.sensitive && <Button small kind="ghost" onClick={ () => setShown( false ) }>{ __( 'Hide', 'openforms' ) }<span className="screen-reader-text"> { field.label }</span></Button> }
		</span>
	);
}

// What the plugin itself writes in the history, in words.
const eventText = ( note ) => ( note.kind === 'event' && { quarantined: __( 'Put in quarantine', 'openforms' ), released: __( 'Marked as not spam', 'openforms' ), edited: __( 'Answers changed', 'openforms' ), learned: __( 'The spam filter learned from this entry', 'openforms' ) }[ note.text ] ) || note.text;

const list = () => {
	try {
		return JSON.parse( window.sessionStorage.getItem( 'openforms-list' ) ) || { ids: [] };
	} catch ( e ) {
		return { ids: [] };
	}
};

export function Entry( { id } ) {
	const state = useLoad( `/entries/${ id }` );
	const [ note, setNote ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ confirm, setConfirm ] = useState( false );
	const [ editing, setEditing ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ reading, setReading ] = useState( null );
	useLeaveWarning( !! note.trim() );
	const around = list();
	const at = around.ids.indexOf( id );
	const back = around.back || screen( 'openforms-entries' );

	// Opening a new entry marks it as read: only on opening, or "unread" would not last.
	const opened = useRef( false );
	useEffect( () => {
		if ( ! state.data || opened.current ) {
			return;
		}
		opened.current = true;
		if ( state.data.status === 'new' ) {
			patch( `/entries/${ id }`, { status: 'read' } ).then( () => state.reload(), () => {} );
		}
	}, [ !! state.data ] );

	const resend = async ( mailId ) => {
		try {
			await post( `/mail/${ mailId }/resend` );
			toast( __( 'Queued to be sent again', 'openforms' ) );
			await state.reload();
		} catch ( e ) {
			toast( errorText( e ), 'error' );
		}
	};
	const run = async ( action, message ) => {
		setBusy( true );
		try {
			const result = await post( '/entries/bulk', { ids: [ id ], action } );
			if ( result && result.done === 0 ) {
				toast( __( 'Nothing changed: this entry was already dealt with, perhaps in another tab.', 'openforms' ), 'error' );
				setConfirm( false );
				await state.reload();
				return;
			}
			toast( message );
			if ( action === 'delete' || action === 'unread' ) {
				window.location.assign( back );
				return;
			}
			setConfirm( false );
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

	const addNote = async ( e ) => {
		e.preventDefault();
		if ( ! note.trim() ) {
			return;
		}
		setBusy( true );
		try {
			const sent = note;
			await post( `/entries/${ id }/notes`, { text: sent } );
			// What was typed meanwhile stays in the box.
			setNote( ( now ) => ( now === sent ? '' : now ) );
			toast( __( 'Note added', 'openforms' ) );
			await state.reload();
		} catch ( err ) {
			toast( errorText( err ), 'error' );
		} finally {
			setBusy( false );
		}
	};

	const step = ( to, label, icon, cls ) => (
		<Button small icon={ icon } className={ cls } disabled={ to === undefined } href={ to === undefined ? undefined : screen( 'openforms-entries', { entry: to } ) } aria-label={ label } title={ label } />
	);

	return (
		<Loaded state={ state }>
			{ ( entry ) => {
				const status = ENTRY_STATUS()[ entry.status ] || { label: entry.status };
				const reasons = reasonsOf( entry );
				const notes = entry.notes || [];
				const mail = entry.mail || [];
				const waiting = entry.status === 'quarantine';
				return (
					<Page
						title={ sprintf( __( 'Entry %d', 'openforms' ), entry.id ) }
						intro={ [ entry.form_title, formatDate( entry.created_at, true ) ].filter( Boolean ).join( ' · ' ) }
						actions={ (
							<Fragment>
								<Button small icon="back" className="of-flip-icon" href={ back }>{ __( 'All entries', 'openforms' ) }</Button>
								{ at !== -1 && step( around.ids[ at - 1 ], __( 'Previous entry', 'openforms' ), 'chevron', 'of-prev' ) }
								{ at !== -1 && step( around.ids[ at + 1 ], __( 'Next entry', 'openforms' ), 'chevron', 'of-next' ) }
							</Fragment>
						) }
					>
						{ waiting && (
							<Notice tone="warn" action={ (
								<div className="of-row">
									<Button kind="primary" icon="check" busy={ busy } onClick={ () => run( 'release', __( 'Marked as not spam. Its e-mails are being sent.', 'openforms' ) ) }>{ __( 'Not spam', 'openforms' ) }</Button>
									<Button disabled={ busy } onClick={ () => run( 'reject', __( 'Marked as spam', 'openforms' ) ) }>{ __( 'Spam', 'openforms' ) }</Button>
								</div>
							) }>
								{ reasons.length ? (
									<Fragment>
										<strong>{ __( 'This entry is in quarantine because:', 'openforms' ) }</strong>
										<ul className="of-reasons">{ reasons.map( ( r, i ) => <li key={ i }>{ r }</li> ) }</ul>
									</Fragment>
								) : <strong>{ __( 'This entry is in quarantine. No reason was recorded.', 'openforms' ) }</strong> }
							</Notice>
						) }
						<div className="of-entry">
							<div>
								<Section title={ __( 'Answers', 'openforms' ) } actions={ (
									<Fragment>
										<Badge tone={ status.tone }>{ status.label }</Badge>
										{ ! editing && <Button small onClick={ () => setEditing( true ) }>{ __( 'Edit answers', 'openforms' ) }</Button> }
									</Fragment>
								) }>
									{ editing ? <EditAnswers entry={ entry } onDone={ ( saved ) => {
										setEditing( false );
										if ( saved ) {
											state.reload();
										}
									} } /> : ! ( entry.fields || [] ).length ? <p className="of-muted">{ __( 'No field was filled in.', 'openforms' ) }</p> : <dl className="of-answers">
										{ ( entry.fields || [] ).map( ( f ) => (
											<div key={ f.key }>
												<dt>{ f.label || f.key }</dt>
												<dd><Value field={ f } /></dd>
											</div>
										) ) }
									</dl> }
								</Section>
								<div className="of-row of-entry__actions">
									{ entry.status === 'read' && <Button small disabled={ busy } onClick={ () => run( 'unread', __( 'Marked as unread', 'openforms' ) ) }>{ __( 'Mark as unread', 'openforms' ) }</Button> }
									{ ( entry.status === 'read' || entry.status === 'new' ) && <Button small disabled={ busy } onClick={ () => run( 'archive', __( 'Archived', 'openforms' ) ) }>{ __( 'Archive', 'openforms' ) }</Button> }
									{ entry.status === 'spam' && <Button small kind="primary" disabled={ busy } onClick={ () => run( 'release', __( 'Marked as not spam', 'openforms' ) ) }>{ __( 'Not spam', 'openforms' ) }</Button> }
									{ ( entry.status === 'read' || entry.status === 'archived' ) && <Button small disabled={ busy } onClick={ () => run( 'reject', __( 'Marked as spam', 'openforms' ) ) }>{ __( 'Spam', 'openforms' ) }</Button> }
									{ entry.status === 'trash' ? (
										<Fragment>
											<Button small onClick={ () => run( 'restore', __( 'Put back', 'openforms' ) ) }>{ __( 'Put back', 'openforms' ) }</Button>
											<Button small kind="danger" onClick={ () => {
												setError( '' );
												setConfirm( true );
											} }>{ __( 'Delete for good', 'openforms' ) }</Button>
										</Fragment>
									) : <Button small kind="ghost" icon="trash" disabled={ busy } onClick={ () => run( 'trash', __( 'Moved to the bin', 'openforms' ) ) }>{ __( 'Move to the bin', 'openforms' ) }</Button> }
								</div>
							</div>
							<div>
								<Section title={ __( 'Notes and history', 'openforms' ) }>
									<form onSubmit={ addNote } className="of-stack">
										<Area label={ __( 'Add a note', 'openforms' ) } help={ __( 'Only people who can see entries read it.', 'openforms' ) } value={ note } onChange={ setNote } />
										<div><Button small type="submit" onClick={ addNote } disabled={ ! note.trim() } busy={ busy }>{ __( 'Save note', 'openforms' ) }</Button></div>
									</form>
									<ol className="of-history">
										{ notes.map( ( n, i ) => (
											<li key={ n.id || i } className={ n.kind === 'note' ? 'is-note' : '' }>
												<p dir="auto">{ eventText( n ) }</p>
												<small>{ [ n.user_name || n.user, formatDate( n.created_at, true ) ].filter( Boolean ).join( ' · ' ) }</small>
											</li>
										) ) }
										<li>
											<p>{ __( 'Received', 'openforms' ) }</p>
											<small>{ formatDate( entry.created_at, true ) }</small>
										</li>
									</ol>
								</Section>
								<Section title={ __( 'E-mails about this entry', 'openforms' ) }>
									{ mail.length ? (
										<ul className="of-maillist">
											{ mail.map( ( m ) => (
												<li key={ m.id }>
													<p dir="auto">{ m.subject }</p>
													<small>{ m.recipient }</small>
													<MailStatus mail={ m } />
													<MailNote mail={ m } />
													{ boot().can.manage_settings && ( m.status === 'sent' || m.status === 'failed' ) && !! m.recipient && <Button small onClick={ () => resend( m.id ) }>{ __( 'Send again', 'openforms' ) }<span className="screen-reader-text">: { m.subject }, { m.recipient }</span></Button> }
													{ boot().can.manage_settings && <Button small onClick={ () => setReading( m ) }>{ _x( 'Read', 'button that opens an e-mail', 'openforms' ) }<span className="screen-reader-text">: { m.subject }, { m.recipient }</span></Button> }
												</li>
											) ) }
										</ul>
									) : <p className="of-muted">{ waiting ? __( 'None yet: e-mails wait until you say it is not spam.', 'openforms' ) : __( 'No e-mail for this entry.', 'openforms' ) }</p> }
								</Section>
								<Runs id={ entry.id } />
								<Section title={ __( 'Details', 'openforms' ) }>
									<dl className="of-details">
										{ entry.source_url && <Fragment><dt>{ __( 'Sent from', 'openforms' ) }</dt><dd dir="ltr">{ /^https?:\/\//.test( entry.source_url ) ? <a href={ entry.source_url } rel="noreferrer">{ entry.source_url }</a> : entry.source_url }</dd></Fragment> }
										{ entry.lang && <Fragment><dt>{ __( 'Language', 'openforms' ) }</dt><dd>{ languageName( entry.lang ) }</dd></Fragment> }
										{ !! Number( entry.version ) && <Fragment><dt>{ __( 'Form version', 'openforms' ) }</dt><dd>{ entry.version }</dd></Fragment> }
										{ entry.ip && <Fragment><dt>{ __( 'IP address', 'openforms' ) }</dt><dd dir="ltr">{ entry.ip }</dd></Fragment> }
										{ ! waiting && reasons.length > 0 && <Fragment><dt>{ __( 'Spam signals', 'openforms' ) }</dt><dd>{ reasons.join( ' ' ) }</dd></Fragment> }
									</dl>
								</Section>
							</div>
						</div>
						{ reading && <MailView mail={ reading } onClose={ () => setReading( null ) } /> }
						{ confirm && (
							<Confirm title={ __( 'Delete for good?', 'openforms' ) } action={ __( 'Delete', 'openforms' ) } busy={ busy } error={ error } onConfirm={ () => run( 'delete', __( 'Deleted for good', 'openforms' ) ) } onClose={ () => setConfirm( false ) }>
								<p>{ __( 'This entry, its notes and its e-mails will be deleted. This cannot be undone.', 'openforms' ) }</p>
							</Confirm>
						) }
					</Page>
				);
			} }
		</Loaded>
	);
}
