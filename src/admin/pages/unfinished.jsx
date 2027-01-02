// Answers that were saved and not sent: who, how far, until when.
import { h, Fragment, useState, useRef, __, _n, sprintf } from '../wp';
import { boot, post, del, screen } from '../api';
import { useLoad, errorText } from '../hooks';
import { Section, Button, Empty, Confirm, Modal, Table, Pager, Loaded, Select, Notice, toast, formatDate } from '../ui';
import { Answers } from './entry-answers';
import { person } from './entry-bits';

const nameOf = ( item ) => person( item ).name || sprintf( __( 'Unfinished entry %d', 'liberonda-forms' ), item.id );

// "3 of 8 answers", with the page when there is more than one.
function Far( { item } ) {
	const share = item.questions ? Math.round( ( item.answered / item.questions ) * 100 ) : 0;
	return (
		<div className="lbf-a-far">
			<span>{ sprintf( __( '%1$d of %2$d answers', 'liberonda-forms' ), item.answered, item.questions ) }</span>
			<span className="lbf-a-far__bar" aria-hidden="true"><i style={ { inlineSize: share + '%' } } /></span>
			{ item.pages > 1 && <small>{ item.page_title ? sprintf( __( 'Page %1$d of %2$d: %3$s', 'liberonda-forms' ), item.page, item.pages, item.page_title ) : sprintf( __( 'Page %1$d of %2$d', 'liberonda-forms' ), item.page, item.pages ) }</small> }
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
					<Button kind="danger" disabled={ busy } onClick={ onDelete }>{ __( 'Delete', 'liberonda-forms' ) }</Button>
					<Button kind="primary" icon="inbox" busy={ busy } disabled={ ! item.answered } onClick={ onKeep }>{ __( 'Keep as an entry', 'liberonda-forms' ) }</Button>
				</Fragment>
			) }
		>
			<div className="lbf-a-stack">
				{ error && <Notice tone="fail">{ error }</Notice> }
				<Far item={ item } />
				{ item.fields.length ? <Answers fields={ item.fields } /> : <p className="lbf-a-muted">{ __( 'No field was filled in.', 'liberonda-forms' ) }</p> }
				<dl className="lbf-a-details">
					<dt>{ __( 'Form', 'liberonda-forms' ) }</dt><dd>{ item.form_title }</dd>
					<dt>{ __( 'Started', 'liberonda-forms' ) }</dt><dd>{ formatDate( item.created_at, true ) }</dd>
					<dt>{ __( 'Last change', 'liberonda-forms' ) }</dt><dd>{ formatDate( item.updated_at, true ) }</dd>
					<dt>{ __( 'Deleted on', 'liberonda-forms' ) }</dt><dd>{ formatDate( item.expires_at ) }</dd>
					{ ( item.reminded_at || item.remind_at ) && <Fragment><dt>{ __( 'Reminder', 'liberonda-forms' ) }</dt><dd>{ item.reminded_at ? sprintf( __( 'Sent on %s', 'liberonda-forms' ), formatDate( item.reminded_at, true ) ) : sprintf( __( 'Planned for %s', 'liberonda-forms' ), formatDate( item.remind_at, true ) ) }</dd></Fragment> }
					{ item.source_url && <Fragment><dt>{ __( 'Page', 'liberonda-forms' ) }</dt><dd><a href={ item.source_url } target="_blank" rel="noreferrer">{ item.source_url }</a></dd></Fragment> }
				</dl>
				<p className="lbf-a-muted">{ __( '"Keep as an entry" moves it to the inbox. The visitor did not press the send button, so no e-mail leaves and no service is told.', 'liberonda-forms' ) }</p>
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
		toast( __( 'Kept as an entry', 'liberonda-forms' ) );
		window.location.assign( screen( 'liberonda-forms-entries', { entry: answer.id } ) );
	} );
	const remove = ( item ) => run( () => del( `/drafts/${ item.id }` ), () => toast( __( 'Deleted for good', 'liberonda-forms' ) ) );
	const look = ( item ) => {
		setError( '' );
		setOpen( item );
	};

	return (
		<div ref={ list } tabIndex={ -1 } className="lbf-a-unfinished">
			{ forms.length > 1 && (
				<Section className="lbf-a-filters">
					<Select label={ __( 'Form', 'liberonda-forms' ) } value={ formId } onChange={ onForm } options={ [ { value: '', label: __( 'All forms', 'liberonda-forms' ) }, ...forms.map( ( f ) => ( { value: String( f.id ), label: f.title } ) ) ] } />
				</Section>
			) }
			<Loaded state={ state }>
				{ ( data ) => (
					<Fragment>
						{ data.items.length ? (
							<Section className="lbf-a-section--table">
								<Table className="lbf-a-cards lbf-a-cards--entries" rows={ data.items } getKey={ ( i ) => i.id } columns={ [
									{ key: 'who', label: __( 'Entry', 'liberonda-forms' ), render: ( i ) => <Button small kind="ghost" onClick={ () => look( i ) }>{ nameOf( i ) }</Button> },
									{ key: 'far', label: __( 'How far', 'liberonda-forms' ), render: ( i ) => <Far item={ i } /> },
									...( formId ? [] : [ { key: 'form', label: __( 'Form', 'liberonda-forms' ), render: ( i ) => i.form_title } ] ),
									{ key: 'date', label: __( 'Last change', 'liberonda-forms' ), render: ( i ) => formatDate( i.updated_at, true ) },
									{ key: 'until', label: __( 'Deleted on', 'liberonda-forms' ), render: ( i ) => formatDate( i.expires_at ) },
								] } />
								<Pager page={ page } total={ data.total } perPage={ data.per_page } onChange={ onPage } />
							</Section>
						) : (
							<Section>
								<Empty icon="save" title={ __( 'Nothing unfinished', 'liberonda-forms' ) } action={ formId && boot().can.manage_forms ? <Button href={ screen( 'liberonda-forms', { form: formId } ) }>{ __( 'Open the form', 'liberonda-forms' ) }</Button> : null }>
									{ __( 'Switch on "Show me entries that were not finished" in the settings of a form, under Save and continue later. Entries disappear from here when they are sent.', 'liberonda-forms' ) }
								</Empty>
							</Section>
						) }
						{ data.private > 0 && <p className="lbf-a-muted">{ sprintf( _n( '%d more is saved only for the person who wrote it, and nobody else can read it.', '%d more are saved only for the people who wrote them, and nobody else can read them.', data.private, 'liberonda-forms' ), data.private ) }</p> }
					</Fragment>
				) }
			</Loaded>
			{ open && ! gone && <Detail item={ open } busy={ busy } error={ error } onClose={ () => setOpen( null ) } onKeep={ () => keep( open ) } onDelete={ () => {
				setError( '' );
				setGone( open );
			} } /> }
			{ gone && (
				<Confirm title={ __( 'Delete for good?', 'liberonda-forms' ) } action={ __( 'Delete', 'liberonda-forms' ) } busy={ busy } error={ error } onConfirm={ () => remove( gone ) } onClose={ () => setGone( null ) }>
					<p>{ __( 'The answers and the files are deleted, and the link of the visitor stops working. This cannot be undone.', 'liberonda-forms' ) }</p>
				</Confirm>
			) }
		</div>
	);
}
