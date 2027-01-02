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

const open = ( id ) => window.location.assign( screen( 'liberonda-forms', { form: id } ) );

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
			const data = template.id ? { template: template.id } : { doc: { schema: 1, title: __( 'New form', 'liberonda-forms' ), fields: [] } };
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
				toast( __( 'Form duplicated', 'liberonda-forms' ) );
			} else if ( action === 'publish' ) {
				await post( `/forms/${ form.id }/publish` );
				toast( __( 'Published', 'liberonda-forms' ) );
			} else if ( action === 'reopen' ) {
				// Only the doors open again: unpublished changes stay unpublished.
				await post( `/forms/${ form.id }/status`, { status: 'published' } );
				toast( __( 'Reopened. It accepts answers again.', 'liberonda-forms' ) );
			} else {
				await post( `/forms/${ form.id }/status`, { status: 'closed' } );
				toast( __( 'Closed. It no longer accepts answers.', 'liberonda-forms' ) );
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
			toast( __( 'Form deleted', 'liberonda-forms' ) );
			setDoomed( null );
			await state.reload();
		} catch ( e ) {
			setError( errorText( e ) );
		} finally {
			setBusy( false );
		}
	};

	const columns = [
		{ key: 'title', label: __( 'Form', 'liberonda-forms' ), render: ( f ) => <a className="lbf-a-strong" href={ screen( 'liberonda-forms', { form: f.id } ) }>{ nameOf( f ) }</a> },
		{ key: 'status', label: __( 'Status', 'liberonda-forms' ), render: ( f ) => <Status form={ f } /> },
		{ key: 'entries', label: __( 'Entries', 'liberonda-forms' ), render: ( f ) => <Entries form={ f } /> },
		{ key: 'code', label: __( 'Shortcode', 'liberonda-forms' ), render: ( f ) => <Code form={ f } /> },
		{ key: 'updated_at', label: __( 'Changed', 'liberonda-forms' ), render: ( f ) => formatDate( f.updated_at ) },
		{ key: 'menu', label: __( 'Actions', 'liberonda-forms' ), head: <span className="screen-reader-text">{ __( 'Actions', 'liberonda-forms' ) }</span>, width: 60, render: ( f ) => <Menu form={ f } onAction={ act } /> },
	];

	return (
		<Loaded state={ state }>
			{ ( data ) => {
				const forms = Array.isArray( data ) ? data : data.items || data.forms || [];
				const q = text.trim().toLowerCase();
				const by = { changed: ( a, b ) => String( b.updated_at ).localeCompare( String( a.updated_at ) ), name: ( a, b ) => nameOf( a ).localeCompare( nameOf( b ) ), entries: ( a, b ) => ( Number( b.entries ) || 0 ) - ( Number( a.entries ) || 0 ) }[ order ];
				const found = forms.filter( ( f ) => ( ! status || f.status === status ) && ( ! q || ( nameOf( f ) + ' ' + f.id ).toLowerCase().includes( q ) ) ).sort( by );
				return (
					<Page title={ __( 'Forms', 'liberonda-forms' ) } intro={ forms.length ? __( 'Create a form and publish it. “Create a draft page” then puts it on your site, or add the Liberonda Forms block to a page you have.', 'liberonda-forms' ) : null } actions={ (
						<Fragment>
							<Button onClick={ () => setImporting( true ) }>{ __( 'Import a form', 'liberonda-forms' ) }</Button>
							{ forms.length > 0 && <Button kind="primary" icon="plus" onClick={ () => setCreating( true ) }>{ __( 'New form', 'liberonda-forms' ) }</Button> }
						</Fragment>
					) }>
						{ forms.length ? (
							<Fragment>
								<div className="lbf-a-formbar">
									<div className="lbf-a-inspector__find"><Icon name="search" size={ 16 } /><input type="search" className="lbf-a-input" value={ text } placeholder={ __( 'Search forms', 'liberonda-forms' ) } aria-label={ __( 'Search forms', 'liberonda-forms' ) } onChange={ ( e ) => setText( e.target.value ) } /></div>
									<select className="lbf-a-input lbf-a-select" aria-label={ __( 'Status', 'liberonda-forms' ) } value={ status } onChange={ ( e ) => setStatus( e.target.value ) }>
										<option value="">{ __( 'All forms', 'liberonda-forms' ) }</option>
										<option value="published">{ __( 'Published', 'liberonda-forms' ) }</option>
										<option value="draft">{ __( 'Drafts', 'liberonda-forms' ) }</option>
										<option value="closed">{ __( 'Closed', 'liberonda-forms' ) }</option>
									</select>
									<select className="lbf-a-input lbf-a-select" aria-label={ __( 'Order', 'liberonda-forms' ) } value={ order } onChange={ ( e ) => {
										keep( 'forms-order', e.target.value );
										setOrder( e.target.value );
									} }>
										<option value="changed">{ __( 'Last changed first', 'liberonda-forms' ) }</option>
										<option value="name">{ __( 'By name', 'liberonda-forms' ) }</option>
										<option value="entries">{ __( 'Most entries first', 'liberonda-forms' ) }</option>
									</select>
									<Choice label={ __( 'Show as', 'liberonda-forms' ) } value={ look } onChange={ ( v ) => {
										keep( 'forms-look', v );
										setLook( v );
									} } options={ [ { value: 'cards', label: __( 'Cards', 'liberonda-forms' ) }, { value: 'list', label: __( 'List', 'liberonda-forms' ) } ] } />
								</div>
								{ ! found.length && <Section><Empty icon="search" title={ __( 'No form found', 'liberonda-forms' ) } action={ <Button onClick={ () => {
									setText( '' );
									setStatus( '' );
								} }>{ __( 'Show all forms', 'liberonda-forms' ) }</Button> }>{ __( 'Try another name or another status.', 'liberonda-forms' ) }</Empty></Section> }
								{ found.length > 0 && ( look === 'cards' ? (
									<ul className="lbf-a-formcards">{ found.map( ( f ) => <Card key={ f.id } form={ f } stats={ stats[ f.id ] } onAction={ act } /> ) }</ul>
								) : (
									<Section className="lbf-a-section--table"><Table className="lbf-a-cards lbf-a-cards--forms" columns={ columns } rows={ found } getKey={ ( f ) => f.id } /></Section>
								) ) }
							</Fragment>
						) : (
							<Section className="lbf-a-first">
								<h2>{ __( 'Make your first form', 'liberonda-forms' ) }</h2>
								<p>{ __( 'Pick a starting point. You can change everything afterwards, and nothing is visible on your site until you publish.', 'liberonda-forms' ) }</p>
								<Templates onPick={ create } busy={ busy } />
							</Section>
						) }
						{ creating && <Modal title={ __( 'New form', 'liberonda-forms' ) } size="gallery" onClose={ () => setCreating( false ) } error={ error }><Templates focus onPick={ create } busy={ busy } /></Modal> }
						{ inserting && <InsertDialog formId={ inserting.id } title={ inserting.title } onClose={ () => setInserting( null ) } /> }
						{ exporting && <ExportDialog form={ exporting } onClose={ () => setExporting( null ) } /> }
						{ importing && <ImportDialog onClose={ () => setImporting( false ) } /> }
						{ doomed && (
							<Confirm title={ sprintf( __( 'Delete “%s”?', 'liberonda-forms' ), doomed.title ) } action={ __( 'Delete the form and its entries', 'liberonda-forms' ) } busy={ busy } error={ error } onConfirm={ remove } onClose={ () => setDoomed( null ) }>
								<p>{ sprintf( _n( 'The form and %d entry will be deleted for good. This cannot be undone.', 'The form and its %d entries will be deleted for good. This cannot be undone.', Number( doomed.entries ) || 0, 'liberonda-forms' ), Number( doomed.entries ) || 0 ) }</p>
							</Confirm>
						) }
					</Page>
				);
			} }
		</Loaded>
	);
}
