// Taking a design elsewhere: saved for this site, as a file, or from another form.
import { h, Fragment, useState, __, sprintf } from '../wp';
import { boot, get, post } from '../api';
import { useLoad, errorText } from '../hooks';
import { Button, Modal, Text, Area, Loaded, Notice, toast } from '../ui';
import { copyText } from '../ui/copy';
import { rows, presets } from './tokens';
import { FormThumb } from './thumb';
import { setSaved } from './gallery';

export function SaveDesign( { design, onClose } ) {
	const [ name, setName ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const save = async () => {
		setBusy( true );
		setError( '' );
		try {
			setSaved( ( await post( '/designs', { name, design } ) ).saved );
			toast( sprintf( __( 'Design “%s” saved. You find it under Ready designs in every form.', 'openforms' ), name ) );
			onClose();
		} catch ( e ) {
			setError( errorText( e ) );
			setBusy( false );
		}
	};
	return (
		<Modal title={ __( 'Save this design', 'openforms' ) } size="small" error={ error } onClose={ onClose } footer={ <Button kind="primary" busy={ busy } disabled={ ! name.trim() } onClick={ save }>{ __( 'Save the design', 'openforms' ) }</Button> }>
			<Text label={ __( 'Name', 'openforms' ) } help={ __( 'A design with the same name is replaced.', 'openforms' ) } value={ name } maxLength={ 60 } onChange={ setName } onKeyDown={ ( e ) => e.key === 'Enter' && name.trim() && save() } />
		</Modal>
	);
}

// Only what the table knows: the server cleans the values again when the form is saved.
function read( text ) {
	const given = JSON.parse( text );
	const design = given && ( given.openforms_design || given.design || given );
	const out = {};
	if ( ! design || typeof design !== 'object' || Array.isArray( design ) ) {
		throw new Error();
	}
	rows().forEach( ( r ) => [ 'string', 'number' ].includes( typeof design[ r.key ] ) && String( design[ r.key ] ).length < 200 && r.type !== 'image' && ( out[ r.key ] = String( design[ r.key ] ) ) );
	if ( presets().some( ( p ) => p.id === design.preset ) ) {
		out.preset = design.preset;
	}
	if ( ! Object.keys( out ).length ) {
		throw new Error();
	}
	return out;
}

export function DesignFile( { design, onUse, onClose } ) {
	const own = JSON.stringify( { openforms_design: design }, null, '\t' );
	const [ text, setText ] = useState( '' );
	const [ error, setError ] = useState( '' );
	const use = ( from ) => {
		try {
			onUse( read( from ) );
			onClose();
		} catch ( e ) {
			setError( __( 'This is not a design of OpenForms.', 'openforms' ) );
		}
	};
	const download = () => {
		const url = URL.createObjectURL( new window.Blob( [ own ], { type: 'application/json' } ) );
		const a = Object.assign( document.createElement( 'a' ), { href: url, download: 'openforms-design.json' } );
		a.click();
		window.setTimeout( () => URL.revokeObjectURL( url ), 1000 );
	};
	return (
		<Modal title={ __( 'Export or import a design', 'openforms' ) } onClose={ onClose } error={ error }>
			<div className="of-stack">
				<div>
					<h3>{ __( 'Export', 'openforms' ) }</h3>
					<p className="of-muted">{ __( 'Pictures stay on this site and are left out of an import.', 'openforms' ) }</p>
					<div className="of-row">
						<Button icon="download" onClick={ download }>{ __( 'Download the file', 'openforms' ) }</Button>
						<Button kind="ghost" icon="copy" onClick={ () => copyText( own ) }>{ __( 'Copy as text', 'openforms' ) }</Button>
					</div>
				</div>
				<div className="of-stack">
					<h3>{ __( 'Import', 'openforms' ) }</h3>
					<label className="of-field"><span>{ __( 'File of a design', 'openforms' ) }</span><input type="file" accept="application/json,.json" onChange={ ( e ) => e.target.files[ 0 ] && e.target.files[ 0 ].text().then( use ) } /></label>
					<Area label={ __( 'Or paste its text', 'openforms' ) } rows={ 5 } dir="ltr" value={ text } onChange={ setText } />
					<div><Button disabled={ ! text.trim() } onClick={ () => use( text ) }>{ __( 'Use this design', 'openforms' ) }</Button></div>
				</div>
			</div>
		</Modal>
	);
}

export function FromForm( { formId, onUse, onClose } ) {
	const state = useLoad( '/forms' );
	const [ error, setError ] = useState( '' );
	const take = async ( f ) => {
		try {
			const other = await get( `/forms/${ f.id }` );
			const design = other.doc.design;
			onUse( design && ! Array.isArray( design ) ? design : {} );
			onClose();
			toast( sprintf( __( 'This form now looks like “%s”', 'openforms' ), f.title ) );
		} catch ( e ) {
			setError( errorText( e ) );
		}
	};
	return (
		<Modal title={ __( 'Copy the design of another form', 'openforms' ) } onClose={ onClose } error={ error }>
			<Loaded state={ state }>
				{ ( data ) => {
					const list = ( Array.isArray( data ) ? data : data.items || data.forms || [] ).filter( ( f ) => Number( f.id ) !== Number( formId ) );
					return list.length ? (
						<ul className="of-pickform">{ list.map( ( f ) => <li key={ f.id }><button type="button" onClick={ () => take( f ) }><FormThumb what={ { form: f.id } } stamp={ f.updated_at } /><b>{ f.title || __( '(no name)', 'openforms' ) }</b></button></li> ) }</ul>
					) : <Notice tone="info">{ __( 'There is no other form yet.', 'openforms' ) }</Notice>;
				} }
			</Loaded>
		</Modal>
	);
}

// CSS by hand, with the names to write it with.
const CLASSES = () => [
	[ '&', __( 'The form itself', 'openforms' ) ],
	[ '.opf-field', __( 'A field with its label', 'openforms' ) ],
	[ '.opf-label', __( 'Label', 'openforms' ) ],
	[ 'input, select, textarea', __( 'Boxes', 'openforms' ) ],
	[ '.opf-help', __( 'Help text', 'openforms' ) ],
	[ '.opf-error', __( 'Error of a field', 'openforms' ) ],
	[ '.opf-choice', __( 'A choice', 'openforms' ) ],
	[ '.opf-submit', __( 'Send button', 'openforms' ) ],
	[ '.opf-next, .opf-back', __( 'Buttons between pages', 'openforms' ) ],
	[ '.opf-section-title', __( 'Title of a section', 'openforms' ) ],
	[ '.opf-steps, .opf-progress-track', __( 'Progress', 'openforms' ) ],
	[ '.opf-confirmation', __( 'Message after sending', 'openforms' ) ],
];

export function CssBox( { value, onChange, site } ) {
	return (
		<Fragment>
			<Area label={ site ? __( 'CSS of all forms', 'openforms' ) : __( 'CSS of this form', 'openforms' ) } help={ __( 'Rules reach only what is inside the form. It never changes the rest of the page.', 'openforms' ) } className="of-input of-code" rows={ 9 } dir="ltr" spellCheck="false" placeholder={ '.opf-label {\n\ttext-transform: uppercase;\n}' } value={ value } onChange={ onChange } />
			<details className="of-more">
				<summary>{ __( 'Names you can use', 'openforms' ) }</summary>
				<dl className="of-classes">
					{ CLASSES().map( ( [ name, what ] ) => <div key={ name }><dt><button type="button" title={ __( 'Add to the CSS', 'openforms' ) } onClick={ () => onChange( ( value ? value.replace( /\s*$/, '\n\n' ) : '' ) + name + ' {\n\t\n}' ) }><code dir="ltr">{ name }</code></button></dt><dd>{ what }</dd></div> ) }
				</dl>
			</details>
		</Fragment>
	);
}
export const mayCss = () => !! boot().can.unfiltered_html;
