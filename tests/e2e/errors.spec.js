// The script refuses what the server refuses, field by field and in the same words: otherwise the
// visitor mends the form and is refused a second time.
const { test, expect } = require( '@playwright/test' );
const { make, unmake, calm, install, uninstall } = require( './site' );

const FIXTURES = `
$two   = array( 'options' => array( array( 'value' => 'a', 'label' => 'A' ), array( 'value' => 'b', 'label' => 'B' ) ) );
$every = array();
foreach ( array( 'text', 'textarea', 'richtext', 'name', 'email', 'phone', 'url', 'username', 'password', 'mask', 'number', 'currency', 'select', 'multiselect', 'radio', 'checkboxes', 'yesno', 'date', 'time', 'daterange', 'address', 'country', 'state', 'postcode', 'hidden', 'privacy', 'terms' ) as $type ) {
	$every[] = $f( $type, 'f_' . $type, ucfirst( $type ), $req + $two );
}
$every[] = $f( 'name', 'both', 'Both names', $req + array( 'require_both' => true ) );
$every[] = $f( 'name', 'long', 'Full name', $req + array( 'show_prefix' => true, 'show_middle' => true ) );
$every[] = $f( 'name', 'longboth', 'Full name, both', $req + array( 'show_prefix' => true, 'show_middle' => true, 'require_both' => true ) );
$every[] = $f( 'address', 'fixed', 'Italian address', $req + array( 'country_mode' => 'fixed', 'country' => 'IT', 'show_line2' => false ) );
$every[] = $f( 'address', 'short', 'Hong Kong address', $req + array( 'country_mode' => 'fixed', 'country' => 'HK' ) );
$every[] = $f( 'address', 'first', 'Address with a first country', $req + array( 'country' => 'US' ) );
$every[] = $f( 'checkboxes', 'two', 'Two at least.', $req + $two + array( 'min_choices' => 2 ) );
$every[] = $f( 'text', 'dot', 'I have read the notes.', $req );
$every[] = $f( 'text', 'colon', 'Notes:', $req );
$every[] = $f( 'text', 'asks', 'Why?', $req );
$forms['every'] = $make( array( 'title' => 'E2E pages every error', 'fields' => $every ) );
$forms['mixed'] = $make( array( 'title' => 'E2E pages mixed errors', 'fields' => array(
	$f( 'name', 'n_one', 'One name', $req ),
	$f( 'name', 'n_both', 'Both', $req + array( 'require_both' => true ) ),
	$f( 'name', 'n_free', 'Optional both', array( 'require_both' => true ) ),
	$f( 'daterange', 'd_need', 'Stay', $req ),
	$f( 'daterange', 'd_free', 'Optional stay' ),
	$f( 'address', 'a_need', 'Home', $req + array( 'country_mode' => 'fixed', 'country' => 'IT' ) ),
	$f( 'address', 'a_free', 'Optional home', array( 'country_mode' => 'fixed', 'country' => 'IT' ) ),
	$f( 'address', 'a_pick', 'Optional elsewhere' ),
	$f( 'name', 'n_mid', 'Middle only', $req + array( 'show_middle' => true ) ),
	$f( 'phone', 'tel', 'Telephone' ),
) ) );
$forms['shop'] = $make( array( 'title' => 'E2E pages shop', 'fields' => array(
	$f( 'product', 'tea', 'Tea', array( 'price' => '4.00', 'one_of' => true ) ),
	$f( 'product', 'cup', 'Cup', array( 'price' => '9.00', 'one_of' => true ) ),
) ) );
$pages['shop'] = $page( 'e-shop', $block( 'form', array( 'formId' => $forms['shop'] ) ) );
$pages['every'] = $page( 'e-every', $block( 'form', array( 'formId' => $forms['every'] ) ) );
$pages['mixed'] = $page( 'e-mixed', $block( 'form', array( 'formId' => $forms['mixed'] ) ) );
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

// "key: text" for each line of the summary.
const listed = async ( page ) => {
	await expect( page.locator( '.opf-summary-errors' ) ).toBeVisible();
	return page.locator( '.opf-summary-errors li' ).evaluateAll( ( items ) =>
		items.map( ( li ) => /#opf-\d+(?:-\d+)?-([a-z][a-z0-9_]*)/.exec( li.querySelector( 'a' ).getAttribute( 'href' ) )?.[ 1 ] + ' | ' + li.textContent.trim() )
	);
};
const fill = async ( page, values ) => {
	for ( const [ name, value ] of Object.entries( values ) ) {
		await page.locator( `[name="${ name }"]` ).fill( value );
	}
};

// What the script says before sending, and what the server says to the same answers without it.
async function both( page, browser, name, values = {} ) {
	let sent = 0;
	await page.route( '**/openforms/v1/submit**', ( route ) => {
		sent++;
		return route.abort();
	} );
	await page.goto( `/opf-p-e-${ name }/` );
	await expect( page.locator( '.opf-form.opf-js' ) ).toBeAttached();
	await fill( page, values );
	await page.locator( '.opf-submit' ).click();
	const script = await listed( page );
	expect( sent, 'nothing was sent' ).toBe( 0 );

	const context = await browser.newContext( { javaScriptEnabled: false } );
	const plain = await context.newPage();
	await plain.goto( new URL( `/opf-p-e-${ name }/`, page.url() ).href );
	await fill( plain, values );
	await plain.evaluate( () => ( document.querySelector( 'form.opf-form' ).noValidate = true ) );
	await plain.locator( '.opf-submit' ).click();
	const server = await listed( plain );
	await context.close();
	return { script, server };
}

test( 'every type, required and left empty', async ( { page, browser } ) => {
	const { script, server } = await both( page, browser, 'every' );
	expect( script ).toEqual( server );
	const text = script.join( '\n' );
	expect( text ).toContain( 'f_name | Name: Write your name.' );
	expect( text ).toContain( 'dot | I have read the notes: ' );
	expect( text ).toContain( 'colon | Notes: This' );
	expect( text ).toContain( 'asks | Why? This' );
} );

test( 'an empty name is marked and its link goes to the first box', async ( { page } ) => {
	await page.goto( '/opf-p-e-every/' );
	await expect( page.locator( '.opf-form.opf-js' ) ).toBeAttached();
	await page.locator( '.opf-submit' ).click();
	await page.locator( '.opf-summary-errors a[href*="-f_name"]' ).click();
	await expect( page.locator( '[name="opf[f_name][first]"]' ) ).toBeFocused();
	await expect( page.locator( '[name="opf[f_name][first]"]' ) ).toHaveAttribute( 'aria-invalid', 'true' );
	await expect( page.locator( '[name="opf[f_name][last]"]' ) ).not.toHaveAttribute( 'aria-invalid' );
	await page.locator( '[name="opf[f_name][last]"]' ).fill( 'Rossi' );
	await expect( page.locator( '[data-opf-field="f_name"] .opf-error' ) ).toHaveCount( 0 );
} );

for ( const js of [ true, false ] ) {
	test( `a message stands under the box it means, ${ js ? 'with' : 'without' } the script`, async ( { browser } ) => {
		const context = await browser.newContext( { javaScriptEnabled: js } );
		const page = await context.newPage();
		await page.goto( '/opf-p-e-every/' );
		if ( js ) {
			await expect( page.locator( '.opf-form.opf-js' ) ).toBeAttached();
		} else {
			await page.locator( '.opf-form' ).evaluate( ( form ) => ( form.noValidate = true ) );
		}
		await page.locator( '.opf-submit' ).click();
		await expect( page.locator( '.opf-summary-errors' ) ).toBeVisible();
		for ( const [ key, wrong, right ] of [ [ 'f_name', 'first', 'last' ], [ 'both', 'last', '' ], [ 'fixed', 'city', 'line2' ], [ 'f_daterange', 'to', '' ] ] ) {
			const box = page.locator( `[name="opf[${ key }][${ wrong }]"]` );
			const id = ( await box.getAttribute( 'id' ) ) + '-error';
			await expect( page.locator( `[data-opf-field="${ key }"] [data-opf-part="${ wrong }"] > .opf-error` ) ).toHaveAttribute( 'id', id );
			expect( ( await box.getAttribute( 'aria-describedby' ) ).split( ' ' ) ).toContain( id );
			await expect( box ).toHaveAttribute( 'aria-invalid', 'true' );
			if ( right && await page.locator( `[name="opf[${ key }][${ right }]"]` ).count() ) {
				await expect( page.locator( `[name="opf[${ key }][${ right }]"]` ) ).not.toHaveAttribute( 'aria-invalid' );
			}
		}
		await context.close();
	} );

	test( `one product at least, ${ js ? 'with' : 'without' } the script`, async ( { browser } ) => {
		const context = await browser.newContext( { javaScriptEnabled: js } );
		const page = await context.newPage();
		await page.goto( '/opf-p-e-shop/' );
		if ( js ) {
			await expect( page.locator( '.opf-form.opf-js' ) ).toBeAttached();
		}
		await expect( page.locator( '[name="opf[tea]"]' ) ).toHaveValue( '0' );
		await expect( page.locator( '.opf-t-product .opf-required' ) ).toHaveCount( 0 );
		await page.locator( '.opf-submit' ).click();
		await expect( page.locator( '.opf-summary-errors li' ) ).toHaveText( [ 'Choose at least one product.' ] );
		await expect( page.locator( '.opf-one-of .opf-error' ) ).toContainText( 'Choose at least one product' );
		await expect( page.locator( '.opf-error' ) ).toHaveCount( 1 );
		await expect( page.locator( '[aria-invalid]' ) ).toHaveCount( 0 );
		if ( js ) {
			await page.locator( '[data-opf-field="cup"] [data-opf-step="1"]' ).click();
			await expect( page.locator( '.opf-error' ) ).toHaveCount( 0 );
		} else {
			await page.locator( '[name="opf[cup]"]' ).fill( '1' );
		}
		await page.locator( '.opf-submit' ).click();
		await expect( page.locator( '.opf-confirmation' ) ).toBeVisible();
		await context.close();
	} );
}

test( 'parts filled here and there', async ( { page, browser } ) => {
	const { script, server } = await both( page, browser, 'mixed', {
		'opf[n_one][last]': 'Rossi',
		'opf[n_both][first]': 'Ada',
		'opf[n_free][first]': 'Ada',
		'opf[d_need][from]': '2027-01-01',
		'opf[d_free][to]': '2027-01-01',
		'opf[a_need][line1]': 'Via Roma 1',
		'opf[a_free][city]': 'Roma',
		'opf[a_pick][city]': 'Roma',
		'opf[n_mid][middle]': 'B',
	} );
	expect( script ).toEqual( server );
} );
