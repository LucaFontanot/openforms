// Answers that are not sent yet: kept in the browser, saved with a link, shown to the owner.
const { test, expect } = require( '@playwright/test' );
const { php, make, unmake, entries, calm } = require( './site' );
const { signIn, axe } = require( './admin-helpers' );

let site;
const address = ( name ) => `/?page_id=${ site.pages[ name ] }`;

test.beforeAll( () => {
	site = make( `
		$doc = static function ( $title, $drafts, $more = array(), $settings = array() ) use ( $f, $req ) {
			return array(
				'title'    => $title,
				'fields'   => array_merge( array(
					$f( 'text', 'who', 'Your name', $req ),
					$f( 'email', 'mail', 'Email' ),
					$f( 'checkboxes', 'pick', 'Pick some', array( 'options' => array( array( 'value' => 'a', 'label' => 'Apple' ), array( 'value' => 'b', 'label' => 'Bread' ) ) ) ),
					$f( 'text', 'secret', 'Health note', array( 'sensitive' => true ) ),
				), $more ),
				'settings' => array( 'drafts' => $drafts ) + $settings,
			);
		};
		$forms['browser'] = $make( $doc( 'E2E draft browser', array( 'browser' => true ) ) );
		$forms['later']   = $make( $doc( 'E2E draft later', array( 'later' => true ), array( $f( 'page', 'two', 'Second' ), $f( 'text', 'town', 'Your town' ), $f( 'radio', 'size', 'Size', array( 'options' => array( array( 'value' => 's', 'label' => 'Small' ), array( 'value' => 'l', 'label' => 'Large' ) ) ) ) ) ) );
		$forms['one']     = $make( $doc( 'E2E draft one', array( 'browser' => true ), array(), array( 'display' => array( 'mode' => 'one' ) ) ) );
		$forms['owner']   = $make( $doc( 'E2E draft owner', array( 'unfinished' => true, 'consent_field' => 'yes' ), array( $f( 'toggle', 'yes', 'You may read this before I send it' ) ) ) );
		$forms['rows']    = $make( $doc( 'E2E draft rows', array( 'browser' => true, 'later' => true ), array( $f( 'repeater', 'people', 'People', array( 'max_rows' => 5, 'fields' => array( $f( 'text', 'first', 'First name' ), $f( 'number', 'age', 'Age' ) ) ) ) ) ) );
		$pages['parts']   = $page( 'draft-parts', '[liberonda_forms_part form="' . $forms['browser'] . '" part="field" key="who"]<p>Between</p>[liberonda_forms_part form="' . $forms['browser'] . '" part="field" key="pick"][liberonda_forms_part form="' . $forms['browser'] . '" part="messages"][liberonda_forms_part form="' . $forms['browser'] . '" part="submit"]' );
		foreach ( $forms as $name => $id ) {
			$pages[ $name ] = $page( 'draft-' . $name, '[liberonda_forms id="' . $id . '"]' );
		}
		$pages['popup'] = $page( 'draft-popup', '[liberonda_forms id="' . $forms['later'] . '" display="popup" button="Open it"]' );
	` );
} );
test.beforeEach( () => calm() );
test.afterAll( () => unmake( site ) );

const count = ( name ) => Number( php( `global $wpdb; echo (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id = %d', Liberonda\\Forms\\Install::table( 'drafts' ), ${ site.forms[ name ] } ) );` ).trim() );
const kept = ( page, name ) => page.evaluate( ( key ) => window.localStorage.getItem( key ), 'lbf-draft-' + site.forms[ name ] );

test( 'the browser keeps the answers and asks before putting them back', async ( { page } ) => {
	const asked = [];
	page.on( 'request', ( r ) => r.url().includes( '/draft/' ) && asked.push( r.url() ) );
	await page.goto( address( 'browser' ) );
	await expect( page.locator( '.lbf-draft-bar' ) ).toBeHidden();
	await page.getByLabel( /Your name/ ).fill( 'Ada' );
	await page.getByLabel( 'Bread' ).check();
	await page.getByLabel( /Health note/ ).fill( 'nobody must know' );
	await expect.poll( () => kept( page, 'browser' ) ).toContain( 'Ada' );
	expect( await kept( page, 'browser' ) ).not.toContain( 'nobody must know' );

	await page.goto( address( 'browser' ) );
	const bar = page.locator( '.lbf-draft-bar' );
	await expect( bar ).toContainText( 'We kept your answers.' );
	await expect( page.getByLabel( /Your name/ ) ).toHaveValue( '' );
	await axe( 'the bar', '.lbf', page );
	await bar.getByRole( 'button', { name: 'Continue' } ).click();
	await expect( page.getByLabel( /Your name/ ) ).toHaveValue( 'Ada' );
	await expect( page.getByLabel( 'Bread' ) ).toBeChecked();
	await expect( page.getByLabel( 'Apple' ) ).not.toBeChecked();
	await expect( bar ).toContainText( 'Health note' );

	await page.getByRole( 'button', { name: 'Send' } ).click();
	await expect( page.locator( '.lbf-confirmation' ) ).toBeVisible();
	expect( await kept( page, 'browser' ) ).toBeNull();
	expect( asked ).toHaveLength( 0 );
	expect( await page.context().cookies() ).toHaveLength( 0 );
} );

