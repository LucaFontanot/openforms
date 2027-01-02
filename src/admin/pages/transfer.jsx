// A form as a file: take it away, or bring one in as a new draft.
import { h, Fragment, useState, __ } from '../wp';
import { get, post, screen } from '../api';
import { errorText } from '../hooks';
import { Modal, Button, Check, Field, Notice } from '../ui';

const fileName = ( title ) => ( title.toLowerCase().replace( /[^\p{L}\p{N}]+/gu, '-' ).replace( /^-|-$/g, '' ) || 'form' ) + '.liberonda-forms.json';

export function ExportDialog( { form, onClose } ) {
	const [ addresses, setAddresses ] = useState( false );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const download = async () => {
		setBusy( true );
		setError( '' );
		try {
			const file = await get( `/forms/${ form.id }/export`, { addresses: addresses ? 1 : '' } );
			const link = document.createElement( 'a' );
			link.href = URL.createObjectURL( new window.Blob( [ JSON.stringify( file, null, 2 ) ], { type: 'application/json' } ) );
			link.download = fileName( form.title || '' );
			link.click();
			window.setTimeout( () => URL.revokeObjectURL( link.href ), 1000 );
			onClose();
		} catch ( e ) {
			setError( errorText( e ) );
			setBusy( false );
		}
	};
	return (
		<Modal title={ __( 'Export this form', 'liberonda-forms' ) } size="small" onClose={ onClose } error={ error } footer={ (
			<Fragment>
				<Button onClick={ onClose }>{ __( 'Cancel', 'liberonda-forms' ) }</Button>
				<Button kind="primary" busy={ busy } onClick={ download }>{ __( 'Download the file', 'liberonda-forms' ) }</Button>
			</Fragment>
		) }>
			<p>{ __( 'The file holds the form only: no entries, no keys, no people of this site.', 'liberonda-forms' ) }</p>
			<Check label={ __( 'Keep the e-mail addresses written in the form', 'liberonda-forms' ) } checked={ addresses } onChange={ setAddresses } />
		</Modal>
	);
}

export function ImportDialog( { onClose } ) {
	const [ file, setFile ] = useState( null );
	const [ addresses, setAddresses ] = useState( false );
	const [ css, setCss ] = useState( false );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ made, setMade ] = useState( null );
	const open = ( id ) => window.location.assign( screen( 'liberonda-forms', { form: id } ) );
	const send = async () => {
		setBusy( true );
		setError( '' );
		try {
			if ( file.size > 1048576 ) {
				throw new Error( __( 'The file is too large: at most 1 MB.', 'liberonda-forms' ) );
			}
			const out = await post( '/forms/import', { content: await file.text(), addresses, css } );
			if ( out.left_out.length ) {
				setMade( out );
			} else {
				open( out.id );
			}
		} catch ( e ) {
			setError( errorText( e ) );
		} finally {
			setBusy( false );
		}
	};
	if ( made ) {
		return (
			<Modal title={ __( 'Imported as a draft', 'liberonda-forms' ) } onClose={ onClose } footer={ <Button kind="primary" onClick={ () => open( made.id ) }>{ __( 'Open the draft', 'liberonda-forms' ) }</Button> }>
				<p>{ __( 'Read this before you publish it:', 'liberonda-forms' ) }</p>
				<ul className="lbf-a-reasons">{ made.left_out.map( ( l, i ) => <li key={ i } dir="auto">{ l.message }</li> ) }</ul>
			</Modal>
		);
	}
	return (
		<Modal title={ __( 'Import a form', 'liberonda-forms' ) } size="small" onClose={ onClose } footer={ (
			<Fragment>
				<Button onClick={ onClose }>{ __( 'Cancel', 'liberonda-forms' ) }</Button>
				<Button kind="primary" busy={ busy } disabled={ ! file } onClick={ send }>{ __( 'Import', 'liberonda-forms' ) }</Button>
			</Fragment>
		) }>
			<div className="lbf-a-stack">
				<p>{ __( 'It becomes a new draft. Nothing is published and no form is replaced.', 'liberonda-forms' ) }</p>
				<Field label={ __( 'File saved by Liberonda Forms (.json)', 'liberonda-forms' ) }>{ ( p ) => <input { ...p } type="file" accept=".json,application/json" onChange={ ( e ) => {
					setError( '' );
					setFile( e.target.files[ 0 ] || null );
				} } /> }</Field>
				<Check label={ __( 'Keep the e-mail addresses in the file', 'liberonda-forms' ) } checked={ addresses } onChange={ setAddresses } />
				<Check label={ __( 'Keep the CSS in the file. It can hide or cover parts of the form: do it only when you trust who made it.', 'liberonda-forms' ) } checked={ css } onChange={ setCss } />
				{ error && <Notice tone="fail">{ error }</Notice> }
			</div>
		</Modal>
	);
}
