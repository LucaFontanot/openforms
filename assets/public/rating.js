/**
 * Liberonda Forms ratings and scales: the name of the point under the pointer, and a second click that
 * takes an answer back.
 */
( window.liberondaFormsModules = window.liberondaFormsModules || {} ).rating = function ( form, api ) {
	'use strict';

	for ( const field of api.config.fields ) {
		const box = 'rating' === field.type || 'scale' === field.type ? api.field( field.key )?.querySelector( '[data-lbf-rating]' ) : null;
		if ( ! box ) {
			continue;
		}
		const spot = box.querySelector( '.lbf-mark-name' );
		const show = ( value ) => spot && ( spot.textContent = field.names?.[ value ] || '' );
		const chosen = () => box.querySelector( 'input:checked' )?.value;
		let before;
		// A label sends its click on to the button, which is then already chosen: ask before.
		box.addEventListener( 'pointerdown', () => ( before = chosen() ) );
		box.addEventListener( 'click', ( event ) => {
			const input = event.target;
			if ( 'INPUT' === input.tagName && event.detail && input.value === before && ! api.state( field.key )?.required ) {
				input.checked = false;
				before = undefined;
				api.changed( field.key );
			}
		} );
		box.addEventListener( 'keydown', ( event ) => {
			if ( ( 'Delete' === event.key || 'Backspace' === event.key ) && ! api.state( field.key )?.required && chosen() ) {
				box.querySelector( 'input:checked' ).checked = false;
				api.changed( field.key );
				event.preventDefault();
			}
		} );
		box.addEventListener( 'pointerover', ( event ) => show( event.target.closest( 'label' )?.querySelector( 'input' ).value ?? chosen() ) );
		box.addEventListener( 'pointerleave', () => show( chosen() ) );
		api.on( 'change', () => show( chosen() ) );
		show( chosen() );
	}
};
