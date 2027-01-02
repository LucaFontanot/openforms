/**
 * Liberonda Forms choices: another order at each visit, "select all", and "none of these", which clears
 * the others.
 */
( window.liberondaFormsModules = window.liberondaFormsModules || {} ).choices = function ( form, api ) {
	const LAST = /^__(other|none)__$/;
	const boxes = ( list ) => [ ...list.querySelectorAll( 'input[type="checkbox"][name], input[type="radio"][name]' ) ];
	const syncs = [];

	for ( const list of api.all( '.lbf-choices' ) ) {
		if ( boxes( list )[ 0 ]?.form !== form ) {
			continue;
		}
		if ( list.hasAttribute( 'data-lbf-shuffle' ) ) {
			const rows = boxes( list ).filter( ( box ) => ! LAST.test( box.value ) ).map( ( box ) => box.closest( 'label' ) );
			const mark = document.createComment( '' );
			rows[ 0 ]?.before( mark );
			for ( let n = rows.length - 1; n > 0; n-- ) {
				const at = Math.floor( Math.random() * ( n + 1 ) );
				[ rows[ n ], rows[ at ] ] = [ rows[ at ], rows[ n ] ];
			}
			mark.replaceWith( ...rows );
		}
		const field = api.config.fields.find( ( one ) => boxes( list )[ 0 ].name.startsWith( `liberonda_forms[${ one.key }]` ) );
		const picks = () => boxes( list ).filter( ( box ) => ! LAST.test( box.value ) && ! box.disabled );
		// With a limit, "all" would be a mistake.
		if ( list.dataset.lbfAll && ! field?.max_choices ) {
			const all = document.createElement( 'input' );
			all.type = 'checkbox';
			const label = document.createElement( 'label' );
			const text = document.createElement( 'span' );
			text.textContent = list.dataset.lbfAll;
			label.className = 'lbf-choice lbf-choice-all';
			label.append( all, ' ', text );
			list.before( label );
			// It is not an answer: the form would read the choices before they are ticked.
			all.addEventListener( 'input', ( event ) => event.stopPropagation() );
			all.addEventListener( 'change', () => {
				const wanted = all.checked;
				boxes( list ).forEach( ( box ) => {
					if ( '__none__' === box.value ) {
						box.checked = false;
					}
				} );
				picks().forEach( ( box ) => ( box.checked = wanted ) );
				picks()[ 0 ]?.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			} );
			const sync = () => {
				const chosen = picks().filter( ( box ) => box.checked ).length;
				all.checked = chosen > 0 && chosen === picks().length;
				all.indeterminate = chosen > 0 && ! all.checked;
				all.disabled = ! picks().length;
			};
			syncs.push( sync );
			sync();
		}
		list.addEventListener( 'change', ( event ) => {
			const box = event.target;
			if ( 'checkbox' !== box.type || ! box.checked ) {
				return;
			}
			const none = '__none__' === box.value;
			boxes( list ).forEach( ( one ) => {
				if ( one !== box && ( none || '__none__' === one.value ) ) {
					one.checked = false;
				}
			} );
			const other = none && list.querySelector( 'input[type="text"]' );
			if ( other ) {
				other.value = '';
			}
		} );
	}
	const sync = () => syncs.forEach( ( one ) => one() );
	api.on( 'change', sync );
	form.addEventListener( 'reset', () => setTimeout( sync, 0 ) );
};
