// The drawing comes from the server as it is before the script of the forms starts. This gives the
// controls the face the script gives them, so that the editor shows what visitors see. Only faces:
// the drawing answers to nothing.
import { __ } from '../wp';

const make = ( tag, className, ...inside ) => {
	const node = document.createElement( tag );
	node.className = className;
	node.append( ...inside );
	return node;
};

const slide = ( box ) => {
	const places = [ ...box.querySelectorAll( 'input[type="range"]' ) ].map( ( el ) => ( el.value - el.min ) / ( el.max - el.min || 1 ) );
	const at = ( share ) => `calc( ${ share * 100 }% + ${ 0.5 - share } * var( --opf-knob ) )`;
	if ( places.length ) {
		box.style.setProperty( '--opf-from', places.length > 1 ? at( Math.min( ...places ) ) : '0%' );
		box.style.setProperty( '--opf-to', at( Math.max( ...places ) ) );
	}
};

const phone = ( box ) => {
	const select = box.querySelector( 'select[data-opf-phone-country]' );
	if ( ! select ) {
		return;
	}
	const here = select.value || new Intl.Locale( navigator.language || 'en' ).maximize().region;
	const option = [ ...select.options ].find( ( o ) => o.value && o.value === here );
	if ( ! option ) {
		return;
	}
	const face = make( 'span', 'opf-combo-face', make( 'span', 'opf-iso', option.value ), make( 'span', 'opf-dial', '+' + option.dataset.code ) );
	const button = make( 'button', 'opf-combo-button', face );
	button.type = 'button';
	select.classList.add( 'opf-native' );
	select.after( make( 'span', 'opf-combo opf-dials', button ) );
	box.classList.add( 'opf-ready' );
};

const sign = ( root ) => {
	const both = root.dataset.opfSign === 'both';
	const typed = root.querySelector( '.opf-sign-typed' );
	if ( root.dataset.opfSign === 'type' || ! typed ) {
		return;
	}
	const act = ( text ) => make( 'button', 'opf-sign-act', text );
	const bar = make( 'span', 'opf-sign-bar', act( __( 'Undo', 'openforms' ) ), act( __( 'Clear', 'openforms' ) ) );
	if ( both ) {
		const draw = act( __( 'Draw', 'openforms' ) );
		draw.setAttribute( 'aria-pressed', 'true' );
		bar.prepend( make( 'span', 'opf-sign-ways', draw, act( __( 'Type', 'openforms' ) ) ) );
	}
	typed.hidden = true;
	typed.style.display = 'none';
	root.prepend( make( 'span', 'opf-sign-pad opf-box', make( 'span', 'opf-sign-hint', __( 'Sign here with a finger, a pen or the mouse', 'openforms' ) ) ), bar );
};

export function dress( stage ) {
	const each = ( what, how ) => stage.querySelectorAll( what ).forEach( how );
	each( '.opf-step[hidden]', ( el ) => ( el.hidden = false ) );
	// A group that starts without rows is drawn with one, so that its fields can be edited.
	each( '[data-opf-rows]', ( rows ) => {
		const pattern = rows.parentElement.querySelector( 'template[data-opf-row-template]' );
		if ( pattern && ! rows.querySelector( '.opf-row' ) ) {
			rows.prepend( pattern.content.cloneNode( true ) );
			rows.querySelectorAll( '.opf-row-title' ).forEach( ( el ) => ( el.textContent = el.textContent.replace( '{n}', '1' ) ) );
		}
	} );
	each( '[data-opf-row-add]', ( el ) => ( el.hidden = false ) );
	each( '.opf-files', ( el ) => el.classList.add( 'opf-files-live' ) );
	each( '.opf-total-later', ( el ) => {
		el.nextElementSibling.hidden = false;
		el.remove();
	} );
	each( '[data-opf-slide]', slide );
	each( '.opf-phone-one', phone );
	each( '[data-opf-sign]', sign );
}
