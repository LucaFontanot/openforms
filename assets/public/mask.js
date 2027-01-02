/**
 * Liberonda Forms mask: writes the fixed characters while the person types.
 * 9 is a digit, a is a letter, * is either.
 */
( window.liberondaFormsModules = window.liberondaFormsModules || {} ).mask = function ( form ) {
	// Digits of every script: the server reads them all.
	const slots = { 9: /\p{Nd}/u, a: /\p{L}/u, '*': /[\p{L}\p{Nd}]/u };

	const shape = ( text, mask ) => {
		const typed = [ ...text ];
		let out = '';
		let i = 0;
		for ( const sign of mask ) {
			const slot = slots[ sign ];
			while ( slot && i < typed.length && ! slot.test( typed[ i ] ) ) {
				i++;
			}
			if ( i >= typed.length ) {
				break;
			}
			if ( slot || typed[ i ] === sign ) {
				out += typed[ i++ ];
			} else {
				out += sign;
			}
		}
		return out;
	};

	// Controls may sit anywhere on the page, so the document is watched.
	document.addEventListener( 'input', ( event ) => {
		const input = event.target;
		const mask = input.dataset?.lbfMask;
		// Only while adding at the end: correcting in the middle is left alone.
		if (
			input.form !== form ||
			! mask ||
			event.isComposing ||
			event.inputType?.startsWith( 'delete' ) ||
			input.selectionStart !== input.value.length
		) {
			return;
		}
		const shaped = shape( input.value, mask );
		if ( shaped !== input.value ) {
			input.value = shaped;
		}
	} );
};
