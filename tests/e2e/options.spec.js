// Start values from the address, choices in columns, own error texts and the character counter.
const { test, expect } = require( '@playwright/test' );
const { make, unmake, calm, install, uninstall } = require( './site' );

const FIXTURES = `
$choices = static function ( $list ) {
	return array( 'options' => array_map( static function ( $v ) { return array( 'value' => $v, 'label' => ucfirst( $v ) . ' choice' ); }, $list ) );
};
$forms['main'] = $make( array(
	'title'  => 'E2E pages options',
	'fields' => array(
		$f( 'text', 'who', 'Your name', array( 'prefill' => 'who', 'default' => 'Somebody', 'maxlength' => 30, 'errors' => array( 'maxlength' => 'Shorter, please' ) ) ),
		$f( 'textarea', 'note', 'Note', array( 'prefill' => 'note', 'maxlength' => 100 ) ),
		$f( 'number', 'qty', 'Quantity', array( 'prefill' => 'qty' ) ),
		$f( 'select', 'colour', 'Colour', array( 'prefill' => 'colour' ) + $choices( array( 'red', 'blue' ) ) ),
		$f( 'radio', 'size', 'Size', array( 'prefill' => 'size', 'layout' => '3' ) + $choices( array( 's', 'm', 'l' ) ) ),
		$f( 'checkboxes', 'extra', 'Extras', array( 'prefill' => 'extra', 'layout' => '2' ) + $choices( array( 'a', 'b', 'c', 'd' ) ) ),
		$f( 'radio', 'row', 'Row', $choices( array( 'x', 'y' ) ) + array( 'layout' => 'row' ) ),
		$f( 'text', 'more', 'Only for blue', array( 'logic' => array( array( 'action' => 'show', 'when' => $when( 'colour', 'blue' ) ) ) ) ),
		$f( 'hidden', 'ref', 'Ref', array( 'source' => 'param', 'param' => 'ref' ) ),
		$f( 'text', 'private', 'Private', array( 'prefill' => 'private', 'sensitive' => true ) ),
		$f( 'password', 'pass', 'Password', array( 'prefill' => 'pass' ) ),
		$f( 'text', 'country', 'Country', array( 'prefill' => 'country' ) ),
		$f( 'text', 'other', 'Other', array( 'prefill' => 'other' ) ),
		$f( 'text', 'confirm', 'Confirm', array( 'prefill' => 'confirm' ) ),
		$f( 'radio', 'back', 'Back', array( 'prefill' => 'back', 'default' => 'x' ) + $choices( array( 'x', 'y' ) ) ),
	),
	'confirmations' => array( array( 'message' => 'Thank you.' ) ),
) );
$pages['one'] = $page( 'o-one', $block( 'form', array( 'formId' => $forms['main'] ) ) );
$pages['twice'] = $page( 'o-twice', $block( 'form', array( 'formId' => $forms['main'] ) ) . $block( 'form', array( 'formId' => $forms['main'] ) ) );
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

const HOSTILE = '"><img src=x onerror=window.pwned=1>';
const query = new URLSearchParams( [
	[ 'who', HOSTILE ],
	[ 'note', 'line one\nline two </textarea><script>window.pwned=2</script>' ],
	[ 'qty', '1234' ],
	[ 'colour', 'blue' ],
	[ 'size', 'm' ],
	[ 'extra', 'b' ],
	[ 'extra', 'd' ],
	[ 'extra', 'zz' ],
	[ 'ref', HOSTILE ],
	[ 'private', 'no' ],
	[ 'pass', 'secretsecret' ],
] ).toString();

async function open( page, name, search = '' ) {
	const errors = [];
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );
	await page.goto( `/lbf-p-o-${ name }/?${ search }` );
	await expect( page.locator( '.lbf-form' ).first() ).toBeAttached();
	return errors;
}
const field = ( page, key, nth = 0 ) => page.locator( `[name="liberonda_forms[${ key }]"]` ).nth( nth );

test( 'fields start with the values of the address, in both copies', async ( { page } ) => {
	const errors = await open( page, 'twice', query );
	for ( const nth of [ 0, 1 ] ) {
		await expect( field( page, 'who', nth ) ).toHaveValue( HOSTILE );
		await expect( field( page, 'note', nth ) ).toHaveValue( 'line one\nline two </textarea><script>window.pwned=2</script>' );
		await expect( field( page, 'qty', nth ) ).toHaveValue( '1234' );
		await expect( field( page, 'colour', nth ) ).toHaveValue( 'blue' );
		await expect( field( page, 'ref', nth ) ).toHaveValue( HOSTILE );
		await expect( field( page, 'private', nth ) ).toHaveValue( '' );
		await expect( field( page, 'pass', nth ) ).toHaveValue( '' );
		// Conditions run afterwards.
		await expect( field( page, 'more', nth ) ).toBeVisible();
	}
	await expect( page.locator( 'input[name="liberonda_forms[size]"]:checked' ) ).toHaveCount( 2 );
	await expect( page.locator( 'input[name="liberonda_forms[extra][]"]:checked' ) ).toHaveCount( 4 );
	expect( await page.evaluate( () => window.pwned ) ).toBeUndefined();
	expect( errors ).toEqual( [] );
} );

test( 'unknown choices are ignored and typed answers stay', async ( { page } ) => {
	await open( page, 'one', 'colour=green&size=xl&who=&__proto__=1' );
	await expect( field( page, 'colour' ) ).toHaveValue( '' );
	await expect( page.locator( 'input[name="liberonda_forms[size]"]:checked' ) ).toHaveCount( 0 );
	await expect( field( page, 'who' ) ).toHaveValue( 'Somebody' );

	// Typed before the script fills: the page's load is held back.
	let free;
	const held = new Promise( ( resolve ) => ( free = resolve ) );
	await page.route( '**/slow.png', async ( route ) => {
		await held;
		await route.abort();
	} );
	await page.route( '**/lbf-p-o-one/?who=Ada*', async ( route ) => {
		const response = await route.fetch();
		await route.fulfill( { response, body: ( await response.text() ).replace( '</body>', '<img src="/slow.png" alt=""></body>' ) } );
	} );
	await page.goto( '/lbf-p-o-one/?who=Ada&qty=5', { waitUntil: 'domcontentloaded' } );
	await expect( page.locator( '.lbf-form.lbf-js' ) ).toBeAttached();
	await field( page, 'who' ).fill( 'Grace' );
	free();
	await expect( field( page, 'qty' ) ).toHaveValue( '5' );
	await expect( field( page, 'who' ) ).toHaveValue( 'Grace' );
} );

test( 'keys named like the sub-inputs of other fields', async ( { page } ) => {
	await open( page, 'one', 'country=IT&other=OO&confirm=CC' );
	await expect( field( page, 'country' ) ).toHaveValue( 'IT' );
	await expect( field( page, 'other' ) ).toHaveValue( 'OO' );
	await expect( field( page, 'confirm' ) ).toHaveValue( 'CC' );
} );

test( 'coming back fills nothing again', async ( { page } ) => {
	await open( page, 'one', 'qty=5&back=y' );
	await expect( field( page, 'qty' ) ).toHaveValue( '5' );
	await field( page, 'qty' ).fill( '' );
	await page.locator( 'input[name="liberonda_forms[back]"][value="x"]' ).check();
	await page.goto( '/' );
	await page.goBack();
	await expect( page.locator( '.lbf-form.lbf-js' ) ).toBeAttached();
	await page.waitForTimeout( 500 );
	await expect( field( page, 'qty' ) ).toHaveValue( '' );
	await expect( page.locator( 'input[name="liberonda_forms[back]"][value="y"]' ) ).not.toBeChecked();
} );

test( 'counter and own error text', async ( { page } ) => {
	const errors = await open( page, 'twice' );
	const counts = page.locator( '.lbf-count' );
	await expect( counts ).toHaveCount( 4 );
	await expect( counts.nth( 0 ) ).toHaveText( '8 / 30' );
	const said = page.locator( '.lbf-count + [role="status"]' );
	await field( page, 'who' ).fill( 'short' );
	await expect( counts.nth( 0 ) ).toHaveText( '5 / 30' );
	await page.waitForTimeout( 900 );
	await expect( said.nth( 0 ) ).toHaveText( '' );
	await expect( counts.nth( 2 ) ).toHaveText( '8 / 30' );
	await field( page, 'who' ).fill( 'a'.repeat( 29 ) );
	await expect( said.nth( 0 ) ).toHaveText( 'Characters left: 1' );
	await field( page, 'who' ).fill( '😀'.repeat( 31 ) );
	await expect( counts.nth( 0 ) ).toHaveText( '31 / 30' );
	await expect( counts.nth( 0 ) ).toHaveClass( /lbf-over/ );
	await expect( said.nth( 0 ) ).toHaveText( 'Characters too many: 1' );
	await expect( page.getByText( 'Shorter, please' ) ).toBeVisible();
	expect( errors ).toEqual( [] );
} );

// Left edges of the boxes of a group, without repeats.
const columns = async ( page, key ) =>
	new Set( await page.locator( `input[name^="liberonda_forms[${ key }]"]` ).evaluateAll( ( all ) => all.map( ( el ) => Math.round( el.getBoundingClientRect().x ) ) ) ).size;

test( 'choices in columns, one where narrow, also right to left', async ( { page } ) => {
	await page.setViewportSize( { width: 1200, height: 900 } );
	await open( page, 'one' );
	expect( await columns( page, 'size' ) ).toBe( 3 );
	expect( await columns( page, 'extra' ) ).toBe( 2 );
	expect( await columns( page, 'row' ) ).toBe( 2 );
	await page.evaluate( () => ( document.documentElement.dir = 'rtl' ) );
	const x = await page.locator( 'input[name="liberonda_forms[extra][]"]' ).evaluateAll( ( all ) => all.map( ( el ) => el.getBoundingClientRect().x ) );
	expect( x[ 0 ] ).toBeGreaterThan( x[ 1 ] );
	await expect( page.locator( '.lbf-count' ).first() ).toHaveAttribute( 'dir', 'ltr' );
	await page.setViewportSize( { width: 320, height: 800 } );
	expect( await columns( page, 'size' ) ).toBe( 1 );
	expect( await columns( page, 'extra' ) ).toBe( 1 );
	expect( await page.evaluate( () => document.documentElement.scrollWidth <= window.innerWidth ) ).toBe( true );
} );

test.describe( 'without JavaScript', () => {
	test.use( { javaScriptEnabled: false } );

	test( 'fields stay empty, columns and own texts work', async ( { page } ) => {
		await page.setViewportSize( { width: 1200, height: 900 } );
		await page.goto( `/lbf-p-o-one/?${ query }` );
		await expect( field( page, 'who' ) ).toHaveValue( 'Somebody' );
		await expect( field( page, 'ref' ) ).toHaveValue( '' );
		await expect( field( page, 'colour' ) ).toHaveValue( '' );
		expect( await page.content() ).not.toContain( 'pwned' );
		await expect( page.locator( '.lbf-count' ) ).toHaveCount( 0 );
		expect( await columns( page, 'size' ) ).toBe( 3 );
		await field( page, 'who' ).fill( 'a'.repeat( 31 ) );
		await page.locator( '.lbf-submit' ).click();
		await expect( page.locator( '.lbf-error' ).filter( { hasText: 'Shorter, please' } ) ).toBeVisible();
	} );
} );
