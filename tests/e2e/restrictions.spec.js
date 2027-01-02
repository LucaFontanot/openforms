// Limits of a form as a visitor and the owner meet them.
const { test, expect } = require( '@playwright/test' );
const { php, make, unmake, calm, install, uninstall } = require( './site' );

const FIXTURES = `
$limits = static function ( $limits, $limit = array() ) {
	return array( 'settings' => array( 'limits' => $limits, 'limit' => $limit ) );
};
$shift = $f( 'radio', 'shift', 'Shift', array( 'required' => true, 'options' => array( array( 'value' => 'am', 'label' => 'Morning' ), array( 'value' => 'pm', 'label' => 'Evening' ) ) ) );
$forms['other'] = $make( array( 'title' => 'E2E limits other', 'fields' => array( $f( 'text', 'else', 'Something else' ) ) ) );
$forms['word'] = $make( array( 'title' => 'E2E limits word', 'fields' => array( $f( 'text', 'who', 'Your name', $req ) ) ) + $limits( array( 'password' => array( 'enabled' => true, 'hash' => Liberonda\\Forms\\Restrictions\\Password::hash( 'open sesame' ) ) ) ) );
$forms['later'] = $make( array( 'title' => 'E2E limits later', 'fields' => array( $f( 'text', 'who', 'Your name' ) ) ) + $limits( array( 'countdown' => array( 'opens' => true ) ), array( 'from' => '2999-01-01 09:00' ) ) );
$forms['late'] = $make( array( 'title' => 'E2E limits late', 'fields' => array( $f( 'text', 'who', 'Your name' ) ) ) + $limits( array( 'late_message' => 'Too late.', 'links' => array( 'late' => array( 'to' => 'form', 'form' => $forms['other'] ) ) ), array( 'until' => '2001-01-01' ) ) );
$forms['login'] = $make( array( 'title' => 'E2E limits login', 'fields' => array( $f( 'text', 'who', 'Your name' ) ) ) + $limits( array( 'access' => array( 'who' => 'in' ) ) ) );
$forms['once'] = $make( array( 'title' => 'E2E limits once', 'fields' => array( $f( 'text', 'who', 'Your name', $req ) ) ) + $limits( array( 'person' => array( 'by' => 'browser' ), 'person_message' => 'Once is enough.' ) ) );
$forms['places'] = $make( array( 'title' => 'E2E limits places', 'fields' => array( $f( 'text', 'who', 'Your name', $req ), $shift ) ) + $limits( array( 'waiting_message' => 'You are on the list.', 'places' => array( array( 'field' => 'shift', 'waiting' => 'hand', 'show' => true, 'options' => array( array( 'value' => 'am', 'places' => 1 ), array( 'value' => 'pm', 'places' => 5 ) ) ) ) ) ) );
$forms['parts'] = $make( array( 'title' => 'E2E limits parts', 'fields' => array( $f( 'text', 'who', 'Your name', $req ) ) ) + $limits( array(), array( 'entries' => 1, 'message' => 'All taken.' ) ) );
$pages['pieces'] = $page( 'x-lim-pieces', '[liberonda_forms_part form="' . $forms['parts'] . '" part="field" key="who"]<p>Between</p>[liberonda_forms_part form="' . $forms['parts'] . '" part="messages"][liberonda_forms_part form="' . $forms['parts'] . '" part="submit"]' );
foreach ( $forms as $name => $id ) {
	$pages[ $name ] = $page( 'x-lim-' . $name, $block( 'form', array( 'formId' => $id ) ) );
}
`;

let site;

test.beforeAll( () => {
	install();
	site = make( FIXTURES );
} );
test.afterAll( () => {
	unmake( site );
	uninstall();
} );
test.beforeEach( () => calm() );

const open = ( page, name ) => page.goto( `/lbf-p-x-lim-${ name }/` );
// Who sends faster than a person goes to the quarantine, and takes no place there.
const unhurried = ( page ) => page.waitForTimeout( 3500 );
const name = ( page ) => page.locator( '[name="liberonda_forms[who]"]' );

