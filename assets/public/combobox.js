/**
 * Liberonda Forms list that can be searched: a button and a list take the place of a select, which stays
 * in the page and keeps the value. With several choices they show as tags beside the search box.
 */
( function () {
	const make = ( tag, props, ...children ) => {
		const node = document.createElement( tag );
		for ( const [ name, value ] of Object.entries( props || {} ) ) {
			node.setAttribute( name, value );
		}
		node.append( ...children );
		return node;
	};
	const plain = ( text ) => text.normalize( 'NFD' ).replace( /\p{M}/gu, '' ).toLowerCase();
	let count = 0;

	/**
	 * Puts a list that can be searched in the place of a select.
	 *
	 * @param {HTMLSelectElement} select The select.
	 * @param {Object}            set    words; face( option ) gives what stands before a name, text( option )
	 *                                   the name in the list, button( option ) what the closed button shows,
	 *                                   name( option ) what it says; className.
	 * @return {Object} sync(), called when the select was changed by something else.
	 */
	window.liberondaFormsCombo = ( select, set ) => {
		const { words } = set;
		const id = `${ select.id }-combo${ ++count }`;
		const many = select.multiple;
		const hint = select.dataset.lbfCombo || '';
		const label = select.labels[ 0 ];
		if ( label ) {
			label.id = label.id || `${ id }-label`;
		}

		const input = make( 'input', { type: 'text', class: 'lbf-combo-input', role: 'combobox', id: `${ id }-input`, 'aria-autocomplete': 'list', 'aria-expanded': 'false', 'aria-controls': `${ id }-list`, autocomplete: 'off', autocapitalize: 'none', spellcheck: 'false' } );
		const list = make( 'ul', { role: 'listbox', id: `${ id }-list`, class: 'lbf-combo-list', tabindex: '-1' } );
		const said = make( 'span', { class: 'lbf-sr', role: 'status' } );
		const none = make( 'span', { class: 'lbf-combo-none' }, words.comboNone );
		const pop = make( 'span', { class: 'lbf-pop lbf-combo-pop' } );
		const face = make( 'span', { class: 'lbf-combo-face', id: `${ id }-face` } );
		const button = make( 'button', { type: 'button', class: 'lbf-combo-button', id: `${ id }-button`, 'aria-haspopup': 'listbox', 'aria-expanded': 'false' }, face );
		const tags = make( 'span', { class: 'lbf-tags' } );
		const box = make( 'span', { class: `lbf-combo${ 'lbf-dials' === set.className ? '' : ' lbf-box' }${ many ? ' lbf-combo-many' : '' }${ set.className ? ' ' + set.className : '' }` } );
		const opener = many ? input : button;

		if ( many ) {
			list.setAttribute( 'aria-multiselectable', 'true' );
			if ( label ) {
				input.setAttribute( 'aria-labelledby', label.id );
				list.setAttribute( 'aria-labelledby', label.id );
			}
			tags.append( input );
			box.append( tags );
		} else {
			input.setAttribute( 'aria-label', words.comboFind );
			input.placeholder = words.comboFind;
			list.setAttribute( 'aria-label', label?.textContent.trim() || words.comboFind );
			box.append( button );
			pop.append( input );
		}
		pop.append( list, none, said );
		pop.hidden = true;
		box.append( pop );

		// The select leaves the sight and the keyboard, not the form: errors still lead to it.
		select.classList.add( 'lbf-native' );
		select.tabIndex = -1;
		select.setAttribute( 'aria-hidden', 'true' );
		select.after( box );
		select.addEventListener( 'focus', () => opener.focus() );
		label?.addEventListener( 'click', ( event ) => {
			event.preventDefault();
			opener.focus();
		} );

		const choices = () => [ ...select.options ].filter( ( option ) => option.value && ! option.hidden && ! option.disabled );
		let rows = [];
		let active = -1;
		let searched = '';
		const open = () => ! pop.hidden;

		const point = ( n, scroll = true ) => {
			rows[ active ]?.node.classList.remove( 'lbf-on' );
			active = rows.length ? ( n + rows.length ) % rows.length : -1;
			const row = rows[ active ];
			if ( ! row ) {
				input.removeAttribute( 'aria-activedescendant' );
				return;
			}
			row.node.classList.add( 'lbf-on' );
			input.setAttribute( 'aria-activedescendant', row.node.id );
			if ( scroll ) {
				// scrollIntoView() would move the page too.
				const top = row.node.offsetTop;
				if ( top < list.scrollTop ) {
					list.scrollTop = top;
				} else if ( top + row.node.offsetHeight > list.scrollTop + list.clientHeight ) {
					list.scrollTop = top + row.node.offsetHeight - list.clientHeight;
				}
			}
		};

		const draw = () => {
			const wanted = plain( input.value.trim() );
			rows = choices()
				.filter( ( option ) => ! wanted || plain( `${ option.text } ${ option.dataset.about || '' } ${ option.value }` ).includes( wanted ) )
				.map( ( option, n ) => {
					const text = make( 'span', { class: 'lbf-combo-text' }, set.text ? set.text( option ) : option.text );
					if ( option.dataset.about ) {
						text.append( make( 'span', { class: 'lbf-choice-about' }, option.dataset.about ) );
					}
					const node = make( 'li', { role: 'option', id: `${ id }-${ n }`, 'aria-selected': String( option.selected ) } );
					const before = set.face?.( option );
					if ( before ) {
						node.append( before );
					} else if ( option.dataset.image ) {
						node.append( make( 'img', { src: option.dataset.image, alt: '', class: 'lbf-combo-image', loading: 'lazy' } ) );
					}
					node.append( text );
					return { option, node, starts: plain( option.text ).startsWith( wanted ) };
				} );
			if ( wanted ) {
				// What begins like the search comes first.
				rows = [ ...rows.filter( ( row ) => row.starts ), ...rows.filter( ( row ) => ! row.starts ) ];
			}
			list.replaceChildren( ...rows.map( ( row ) => row.node ) );
			none.hidden = !! rows.length;
			list.hidden = ! rows.length;
			if ( wanted !== searched ) {
				searched = wanted;
				said.textContent = rows.length ? words.comboCount.replace( '%d', rows.length ) : words.comboNone;
			}
			active = -1;
			const chosen = rows.findIndex( ( row ) => row.option.selected );
			point( wanted || many || chosen < 0 ? 0 : chosen );
		};

		const close = ( back ) => {
			if ( open() ) {
				pop.hidden = true;
				input.value = '';
				searched = '';
				said.textContent = '';
				opener.setAttribute( 'aria-expanded', 'false' );
				input.setAttribute( 'aria-expanded', 'false' );
				input.removeAttribute( 'aria-activedescendant' );
			}
			if ( back ) {
				opener.focus();
			}
		};

		const show = () => {
			if ( open() || select.disabled ) {
				return;
			}
			pop.hidden = false;
			pop.classList.remove( 'lbf-up' );
			opener.setAttribute( 'aria-expanded', 'true' );
			input.setAttribute( 'aria-expanded', 'true' );
			draw();
			const around = box.getBoundingClientRect();
			const under = window.innerHeight - around.bottom;
			pop.classList.toggle( 'lbf-up', pop.offsetHeight > under && around.top > under );
			if ( ! many ) {
				input.focus();
			}
		};

		const sync = () => {
			const chosen = [ ...select.selectedOptions ].filter( ( option ) => option.value );
			opener.disabled = select.disabled;
			box.classList.toggle( 'lbf-off', select.disabled );
			for ( const name of [ 'aria-invalid', 'aria-describedby' ] ) {
				const value = select.getAttribute( name );
				if ( value ) {
					opener.setAttribute( name, value );
				} else {
					opener.removeAttribute( name );
				}
			}
			box.classList.toggle( 'lbf-wrong', 'true' === select.getAttribute( 'aria-invalid' ) );
			if ( many ) {
				if ( select.required ) {
					input.setAttribute( 'aria-required', 'true' );
				} else {
					input.removeAttribute( 'aria-required' );
				}
				tags.querySelectorAll( '.lbf-tag' ).forEach( ( tag ) => tag.remove() );
				input.before(
					...chosen.map( ( option ) => {
						const remove = make( 'button', { type: 'button', 'aria-label': words.comboRemove.replace( '%s', option.text ) }, '\u00d7' );
						remove.disabled = select.disabled;
						remove.addEventListener( 'click', () => {
							pick( option, false );
							input.focus();
						} );
						return make( 'span', { class: 'lbf-tag' }, option.text, remove );
					} )
				);
				input.placeholder = chosen.length ? '' : hint;
				return;
			}
			const [ option ] = chosen;
			face.replaceChildren( ...( set.button ? set.button( option ) : [ option ? option.text : hint ] ) );
			face.classList.toggle( 'lbf-hint', ! option );
			const name = set.name?.( option );
			if ( name ) {
				button.setAttribute( 'aria-label', name );
			} else if ( label ) {
				button.setAttribute( 'aria-labelledby', `${ label.id } ${ face.id }` );
			}
		};

		function pick( option, on ) {
			if ( many ) {
				// "None of these" stands alone.
				if ( on ) {
					[ ...select.options ].forEach( ( one ) => {
						if ( one !== option && ( '__none__' === option.value || '__none__' === one.value ) ) {
							one.selected = false;
						}
					} );
				}
				option.selected = on;
			} else {
				select.value = option.value;
			}
			sync();
			select.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			select.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		}

		const take = () => {
			const row = rows[ active ];
			if ( ! row ) {
				return;
			}
			const at = active;
			if ( ! many ) {
				close( true );
			}
			pick( row.option, many ? ! row.option.selected : true );
			if ( many ) {
				input.value = '';
				searched = '';
				draw();
				point( Math.min( at, rows.length - 1 ) );
			}
		};

		button.addEventListener( 'click', () => ( open() ? close() : show() ) );
		button.addEventListener( 'keydown', ( event ) => {
			if ( [ 'ArrowDown', 'ArrowUp' ].includes( event.key ) ) {
				event.preventDefault();
				show();
			} else if ( 1 === event.key.length && /\S/.test( event.key ) && ! event.ctrlKey && ! event.metaKey && ! event.altKey ) {
				// Typing starts the search at once, as in a select.
				event.preventDefault();
				show();
				input.value = event.key;
				draw();
			}
		} );
		tags.addEventListener( 'click', ( event ) => {
			if ( ! event.target.closest( '.lbf-tag' ) ) {
				input.focus();
				show();
			}
		} );
		// The search is not an answer.
		input.addEventListener( 'change', ( event ) => event.stopPropagation() );
		input.addEventListener( 'input', ( event ) => {
			event.stopPropagation();
			show();
			draw();
		} );
		input.addEventListener( 'keydown', ( event ) => {
			const step = { ArrowDown: 1, ArrowUp: -1, PageDown: 8, PageUp: -8 }[ event.key ];
			if ( step ) {
				event.preventDefault();
				if ( ! open() ) {
					show();
				} else {
					point( 8 === Math.abs( step ) ? Math.max( 0, Math.min( rows.length - 1, active + step ) ) : active + step );
				}
			} else if ( 'Enter' === event.key ) {
				// Never sends the form from here.
				event.preventDefault();
				if ( open() ) {
					take();
				} else {
					show();
				}
			} else if ( 'Escape' === event.key && open() ) {
				event.preventDefault();
				event.stopPropagation();
				close( true );
			} else if ( 'Tab' === event.key && open() ) {
				close( ! many );
			} else if ( 'Backspace' === event.key && many && ! input.value ) {
				const last = [ ...select.selectedOptions ].pop();
				if ( last ) {
					pick( last, false );
					if ( open() ) {
						draw();
					}
				}
			}
		} );
		// The focus stays in the search box.
		list.addEventListener( 'mousedown', ( event ) => event.preventDefault() );
		const under = ( event ) => rows.findIndex( ( row ) => row.node.contains( event.target ) );
		list.addEventListener( 'pointermove', ( event ) => {
			const at = under( event );
			if ( at >= 0 && at !== active ) {
				point( at, false );
			}
		} );
		list.addEventListener( 'click', ( event ) => {
			const at = under( event );
			if ( at >= 0 ) {
				point( at, false );
				take();
			}
		} );
		document.addEventListener( 'pointerdown', ( event ) => ! box.contains( event.target ) && close() );
		box.addEventListener( 'focusout', ( event ) => event.relatedTarget && ! box.contains( event.relatedTarget ) && close() );

		// Errors and rules write on the select.
		new MutationObserver( sync ).observe( select, { attributes: true, attributeFilter: [ 'aria-invalid', 'aria-describedby', 'disabled', 'required' ] } );
		sync();
		return { sync };
	};

	( window.liberondaFormsModules = window.liberondaFormsModules || {} ).combobox = function ( form, api ) {
		const all = api.all( 'select[data-lbf-combo]' ).filter( ( select ) => select.form === form ).map( ( select ) => window.liberondaFormsCombo( select, { words: api.config.texts.ui } ) );
		const sync = () => all.forEach( ( one ) => one.sync() );
		api.on( 'change', sync );
		form.addEventListener( 'reset', () => setTimeout( sync, 0 ) );
	};
}() );
