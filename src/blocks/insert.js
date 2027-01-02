// "Add to an existing page" in the panel opens the editor of that page with window.liberondaFormsInsert.
// On a page with content the form block goes to the end of it, once; a page without content gets a
// notice with a button that does it. Either way the page is left for the person to save.
//
// The block goes into the content of the post as the editor keeps it (core/editor), and from there
// to the canvas. Put into the canvas first, under a template, one Undo could leave it there.
const { createBlock, parse } = window.wp.blocks;
const { select, dispatch, subscribe } = window.wp.data;
const { __ } = window.wp.i18n;

// The page the address asked for.
const asked = Number( new URLSearchParams( window.location.search ).get( 'post' ) );
// Remembers that somebody else was writing the page, over the reload of "Take over".
const SKIPPED = 'liberonda-forms-insert-skipped';
const NOTICE = 'liberonda-forms-inserted';

// A reload does not add it again: the address no longer asks for it.
function forget() {
	const address = new URL( window.location.href );
	address.searchParams.delete( 'liberonda_forms_insert' );
	address.searchParams.delete( 'liberonda_forms_nonce' );
	window.history.replaceState( window.history.state, '', address );
}

// Where the content of the page is on the canvas: under its template, when that is shown around it.
function content() {
	if ( 'template-locked' !== select( 'core/editor' ).getRenderingMode?.() ) {
		return '';
	}
	return select( 'core/block-editor' ).getBlocksByName( 'core/post-content' )[ 0 ];
}

// The content of the synced pattern a block stands for: undefined while it is being read.
function synced( ref ) {
	const query = [ 'postType', 'wp_block', ref ];
	const record = select( 'core' ).getEntityRecord( ...query );
	if ( ! record ) {
		return select( 'core' ).hasFinishedResolution( 'getEntityRecord', query ) ? [] : undefined;
	}
	return parse( record.content?.raw ?? record.content ?? '' );
}

// Where the content already shows this form: the place of the first such block, as the number of
// each block on the way to it. Null when it does not, undefined while that cannot be told yet.
function shown( blocks, form, seen = [] ) {
	const code = new RegExp( `\\[liberonda_forms(_part)?\\s[^\\]]*\\b(id|form)=["']?${ form }\\b` );
	let answer = null;
	for ( const [ number, { name, attributes, innerBlocks } ] of blocks.entries() ) {
		if ( ( name.startsWith( 'liberonda-forms/' ) && form === attributes.formId ) || ( 'core/shortcode' === name && code.test( attributes.text ) ) ) {
			return [ number ];
		}
		const ref = 'core/block' === name && ! seen.includes( attributes.ref ) ? attributes.ref : 0;
		const inside = ref ? synced( ref ) : innerBlocks;
		const found = inside && shown( inside, form, ref ? [ ...seen, ref ] : seen );
		if ( found ) {
			// What a synced pattern holds is chosen by choosing the pattern.
			return ref ? [ number ] : [ number, ...found ];
		}
		if ( undefined === inside || undefined === found ) {
			answer = undefined;
		}
	}
	return answer;
}

// The canvas draws the block a moment later; it may be inside a frame.
function reveal( clientId, tries = 50 ) {
	const canvas = document.querySelector( 'iframe[name="editor-canvas"]' )?.contentDocument || document;
	const node = canvas.querySelector( `[data-block="${ clientId }"]` );
	if ( node ) {
		node.scrollIntoView( { block: 'center' } );
	} else if ( tries ) {
		setTimeout( () => reveal( clientId, tries - 1 ), 100 );
	}
}

// The block of the canvas at that place.
function at( place ) {
	let id = content();
	let block;
	for ( const number of place ) {
		block = undefined === id ? undefined : select( 'core/block-editor' ).getBlocks( id )[ number ];
		id = block?.clientId;
	}
	return block;
}

// Selects the block at that place, once the canvas has it: under a template it gets it later. An
// editor still starting may draw the content again and lose the selection, so it is looked at for a
// while; not against the person, who by then has selected something else.
function choose( place, tries = 30, chosen = false ) {
	const block = at( place );
	const now = select( 'core/block-editor' ).getSelectedBlockClientId();
	if ( block && chosen && now && now !== block.clientId ) {
		return;
	}
	if ( block && ( ! chosen || ! now ) ) {
		dispatch( 'core/block-editor' ).selectBlock( block.clientId );
		reveal( block.clientId );
	}
	if ( tries ) {
		setTimeout( () => choose( place, tries - 1, chosen || !! block ), 300 );
	}
}

