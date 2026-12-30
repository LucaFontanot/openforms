/**
 * OpenForms telephone: a number typed with its prefix selects the country.
 */
( window.opfModules = window.opfModules || {} ).phone = function ( form ) {
	// Controls may sit anywhere on the page, so the document is watched.
	document.addEventListener( 'input', ( event ) => {
		const input = event.target;
		if ( input.form !== form || 'tel' !== input.type ) {
			return;
		}
		const select = input.closest( '.opf-phone' )?.querySelector( 'select[data-opf-phone-country]' );
		const typed = input.value.replace( /[\s().\-/]/g, '' ).match( /^(?:\+|00)(\d+)/ );
		if ( ! select || ! typed ) {
			return;
		}
		const found = [ ...select.options ].filter(
			( option ) => option.dataset.code && typed[ 1 ].startsWith( option.dataset.code )
		);
		// Countries that share a prefix: the one already chosen stays.
		if ( found.length && ! found.some( ( option ) => option.selected ) ) {
			select.value = ( found.find( ( option ) => 'main' in option.dataset ) || found[ 0 ] ).value;
		}
	} );
};
