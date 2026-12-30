import { h, Fragment, useState, useRef, useEffect, __, _n, sprintf, speak } from '../wp';
import { ExportDialog, ImportDialog } from './transfer';
import { boot, get, post, del, screen } from '../api';
import { useLoad, errorText } from '../hooks';
import { Page, Section, Button, Badge, Empty, Modal, Confirm, Table, Loaded, Text, Icon, toast, formatDate } from '../ui';
import { STATUS } from '../editor';
import { previewUrl } from '../editor/preview';
import { InsertDialog } from '../editor/insert';
import { copyText } from '../ui/copy';

const open = ( id ) => window.location.assign( screen( 'openforms', { form: id } ) );

function Templates( { onPick, busy } ) {
	const templates = boot().templates || [];
	const list = Array.isArray( templates ) ? templates.map( ( t ) => ( { id: t.id || t.slug, ...t } ) ) : Object.entries( templates ).map( ( [ id, t ] ) => ( { id, ...t } ) );
	const items = [ ...list, { id: '', name: __( 'Empty form', 'openforms' ), description: __( 'Start from a blank page.', 'openforms' ), icon: 'plus' } ];
	return (
		<ul className="of-templates">
			{ items.map( ( t ) => (
				<li key={ t.id }>
					<button type="button" data-of-template={ t.id || 'empty' } disabled={ !! busy } onClick={ () => onPick( t ) }>
						<Icon name={ t.icon || 'forms' } size={ 26 } />
						<strong>{ t.name || t.title || ( t.doc && t.doc.title ) || t.id }</strong>
						{ t.description && <span>{ t.description }</span> }
					</button>
				</li>
			) ) }
		</ul>
	);
}

function Menu( { form, onAction } ) {
	const ref = useRef();
	useEffect( () => {
		const close = ( e ) => ref.current && ref.current.open && ! ref.current.contains( e.target ) && ( ref.current.open = false );
		document.addEventListener( 'click', close );
		return () => document.removeEventListener( 'click', close );
	}, [] );
	const run = ( action ) => () => {
		ref.current.open = false;
		onAction( action, form );
	};
	return (
		<details className="of-menu" ref={ ref } onKeyDown={ ( e ) => {
			if ( e.key === 'Escape' ) {
				ref.current.open = false;
				ref.current.querySelector( 'summary' ).focus();
			}
		} }>
			<summary className="of-btn of-btn--ghost of-btn--small of-btn--icon" aria-label={ sprintf( __( 'More actions for %s', 'openforms' ), form.title ) }><Icon name="more" /></summary>
			<div>
				<button type="button" onClick={ run( 'duplicate' ) }>{ __( 'Duplicate', 'openforms' ) }</button>
				<a href={ previewUrl( form.id ) } target="_blank" rel="noopener">{ __( 'Preview', 'openforms' ) }</a>
				{ form.status === 'draft' && <button type="button" onClick={ run( 'publish' ) }>{ __( 'Publish', 'openforms' ) }</button> }
				{ form.status === 'closed' && <button type="button" onClick={ run( 'reopen' ) }>{ __( 'Reopen: accept answers again', 'openforms' ) }</button> }
				{ form.status === 'published' && <button type="button" onClick={ run( 'insert' ) }>{ __( 'Put it on a page', 'openforms' ) }</button> }
				{ form.status === 'published' && <button type="button" onClick={ run( 'close' ) }>{ __( 'Close: stop accepting answers', 'openforms' ) }</button> }
				<button type="button" onClick={ run( 'export' ) }>{ __( 'Export to a file', 'openforms' ) }</button>
				<button type="button" className="is-danger" onClick={ run( 'delete' ) }>{ __( 'Delete', 'openforms' ) }</button>
			</div>
		</details>
	);
}

