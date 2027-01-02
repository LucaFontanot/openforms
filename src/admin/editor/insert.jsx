// What comes after publishing, and where a published form can go.
import { h, Fragment, useState, __, sprintf } from '../wp';
import { boot, screen } from '../api';
import { errorText } from '../hooks';
import { Modal, Button, Icon, toast } from '../ui';
import { copyText } from '../ui/copy';
import { AddToPage } from './add-to-page';

// The short list: try it, look at the e-mail, put it on a page.
function NextSteps( { formId } ) {
	const can = boot().can;
	return (
		<ol className="lbf-a-next">
			<li><strong>{ __( 'Put it on a page', 'liberonda-forms' ) }</strong><span>{ __( 'Choose one of the ways below.', 'liberonda-forms' ) }</span></li>
			<li>
				<strong>{ __( 'Try it and see it arrive', 'liberonda-forms' ) }</strong>
				<span>{ __( 'Fill it in on that page, as a visitor would.', 'liberonda-forms' ) }</span>
				{ can.read_entries && <a href={ screen( 'liberonda-forms-entries', { form_id: formId } ) }>{ __( 'See its entries', 'liberonda-forms' ) }</a> }
			</li>
			<li>
				<strong>{ __( 'Check the e-mail', 'liberonda-forms' ) }</strong>
				<span>{ __( 'See that the message about your test reached your inbox.', 'liberonda-forms' ) }</span>
				{ can.manage_settings && <a href={ screen( 'liberonda-forms-mail' ) }>{ __( 'Open the mail log', 'liberonda-forms' ) }</a> }
			</li>
		</ol>
	);
}

export function InsertDialog( { formId, title, next, onClose } ) {
	const code = `[liberonda_forms id="${ formId }"]`;
	const [ page, setPage ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const create = async () => {
		setBusy( true );
		setError( '' );
		try {
			const made = await window.wp.apiFetch( { path: '/wp/v2/pages', method: 'POST', data: { title: title || __( 'Form', 'liberonda-forms' ), status: 'draft', content: `<!-- wp:liberonda-forms/form {"formId":${ Number( formId ) }} /-->` } } );
			setPage( made.id );
			toast( __( 'Draft page created', 'liberonda-forms' ) );
		} catch ( e ) {
			setError( errorText( e ) );
		} finally {
			setBusy( false );
		}
	};
	const edit = page && new URL( `post.php?post=${ page }&action=edit`, boot().urls.admin ).toString();
	return (
		<Modal title={ next ? __( 'Published: what to do next', 'liberonda-forms' ) : __( 'Put the form on a page', 'liberonda-forms' ) } onClose={ onClose } error={ error } footer={ <Button onClick={ onClose }>{ __( 'Done', 'liberonda-forms' ) }</Button> }>
			<div className="lbf-a-stack lbf-a-insert">
				{ next && <NextSteps formId={ formId } /> }
				{ boot().can.edit_pages && (
					<div>
						<h3>{ __( 'On a new page', 'liberonda-forms' ) }</h3>
						<p>{ __( 'A draft: nobody sees it until you publish the page.', 'liberonda-forms' ) }</p>
						{ page ? <p role="status"><a className="lbf-a-btn lbf-a-btn--primary" href={ edit }>{ __( 'Open the draft page', 'liberonda-forms' ) }</a></p> : <Button kind={ next ? 'primary' : undefined } icon="plus" busy={ busy } onClick={ create }>{ __( 'Create a draft page with this form', 'liberonda-forms' ) }</Button> }
					</div>
				) }
				{ boot().can.edit_pages && (
					<div>
						<h3>{ __( 'On a page you already have', 'liberonda-forms' ) }</h3>
						<AddToPage formId={ formId } />
					</div>
				) }
				<div>
					<h3>{ __( 'By hand', 'liberonda-forms' ) }</h3>
					<p>{ __( 'In the block editor press + and search for “Form” (Liberonda Forms). Anywhere else, paste the shortcode.', 'liberonda-forms' ) }</p>
					<button type="button" className="lbf-a-shortcode" onClick={ () => copyText( code ) }><code dir="ltr">{ code }</code><Icon name="copy" size={ 16 } /><span className="screen-reader-text">{ __( 'Copy', 'liberonda-forms' ) }</span></button>
				</div>
			</div>
		</Modal>
	);
}