test( '"Start again" forgets', async ( { page } ) => {
	await page.goto( address( 'browser' ) );
	await page.getByLabel( /Your name/ ).fill( 'Ada' );
	await expect.poll( () => kept( page, 'browser' ) ).toContain( 'Ada' );
	await page.goto( address( 'browser' ) );
	await page.getByRole( 'button', { name: 'Start again' } ).click();
	await expect( page.locator( '.lbf-draft-bar' ) ).toBeHidden();
	await expect( page.getByLabel( /Your name/ ) ).toHaveValue( '' );
	expect( await kept( page, 'browser' ) ).toBeNull();
} );

test( 'a link continues on another device, on the page where the person was', async ( { page, browser } ) => {
	await page.goto( address( 'later' ) );
	await page.getByLabel( /Your name/ ).fill( 'Ada' );
	await page.getByRole( 'button', { name: 'Next' } ).click();
	await page.getByLabel( /Your town/ ).fill( 'London' );
	await page.getByLabel( 'Large' ).check();
	await page.getByRole( 'button', { name: 'Save and continue later' } ).click();
	const dialog = page.getByRole( 'dialog', { name: 'Your answers are saved' } );
	await expect( dialog ).toBeVisible();
	await axe( 'the box of the link', '.lbf', page );
	const link = await dialog.getByLabel( 'Your link' ).inputValue();
	expect( link ).toMatch( /#lbf-draft=\d+\.[0-9a-f]{64}$/ );
	await page.keyboard.press( 'Escape' );
	await expect( page.getByRole( 'button', { name: 'Save and continue later' } ) ).toBeFocused();
	expect( count( 'later' ) ).toBe( 1 );

	const other = await ( await browser.newContext() ).newPage();
	await other.goto( link );
	await expect( other.locator( '.lbf-draft-bar' ) ).toContainText( 'Your answers are back.' );
	await expect( other.getByLabel( /Your town/ ) ).toBeVisible();
	await expect( other.getByLabel( /Your town/ ) ).toHaveValue( 'London' );
	await expect( other.getByLabel( 'Large' ) ).toBeChecked();
	expect( other.url() ).not.toContain( 'lbf-draft' );
	await other.getByRole( 'button', { name: 'Send' } ).click();
	await expect( other.locator( '.lbf-confirmation' ) ).toBeVisible();
	expect( entries( site.forms.later )[ 0 ] ).toMatchObject( { who: 'Ada', town: 'London', size: 'l' } );
	expect( count( 'later' ) ).toBe( 0 );
	await other.context().close();
} );

test( 'the link is sent by e-mail, and opens a form in a pop-up', async ( { page } ) => {
	await page.goto( address( 'popup' ) );
	await page.getByRole( 'link', { name: 'Open it' } ).click();
	await page.getByLabel( /Your name/ ).fill( 'Bea' );
	await page.getByRole( 'button', { name: 'Save and continue later' } ).click();
	const dialog = page.getByRole( 'dialog', { name: 'Your answers are saved' } );
	const mail = dialog.getByRole( 'textbox', { name: /e-mail address/ } );
	await mail.fill( 'nobody' );
	await mail.press( 'Enter' );
	await expect( dialog ).toContainText( 'Enter a valid e-mail address.' );
	await mail.fill( 'bea-draft@example.test' );
	await mail.press( 'Enter' );
	await expect( dialog ).toContainText( 'If the address is right' );
	const link = await dialog.getByLabel( 'Your link' ).inputValue();
	await page.goto( 'about:blank' );
	await page.goto( link );
	await expect( page.getByLabel( /Your name/ ) ).toBeVisible();
	await expect( page.getByLabel( /Your name/ ) ).toHaveValue( 'Bea' );
	php( `global $wpdb; $wpdb->delete( Liberonda\\Forms\\Install::table( 'mail' ), array( 'form_id' => ${ site.forms.later } ) );` );
} );

test( 'the rows of a group come back, as many as there were', async ( { page } ) => {
	await page.goto( address( 'rows' ) );
	await page.getByLabel( /Your name/ ).fill( 'Ada' );
	const first = page.locator( '[name$="[first]"]' );
	await first.nth( 0 ).fill( 'Bob' );
	await page.locator( '.lbf-row-add' ).click();
	await first.nth( 1 ).fill( 'Cleo' );
	await page.locator( '[name$="[age]"]' ).nth( 1 ).fill( '7' );
	await expect.poll( () => kept( page, 'rows' ) ).toContain( 'Cleo' );
	await page.getByRole( 'button', { name: 'Save and continue later' } ).click();
	const link = await page.getByRole( 'dialog', { name: 'Your answers are saved' } ).getByLabel( 'Your link' ).inputValue();
	await page.evaluate( () => window.localStorage.clear() );
	await page.goto( 'about:blank' );
	await page.goto( link );
	await expect( page.locator( '.lbf-draft-bar' ) ).toContainText( 'Your answers are back.' );
	await expect( first ).toHaveCount( 2 );
	await expect( first.nth( 1 ) ).toHaveValue( 'Cleo' );
	await expect( page.locator( '[name$="[age]"]' ).nth( 1 ) ).toHaveValue( '7' );
} );

test( 'a form in parts keeps its answers too', async ( { page } ) => {
	await page.goto( address( 'parts' ) );
	await page.getByLabel( /Your name/ ).fill( 'Dora' );
	await page.getByLabel( 'Apple' ).check();
	await expect.poll( () => kept( page, 'browser' ) ).toContain( 'Dora' );
	await page.goto( address( 'parts' ) );
	await page.locator( '.lbf-draft-bar' ).getByRole( 'button', { name: 'Continue' } ).click();
	await expect( page.getByLabel( /Your name/ ) ).toHaveValue( 'Dora' );
	await expect( page.getByLabel( 'Apple' ) ).toBeChecked();
} );

test( 'one question at a time goes on after the last answer', async ( { page } ) => {
	await page.goto( address( 'one' ) );
	await page.getByLabel( /Your name/ ).fill( 'Cleo' );
	await expect.poll( () => kept( page, 'one' ) ).toContain( 'Cleo' );
	await page.goto( address( 'one' ) );
	await page.locator( '.lbf-draft-bar' ).getByRole( 'button', { name: 'Continue' } ).click();
	await expect( page.getByLabel( /Email/ ) ).toBeVisible();
	await expect( page.getByLabel( /Your name/ ) ).toHaveValue( 'Cleo' );
} );

test( 'the owner reads only what the visitor agreed to, and can keep it', async ( { page, browser } ) => {
	const visitor = await ( await browser.newContext() ).newPage();
	await visitor.goto( address( 'owner' ) );
	await visitor.getByLabel( /Your name/ ).fill( 'Dora' );
	await visitor.waitForTimeout( 6000 );
	expect( count( 'owner' ) ).toBe( 0 );
	await visitor.getByLabel( /You may read this/ ).check();
	await expect.poll( () => count( 'owner' ), { timeout: 15000 } ).toBe( 1 );
	await visitor.context().close();

	await signIn( page, 'admin', 'admin' );
	await page.goto( `/wp-admin/admin.php?page=liberonda-forms-entries&view=unfinished&form_id=${ site.forms.owner }` );
	await page.getByRole( 'button', { name: /Unfinished entry/ } ).click();
	await expect( page.getByRole( 'dialog' ) ).toContainText( 'Dora' );
	await axe( 'an unfinished entry', '#lbf-app', page );
	await page.getByRole( 'button', { name: 'Keep as an entry' } ).click();
	await page.waitForURL( /entry=\d+/ );
	expect( entries( site.forms.owner )[ 0 ].who ).toBe( 'Dora' );
	expect( count( 'owner' ) ).toBe( 0 );
} );

test.describe( 'without JavaScript', () => {
	test.use( { javaScriptEnabled: false } );
	test( 'the button gives a page with the link, which the form takes back', async ( { page } ) => {
		await page.goto( address( 'later' ) );
		await page.getByLabel( /Your name/ ).fill( 'Eve' );
		await page.getByRole( 'button', { name: 'Save and continue later' } ).click();
		await expect( page.getByRole( 'heading', { name: 'Your answers are saved' } ) ).toBeVisible();
		const link = await page.getByLabel( 'Your link' ).inputValue();
		await page.goto( address( 'later' ) );
		await page.getByLabel( /Paste the link here/ ).fill( link );
		await page.getByRole( 'button', { name: 'Continue', exact: true } ).click();
		await expect( page.getByLabel( /Your name/ ) ).toHaveValue( 'Eve' );
		await page.getByRole( 'button', { name: 'Send' } ).click();
		await expect( page.locator( '.lbf-confirmation' ) ).toBeVisible();
		expect( entries( site.forms.later )[ 0 ].who ).toBe( 'Eve' );
	} );
} );