export function Forms() {
	const state = useLoad( '/forms' );
	const [ creating, setCreating ] = useState( false );
	const [ doomed, setDoomed ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ inserting, setInserting ] = useState( null );
	const [ exporting, setExporting ] = useState( null );
	const [ importing, setImporting ] = useState( false );

	const create = async ( template ) => {
		setBusy( true );
		setError( '' );
		try {
			const data = template.id ? { template: template.id } : { doc: { schema: 1, title: __( 'New form', 'openforms' ), fields: [] } };
			const result = await post( '/forms', data );
			open( result.id || ( result.form && result.form.id ) );
		} catch ( e ) {
			// Said where the person is looking: in the dialog, when it is open.
			setError( errorText( e ) );
			if ( ! creating ) {
				toast( errorText( e ), 'error' );
			}
			setBusy( false );
		}
	};

	const act = async ( action, form ) => {
		if ( action === 'delete' ) {
			setError( '' );
			setDoomed( form );
			return;
		}
		if ( action === 'export' ) {
			setExporting( form );
			return;
		}
		if ( action === 'insert' ) {
			setInserting( form );
			return;
		}
		try {
			if ( action === 'duplicate' ) {
				await post( `/forms/${ form.id }/duplicate` );
				toast( __( 'Form duplicated', 'openforms' ) );
			} else if ( action === 'publish' ) {
				await post( `/forms/${ form.id }/publish` );
				toast( __( 'Published', 'openforms' ) );
			} else if ( action === 'reopen' ) {
				// Only the doors open again: unpublished changes stay unpublished.
				await post( `/forms/${ form.id }/status`, { status: 'published' } );
				toast( __( 'Reopened. It accepts answers again.', 'openforms' ) );
			} else {
				await post( `/forms/${ form.id }/status`, { status: 'closed' } );
				toast( __( 'Closed. It no longer accepts answers.', 'openforms' ) );
			}
			state.reload();
		} catch ( e ) {
			toast( errorText( e ), 'error' );
		}
	};

	const remove = async () => {
		setBusy( true );
		setError( '' );
		try {
			await del( `/forms/${ doomed.id }` );
			toast( __( 'Form deleted', 'openforms' ) );
			setDoomed( null );
			await state.reload();
		} catch ( e ) {
			setError( errorText( e ) );
		} finally {
			setBusy( false );
		}
	};

	const columns = [
		{ key: 'title', label: __( 'Form', 'openforms' ), render: ( f ) => <a className="of-strong" href={ screen( 'openforms', { form: f.id } ) }>{ f.title || __( '(no name)', 'openforms' ) }</a> },
		{ key: 'status', label: __( 'Status', 'openforms' ), render: ( f ) => <Badge tone={ ( STATUS()[ f.status ] || {} ).tone }>{ ( STATUS()[ f.status ] || { label: f.status } ).label }</Badge> },
		{ key: 'entries', label: __( 'Entries', 'openforms' ), render: ( f ) => ! boot().can.read_entries ? Number( f.entries ) || 0 : <a href={ screen( 'openforms-entries', { form_id: f.id } ) } aria-label={ sprintf( _n( '%1$d entry of %2$s', '%1$d entries of %2$s', Number( f.entries ) || 0, 'openforms' ), Number( f.entries ) || 0, f.title ) }>{ Number( f.entries ) || 0 }</a> },
		{ key: 'code', label: __( 'Shortcode', 'openforms' ), render: ( f ) => (
			<button type="button" className="of-shortcode" onClick={ () => copyText( `[openforms id="${ f.id }"]` ) } title={ __( 'Copy', 'openforms' ) }>
				<code dir="ltr">{ `[openforms id="${ f.id }"]` }</code><Icon name="copy" size={ 16 } /><span className="screen-reader-text">{ __( 'Copy', 'openforms' ) }</span>
			</button>
		) },
		{ key: 'updated_at', label: __( 'Changed', 'openforms' ), render: ( f ) => formatDate( f.updated_at ) },
		{ key: 'menu', label: __( 'Actions', 'openforms' ), head: <span className="screen-reader-text">{ __( 'Actions', 'openforms' ) }</span>, width: 60, render: ( f ) => <Menu form={ f } onAction={ act } /> },
	];

	return (
		<Loaded state={ state }>
			{ ( data ) => {
				const forms = Array.isArray( data ) ? data : data.items || data.forms || [];
				return (
					<Page title={ __( 'Forms', 'openforms' ) } intro={ forms.length ? __( 'Create a form, publish it, then paste its shortcode or add the OpenForms block to a page.', 'openforms' ) : null } actions={ (
						<Fragment>
							<Button onClick={ () => setImporting( true ) }>{ __( 'Import a form', 'openforms' ) }</Button>
							{ forms.length > 0 && <Button kind="primary" icon="plus" onClick={ () => setCreating( true ) }>{ __( 'New form', 'openforms' ) }</Button> }
						</Fragment>
					) }>
						{ forms.length ? (
							<Section className="of-section--table"><Table className="of-cards of-cards--forms" columns={ columns } rows={ forms } getKey={ ( f ) => f.id } /></Section>
						) : (
							<Section className="of-first">
								<h2>{ __( 'Make your first form', 'openforms' ) }</h2>
								<p>{ __( 'Pick a starting point. You can change everything afterwards, and nothing is visible on your site until you publish.', 'openforms' ) }</p>
								<Templates onPick={ create } busy={ busy } />
							</Section>
						) }
						{ creating && <Modal title={ __( 'New form', 'openforms' ) } onClose={ () => setCreating( false ) } error={ error }><Templates onPick={ create } busy={ busy } /></Modal> }
						{ inserting && <InsertDialog formId={ inserting.id } title={ inserting.title } onClose={ () => setInserting( null ) } /> }
						{ exporting && <ExportDialog form={ exporting } onClose={ () => setExporting( null ) } /> }
						{ importing && <ImportDialog onClose={ () => setImporting( false ) } /> }
						{ doomed && (
							<Confirm title={ sprintf( __( 'Delete “%s”?', 'openforms' ), doomed.title ) } action={ __( 'Delete the form and its entries', 'openforms' ) } busy={ busy } error={ error } onConfirm={ remove } onClose={ () => setDoomed( null ) }>
								<p>{ sprintf( _n( 'The form and %d entry will be deleted for good. This cannot be undone.', 'The form and its %d entries will be deleted for good. This cannot be undone.', Number( doomed.entries ) || 0, 'openforms' ), Number( doomed.entries ) || 0 ) }</p>
							</Confirm>
						) }
					</Page>
				);
			} }
		</Loaded>
	);
}
