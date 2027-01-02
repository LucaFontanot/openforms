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
$every[] = $f( 'name', 'both', 'Both names', $req + array( 'name_required' => 'both' ) );
$every[] = $f( 'name', 'long', 'Full name', $req + array( 'name_format' => 'extended', 'show_prefix' => true, 'show_middle' => true ) );
$every[] = $f( 'name', 'longboth', 'Full name, both', $req + array( 'name_format' => 'extended', 'show_prefix' => true, 'show_middle' => true, 'name_required' => 'both' ) );
$every[] = $f( 'address', 'fixed', 'Italian address', $req + array( 'country_mode' => 'fixed', 'country' => 'IT', 'ask_line2' => 'off' ) );
$every[] = $f( 'address', 'short', 'Hong Kong address', $req + array( 'country_mode' => 'fixed', 'country' => 'HK' ) );
$every[] = $f( 'address', 'first', 'Address with a first country', $req + array( 'country' => 'US' ) );
$every[] = $f( 'checkboxes', 'two', 'Two at least.', $req + $two + array( 'min_choices' => 2 ) );
$every[] = $f( 'text', 'dot', 'I have read the notes.', $req );
$every[] = $f( 'text', 'colon', 'Notes:', $req );
$every[] = $f( 'text', 'asks', 'Why?', $req );
$forms['every'] = $make( array( 'title' => 'E2E pages every error', 'fields' => $every ) );
$forms['mixed'] = $make( array( 'title' => 'E2E pages mixed errors', 'fields' => array(
	$f( 'name', 'n_one', 'One name', $req ),
	$f( 'name', 'n_both', 'Both', $req + array( 'name_required' => 'both' ) ),
	$f( 'name', 'n_free', 'Optional both', array( 'name_required' => 'both' ) ),
	$f( 'daterange', 'd_need', 'Stay', $req ),
	$f( 'daterange', 'd_free', 'Optional stay' ),
	$f( 'address', 'a_need', 'Home', $req + array( 'country_mode' => 'fixed', 'country' => 'IT' ) ),
	$f( 'address', 'a_free', 'Optional home', array( 'country_mode' => 'fixed', 'country' => 'IT' ) ),
	$f( 'address', 'a_pick', 'Optional elsewhere' ),
	$f( 'name', 'n_mid', 'Middle only', $req + array( 'name_format' => 'extended', 'show_middle' => true ) ),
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
	await expect( page.locator( '.lbf-summary-errors' ) ).toBeVisible();
	return page.locator( '.lbf-summary-errors li' ).evaluateAll( ( items ) =>
		items.map( ( li ) => /#lbf-\d+(?:-\d+)?-([a-z][a-z0-9_]*)/.exec( li.querySelector( 'a' ).getAttribute( 'href' ) )?.[ 1 ] + ' | ' + li.textContent.trim() )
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
	await page.route( '**/liberonda-forms/v1/submit**', ( route ) => {
		sent++;
		return route.abort();
	} );
	await page.goto( `/lbf-p-e-${ name }/` );
	await expect( page.locator( '.lbf-form.lbf-js' ) ).toBeAttached();
	await fill( page, values );
	await page.locator( '.lbf-submit' ).click();
	const script = await listed( page );
	expect( sent, 'nothing was sent' ).toBe( 0 );

	const context = await browser.newContext( { javaScriptEnabled: false } );
	const plain = await context.newPage();
	await plain.goto( new URL( `/lbf-p-e-${ name }/`, page.url() ).href );
	await fill( plain, values );
	await plain.evaluate( () => ( document.querySelector( 'form.lbf-form' ).noValidate = true ) );
	await plain.locator( '.lbf-submit' ).click();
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
	await page.goto( '/lbf-p-e-every/' );
	await expect( page.locator( '.lbf-form.lbf-js' ) ).toBeAttached();
	await page.locator( '.lbf-submit' ).click();
	await page.locator( '.lbf-summary-errors a[href*="-f_name"]' ).click();
	await expect( page.locator( '[name="liberonda_forms[f_name][first]"]' ) ).toBeFocused();
	await expect( page.locator( '[name="liberonda_forms[f_name][first]"]' ) ).toHaveAttribute( 'aria-invalid', 'true' );
	await expect( page.locator( '[name="liberonda_forms[f_name][last]"]' ) ).not.toHaveAttribute( 'aria-invalid' );
	await page.locator( '[name="liberonda_forms[f_name][last]"]' ).fill( 'Rossi' );
	await expect( page.locator( '[data-lbf-field="f_name"] .lbf-error' ) ).toHaveCount( 0 );
} );

for ( const js of [ true, false ] ) {
	test( `a message stands under the box it means, ${ js ? 'with' : 'without' } the script`, async ( { browser } ) => {
		const context = await browser.newContext( { javaScriptEnabled: js } );
		const page = await context.newPage();
		await page.goto( '/lbf-p-e-every/' );
		if ( js ) {
			await expect( page.locator( '.lbf-form.lbf-js' ) ).toBeAttached();
		} else {
			await page.locator( '.lbf-form' ).evaluate( ( form ) => ( form.noValidate = true ) );
		}
		await page.locator( '.lbf-submit' ).click();
		await expect( page.locator( '.lbf-summary-errors' ) ).toBeVisible();
		for ( const [ key, wrong, right ] of [ [ 'f_name', 'first', 'last' ], [ 'both', 'last', '' ], [ 'fixed', 'city', 'line2' ], [ 'f_daterange', 'to', '' ] ] ) {
			const box = page.locator( `[name="liberonda_forms[${ key }][${ wrong }]"]` );
			const id = ( await box.getAttribute( 'id' ) ) + '-error';
			await expect( page.locator( `[data-lbf-field="${ key }"] [data-lbf-part="${ wrong }"] > .lbf-error` ) ).toHaveAttribute( 'id', id );
			expect( ( await box.getAttribute( 'aria-describedby' ) ).split( ' ' ) ).toContain( id );
			await expect( box ).toHaveAttribute( 'aria-invalid', 'true' );
			if ( right && await page.locator( `[name="liberonda_forms[${ key }][${ right }]"]` ).count() ) {
				await expect( page.locator( `[name="liberonda_forms[${ key }][${ right }]"]` ) ).not.toHaveAttribute( 'aria-invalid' );
			}
		}
		await context.close();
	} );

	test( `one product at least, ${ js ? 'with' : 'without' } the script`, async ( { browser } ) => {
		const context = await browser.newContext( { javaScriptEnabled: js } );
		const page = await context.newPage();
		await page.goto( '/lbf-p-e-shop/' );
		if ( js ) {
			await expect( page.locator( '.lbf-form.lbf-js' ) ).toBeAttached();
		}
		await expect( page.locator( '[name="liberonda_forms[tea]"]' ) ).toHaveValue( '0' );
		await expect( page.locator( '.lbf-t-product .lbf-required' ) ).toHaveCount( 0 );
		await page.locator( '.lbf-submit' ).click();
		await expect( page.locator( '.lbf-summary-errors li' ) ).toHaveText( [ 'Choose at least one product.' ] );
		await expect( page.locator( '.lbf-one-of .lbf-error' ) ).toContainText( 'Choose at least one product' );
		await expect( page.locator( '.lbf-error' ) ).toHaveCount( 1 );
		await expect( page.locator( '[aria-invalid]' ) ).toHaveCount( 0 );
		if ( js ) {
			await page.locator( '[data-lbf-field="cup"] [data-lbf-step="1"]' ).click();
			await expect( page.locator( '.lbf-error' ) ).toHaveCount( 0 );
		} else {
			await page.locator( '[name="liberonda_forms[cup]"]' ).fill( '1' );
		}
		await page.locator( '.lbf-submit' ).click();
		await expect( page.locator( '.lbf-confirmation' ) ).toBeVisible();
		await context.close();
	} );
}

test( 'parts filled here and there', async ( { page, browser } ) => {
	const { script, server } = await both( page, browser, 'mixed', {
		'liberonda_forms[n_one][last]': 'Rossi',
		'liberonda_forms[n_both][first]': 'Ada',
		'liberonda_forms[n_free][first]': 'Ada',
		'liberonda_forms[d_need][from]': '2027-01-01',
		'liberonda_forms[d_free][to]': '2027-01-01',
		'liberonda_forms[a_need][line1]': 'Via Roma 1',
		'liberonda_forms[a_free][city]': 'Roma',
		'liberonda_forms[a_pick][city]': 'Roma',
		'liberonda_forms[n_mid][middle]': 'B',
	} );
	expect( script ).toEqual( server );
} );