// Whether the template lets the content take the block.
const allowed = () => select( 'core/block-editor' ).canInsertBlockType( 'liberonda-forms/form', content() );

// At the end of the content, in one step, so that one Undo takes it away. A form that is there
// already is selected instead. Says whether it added.
function add( form ) {
	const blocks = select( 'core/editor' ).getEditorBlocks();
	const there = shown( blocks, form );
	if ( there ) {
		choose( there );
		return false;
	}
	if ( ! allowed() ) {
		return false;
	}
	dispatch( 'core/editor' ).resetEditorBlocks( [ ...blocks, createBlock( 'liberonda-forms/form', { formId: form } ) ] );
	choose( [ blocks.length ] );
	return true;
}

// Whether the page was saved without content. Not what the editor holds by now: a starter pattern
// may have been chosen in the meantime.
function blank() {
	const saved = select( 'core/editor' ).getCurrentPost().content ?? '';
	return parse( saved.raw ?? saved ).every( ( { name, attributes } ) => 'core/paragraph' === name && ! String( attributes.content || '' ) );
}

function put( form ) {
	if ( ! blank() ) {
		if ( add( form ) ) {
			dispatch( 'core/notices' ).createInfoNotice( __( 'The form was added at the end of the page. Nothing is saved yet: check it, then save the page.', 'liberonda-forms' ), { id: NOTICE } );
		}
		return;
	}
	if ( ! allowed() ) {
		return;
	}
	// A page without content may still be offered a starter pattern, which would replace what is
	// there: the person says when.
	dispatch( 'core/notices' ).createInfoNotice( __( 'Add the form to this page', 'liberonda-forms' ), {
		id: NOTICE,
		actions: [
			{
				label: __( 'Add the form', 'liberonda-forms' ),
				onClick: () => {
					dispatch( 'core/notices' ).removeNotice( NOTICE );
					if ( select( 'core/editor' ).getCurrentPostId() === asked ) {
						add( form );
					}
				},
			},
		],
	} );
}

// Runs once the editor can be asked: it may mount late.
function whenReady( run ) {
	const ready = () => select( 'core/editor' ).__unstableIsEditorReady() && select( 'core/editor' ).getCurrentPostId();
	if ( ready() ) {
		run();
		return;
	}
	const stop = subscribe( () => {
		if ( ready() ) {
			stop();
			run();
		}
	} );
}

// After "Take over" the page is loaded again, without the request: it says so.
function skipped() {
	const kept = JSON.parse( window.sessionStorage.getItem( SKIPPED ) || 'null' );
	if ( ! kept || kept.post !== asked || Date.now() - kept.at > 600000 ) {
		return;
	}
	whenReady( () => setTimeout( () => {
		if ( ! select( 'core/editor' ).isPostLocked() ) {
			window.sessionStorage.removeItem( SKIPPED );
			dispatch( 'core/notices' ).createWarningNotice( __( 'The form was not added: somebody else was editing this page. Add it from the block inserter, or again from Liberonda Forms.', 'liberonda-forms' ), { id: NOTICE } );
		}
	}, 1000 ) );
}

export function insertFromPanel() {
	const form = Number( window.liberondaFormsInsert?.form );
	if ( ! select( 'core/editor' ) ) {
		return;
	}
	if ( ! form ) {
		skipped();
		return;
	}
	delete window.liberondaFormsInsert;
	// The lock of the page, the view of its template and the windows are set just after the editor
	// is ready: it must have been ready and clear twice in a row.
	let calm = 0;
	let tries = 0;
	const look = () => {
		const editor = select( 'core/editor' );
		const ready = editor.__unstableIsEditorReady() && editor.getCurrentPostId() && undefined !== content();
		if ( ready && editor.getCurrentPostId() !== asked ) {
			forget();
			return;
		}
		if ( ready && editor.isPostLocked() ) {
			// Somebody else is writing this page.
			window.sessionStorage.setItem( SKIPPED, JSON.stringify( { post: asked, at: Date.now() } ) );
			forget();
			return;
		}
		calm = ready && ! document.querySelector( '.components-modal__screen-overlay' ) ? calm + 1 : 0;
		// Synced patterns are read first: one of them may hold the form. Not waited for for ever.
		const known = calm > 0 && ( undefined !== shown( editor.getEditorBlocks(), form ) || ++tries > 60 );
		if ( calm < 2 || ! known ) {
			setTimeout( look, 500 );
			return;
		}
		put( form );
		forget();
	};
	setTimeout( look, 500 );
}
