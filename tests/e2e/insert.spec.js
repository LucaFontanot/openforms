// "Add to an existing page": the block editor opened from the panel gets the form block, unsaved.
const { test, expect: patient } = require( '@playwright/test' );
const { php, make, unmake, install, uninstall, editorPreferences } = require( './site' );

const FIXTURES = `
$forms['form'] = $make( array( 'title' => 'E2E insert', 'fields' => array( $f( 'text', 'who', 'Your name' ) ) ) );
$text = '<!-- wp:paragraph --><p>Before.</p><!-- /wp:paragraph -->';
$pages['plain'] = $page( 'insert', $text );
$pages['empty'] = $page( 'insempty', '' );
$pages['has'] = $page( 'inserted', $text . '<!-- wp:group --><div class="wp-block-group">' . $block( 'form', array( 'formId' => $forms['form'] ) ) . '</div><!-- /wp:group -->' . $text );
$pattern = wp_insert_post( array( 'post_type' => 'wp_block', 'post_status' => 'publish', 'post_title' => 'E2E insert pattern', 'post_content' => wp_slash( $block( 'form', array( 'formId' => $forms['form'] ) ) ) ) );
$pages['pattern'] = $pattern;
$pages['synced'] = $page( 'inssynced', $text . '<!-- wp:block {"ref":' . $pattern . '} /-->' );
$pages['shortcode'] = $page( 'inscode', '<!-- wp:shortcode -->[openforms id="' . $forms['form'] . '"]<!-- /wp:shortcode -->' . $text );
`;

let site;

test.beforeAll( () => {
	install();
	site = make( FIXTURES );
} );
// OPF_THROTTLE=6 runs these on a browser that many times slower, with slow REST answers.
const SLOW = Number( process.env.OPF_THROTTLE || 0 );
const expect = patient.configure( { timeout: SLOW ? 60000 : 5000 } );
let trace = [];
let older = false;
test.beforeAll( () => {
	older = '1' === php( `echo (int) version_compare( get_bloginfo( 'version' ), '6.8', '<' );` ).trim();
} );

test.beforeEach( async ( { page }, info ) => {
	editorPreferences();
	trace = [];
	const note = ( line ) => trace.push( `${ new Date().toISOString().slice( 11, 23 ) } ${ line }` );
	page.on( 'pageerror', ( error ) => note( 'pageerror ' + error.message ) );
	page.on( 'console', ( message ) => [ 'error', 'warning' ].includes( message.type() ) && note( 'console ' + message.text().slice( 0, 300 ) ) );
	page.on( 'requestfailed', ( request ) => note( 'failed ' + request.url() + ' ' + request.failure()?.errorText ) );
	page.on( 'response', ( response ) => response.status() >= 400 && note( response.status() + ' ' + response.url() ) );
	if ( SLOW ) {
		info.setTimeout( 60000 * SLOW );
		const session = await page.context().newCDPSession( page );
		await session.send( 'Emulation.setCPUThrottlingRate', { rate: SLOW } );
		await page.route( /rest_route|\/wp-json\//, async ( route ) => {
			await new Promise( ( done ) => setTimeout( done, 800 ) );
			await route.fallback();
		} );
	}
} );
test.afterEach( async ( {}, info ) => {
	if ( info.status !== info.expectedStatus ) {
		await info.attach( 'trace', { body: trace.join( '\n' ), contentType: 'text/plain' } );
		console.log( trace.join( '\n' ) );
	}
} );
test.afterAll( () => {
	editorPreferences();
	unmake( site );
	php( `$user = get_user_by( 'login', 'opf-e2e-other' ); if ( $user ) { require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( $user->ID ); }` );
	uninstall();
} );

// Logs in, asks the panel's route for the address, and opens it.
async function openFromPanel( page, post, extra = '' ) {
	await page.goto( '/wp-login.php' );
	await page.getByLabel( 'Username or Email Address' ).fill( 'admin' );
	await page.locator( '#user_pass' ).fill( 'admin' );
	await page.getByRole( 'button', { name: 'Log In' } ).click();
	await page.waitForURL( '**/wp-admin/**' );
	const nonce = await ( await page.request.get( '/wp-admin/admin-ajax.php?action=rest-nonce' ) ).text();
	const place = await ( await page.request.get( `/?rest_route=/openforms/v1/admin/forms/${ site.forms.form }/place&post=${ post }`, { headers: { 'X-WP-Nonce': nonce } } ) ).json();
	const errors = [];
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );
	await page.goto( place.url + extra );
	await page.waitForFunction( () => window.wp?.data?.select( 'core/editor' )?.__unstableIsEditorReady() );
	return errors;
}

