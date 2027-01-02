import { h, Fragment, useState, useEffect, useRef, __, sprintf, _x } from '../wp';
import { Runs } from './entry-runs';
import { boot, post, patch, screen } from '../api';
import { useLoad, errorText, useLeaveWarning } from '../hooks';
import { Section, Button, Loaded, Confirm, Notice, Area, Empty, toast, formatDate } from '../ui';
import { ENTRY_STATUS, person, reasonsOf } from './entry-bits';
import { MailStatus, MailNote } from './mail';
import { languageName } from '../editor/languages';
import { EditAnswers } from './entry-edit';
import { Answers } from './entry-answers';
import { MailView } from './mail-view';
import { EntryAfter } from './entry-after';
import { EntryPlace } from './entry-place';
import { EntryPayment } from './entry-payment';

// What the plugin itself writes in the history, in words.
const eventText = ( note ) => ( note.kind === 'event' && { quarantined: __( 'Put in quarantine', 'liberonda-forms' ), released: __( 'Marked as not spam', 'liberonda-forms' ), edited: __( 'Answers changed', 'liberonda-forms' ), learned: __( 'The spam filter learned from this entry', 'liberonda-forms' ), approved: __( 'Approved', 'liberonda-forms' ), rejected: __( 'Refused', 'liberonda-forms' ) }[ note.text ] ) || note.text;

