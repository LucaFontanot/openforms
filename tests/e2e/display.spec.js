// The ways a form shows: one question at a time, over the page, on an address of its own.
const { test, expect } = require( '@playwright/test' );
const { make, unmake, calm } = require( './site' );
const { signIn } = require( './admin-helpers' );

let site;

test.beforeAll( () => {
	site = make( `
		$fields = array(
			$f( 'text', 'who', 'Your name', $req ),
			$f( 'radio', 'how', 'How did you find us', array( 'options' => array( array( 'value' => 'web', 'label' => 'On the web' ), array( 'value' => 'friend', 'label' => 'From a friend' ) ) ) ),
			$f( 'text', 'friend', 'Name of the friend', array( 'logic' => array( array( 'action' => 'show', 'when' => $when( 'how', 'friend' ) ) ) ) ),
			$f( 'textarea', 'note', 'Anything else' ),
		);
		$forms['one'] = $make( array( 'title' => 'E2E one', 'fields' => $fields, 'settings' => array( 'display' => array( 'mode' => 'one', 'review' => true, 'page' => true, 'one' => array( 'welcome' => true ), 'welcome_title' => 'A few questions' ) ) ) );
		$forms['popup'] = $make( array( 'title' => 'E2E popup', 'fields' => array( $fields[0] ), 'settings' => array( 'display' => array( 'layer' => array( 'way' => 'popup' ), 'layer_title' => 'Write to us' ) ) ) );
		$pages['one'] = $page( 'display-one', '[liberonda_forms id="' . $forms['one'] . '"]' );
		$pages['popup'] = $page( 'display-popup', '[liberonda_forms id="' . $forms['popup'] . '" display="popup" button="Open it"]' );
		$pages['auto'] = $page( 'display-auto', 'Nothing here' );
		$forms['auto'] = $make( array( 'title' => 'E2E auto', 'fields' => array( $fields[0] ), 'settings' => array( 'display' => array(
			'layer' => array( 'way' => 'slide' ), 'layer_title' => 'By itself',
			'opens' => array( 'after' => true, 'seconds' => 1 ), 'stops' => array( 'again' => 'visit' ),
			'where' => array( 'pages' => 'some', 'only' => array( array( 'kind' => 'post', 'value' => $pages['auto'] ) ) ),
		) ) ) );
	` );
} );
test.beforeEach( () => calm() );
test.afterAll( () => unmake( site ) );

const open = ( page, name ) => page.goto( `/?page_id=${ site.pages[ name ] }` );

test( 'asks one question at a time, with the keyboard, and shows the answers before sending', async ( { page } ) => {
	await open( page, 'one' );
	await expect( page.getByRole( 'heading', { name: 'A few questions' } ) ).toBeVisible();
	await expect( page.getByLabel( /^Your name/ ) ).toBeHidden();
	await page.getByRole( 'button', { name: 'Start' } ).click();

	const who = page.getByLabel( /^Your name/ );
	await expect( who ).toBeFocused();
	await expect( page.getByText( 'On the web' ) ).toBeHidden();
	await page.keyboard.press( 'Enter' );
	await expect( page.locator( '.lbf-error' ) ).toBeVisible();
	await expect( who ).toBeFocused();
	await who.fill( 'Ada' );
	await page.keyboard.press( 'Enter' );

	// A letter chooses and goes on; the rule brings the question about the friend.
	await expect( page.getByLabel( 'On the web' ) ).toBeFocused();
	await page.keyboard.press( 'b' );
	await expect( page.getByRole( 'textbox', { name: 'Name of the friend' } ) ).toBeFocused();
	await page.keyboard.type( 'Grace' );
	await page.keyboard.press( 'Enter' );
	await expect( page.getByRole( 'textbox', { name: 'Anything else' } ) ).toBeFocused();
	await page.keyboard.press( 'Enter' );
	await expect( page.getByRole( 'textbox', { name: 'Anything else' } ) ).toBeVisible();
	await page.keyboard.press( 'Control+Enter' );

	await expect( page.getByRole( 'heading', { name: 'Check your answers' } ) ).toBeVisible();
	await expect( page.locator( '[data-lbf-page="liberonda_forms_review"]' ) ).toContainText( 'Grace' );
	await page.getByRole( 'button', { name: /Change: Your name/ } ).click();
	await expect( who ).toBeFocused();
	await who.fill( 'Ada L' );
	await page.keyboard.press( 'Enter' );
	await expect( page.locator( '[data-lbf-page="liberonda_forms_review"]' ) ).toContainText( 'Ada L' );

	await page.waitForTimeout( 2000 );
	await page.locator( '.lbf-submit' ).click();
	await expect( page.locator( '.lbf-confirmation' ) ).toBeVisible();
	await expect( page.locator( '.lbf-one-bar' ) ).toBeHidden();
} );

