import { h, Fragment, useState, __, _n, sprintf } from '../wp';
import { ExportDialog, ImportDialog } from './transfer';
import { boot, get, post, del, screen } from '../api';
import { useLoad, errorText } from '../hooks';
import { Page, Section, Button, Choice, Empty, Modal, Confirm, Table, Loaded, Icon, toast, formatDate } from '../ui';
import { recall, keep } from '../ui/memory';
import { InsertDialog } from '../editor/insert';
import { Templates } from './forms/new-form';
import { rememberExamples } from '../examples-note';
import { Card, Menu, Status, Entries, Code, nameOf } from './forms/card';

const open = ( id ) => window.location.assign( screen( 'openforms', { form: id } ) );

export function Forms() {
	const state = useLoad( '/forms' );
	const [ creating, setCreating ] = useState( false );
	const [ doomed, setDoomed ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ inserting, setInserting ] = useState( null );
	const [ exporting, setExporting ] = useState( null );
	const [ importing, setImporting ] = useState( false );
	const [ look, setLook ] = useState( () => recall( 'forms-look', 'cards' ) );
	const [ text, setText ] = useState( '' );
	const [ status, setStatus ] = useState( '' );
	const [ order, setOrder ] = useState( () => recall( 'forms-order', 'changed' ) );
	const stats = ( ( boot().modules || {} ).stats || {} ).forms || {};

	const create = async ( template ) => {
		setBusy( true );
		setError( '' );
		try {
			const data = template.id ? { template: template.id } : { doc: { schema: 1, title: __( 'New form', 'openforms' ), fields: [] } };
			const result = await post( '/forms', data );
			const id = result.id || ( result.form && result.form.id );
			if ( template.examples ) {
				rememberExamples( id );
			}
			open( id );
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
		{ key: 'title', label: __( 'Form', 'openforms' ), render: ( f ) => <a className="of-strong" href={ screen( 'openforms', { form: f.id } ) }>{ nameOf( f ) }</a> },
		{ key: 'status', label: __( 'Status', 'openforms' ), render: ( f ) => <Status form={ f } /> },
		{ key: 'entries', label: __( 'Entries', 'openforms' ), render: ( f ) => <Entries form={ f } /> },
		{ key: 'code', label: __( 'Shortcode', 'openforms' ), render: ( f ) => <Code form={ f } /> },
		{ key: 'updated_at', label: __( 'Changed', 'openforms' ), render: ( f ) => formatDate( f.updated_at ) },
		{ key: 'menu', label: __( 'Actions', 'openforms' ), head: <span className="screen-reader-text">{ __( 'Actions', 'openforms' ) }</span>, width: 60, render: ( f ) => <Menu form={ f } onAction={ act } /> },
	];

	return (
		<Loaded state={ state }>
			{ ( data ) => {
				const forms = Array.isArray( data ) ? data : data.items || data.forms || [];
				const q = text.trim().toLowerCase();
				const by = { changed: ( a, b ) => String( b.updated_at ).localeCompare( String( a.updated_at ) ), name: ( a, b ) => nameOf( a ).localeCompare( nameOf( b ) ), entries: ( a, b ) => ( Number( b.entries ) || 0 ) - ( Number( a.entries ) || 0 ) }[ order ];
				const found = forms.filter( ( f ) => ( ! status || f.status === status ) && ( ! q || ( nameOf( f ) + ' ' + f.id ).toLowerCase().includes( q ) ) ).sort( by );
				return (
					<Page title={ __( 'Forms', 'openforms' ) } intro={ forms.length ? __( 'Create a form and publish it. “Create a draft page” then puts it on your site, or add the OpenForms block to a page you have.', 'openforms' ) : null } actions={ (
						<Fragment>
							<Button onClick={ () => setImporting( true ) }>{ __( 'Import a form', 'openforms' ) }</Button>
							{ forms.length > 0 && <Button kind="primary" icon="plus" onClick={ () => setCreating( true ) }>{ __( 'New form', 'openforms' ) }</Button> }
						</Fragment>
					) }>
						{ forms.length ? (
							<Fragment>
								<div className="of-formbar">
									<div className="of-inspector__find"><Icon name="search" size={ 16 } /><input type="search" className="of-input" value={ text } placeholder={ __( 'Search forms', 'openforms' ) } aria-label={ __( 'Search forms', 'openforms' ) } onChange={ ( e ) => setText( e.target.value ) } /></div>
									<select className="of-input of-select" aria-label={ __( 'Status', 'openforms' ) } value={ status } onChange={ ( e ) => setStatus( e.target.value ) }>
										<option value="">{ __( 'All forms', 'openforms' ) }</option>
										<option value="published">{ __( 'Published', 'openforms' ) }</option>
										<option value="draft">{ __( 'Drafts', 'openforms' ) }</option>
										<option value="closed">{ __( 'Closed', 'openforms' ) }</option>
									</select>
									<select className="of-input of-select" aria-label={ __( 'Order', 'openforms' ) } value={ order } onChange={ ( e ) => {
										keep( 'forms-order', e.target.value );
										setOrder( e.target.value );
									} }>
										<option value="changed">{ __( 'Last changed first', 'openforms' ) }</option>
										<option value="name">{ __( 'By name', 'openforms' ) }</option>
										<option value="entries">{ __( 'Most entries first', 'openforms' ) }</option>
									</select>
									<Choice label={ __( 'Show as', 'openforms' ) } value={ look } onChange={ ( v ) => {
										keep( 'forms-look', v );
										setLook( v );
									} } options={ [ { value: 'cards', label: __( 'Cards', 'openforms' ) }, { value: 'list', label: __( 'List', 'openforms' ) } ] } />
								</div>
								{ ! found.length && <Section><Empty icon="search" title={ __( 'No form found', 'openforms' ) } action={ <Button onClick={ () => {
									setText( '' );
									setStatus( '' );
								} }>{ __( 'Show all forms', 'openforms' ) }</Button> }>{ __( 'Try another name or another status.', 'openforms' ) }</Empty></Section> }
								{ found.length > 0 && ( look === 'cards' ? (
									<ul className="of-formcards">{ found.map( ( f ) => <Card key={ f.id } form={ f } stats={ stats[ f.id ] } onAction={ act } /> ) }</ul>
								) : (
									<Section className="of-section--table"><Table className="of-cards of-cards--forms" columns={ columns } rows={ found } getKey={ ( f ) => f.id } /></Section>
								) ) }
							</Fragment>
						) : (
							<Section className="of-first">
								<h2>{ __( 'Make your first form', 'openforms' ) }</h2>
								<p>{ __( 'Pick a starting point. You can change everything afterwards, and nothing is visible on your site until you publish.', 'openforms' ) }</p>
								<Templates onPick={ create } busy={ busy } />
							</Section>
						) }
						{ creating && <Modal title={ __( 'New form', 'openforms' ) } size="gallery" onClose={ () => setCreating( false ) } error={ error }><Templates focus onPick={ create } busy={ busy } /></Modal> }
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
