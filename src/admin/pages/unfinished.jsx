// Answers that were saved and not sent: who, how far, until when.
import { h, Fragment, useState, useRef, __, _n, sprintf } from '../wp';
import { boot, post, del, screen } from '../api';
import { useLoad, errorText } from '../hooks';
import { Section, Button, Empty, Confirm, Modal, Table, Pager, Loaded, Select, Notice, toast, formatDate } from '../ui';
import { Answers } from './entry-answers';
import { person } from './entry-bits';

const nameOf = ( item ) => person( item ).name || sprintf( __( 'Unfinished entry %d', 'openforms' ), item.id );

// "3 of 8 answers", with the page when there is more than one.
function Far( { item } ) {
	const share = item.questions ? Math.round( ( item.answered / item.questions ) * 100 ) : 0;
	return (
		<div className="of-far">
			<span>{ sprintf( __( '%1$d of %2$d answers', 'openforms' ), item.answered, item.questions ) }</span>
			<span className="of-far__bar" aria-hidden="true"><i style={ { inlineSize: share + '%' } } /></span>
			{ item.pages > 1 && <small>{ item.page_title ? sprintf( __( 'Page %1$d of %2$d: %3$s', 'openforms' ), item.page, item.pages, item.page_title ) : sprintf( __( 'Page %1$d of %2$d', 'openforms' ), item.page, item.pages ) }</small> }
		</div>
	);
}

function Detail( { item, onClose, onKeep, onDelete, busy, error } ) {
	return (
		<Modal
			title={ nameOf( item ) }
			size="large"
			onClose={ onClose }
			footer={ (
				<Fragment>
					<Button kind="danger" disabled={ busy } onClick={ onDelete }>{ __( 'Delete', 'openforms' ) }</Button>
					<Button kind="primary" icon="inbox" busy={ busy } disabled={ ! item.answered } onClick={ onKeep }>{ __( 'Keep as an entry', 'openforms' ) }</Button>
				</Fragment>
			) }
		>
			<div className="of-stack">
				{ error && <Notice tone="fail">{ error }</Notice> }
				<Far item={ item } />
				{ item.fields.length ? <Answers fields={ item.fields } /> : <p className="of-muted">{ __( 'No field was filled in.', 'openforms' ) }</p> }
				<dl className="of-details">
					<dt>{ __( 'Form', 'openforms' ) }</dt><dd>{ item.form_title }</dd>
					<dt>{ __( 'Started', 'openforms' ) }</dt><dd>{ formatDate( item.created_at, true ) }</dd>
					<dt>{ __( 'Last change', 'openforms' ) }</dt><dd>{ formatDate( item.updated_at, true ) }</dd>
					<dt>{ __( 'Deleted on', 'openforms' ) }</dt><dd>{ formatDate( item.expires_at ) }</dd>
					{ ( item.reminded_at || item.remind_at ) && <Fragment><dt>{ __( 'Reminder', 'openforms' ) }</dt><dd>{ item.reminded_at ? sprintf( __( 'Sent on %s', 'openforms' ), formatDate( item.reminded_at, true ) ) : sprintf( __( 'Planned for %s', 'openforms' ), formatDate( item.remind_at, true ) ) }</dd></Fragment> }
					{ item.source_url && <Fragment><dt>{ __( 'Page', 'openforms' ) }</dt><dd><a href={ item.source_url } target="_blank" rel="noreferrer">{ item.source_url }</a></dd></Fragment> }
				</dl>
				<p className="of-muted">{ __( '"Keep as an entry" moves it to the inbox. The visitor did not press the send button, so no e-mail leaves and no service is told.', 'openforms' ) }</p>
			</div>
		</Modal>
	);
}