const list = () => {
	try {
		return JSON.parse( window.sessionStorage.getItem( 'liberonda_forms_list' ) ) || { ids: [] };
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
	const back = around.back || screen( 'liberonda-forms-entries' );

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
			toast( __( 'Queued to be sent again', 'liberonda-forms' ) );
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
				toast( __( 'Nothing changed: this entry was already dealt with, perhaps in another tab.', 'liberonda-forms' ), 'error' );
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
			toast( __( 'Note added', 'liberonda-forms' ) );
			await state.reload();
		} catch ( err ) {
			toast( errorText( err ), 'error' );
		} finally {
			setBusy( false );
		}
	};

	const step = ( to, label, icon, cls ) => (
		<Button small icon={ icon } className={ cls } disabled={ to === undefined } href={ to === undefined ? undefined : screen( 'liberonda-forms-entries', { entry: to } ) } aria-label={ label } title={ label } />
	);

	return (
		<Loaded state={ state }>
			{ ( entry ) => {
				const status = ENTRY_STATUS()[ entry.status ] || { label: entry.status };
				const reasons = reasonsOf( entry );
				const notes = entry.notes || [];
				const mail = entry.mail || [];
				const waiting = entry.status === 'quarantine';
				const who = person( entry );
				const number = sprintf( __( 'Entry %d', 'liberonda-forms' ), entry.id );
				return (
					<div className="lbf-a-page">
						<nav className="lbf-a-entry__top" aria-label={ __( 'Entries', 'liberonda-forms' ) }>
							<Button small kind="ghost" icon="back" className="lbf-a-flip-icon" href={ back }>{ __( 'All entries', 'liberonda-forms' ) }</Button>
							{ at !== -1 && (
								<span className="lbf-a-row">
									{ step( around.ids[ at - 1 ], __( 'Previous entry', 'liberonda-forms' ), 'chevron', 'lbf-a-prev' ) }
									{ step( around.ids[ at + 1 ], __( 'Next entry', 'liberonda-forms' ), 'chevron', 'lbf-a-next' ) }
								</span>
							) }
						</nav>
						<div className="lbf-a-entry__head">
							{ who.initials && <span className="lbf-a-entry__face" aria-hidden="true">{ who.initials }</span> }
							<div>
								<h1 dir="auto">{ who.name || number }</h1>
								<p className="lbf-a-entry__about">
									<span className={ `lbf-a-state lbf-a-state--${ status.tone || 'neutral' }` }><span className="screen-reader-text">{ __( 'Status:', 'liberonda-forms' ) } </span>{ status.label }</span>
									{ entry.form_title && <a href={ screen( 'liberonda-forms-entries', { form_id: entry.form_id } ) }>{ entry.form_title }</a> }
									<span>{ formatDate( entry.created_at, true ) }</span>
									{ who.name && <span>{ number }</span> }
								</p>
							</div>
							<div className="lbf-a-entry__actions">
								{ who.email && <Button kind={ [ 'quarantine', 'spam', 'trash' ].includes( entry.status ) ? 'secondary' : 'primary' } icon="mail" href={ `mailto:${ encodeURIComponent( who.email ).replace( '%40', '@' ) }?subject=${ encodeURIComponent( sprintf( __( 'Re: %s', 'liberonda-forms' ), entry.form_title || '' ) ) }` }>{ __( 'Reply', 'liberonda-forms' ) }</Button> }
								{ entry.status === 'read' && <Button small disabled={ busy } onClick={ () => run( 'unread', __( 'Marked as unread', 'liberonda-forms' ) ) }>{ __( 'Mark as unread', 'liberonda-forms' ) }</Button> }
								{ ( entry.status === 'read' || entry.status === 'new' ) && <Button small disabled={ busy } onClick={ () => run( 'archive', __( 'Archived', 'liberonda-forms' ) ) }>{ __( 'Archive', 'liberonda-forms' ) }</Button> }
								{ entry.status === 'spam' && <Button small kind="primary" disabled={ busy } onClick={ () => run( 'release', __( 'Marked as not spam', 'liberonda-forms' ) ) }>{ __( 'Not spam', 'liberonda-forms' ) }</Button> }
								{ ( entry.status === 'read' || entry.status === 'archived' ) && <Button small disabled={ busy } onClick={ () => run( 'reject', __( 'Marked as spam', 'liberonda-forms' ) ) }>{ __( 'Spam', 'liberonda-forms' ) }</Button> }
								{ entry.status === 'trash' ? (
									<Fragment>
										<Button small onClick={ () => run( 'restore', __( 'Put back', 'liberonda-forms' ) ) }>{ __( 'Put back', 'liberonda-forms' ) }</Button>
										<Button small kind="danger" onClick={ () => {
											setError( '' );
											setConfirm( true );
										} }>{ __( 'Delete for good', 'liberonda-forms' ) }</Button>
									</Fragment>
								) : <Button small kind="ghost" icon="trash" disabled={ busy } onClick={ () => run( 'trash', __( 'Moved to the bin', 'liberonda-forms' ) ) }>{ __( 'Move to the bin', 'liberonda-forms' ) }</Button> }
							</div>
						</div>
						{ waiting && (
							<Notice tone="warn" action={ (
								<div className="lbf-a-row">
									<Button kind="primary" icon="check" busy={ busy } onClick={ () => run( 'release', __( 'Marked as not spam. Its e-mails are being sent.', 'liberonda-forms' ) ) }>{ __( 'Not spam', 'liberonda-forms' ) }</Button>
									<Button disabled={ busy } onClick={ () => run( 'reject', __( 'Marked as spam', 'liberonda-forms' ) ) }>{ __( 'Spam', 'liberonda-forms' ) }</Button>
								</div>
							) }>
								{ reasons.length ? (
									<Fragment>
										<strong>{ __( 'This entry is in quarantine because:', 'liberonda-forms' ) }</strong>
										<ul className="lbf-a-reasons">{ reasons.map( ( r, i ) => <li key={ i }>{ r }</li> ) }</ul>
									</Fragment>
								) : <strong>{ __( 'This entry is in quarantine. No reason was recorded.', 'liberonda-forms' ) }</strong> }
							</Notice>
						) }
						<div className="lbf-a-entry">
							<div>
								<Section title={ __( 'Answers', 'liberonda-forms' ) } actions={ ! editing && <Button small onClick={ () => setEditing( true ) }>{ __( 'Edit answers', 'liberonda-forms' ) }</Button> }>
									{ editing ? <EditAnswers entry={ entry } onDone={ ( saved ) => {
										setEditing( false );
										if ( saved ) {
											state.reload();
										}
									} } /> : ! ( entry.fields || [] ).length ? <p className="lbf-a-muted">{ __( 'No field was filled in.', 'liberonda-forms' ) }</p> : <Answers fields={ entry.fields } /> }
								</Section>
								<Section title={ __( 'E-mails about this entry', 'liberonda-forms' ) }>
									{ mail.length ? (
										<ul className="lbf-a-entrymails">
											{ mail.map( ( m ) => (
												<li key={ m.id }>
													<div>
														<p dir="auto">{ m.subject || __( '(no subject)', 'liberonda-forms' ) }</p>
														<small>{ [ m.recipient, formatDate( m.sent_at || m.created_at, true ) ].filter( Boolean ).join( ' · ' ) }</small>
														<MailNote mail={ m } />
													</div>
													<MailStatus mail={ m } />
													{ boot().can.manage_settings && (
														<span className="lbf-a-entrymails__do">
															<button type="button" className="lbf-a-link" onClick={ () => setReading( m ) }>{ _x( 'Read', 'button that opens an e-mail', 'liberonda-forms' ) }<span className="screen-reader-text">: { m.subject }, { m.recipient }</span></button>
															{ ( m.status === 'sent' || m.status === 'failed' ) && !! m.recipient && <button type="button" className="lbf-a-link" onClick={ () => resend( m.id ) }>{ __( 'Send again', 'liberonda-forms' ) }<span className="screen-reader-text">: { m.subject }, { m.recipient }</span></button> }
														</span>
													) }
												</li>
											) ) }
										</ul>
									) : <p className="lbf-a-muted">{ waiting ? __( 'None yet: e-mails wait until you say it is not spam.', 'liberonda-forms' ) : __( 'No e-mail for this entry.', 'liberonda-forms' ) }</p> }
								</Section>
							</div>
							<div>
								<EntryPayment entry={ entry } reload={ state.reload } />
								<EntryPlace entry={ entry } reload={ state.reload } />
								<EntryAfter entry={ entry } reload={ state.reload } />
								<Section title={ __( 'Notes and history', 'liberonda-forms' ) }>
									<form onSubmit={ addNote } className="lbf-a-stack">
										<Area label={ __( 'Add a note', 'liberonda-forms' ) } help={ __( 'Only people who can see entries read it.', 'liberonda-forms' ) } value={ note } onChange={ setNote } />
										<div><Button small type="submit" onClick={ addNote } disabled={ ! note.trim() } busy={ busy }>{ __( 'Save note', 'liberonda-forms' ) }</Button></div>
									</form>
									<ol className="lbf-a-history">
										{ notes.map( ( n, i ) => (
											<li key={ n.id || i } className={ n.kind === 'note' ? 'is-note' : '' }>
												<p dir="auto">{ eventText( n ) }</p>
												<small>{ [ n.user_name || n.user, formatDate( n.created_at, true ) ].filter( Boolean ).join( ' · ' ) }</small>
											</li>
										) ) }
										<li>
											<p>{ __( 'Received', 'liberonda-forms' ) }</p>
											<small>{ formatDate( entry.created_at, true ) }</small>
										</li>
									</ol>
								</Section>
								<Runs id={ entry.id } />
								<Section className="lbf-a-entry__details" title={ __( 'Details', 'liberonda-forms' ) }>
									<dl className="lbf-a-details">
										{ entry.source_url && <Fragment><dt>{ __( 'Sent from', 'liberonda-forms' ) }</dt><dd dir="ltr">{ /^https?:\/\//.test( entry.source_url ) ? <a href={ entry.source_url } rel="noreferrer">{ entry.source_url }</a> : entry.source_url }</dd></Fragment> }
										{ entry.lang && <Fragment><dt>{ __( 'Language', 'liberonda-forms' ) }</dt><dd>{ languageName( entry.lang ) }</dd></Fragment> }
										{ !! Number( entry.version ) && <Fragment><dt>{ __( 'Form version', 'liberonda-forms' ) }</dt><dd>{ entry.version }</dd></Fragment> }
										{ entry.ip && <Fragment><dt>{ __( 'IP address', 'liberonda-forms' ) }</dt><dd dir="ltr">{ entry.ip }</dd></Fragment> }
										{ ! waiting && reasons.length > 0 && <Fragment><dt>{ __( 'Spam signals', 'liberonda-forms' ) }</dt><dd>{ reasons.join( ' ' ) }</dd></Fragment> }
									</dl>
								</Section>
							</div>
						</div>
						{ reading && <MailView mail={ reading } onClose={ () => setReading( null ) } /> }
						{ confirm && (
							<Confirm title={ __( 'Delete for good?', 'liberonda-forms' ) } action={ __( 'Delete', 'liberonda-forms' ) } busy={ busy } error={ error } onConfirm={ () => run( 'delete', __( 'Deleted for good', 'liberonda-forms' ) ) } onClose={ () => setConfirm( false ) }>
								<p>{ __( 'This entry, its notes and its e-mails will be deleted. This cannot be undone.', 'liberonda-forms' ) }</p>
							</Confirm>
						) }
					</div>
				);
			} }
		</Loaded>
	);
}