for ( const javaScriptEnabled of [ true, false ] ) {
	test( `the password opens the form, ${ javaScriptEnabled ? 'with' : 'without' } JavaScript`, async ( { browser } ) => {
		const page = await ( await browser.newContext( { javaScriptEnabled } ) ).newPage();
		await open( page, 'word' );
		await expect( name( page ) ).toHaveCount( 0 );
		await page.getByLabel( 'Password' ).fill( 'wrong' );
		await page.getByRole( 'button', { name: 'Open the form' } ).click();
		await expect( page.locator( '.lbf-limits [role="alert"]' ) ).toContainText( 'not the right password' );
		await page.getByLabel( 'Password' ).fill( 'open sesame' );
		await page.getByRole( 'button', { name: 'Open the form' } ).click();
		await name( page ).fill( 'Ada' );
		if ( ! javaScriptEnabled ) {
			await page.waitForTimeout( 3000 );
		}
		await page.locator( '.lbf-submit' ).click();
		await expect( page.locator( '.lbf-confirmation' ) ).toBeVisible();
	} );
}

test( 'a countdown to the opening, another form when it is late, a button to log in', async ( { page } ) => {
	await open( page, 'later' );
	await expect( page.locator( '.lbf-countdown' ) ).toContainText( /Opens in [\d.,\s]+ day/ );
	await expect( name( page ) ).toHaveCount( 0 );
	await open( page, 'late' );
	await expect( page.locator( '.lbf-notice' ) ).toHaveText( 'Too late.' );
	await expect( page.locator( '[name="liberonda_forms[else]"]' ) ).toBeVisible();
	await open( page, 'login' );
	await expect( page.locator( '.lbf-limits-button' ) ).toHaveAttribute( 'href', /wp-login\.php.*redirect_to/ );
} );

test( 'a form in parts that closes while it is open says so, and sends nothing', async ( { page } ) => {
	await open( page, 'pieces' );
	await name( page ).fill( 'Ada' );
	php( `Liberonda\\Forms\\Entries::create( array( 'form_id' => ${ site.forms.parts }, 'version' => 1, 'status' => 'new', 'data' => array( 'who' => 'First' ) ) );` );
	await unhurried( page );
	await page.locator( '.lbf-submit' ).click();
	await expect( page.getByText( 'All taken.' ).first() ).toBeVisible();
	await expect( page.locator( '.lbf-confirmation' ) ).toHaveCount( 0 );
	expect( Number( php( `global $wpdb; echo (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id = %d', Liberonda\\Forms\\Install::table( 'entries' ), ${ site.forms.parts } ) );` ) ) ).toBe( 1 );
} );

test( 'once for each browser', async ( { page } ) => {
	await open( page, 'once' );
	await name( page ).fill( 'Ada' );
	await unhurried( page );
	await page.locator( '.lbf-submit' ).click();
	await expect( page.locator( '.lbf-confirmation' ) ).toBeVisible();
	await open( page, 'once' );
	await expect( page.locator( '.lbf-notice' ) ).toHaveText( 'Once is enough.' );
	await expect( name( page ) ).toBeHidden();
} );

test( 'places, the waiting list, and the owner who gives a place', async ( { page } ) => {
	const send = async ( who ) => {
		await open( page, 'places' );
		await name( page ).fill( who );
		await page.getByLabel( /Morning/ ).check();
		await unhurried( page );
		await page.locator( '.lbf-submit' ).click();
		await expect( page.locator( '.lbf-confirmation' ) ).toBeVisible();
	};
	await open( page, 'places' );
	await expect( page.locator( '.lbf-places' ) ).toHaveText( [ '1 left', '5 left' ] );
	await send( 'Ada' );
	await expect( page.locator( '.lbf-confirmation' ) ).not.toContainText( 'on the list' );
	await open( page, 'places' );
	await expect( page.locator( '.lbf-places' ).first() ).toHaveText( 'full, waiting list' );
	await send( 'Grace' );
	await expect( page.locator( '.lbf-confirmation' ) ).toHaveText( 'You are on the list.' );
	const waiting = JSON.parse( php( `echo wp_json_encode( array_column( Liberonda\\Forms\\Entries::query( array( 'form' => ${ site.forms.places }, 'waiting' => 1 ) )['items'], 'id' ) );` ) );
	expect( waiting ).toHaveLength( 1 );
	expect( php( `echo Liberonda\\Forms\\Restrictions\\Waiting::give( ${ waiting[ 0 ] } ) ? 'yes' : 'no';` ).trim() ).toBe( 'yes' );
} );