export function Unfinished( { formId, forms, page, onForm, onPage } ) {
	const state = useLoad( '/drafts', { form: formId, page } );
	const [ open, setOpen ] = useState( null );
	const [ gone, setGone ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const list = useRef();

	const run = async ( work, done ) => {
		setBusy( true );
		setError( '' );
		try {
			const answer = await work();
			setOpen( null );
			setGone( null );
			done( answer );
			await state.reload();
			if ( list.current ) {
				list.current.focus();
			}
		} catch ( e ) {
			setError( errorText( e ) );
		} finally {
			setBusy( false );
		}
	};
	const keep = ( item ) => run( () => post( `/drafts/${ item.id }/entry` ), ( answer ) => {
		toast( __( 'Kept as an entry', 'openforms' ) );
		window.location.assign( screen( 'openforms-entries', { entry: answer.id } ) );
	} );
	const remove = ( item ) => run( () => del( `/drafts/${ item.id }` ), () => toast( __( 'Deleted for good', 'openforms' ) ) );
	const look = ( item ) => {
		setError( '' );
		setOpen( item );
	};

	return (
		<div ref={ list } tabIndex={ -1 } className="of-unfinished">
			{ forms.length > 1 && (
				<Section className="of-filters">
					<Select label={ __( 'Form', 'openforms' ) } value={ formId } onChange={ onForm } options={ [ { value: '', label: __( 'All forms', 'openforms' ) }, ...forms.map( ( f ) => ( { value: String( f.id ), label: f.title } ) ) ] } />
				</Section>
			) }
			<Loaded state={ state }>
				{ ( data ) => (
					<Fragment>
						{ data.items.length ? (
							<Section className="of-section--table">
								<Table className="of-cards of-cards--entries" rows={ data.items } getKey={ ( i ) => i.id } columns={ [
									{ key: 'who', label: __( 'Entry', 'openforms' ), render: ( i ) => <Button small kind="ghost" onClick={ () => look( i ) }>{ nameOf( i ) }</Button> },
									{ key: 'far', label: __( 'How far', 'openforms' ), render: ( i ) => <Far item={ i } /> },
									...( formId ? [] : [ { key: 'form', label: __( 'Form', 'openforms' ), render: ( i ) => i.form_title } ] ),
									{ key: 'date', label: __( 'Last change', 'openforms' ), render: ( i ) => formatDate( i.updated_at, true ) },
									{ key: 'until', label: __( 'Deleted on', 'openforms' ), render: ( i ) => formatDate( i.expires_at ) },
								] } />
								<Pager page={ page } total={ data.total } perPage={ data.per_page } onChange={ onPage } />
							</Section>
						) : (
							<Section>
								<Empty icon="save" title={ __( 'Nothing unfinished', 'openforms' ) } action={ formId && boot().can.manage_forms ? <Button href={ screen( 'openforms', { form: formId } ) }>{ __( 'Open the form', 'openforms' ) }</Button> : null }>
									{ __( 'Switch on "Show me entries that were not finished" in the settings of a form, under Save and continue later. Entries disappear from here when they are sent.', 'openforms' ) }
								</Empty>
							</Section>
						) }
						{ data.private > 0 && <p className="of-muted">{ sprintf( _n( '%d more is saved only for the person who wrote it, and nobody else can read it.', '%d more are saved only for the people who wrote them, and nobody else can read them.', data.private, 'openforms' ), data.private ) }</p> }
					</Fragment>
				) }
			</Loaded>
			{ open && ! gone && <Detail item={ open } busy={ busy } error={ error } onClose={ () => setOpen( null ) } onKeep={ () => keep( open ) } onDelete={ () => {
				setError( '' );
				setGone( open );
			} } /> }
			{ gone && (
				<Confirm title={ __( 'Delete for good?', 'openforms' ) } action={ __( 'Delete', 'openforms' ) } busy={ busy } error={ error } onConfirm={ () => remove( gone ) } onClose={ () => setGone( null ) }>
					<p>{ __( 'The answers and the files are deleted, and the link of the visitor stops working. This cannot be undone.', 'openforms' ) }</p>
				</Confirm>
			) }
		</div>
	);
}
