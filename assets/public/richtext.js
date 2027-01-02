/**
 * Liberonda Forms formatted text: a small editor in the place of the text area, which stays in the page
 * and keeps the value. Only the tags the server accepts are ever written.
 */
( window.liberondaFormsModules = window.liberondaFormsModules || {} ).richtext = function ( form, api ) {
	const words = api.config.texts.ui.rich;
	const make = ( tag, props, ...children ) => {
		const node = document.createElement( tag );
		for ( const [ name, value ] of Object.entries( props || {} ) ) {
			node.setAttribute( name, value );
		}
		node.append( ...children );
		return node;
	};
	const KEEP = { A: 'a', B: 'strong', BR: 'br', EM: 'em', I: 'em', LI: 'li', OL: 'ol', P: 'p', DIV: 'p', STRONG: 'strong', UL: 'ul' };
	const SAFE = /^(https?:\/\/|mailto:)/i;

	// A copy of what is inside a node, with the accepted tags only.
	const copy = ( from, to ) => {
		for ( const child of from.childNodes ) {
			if ( 3 === child.nodeType ) {
				to.append( child.data );
			} else if ( 1 === child.nodeType && ! /^(SCRIPT|STYLE|TEMPLATE)$/.test( child.tagName ) ) {
				const name = KEEP[ child.tagName ];
				const href = 'a' === name ? child.getAttribute( 'href' ) || '' : '';
				if ( ! name || ( 'a' === name && ! SAFE.test( href ) ) ) {
					copy( child, to );
				} else {
					const node = make( name, href ? { href } : {} );
					copy( child, node );
					to.append( node );
				}
			}
		}
		return to;
	};

	const load = ( editor, value ) => {
		if ( /<[a-z]|&[a-z#]/i.test( value ) ) {
			try {
				// A page of its own: nothing in it runs or loads.
				editor.replaceChildren();
				copy( new DOMParser().parseFromString( value, 'text/html' ).body, editor );
				return;
			} catch ( error ) {
				// The site forbids it: the tags are shown as text.
			}
		}
		editor.replaceChildren( ...value.split( '\n' ).flatMap( ( line, n ) => ( n ? [ make( 'br' ), line ] : [ line ] ) ) );
	};

	const html = ( editor ) => {
		const clean = copy( editor, make( 'div' ) );
		return clean.textContent.trim() ? clean.innerHTML.replace( /<p><br><\/p>/g, '<br>' ).replace( /(<br>)+$/, '' ).replace( /&nbsp;/g, ' ' ) : '';
	};

	const ICONS = {
		bold: 'M4 2.5h4.5a2.7 2.7 0 0 1 0 5.4H4zM4 7.9h5.2a2.8 2.8 0 0 1 0 5.6H4z',
		italic: 'M6.5 2.5h6M3.5 13.5h6M9.7 2.5l-3.4 11',
		ul: 'M6 3.5h8M6 8h8M6 12.5h8M2.4 3.5h.2M2.4 8h.2M2.4 12.5h.2',
		ol: 'M7 3.5h7M7 8h7M7 12.5h7M2 2.5l1.2-.5v3.5M1.8 10h2.4l-2.4 3.5h2.4',
		link: 'M6.7 9.3a2.7 2.7 0 0 0 3.8 0l2.4-2.4a2.7 2.7 0 0 0-3.8-3.8l-1 1M9.3 6.7a2.7 2.7 0 0 0-3.8 0L3.1 9.1a2.7 2.7 0 0 0 3.8 3.8l1-1',
		clear: 'M3 3h10M8 3 6.5 13M10 10l4 4M14 10l-4 4',
	};
	const icon = ( name ) => {
		const svg = document.createElementNS( 'http://www.w3.org/2000/svg', 'svg' );
		const line = document.createElementNS( 'http://www.w3.org/2000/svg', 'path' );
		for ( const [ key, value ] of Object.entries( { viewBox: '0 0 16 16', width: 16, height: 16, 'aria-hidden': 'true', fill: 'none', stroke: 'currentColor', 'stroke-width': 'bold' === name ? 2.2 : 1.6, 'stroke-linecap': 'round', 'stroke-linejoin': 'round' } ) ) {
			svg.setAttribute( key, value );
		}
		line.setAttribute( 'd', ICONS[ name ] );
		svg.append( line );
		return svg;
	};
	const COMMANDS = { bold: 'bold', italic: 'italic', ul: 'insertUnorderedList', ol: 'insertOrderedList', clear: 'removeFormat' };

	const start = ( area ) => {
		const label = area.labels[ 0 ];
		if ( label ) {
			label.id = label.id || `${ area.id }-label`;
		}
		const editor = make( 'div', { class: 'lbf-rich', contenteditable: 'true', role: 'textbox', 'aria-multiline': 'true', id: `${ area.id }-editor` } );
		if ( label ) {
			editor.setAttribute( 'aria-labelledby', label.id );
		}
		if ( area.placeholder.trim() ) {
			editor.dataset.placeholder = area.placeholder;
		}
		editor.style.minHeight = `${ 1.5 * ( area.rows || 5 ) + 1.2 }em`;
		const bar = make( 'div', { class: 'lbf-rich-bar', role: 'toolbar', 'aria-label': words.bar, 'aria-controls': editor.id } );
		const address = make( 'input', { type: 'url', 'aria-label': words.url, placeholder: 'https://' } );
		const add = make( 'button', { type: 'button' }, words.add );
		const remove = make( 'button', { type: 'button' }, words.unlink );
		const linker = make( 'div', { class: 'lbf-rich-link' }, address, add, remove );
		linker.hidden = true;
		const box = make( 'div', { class: 'lbf-box lbf-rich-box' }, bar, linker, editor );
		let written = area.value;
		let kept = null;

		const run = ( command, value ) => {
			editor.focus();
			document.execCommand( 'styleWithCSS', false, false );
			document.execCommand( command, false, value );
			save();
			state();
		};
		const inside = () => {
			const selection = window.getSelection();
			return selection.rangeCount && editor.contains( selection.anchorNode ) ? selection : null;
		};
		const linkAt = () => {
			const node = inside()?.anchorNode;
			return ( 1 === node?.nodeType ? node : node?.parentElement )?.closest( 'a' );
		};
		const buttons = Object.keys( ICONS ).map( ( name, n ) => {
			const button = make( 'button', { type: 'button', 'aria-label': words[ name ], title: words[ name ], tabindex: n ? '-1' : '0', 'data-name': name }, icon( name ) );
			// The selection in the text stays.
			button.addEventListener( 'mousedown', ( event ) => event.preventDefault() );
			button.addEventListener( 'click', () => {
				if ( 'link' !== name ) {
					run( COMMANDS[ name ] );
					return;
				}
				kept = inside() ? inside().getRangeAt( 0 ).cloneRange() : null;
				address.value = linkAt()?.getAttribute( 'href' ) || '';
				remove.hidden = ! address.value;
				linker.hidden = ! linker.hidden;
				if ( ! linker.hidden ) {
					address.focus();
				}
			} );
			return button;
		} );
		bar.append( ...buttons );
		bar.addEventListener( 'keydown', ( event ) => {
			const step = { ArrowRight: 1, ArrowLeft: -1 }[ event.key ];
			if ( step ) {
				event.preventDefault();
				const side = 'rtl' === window.getComputedStyle( bar ).direction ? -1 : 1;
				const next = buttons[ ( buttons.indexOf( document.activeElement ) + step * side + buttons.length ) % buttons.length ];
				buttons.forEach( ( one ) => ( one.tabIndex = one === next ? 0 : -1 ) );
				next.focus();
			}
		} );

		const restore = () => {
			editor.focus();
			if ( kept ) {
				const selection = window.getSelection();
				selection.removeAllRanges();
				selection.addRange( kept );
			}
		};
		const link = () => {
			let to = address.value.trim();
			if ( to && ! SAFE.test( to ) ) {
				to = /^[^\s@/]+@[^\s@/]+$/.test( to ) ? 'mailto:' + to : 'https://' + to.replace( /^[a-z][a-z0-9+.-]*:\/*/i, '' );
			}
			linker.hidden = true;
			restore();
			if ( ! to ) {
				return;
			}
			if ( window.getSelection().isCollapsed && ! linkAt() ) {
				// Nothing was selected: the address is its own text.
				const node = make( 'a', { href: to }, to );
				window.getSelection().getRangeAt( 0 ).insertNode( node );
				window.getSelection().collapse( node, 1 );
				save();
				return;
			}
			if ( linkAt() && window.getSelection().isCollapsed ) {
				linkAt().setAttribute( 'href', to );
				save();
				return;
			}
			run( 'createLink', to );
		};
		add.addEventListener( 'click', link );
		remove.addEventListener( 'click', () => {
			linker.hidden = true;
			restore();
			const node = linkAt();
			if ( node ) {
				node.replaceWith( ...node.childNodes );
			}
			save();
		} );
		linker.addEventListener( 'keydown', ( event ) => {
			if ( 'Enter' === event.key && event.target === address ) {
				event.preventDefault();
				link();
			} else if ( 'Escape' === event.key ) {
				linker.hidden = true;
				restore();
			}
		} );
		// The address is not an answer of the form.
		for ( const name of [ 'input', 'change' ] ) {
			address.addEventListener( name, ( event ) => event.stopPropagation() );
		}

		function save() {
			const value = html( editor );
			if ( value !== area.value ) {
				area.value = written = value;
				area.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			}
			editor.classList.toggle( 'lbf-empty', ! editor.textContent && ! editor.querySelector( 'li' ) );
		}
		function state() {
			if ( ! inside() ) {
				return;
			}
			for ( const button of buttons ) {
				const { name } = button.dataset;
				if ( 'clear' !== name ) {
					button.setAttribute( 'aria-pressed', String( 'link' === name ? !! linkAt() : document.queryCommandState( COMMANDS[ name ] ) ) );
				}
			}
		}
		const sync = () => {
			// A rule, a reset or the address of the page wrote in the text area.
			if ( area.value !== written ) {
				written = area.value;
				load( editor, area.value );
				save();
			}
			editor.contentEditable = String( ! area.disabled && ! area.readOnly );
			buttons.forEach( ( button ) => ( button.disabled = area.disabled ) );
			for ( const name of [ 'aria-invalid', 'aria-describedby' ] ) {
				if ( area.getAttribute( name ) ) {
					editor.setAttribute( name, area.getAttribute( name ) );
				} else {
					editor.removeAttribute( name );
				}
			}
			if ( area.required ) {
				editor.setAttribute( 'aria-required', 'true' );
			} else {
				editor.removeAttribute( 'aria-required' );
			}
			box.classList.toggle( 'lbf-wrong', 'true' === area.getAttribute( 'aria-invalid' ) );
		};

		// Before it, so that the count of the words stays under the text.
		area.before( box );
		area.classList.add( 'lbf-native' );
		area.tabIndex = -1;
		area.setAttribute( 'aria-hidden', 'true' );
		area.addEventListener( 'focus', () => editor.focus() );
		label?.addEventListener( 'click', ( event ) => {
			event.preventDefault();
			editor.focus();
		} );
		load( editor, area.value );
		editor.classList.toggle( 'lbf-empty', ! editor.textContent );
		editor.addEventListener( 'input', save );
		editor.addEventListener( 'blur', () => area.dispatchEvent( new Event( 'change', { bubbles: true } ) ) );
		editor.addEventListener( 'paste', ( event ) => {
			// The look of another page or program does not come along.
			event.preventDefault();
			document.execCommand( 'insertText', false, event.clipboardData.getData( 'text/plain' ) );
		} );
		editor.addEventListener( 'drop', ( event ) => event.preventDefault() );
		document.addEventListener( 'selectionchange', state );
		new MutationObserver( sync ).observe( area, { attributes: true, attributeFilter: [ 'aria-invalid', 'aria-describedby', 'disabled', 'required' ] } );
		api.on( 'change', sync );
		form.addEventListener( 'reset', () => setTimeout( sync, 0 ) );
		sync();
	};

	for ( const field of api.config.fields ) {
		const area = field.toolbar && form.elements.namedItem( `liberonda_forms[${ field.key }]` );
		if ( area ) {
			start( area );
		}
	}
};
