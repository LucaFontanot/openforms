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
	const at = ( share ) => `calc( ${ share * 100 }% + ${ 0.5 - share } * var( --lbf-knob ) )`;
	if ( places.length ) {
		box.style.setProperty( '--lbf-from', places.length > 1 ? at( Math.min( ...places ) ) : '0%' );
		box.style.setProperty( '--lbf-to', at( Math.max( ...places ) ) );
	}
};

const phone = ( box ) => {
	const select = box.querySelector( 'select[data-lbf-phone-country]' );
	if ( ! select ) {
		return;
	}
	const here = select.value || new Intl.Locale( navigator.language || 'en' ).maximize().region;
	const option = [ ...select.options ].find( ( o ) => o.value && o.value === here );
	if ( ! option ) {
		return;
	}
	const face = make( 'span', 'lbf-combo-face', make( 'span', 'lbf-iso', option.value ), make( 'span', 'lbf-dial', '+' + option.dataset.code ) );
	const button = make( 'button', 'lbf-combo-button', face );
	button.type = 'button';
	select.classList.add( 'lbf-native' );
	select.after( make( 'span', 'lbf-combo lbf-dials', button ) );
	box.classList.add( 'lbf-ready' );
};

const sign = ( root ) => {
	const both = root.dataset.lbfSign === 'both';
	const typed = root.querySelector( '.lbf-sign-typed' );
	if ( root.dataset.lbfSign === 'type' || ! typed ) {
		return;
	}
	const act = ( text ) => make( 'button', 'lbf-sign-act', text );
	const bar = make( 'span', 'lbf-sign-bar', act( __( 'Undo', 'liberonda-forms' ) ), act( __( 'Clear', 'liberonda-forms' ) ) );
	if ( both ) {
		const draw = act( __( 'Draw', 'liberonda-forms' ) );
		draw.setAttribute( 'aria-pressed', 'true' );
		bar.prepend( make( 'span', 'lbf-sign-ways', draw, act( __( 'Type', 'liberonda-forms' ) ) ) );
	}
	typed.hidden = true;
	typed.style.display = 'none';
	root.prepend( make( 'span', 'lbf-sign-pad lbf-box', make( 'span', 'lbf-sign-hint', __( 'Sign here with a finger, a pen or the mouse', 'liberonda-forms' ) ) ), bar );
};

export function dress( stage ) {
	const each = ( what, how ) => stage.querySelectorAll( what ).forEach( how );
	each( '.lbf-step[hidden]', ( el ) => ( el.hidden = false ) );
	// A group that starts without rows is drawn with one, so that its fields can be edited.
	each( '[data-lbf-rows]', ( rows ) => {
		const pattern = rows.parentElement.querySelector( 'template[data-lbf-row-template]' );
		if ( pattern && ! rows.querySelector( '.lbf-row' ) ) {
			rows.prepend( pattern.content.cloneNode( true ) );
			rows.querySelectorAll( '.lbf-row-title' ).forEach( ( el ) => ( el.textContent = el.textContent.replace( '{n}', '1' ) ) );
		}
	} );
	each( '[data-lbf-row-add]', ( el ) => ( el.hidden = false ) );
	each( '.lbf-files', ( el ) => el.classList.add( 'lbf-files-live' ) );
	each( '.lbf-total-later', ( el ) => {
		el.nextElementSibling.hidden = false;
		el.remove();
	} );
	each( '[data-lbf-slide]', slide );
	each( '.lbf-phone-one', phone );
	each( '[data-lbf-sign]', sign );
}