// Names of the blocks of the page's content, and which one is selected.
const state = ( page ) =>
	page.evaluate( () => {
		const editor = window.wp.data.select( 'core/editor' );
		const chosen = window.wp.data.select( 'core/block-editor' ).getSelectedBlock();
		const all = ( blocks ) => blocks.flatMap( ( block ) => [ block.name, ...all( block.innerBlocks ) ] );
		return { blocks: all( editor.getEditorBlocks() ), selected: chosen?.name || null, form: chosen?.attributes.formId || null, dirty: editor.isEditedPostDirty() };
	} );

const settle = ( page ) => page.waitForTimeout( 1500 );
const notice = ( page ) => page.getByRole( 'region', { name: 'Editor content' } ).getByText( 'Nothing is saved yet' );
const saved = () => php( `echo get_post( ${ site.pages.plain } )->post_content;` );

for ( const [ name, extra ] of [ [ 'alone', '' ], [ 'inside its template', '&opf_template=1' ] ] ) {
	test( `the form goes to the end of the page ${ name }, selected, not saved; undo takes it away`, async ( { page } ) => {
		test.skip( older && !! extra, 'This WordPress cannot open a page inside its template.' );
		const errors = await openFromPanel( page, site.pages.plain, extra );
		await expect( notice( page ) ).toBeVisible();
		// The canvas, and with it the selection, follows the content a moment later.
		await expect.poll( async () => ( await state( page ) ).selected ).toBe( 'openforms/form' );
		expect( await state( page ) ).toEqual( { blocks: [ 'core/paragraph', 'openforms/form' ], selected: 'openforms/form', form: site.forms.form, dirty: true } );
		await expect( page.frameLocator( 'iframe[name="editor-canvas"]' ).locator( '[data-type="openforms/form"]' ) ).toBeInViewport();
		expect( saved() ).not.toContain( 'openforms' );
		expect( page.url() ).not.toContain( 'openforms_' );
		expect( await page.evaluate( () => window.wp.data.select( 'core/editor' ).getRenderingMode() ) ).toBe( extra ? 'template-locked' : 'post-only' );
		await page.evaluate( () => window.wp.data.dispatch( 'core/editor' ).undo() );
		await settle( page );
		expect( ( await state( page ) ).blocks ).toEqual( [ 'core/paragraph' ] );
		await expect( page.frameLocator( 'iframe[name="editor-canvas"]' ).locator( '[data-type="openforms/form"]' ) ).toHaveCount( 0 );

		// Loaded again, it is not added again.
		page.on( 'dialog', ( dialog ) => dialog.accept() );
		await page.reload();
		await page.waitForFunction( () => window.wp?.data?.select( 'core/editor' )?.__unstableIsEditorReady() );
		await settle( page );
		expect( ( await state( page ) ).blocks ).toEqual( [ 'core/paragraph' ] );
		expect( errors ).toEqual( [] );
	} );
}

// An empty page is never written to by itself: a notice offers it. The window of starter patterns
// may come at once or later; held back here, as on a slow site.
async function emptyPage( page, delay ) {
	editorPreferences( true );
	await page.route( /block-patterns(%2F|\/)patterns/, async ( route ) => {
		await new Promise( ( done ) => setTimeout( done, delay ) );
		await route.continue().catch( () => {} );
	} );
	const errors = await openFromPanel( page, site.pages.empty );
	const patterns = page.getByRole( 'dialog', { name: 'Choose a pattern' } );
	// Before 6.8 the window is offered for new pages only.
	if ( older ) {
		await expect( offer( page ) ).toBeVisible();
		return { patterns: null, errors };
	}
	await expect( patterns ).toBeVisible( { timeout: delay + 15000 } );
	return { patterns, errors };
}
const forms = async ( page ) => ( await state( page ) ).blocks.filter( ( block ) => 'openforms/form' === block ).length;
const last = ( page ) => page.evaluate( () => window.wp.data.select( 'core/editor' ).getEditorBlocks().at( -1 )?.name );
const offer = ( page ) => page.getByRole( 'button', { name: 'Add the form', exact: true } );
const undo = ( page ) => page.evaluate( () => window.wp.data.dispatch( 'core/editor' ).undo() );
// On the canvas too, not only in the post's content.
const drawn = ( page ) => page.frameLocator( 'iframe[name="editor-canvas"]' ).locator( '[data-type="openforms/form"]' );