test( 'without JavaScript the whole form is there', async ( { browser } ) => {
	const context = await browser.newContext( { javaScriptEnabled: false } );
	const page = await context.newPage();
	await open( page, 'one' );
	await expect( page.getByLabel( /^Your name/ ) ).toBeVisible();
	await expect( page.getByRole( 'textbox', { name: 'Anything else' } ) ).toBeVisible();
	await open( page, 'popup' );
	await page.getByRole( 'link', { name: 'Open it' } ).click();
	await expect( page.getByLabel( /^Your name/ ) ).toBeVisible();
	await context.close();
} );

test( 'the pop-up is a dialog, loads the form when it opens and gives the focus back', async ( { page } ) => {
	const asked = [];
	page.on( 'request', ( request ) => asked.push( request.url() ) );
	await open( page, 'popup' );
	expect( asked.some( ( url ) => /\/public\/form[.\w-]*\.js/.test( url ) ) ).toBe( false );
	const button = page.getByRole( 'link', { name: 'Open it' } );
	await button.click();

	const box = page.getByRole( 'dialog', { name: 'Write to us' } );
	await expect( box.getByLabel( /^Your name/ ) ).toBeVisible();
	await expect( box ).toHaveAttribute( 'aria-modal', 'true' );
	expect( asked.some( ( url ) => /\/public\/form[.\w-]*\.js/.test( url ) ) ).toBe( true );
	for ( let i = 0; i < 12; i++ ) {
		await page.keyboard.press( 'Tab' );
		expect( await box.evaluate( ( el ) => el.contains( document.activeElement ) ) ).toBe( true );
	}
	await page.keyboard.press( 'Escape' );
	await expect( box ).toBeHidden();
	await expect( button ).toBeFocused();

	await button.click();
	await box.getByLabel( /^Your name/ ).fill( 'Ada' );
	await page.waitForTimeout( 3000 );
	await box.locator( '.lbf-submit' ).click();
	await expect( box.locator( '.lbf-confirmation' ) ).toBeVisible();
	expect( await page.context().cookies() ).toEqual( [] );
} );

test( 'opens by itself once per visit, only on its page', async ( { page } ) => {
	await open( page, 'auto' );
	const box = page.getByRole( 'dialog', { name: 'By itself' } );
	await expect( box ).toBeVisible();
	await box.getByRole( 'button', { name: 'Close' } ).click();
	await expect( box ).toBeHidden();
	await page.reload();
	await page.waitForTimeout( 2500 );
	await expect( box ).toBeHidden();
	await open( page, 'popup' );
	await expect( page.locator( `[data-lbf-layer="${ site.forms.auto }"]` ) ).toHaveCount( 0 );
} );

test( 'on a phone a strip comes first', async ( { page } ) => {
	await page.setViewportSize( { width: 375, height: 700 } );
	await open( page, 'auto' );
	const strip = page.locator( '.lbf-layer-strip' );
	await expect( strip ).toBeVisible();
	expect( ( await strip.boundingBox() ).height ).toBeLessThan( 120 );
	await strip.getByRole( 'button', { name: 'Open the form' } ).click();
	await expect( page.getByRole( 'dialog', { name: 'By itself' } ).getByLabel( /^Your name/ ) ).toBeVisible();
	expect( await page.evaluate( () => document.documentElement.scrollWidth <= window.innerWidth ) ).toBe( true );
} );

test( 'has an address of its own only when the owner wants one', async ( { page } ) => {
	expect( ( await page.goto( `/?liberonda_form=${ site.forms.one }` ) ).status() ).toBe( 200 );
	await expect( page.getByRole( 'button', { name: 'Start' } ) ).toBeVisible();
	await expect( page.locator( 'header, footer' ) ).toHaveCount( 0 );
	expect( ( await page.goto( `/?liberonda_form=${ site.forms.popup }` ) ).status() ).toBe( 404 );
} );

test( 'the panel offers the ways and shows a sample', async ( { page } ) => {
	await signIn( page, 'admin', 'admin' );
	await page.goto( `/wp-admin/admin.php?page=liberonda-forms&form=${ site.forms.popup }` );
	await page.getByRole( 'tab', { name: 'Display' } ).click();
	await expect( page.getByRole( 'radio', { name: /Pop-up/ } ) ).toBeChecked();
	await expect( page.frameLocator( 'iframe[name="lbf-a-show"]' ).getByRole( 'dialog' ) ).toBeVisible();
	await page.getByText( 'Side panel', { exact: true } ).click();
	await expect( page.getByText( /display="panel"/ ) ).toBeVisible();
	await expect( page.frameLocator( 'iframe[name="lbf-a-show"]' ).locator( '.lbf-layer-way-panel' ) ).toBeVisible();
} );
