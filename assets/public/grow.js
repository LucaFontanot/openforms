/**
 * Liberonda Forms: text areas that grow with the text.
 */
( window.liberondaFormsModules = window.liberondaFormsModules || {} ).grow = function ( form, api ) {
	const grow = ( area ) => {
		const fit = () => {
			const border = area.offsetHeight - area.clientHeight;
			// Not shown yet: it is measured when it is.
			if ( area.offsetHeight ) {
				area.style.height = 'auto';
				area.style.height = `${ area.scrollHeight + border }px`;
			}
		};
		area.classList.add( 'lbf-grow' );
		area.addEventListener( 'input', fit );
		api.on( 'change', fit );
		fit();
	};

	for ( const field of api.config.fields ) {
		const area = field.grow ? form.elements.namedItem( `liberonda_forms[${ field.key }]` ) : null;
		if ( 'TEXTAREA' === area?.tagName ) {
			grow( area );
		}
	}
};
