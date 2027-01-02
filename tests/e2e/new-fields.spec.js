// Files, signature, slider, rating, table, order, switch, colour, products and live totals.
const { test, expect } = require( '@playwright/test' );
const { make, unmake, entries, calm, install, uninstall } = require( './site' );

const PNG = Buffer.from( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64' );

const FIXTURES = `
$o = static function ( ...$names ) { return array_map( static function ( $name ) { return array( 'label' => ucfirst( $name ), 'value' => $name ); }, $names ); };
$forms['files'] = $make( array( 'title' => 'E2E files', 'language' => 'en_US', 'fields' => array(
	$f( 'file', 'photos', 'Photos', array( 'max_files' => 3, 'max_size' => '5', 'kinds' => array( 'image', 'document' ) ) + $req ),
	$f( 'signature', 'sign', 'Signature', $req ),
) ) );
$forms['shop'] = $make( array( 'title' => 'E2E shop', 'language' => 'en_US', 'fields' => array(
	$f( 'product', 'chair', 'Chair', array( 'price' => '49.90', 'currency' => 'EUR', 'sold' => 'many' ) ),
	$f( 'toggle', 'gift', 'Gift wrap', array( 'amount' => '5' ) ),
	$f( 'calculation', 'total', 'Total', array( 'formula' => '{chair} + {gift}', 'format' => 'currency', 'currency' => 'EUR', 'total' => true ) ),
	$f( 'text', 'big', 'Delivery floor', array( 'logic' => array( array( 'action' => 'show', 'when' => array( 'match' => 'all', 'rules' => array( array( 'field' => 'total', 'op' => 'gt', 'value' => '100' ) ) ) ) ) ) ),
) ) );
$forms['survey'] = $make( array( 'title' => 'E2E survey', 'language' => 'en_US', 'fields' => array(
	$f( 'slider', 'km', 'Distance', array( 'min' => '0', 'max' => '50', 'step' => '5', 'suffix' => ' km' ) ),
	$f( 'range', 'budget', 'Budget', array( 'min' => '0', 'max' => '100', 'step' => '10' ) ),
	$f( 'rating', 'stars', 'Stars', $req ),
	$f( 'scale', 'nps', 'Would you recommend us?' ),
	$f( 'matrix', 'visit', 'Your visit', array( 'matrix_rows' => $o( 'food', 'staff' ), 'options' => $o( 'bad', 'good' ) ) + $req ),
	$f( 'ranking', 'order', 'Put in order', array( 'options' => $o( 'price', 'speed', 'care' ) ) ),
	$f( 'color', 'paint', 'Paint' ),
	$f( 'video', 'film', 'Film', array( 'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ' ) ),
	$f( 'map', 'place', 'Place', array( 'map_point' => '41.8902, 12.4922' ) ),
) ) );
foreach ( $forms as $name => $form ) {
	$pages[ $name ] = $page( 'n-' . $name, $block( 'form', array( 'formId' => $form ) ) );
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

async function open( page, name ) {
	const told = { errors: [], outside: [] };
	page.on( 'pageerror', ( error ) => told.errors.push( error.message ) );
	// Nothing outside is ever reached from a test.
	await page.route( ( url ) => 'localhost' !== url.hostname && url.protocol.startsWith( 'http' ), ( route ) => {
		told.outside.push( route.request().url() );
		return route.abort();
	} );
	await page.goto( `/lbf-p-n-${ name }/` );
	await expect( page.locator( '.lbf-form' ) ).toBeVisible();
	return told;
}
const stored = async ( name ) => {
	await expect.poll( () => entries( site.forms[ name ] ).length ).toBe( 1 );
	return entries( site.forms[ name ] )[ 0 ];
};

test( 'files: progress, refusal, removal, sent with a signature', async ( { page } ) => {
	const told = await open( page, 'files' );
	const input = page.locator( '.lbf-file-input' );
	await input.setInputFiles( [ { name: 'one.png', mimeType: 'image/png', buffer: PNG }, { name: 'virus.php', mimeType: 'image/png', buffer: PNG } ] );
	const rows = page.locator( '.lbf-file-list > *' );
	await expect( rows ).toHaveCount( 2 );
	await expect( page.locator( '.lbf-file-bad' ) ).toContainText( 'virus.php' );
	await page.locator( '.lbf-file-bad button' ).last().click();
	await expect( rows ).toHaveCount( 1 );

	// In several pieces.
	const large = Buffer.concat( [ Buffer.from( '%PDF-1.4\n' ), Buffer.alloc( 2500000, 'a ' ), Buffer.from( '\n%%EOF' ) ] );
	const pieces = [];
	page.on( 'request', ( request ) => request.url().includes( 'upload/piece' ) && pieces.push( 1 ) );
	await input.setInputFiles( [ { name: 'large.pdf', mimeType: 'application/pdf', buffer: large } ] );
	await expect( rows ).toHaveCount( 2 );
	await expect.poll( () => pieces.length ).toBeGreaterThan( 1 );

	const pad = page.locator( '.lbf-sign canvas' );
	await pad.scrollIntoViewIfNeeded();
	const box = await pad.boundingBox();
	await page.mouse.move( box.x + 30, box.y + 60 );
	await page.mouse.down();
	await page.mouse.move( box.x + 90, box.y + 30, { steps: 6 } );
	await page.mouse.move( box.x + 150, box.y + 80, { steps: 6 } );
	await page.mouse.up();
	await page.locator( '.lbf-submit' ).click();
	const data = await stored( 'files' );
	expect( data.photos.map( ( name ) => name.slice( 33 ) ) ).toEqual( [ 'one.png', 'large.pdf' ] );
	expect( data.sign ).toMatch( /^[0-9a-f]{32}\/signature\.png$/ );
	expect( told.errors ).toEqual( [] );
} );

test( 'files: one taken away before its turn never leaves', async ( { page } ) => {
	let release;
	const held = new Promise( ( done ) => ( release = done ) );
	const sent = [];
	page.on( 'request', ( request ) => /\/upload\//.test( request.url() ) && sent.push( request.url() ) );
	await page.route( /liberonda-forms\/v1\/token/, async ( route ) => {
		await held;
		await route.continue();
	} );
	await open( page, 'files' );
	await page.locator( '.lbf-file-input' ).setInputFiles( [ { name: 'one.png', mimeType: 'image/png', buffer: PNG } ] );
	const rows = page.locator( '.lbf-file-list > *' );
	await expect( rows ).toHaveCount( 1 );
	await rows.locator( 'button' ).last().click();
	await expect( rows ).toHaveCount( 0 );
	const answered = page.waitForResponse( /liberonda-forms\/v1\/token/ );
	release();
	await answered;
	await page.waitForTimeout( 500 );
	expect( sent ).toEqual( [] );
} );

test( 'files without the script', async ( { browser } ) => {
	const context = await browser.newContext( { javaScriptEnabled: false } );
	const page = await context.newPage();
	await page.goto( '/lbf-p-n-files/' );
	await page.locator( '.lbf-file-input' ).setInputFiles( [ { name: 'plain.png', mimeType: 'image/png', buffer: PNG } ] );
	await page.locator( '.lbf-sign-name' ).fill( 'Ada Lovelace' );
	await page.waitForTimeout( 3000 );
	await page.locator( '.lbf-submit' ).click();
	const data = await stored( 'files' );
	expect( data.photos[ 0 ].slice( 33 ) ).toBe( 'plain.png' );
	expect( data.sign ).toBe( 'Ada Lovelace' );
	await context.close();
} );

test( 'a total changes as one chooses, and opens a field', async ( { page } ) => {
	const told = await open( page, 'shop' );
	const total = page.locator( '.lbf-total-value' );
	const more = page.locator( '[data-lbf-step="1"]' );
	await more.click();
	await expect( total ).toContainText( '49.90' );
	await expect( page.locator( '[name="liberonda_forms[big]"]' ) ).toBeHidden();
	await more.click();
	await page.locator( '[name="liberonda_forms[gift]"]' ).check();
	await expect( total ).toContainText( '104.80' );
	await expect( page.locator( '[name="liberonda_forms[big]"]' ) ).toBeVisible();
	await page.locator( '.lbf-submit' ).click();
	const data = await stored( 'shop' );
	expect( data ).toMatchObject( { chair: '2', gift: '1', total: '104.80' } );
	expect( told.errors ).toEqual( [] );
} );

test( 'a survey with the keyboard and a finger, nothing outside before a click', async ( { page } ) => {
	const told = await open( page, 'survey' );
	expect( told.outside ).toEqual( [] );
	const slider = page.locator( '[name="liberonda_forms[km]"]' );
	await slider.focus();
	await page.keyboard.press( 'Home' );
	await page.keyboard.press( 'ArrowRight' );
	await expect( slider ).toHaveValue( '5' );
	await page.locator( '[name="liberonda_forms[budget][from]"]' ).focus();
	await page.keyboard.press( 'Home' );
	await page.locator( '[name="liberonda_forms[stars]"][value="4"]' ).check( { force: true } );
	await page.locator( '[name="liberonda_forms[nps]"][value="9"]' ).check( { force: true } );
	await page.locator( '[name="liberonda_forms[visit][food]"][value="good"]' ).check( { force: true } );
	await page.locator( '.lbf-submit' ).click();
	await expect( page.locator( '.lbf-summary-errors, .lbf-error' ).first() ).toBeVisible();
	await page.locator( '[name="liberonda_forms[visit][staff]"][value="bad"]' ).check( { force: true } );
	await page.locator( '.lbf-rank' ).first().locator( '.lbf-rank-move' ).last().click();
	await expect( page.locator( '.lbf-rank' ).nth( 1 ) ).toContainText( 'Price' );
	await page.locator( '[name="liberonda_forms[paint]"]' ).fill( '#1d4ed8' );
	await page.locator( '.lbf-submit' ).click();
	expect( await stored( 'survey' ) ).toMatchObject( { km: '5', stars: '4', nps: '9', visit: { food: 'good', staff: 'bad' }, order: [ 'speed', 'price', 'care' ], paint: '#1d4ed8' } );
	expect( told.errors ).toEqual( [] );
} );

test( 'video and map load after a click', async ( { page } ) => {
	const told = await open( page, 'survey' );
	await expect( page.locator( '.lbf-facade iframe' ) ).toHaveCount( 0 );
	await page.locator( '[data-lbf-embed="map"]' ).click();
	await expect( page.locator( '.lbf-map iframe' ) ).toHaveCount( 1 );
	expect( told.outside.length ).toBeGreaterThan( 0 );
} );

test( 'no scrolling sideways on a phone', async ( { page } ) => {
	await page.setViewportSize( { width: 390, height: 844 } );
	for ( const name of [ 'files', 'shop', 'survey' ] ) {
		await open( page, name );
		expect( await page.evaluate( () => document.documentElement.scrollWidth - window.innerWidth ) ).toBeLessThanOrEqual( 0 );
	}
} );
