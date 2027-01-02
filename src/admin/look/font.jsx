// Fonts written in their own letters: those of every device and those the site can keep.
import { h, useState, __, sprintf } from '../wp';
import { boot, post } from '../api';
import { errorText } from '../hooks';
import { Icon, cx } from '../ui';
import { Popover } from '../ui/popover';
import { addFonts } from '../editor/stage';

const KINDS = () => ( { sans: __( 'Plain', 'liberonda-forms' ), 'sans-serif': __( 'Plain', 'liberonda-forms' ), serif: __( 'With serifs', 'liberonda-forms' ), mono: __( 'Fixed width', 'liberonda-forms' ), monospace: __( 'Fixed width', 'liberonda-forms' ), display: __( 'For titles', 'liberonda-forms' ), handwriting: __( 'Handwritten', 'liberonda-forms' ), rounded: __( 'Rounded', 'liberonda-forms' ) } );

const data = () => ( boot().modules || {} ).fonts || { system: [], google: [], sheets: {} };
const bare = ( v ) => String( v || '' ).trim().replace( /^['"]|['"]$/g, '' );
export const fontName = ( value ) => {
	const own = data().system.find( ( f ) => f.value === value );
	return own ? own.label : bare( String( value || '' ).split( ',' )[ 0 ] );
};

function List( { value, onPick } ) {
	const [ text, setText ] = useState( '' );
	const [ busy, setBusy ] = useState( '' );
	const [ error, setError ] = useState( '' );
	const q = text.trim().toLowerCase();
	const { system, google, sheets } = data();
	addFonts( Object.values( sheets || {} ) );
	const install = async ( f ) => {
		// The letters are kept on the site: visitors never ask another server for them.
		if ( f.installed ) {
			onPick( f.family );
			return;
		}
		setBusy( f.family );
		setError( '' );
		try {
			const out = await post( '/fonts', { family: f.family } );
			boot().modules.fonts = { ...data(), ...( out.google ? out : {} ), google: data().google.map( ( g ) => ( g.family === f.family ? { ...g, installed: true } : g ) ) };
			out.sheets && addFonts( Object.values( out.sheets ) );
			out.sheet && addFonts( [ out.sheet ] );
			onPick( f.family );
		} catch ( e ) {
			setError( sprintf( __( '%1$s could not be downloaded to your site. %2$s', 'liberonda-forms' ), f.family, errorText( e ) ) );
		} finally {
			setBusy( '' );
		}
	};
	const own = system.filter( ( f ) => ! q || ( f.label + f.value ).toLowerCase().includes( q ) );
	const web = google.filter( ( f ) => ! q || ( f.family + ' ' + ( KINDS()[ f.category ] || f.category ) ).toLowerCase().includes( q ) ).sort( ( a, b ) => b.installed - a.installed );
	return (
		<div className="lbf-a-fonts">
			<input data-lbf-a-first type="search" className="lbf-a-input" value={ text } placeholder={ __( 'Search fonts', 'liberonda-forms' ) } aria-label={ __( 'Search fonts', 'liberonda-forms' ) } onChange={ ( e ) => setText( e.target.value ) } />
			{ error && <p className="lbf-a-fonts__error" role="alert">{ error }</p> }
			<div className="lbf-a-fonts__list">
				{ ! q && <button type="button" className={ cx( ! value && 'is-on' ) } aria-pressed={ ! value } onClick={ () => onPick( '' ) }><span>{ __( 'Automatic', 'liberonda-forms' ) }</span></button> }
				{ own.length > 0 && <h3>{ __( 'Already on every device', 'liberonda-forms' ) }</h3> }
				{ own.map( ( f ) => <button key={ f.value } type="button" className={ cx( value === f.value && 'is-on' ) } aria-pressed={ value === f.value } style={ { fontFamily: f.value } } onClick={ () => onPick( f.value ) }><span>{ f.label }</span></button> ) }
				{ web.length > 0 && <h3>{ __( 'Google Fonts, kept on your site', 'liberonda-forms' ) }</h3> }
				{ web.map( ( f ) => (
					<button key={ f.family } type="button" className={ cx( bare( value ) === f.family && 'is-on' ) } aria-pressed={ bare( value ) === f.family } disabled={ !! busy } style={ f.installed ? { fontFamily: `"${ f.family }"` } : undefined } onClick={ () => install( f ) }>
						<span>{ f.family }</span>
						<small>{ busy === f.family ? __( 'Downloading…', 'liberonda-forms' ) : f.installed ? __( 'Ready', 'liberonda-forms' ) : KINDS()[ f.category ] || f.category }</small>
					</button>
				) ) }
				{ ! own.length && ! web.length && <p className="lbf-a-muted">{ __( 'No font has that name.', 'liberonda-forms' ) }</p> }
			</div>
		</div>
	);
}

export function FontPicker( { value, fallback, label, onChange } ) {
	const [ at, setAt ] = useState( null );
	const name = value ? fontName( value ) : __( 'Auto', 'liberonda-forms' );
	return (
		<span className="lbf-a-fontpick">
			<button type="button" className={ cx( 'lbf-a-input', ! value && 'is-unset' ) } aria-haspopup="dialog" aria-expanded={ !! at } aria-label={ sprintf( __( '%1$s: %2$s', 'liberonda-forms' ), label, name ) } style={ { fontFamily: value || fallback || undefined } } onClick={ ( e ) => setAt( at ? null : e.currentTarget ) }><span>{ name }</span><Icon name="chevron" size={ 14 } /></button>
			{ at && <Popover anchor={ at } side="side" width={ 280 } label={ label } onClose={ () => setAt( null ) }><List value={ value } onPick={ ( v ) => {
				onChange( v );
				setAt( null );
			} } /></Popover> }
		</span>
	);
}
