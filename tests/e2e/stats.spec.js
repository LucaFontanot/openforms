// Statistics: a visit is counted from a real page, and the panel shows it.
const { test, expect } = require( '@playwright/test' );
const { php, make, unmake, calm } = require( './site' );
const { signIn, axe } = require( './admin-helpers' );

// The browser of the tests says that it is a program: here it is a visitor.
const VISITOR = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Safari/537.36';
// What leaves while a page closes carries the name the browser was started with.
test.use( { launchOptions: { args: [ '--user-agent=' + VISITOR ] } } );
let site;

test.beforeAll( () => {
	site = make( `
		$forms['stats'] = $make( array(
			'title'  => 'E2E stats',
			'fields' => array( $f( 'text', 'who', 'Your name', $req ), $f( 'text', 'town', 'Your town' ), $f( 'radio', 'pick', 'Pick one', array( 'options' => array( array( 'value' => 'a', 'label' => 'Apple' ), array( 'value' => 'b', 'label' => 'Bread' ) ) ) ) ),
		) );
		$pages['stats'] = $page( 'stats', '<p style="height:200vh">Far down</p>[liberonda_forms id="' . $forms['stats'] . '"]' );
	` );
} );
test.beforeEach( () => calm() );
test.afterAll( () => unmake( site ) );

const count = ( kind, item = '' ) => Number( php( `global $wpdb; echo (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(n) FROM %i WHERE form_id = %d AND kind = %s AND item = %s', Liberonda\\Forms\\Install::table( 'stats' ), ${ site.forms.stats }, '${ kind }', '${ item }' ) );` ).trim() );

test.describe( 'a visitor', () => {
	test.use( { userAgent: VISITOR } );
	test( 'is counted when the form comes into sight, begins and leaves', async ( { page } ) => {
		await page.addInitScript( () => Object.defineProperty( Navigator.prototype, 'webdriver', { get: () => false } ) );
		const told = [];
		page.on( 'request', ( r ) => r.url().includes( '/seen' ) && told.push( r.postData() ) );
		await page.goto( `/?page_id=${ site.pages.stats }` );
		await page.waitForTimeout( 1500 );
		expect( told ).toHaveLength( 0 );

		await page.getByLabel( /Your name/ ).scrollIntoViewIfNeeded();
		await expect.poll( () => count( 'view' ) ).toBe( 1 );
		expect( await page.context().cookies() ).toHaveLength( 0 );

		await page.getByLabel( /Your name/ ).fill( 'Ada' );
		await page.getByLabel( /Your town/ ).fill( 'London' );
		await expect.poll( () => count( 'start' ) ).toBe( 1 );
		await page.goto( 'about:blank' );
		await expect.poll( () => count( 'last', 'town' ) ).toBe( 1 );
		expect( told.join() ).not.toContain( 'London' );
	} );
} );

test( 'the panel shows visits and answers', async ( { page } ) => {
	php( `
		$id = ${ site.forms.stats };
		Liberonda\\Forms\\Stats\\Store::add( $id, wp_date( 'Y-m-d' ), array( array( 'view', '' ), array( 'view', '' ), array( 'sent', '' ), array( 'view_device', 'phone' ), array( 'last', 'who' ) ) );
		Liberonda\\Forms\\Entries::create( array( 'form_id' => $id, 'version' => 1, 'status' => 'new', 'lang' => 'en_US', 'data' => array( 'who' => 'Ada', 'pick' => 'a' ) ) );
		Liberonda\\Forms\\Stats\\Store::changed();
	` );
	await signIn( page, 'admin', 'admin' );
	await page.goto( `/wp-admin/admin.php?page=liberonda-forms-statistics&form_id=${ site.forms.stats }` );
	await expect( page.getByRole( 'heading', { name: 'From seeing to sending' } ) ).toBeVisible();
	await expect( page.locator( '.lbf-a-tiles li' ) ).toHaveCount( 5 );
	const chart = page.getByRole( 'slider' );
	await chart.focus();
	await page.keyboard.press( 'End' );
	await expect( chart ).toHaveAttribute( 'aria-valuetext', /Sent 1/ );
	await expect( page.getByRole( 'rowheader', { name: 'Your name' } ) ).toBeVisible();
	await axe( 'visits', '#lbf-app', page );

	await page.getByRole( 'tab', { name: 'Answers' } ).click();
	await expect( page.getByRole( 'heading', { name: 'Pick one' } ) ).toBeVisible();
	await page.getByRole( 'button', { name: 'Apple' } ).click();
	await expect( page ).toHaveURL( /field=pick&value=a/ );
	await expect( page.locator( '.lbf-a-answers__sum' ) ).toContainText( '1 entry' );
	await axe( 'answers', '#lbf-app', page );

	const wide = async () => page.evaluate( () => document.documentElement.scrollWidth - document.documentElement.clientWidth );
	await page.setViewportSize( { width: 375, height: 800 } );
	expect( await wide() ).toBeLessThanOrEqual( 0 );
} );
