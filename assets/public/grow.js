/**
 * OpenForms: text areas that grow with the text.
 */
( window.opfModules = window.opfModules || {} ).grow = function ( form, api ) {
	const grow = ( area ) => {
		const fit = () => {
			const border = area.offsetHeight - area.clientHeight;
			// Not shown yet: it is measured when it is.
			if ( area.offsetHeight ) {
				area.style.height = 'auto';
				area.style.height = `${ area.scrollHeight + border }px`;
			}
		};
		area.classList.add( 'opf-grow' );
		area.addEventListener( 'input', fit );
		api.on( 'change', fit );
		fit();
	};

	for ( const field of api.config.fields ) {
		const area = field.grow ? form.elements.namedItem( `opf[${ field.key }]` ) : null;
		if ( 'TEXTAREA' === area?.tagName ) {
			grow( area );
		}
	}
};