for ( const delay of [ 0, 8000 ] ) {
	for ( const choice of [ 'chosen', 'closed' ] ) {
		test( `an empty page, patterns after ${ delay / 1000 } s, window ${ choice }: the form comes with the button, once, one undo`, async ( { page } ) => {
			const { patterns, errors } = await emptyPage( page, delay );
			if ( patterns ) {
				if ( 'chosen' === choice ) {
					await patterns.getByRole( 'option' ).first().click();
				} else {
					await patterns.getByRole( 'button', { name: 'Close' } ).click();
				}
				await expect( patterns ).toBeHidden();
			}
			await expect( offer( page ) ).toBeVisible();
			await settle( page );
			expect( await forms( page ) ).toBe( 0 );
			const before = ( await state( page ) ).blocks;
			await offer( page ).click();
			await expect( drawn( page ) ).toHaveCount( 1 );
			expect( await forms( page ) ).toBe( 1 );
			expect( await last( page ) ).toBe( 'openforms/form' );
			await expect( offer( page ) ).toHaveCount( 0 );
			await undo( page );
			await expect( drawn( page ) ).toHaveCount( 0 );
			await settle( page );
			expect( ( await state( page ) ).blocks ).toEqual( before );
			expect( errors ).toEqual( [] );
		} );
	}
}

test( 'an empty page: added with the button and removed, it stays removed after saving', async ( { page } ) => {
	await openFromPanel( page, site.pages.empty );
	await offer( page ).click();
	await expect( drawn( page ) ).toHaveCount( 1 );
	await page.evaluate( () => window.wp.data.dispatch( 'core/block-editor' ).removeBlocks( window.wp.data.select( 'core/block-editor' ).getBlocksByName( 'openforms/form' ) ) );
	await page.evaluate( () => window.wp.data.dispatch( 'core/editor' ).savePost() );
	await page.keyboard.press( 'ControlOrMeta+k' );
	await page.keyboard.press( 'Escape' );
	await settle( page );
	expect( await forms( page ) ).toBe( 0 );
	php( `wp_update_post( array( 'ID' => ${ site.pages.empty }, 'post_content' => '' ) );` );
} );

test( 'a synced pattern that holds the form: it is selected, nothing added', async ( { page } ) => {
	await page.route( /wp(%2F|\/)v2(%2F|\/)blocks(%2F|\/)\d+/, async ( route ) => {
		await new Promise( ( done ) => setTimeout( done, 4000 ) );
		await route.continue().catch( () => {} );
	} );
	await openFromPanel( page, site.pages.synced );
	await page.waitForTimeout( 7000 );
	const now = await state( page );
	// Older editors list the pattern's own block inside it: only the page's blocks count here.
	expect( await page.evaluate( () => window.wp.data.select( 'core/editor' ).getEditorBlocks().map( ( block ) => block.name ) ) ).toEqual( [ 'core/paragraph', 'core/block' ] );
	expect( now.selected ).toBe( 'core/block' );
	expect( now.dirty ).toBe( false );
	await expect( notice( page ) ).toHaveCount( 0 );
} );

for ( const name of [ 'has', 'shortcode' ] ) {
	test( `a page that shows the form already (${ name }): that block is selected`, async ( { page } ) => {
		await openFromPanel( page, site.pages[ name ] );
		await expect.poll( async () => ( await state( page ) ).selected ).toBe( 'has' === name ? 'openforms/form' : 'core/shortcode' );
		const now = await state( page );
		expect( now.blocks.filter( ( block ) => 'openforms/form' === block || 'core/shortcode' === block ) ).toHaveLength( 1 );
		expect( now.selected ).toBe( 'has' === name ? 'openforms/form' : 'core/shortcode' );
		expect( now.dirty ).toBe( false );
		await expect( notice( page ) ).toHaveCount( 0 );
	} );
}

test( 'a template that takes no blocks: nothing happens', async ( { page } ) => {
	await openFromPanel( page, site.pages.plain, '&opf_lock=1' );
	await settle( page );
	expect( await state( page ) ).toMatchObject( { blocks: [ 'core/paragraph' ], dirty: false } );
	await expect( notice( page ) ).toHaveCount( 0 );
} );

test( 'a page somebody else is editing: nothing happens', async ( { page } ) => {
	php( `$id = username_exists( 'opf-e2e-other' ) ?: wp_insert_user( array( 'user_login' => 'opf-e2e-other', 'user_pass' => wp_generate_password(), 'role' => 'editor' ) );
		update_post_meta( ${ site.pages.plain }, '_edit_lock', time() . ':' . $id );` );
	await openFromPanel( page, site.pages.plain );
	await settle( page );
	expect( await state( page ) ).toMatchObject( { blocks: [ 'core/paragraph' ], dirty: false } );
	await expect( notice( page ) ).toHaveCount( 0 );
	await page.getByRole( 'link', { name: 'Take over' } ).or( page.getByRole( 'button', { name: 'Take over' } ) ).click();
	await expect( page.getByRole( 'region', { name: 'Editor content' } ).getByText( 'The form was not added' ) ).toBeVisible( { timeout: 30000 } );
	expect( ( await state( page ) ).blocks ).toEqual( [ 'core/paragraph' ] );
	php( `delete_post_meta( ${ site.pages.plain }, '_edit_lock' );` );
} );
