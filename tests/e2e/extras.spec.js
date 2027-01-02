// Boxes that another plugin adds to a form, with the sample plugin of tests/fixtures.
const { test, expect } = require( '@playwright/test' );
const { php, make, unmake, calm, install, uninstall } = require( './site' );

const PLUGIN = 'tests/fixtures/liberonda-forms-sample-boxes/liberonda-forms-sample-boxes.php';

const FIXTURES = `
$forms['single'] = $make( array( 'title' => 'E2E boxes single', 'fields' => array( $f( 'text', 'who', 'Your name', $req ) ), 'confirmations' => array( array( 'message' => 'Thank you, {field:who}.' ) ) ) );
$forms['multi'] = $make( array(
	'title'  => 'E2E boxes multi',
	'fields' => array( $f( 'text', 'who', 'Your name', $req ), $f( 'page', 'second', 'Second' ), $f( 'text', 'town', 'Town' ) ),
) );
$forms['plain'] = $make( array( 'title' => 'E2E plain', 'fields' => array( $f( 'text', 'who', 'Your name' ) ) ) );
$pages['twice'] = $page( 'x-twice', $block( 'form', array( 'formId' => $forms['single'] ) ) . $block( 'form', array( 'formId' => $forms['single'] ) ) );
$pages['multi'] = $page( 'x-multi', $block( 'form', array( 'formId' => $forms['multi'] ) ) );
$pages['parts'] = $page( 'x-parts', $block( 'field', array( 'formId' => $forms['single'], 'fieldId' => $ids( $forms['single'] )['who'] ) ) . $block( 'extras', array( 'formId' => $forms['single'] ) ) . '<p>Between.</p>' . $block( 'submit', array( 'formId' => $forms['single'] ) ) );
$pages['plain'] = $page( 'x-plain', $block( 'form', array( 'formId' => $forms['plain'] ) ) );
`;

let site;

test.beforeAll( () => {
	install();
	php( `wp_mkdir_p( WPMU_PLUGIN_DIR ); file_put_contents( WPMU_PLUGIN_DIR . '/lbf-e2e-boxes.php', "<?php\\nadd_action( 'plugins_loaded', static function () { if ( defined( 'LIBERONDA_FORMS_PATH' ) ) { require_once LIBERONDA_FORMS_PATH . '${ PLUGIN }'; } }, 20 );\\n" );` );
	site = make( FIXTURES );
} );
test.afterAll( () => {
	unmake( site );
	php( `wp_delete_file( WPMU_PLUGIN_DIR . '/lbf-e2e-boxes.php' );` );
	uninstall();
} );
test.beforeEach( () => calm() );

const meta = ( form ) =>
	JSON.parse( php( `global $wpdb; echo wp_json_encode( Liberonda\\Forms\\Extras::read( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i WHERE form_id = %d', Liberonda\\Forms\\Install::table( 'entries' ), ${ form } ) ) ) );` ) );
const box = ( page, name, nth = 0 ) => page.locator( `[name="lbfx[${ name }]"]` ).nth( nth );

async function open( page, name ) {
	const errors = [];
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );
	await page.goto( `/lbf-p-x-${ name }/` );
	await expect( page.locator( '.lbf-form, .lbf-piece' ).first() ).toBeAttached();
	return errors;
}

async function fillBoxes( page, nth = 0 ) {
	await box( page, 'terms', nth ).check();
	await box( page, 'code', nth ).fill( 'LBF' );
	await box( page, 'size', nth ).selectOption( 'l' );
	await box( page, 'why', nth ).fill( '\nBecause "<b>" & so.' );
}

test( 'errors of the boxes: summary, link, message beside, then stored', async ( { page } ) => {
	const failed = await open( page, 'twice' );
	const ids = await page.locator( '[name="lbfx[terms]"]' ).evaluateAll( ( all ) => all.map( ( el ) => el.id ) );
	expect( new Set( ids ).size ).toBe( 2 );
	await page.locator( '[name="liberonda_forms[who]"]' ).nth( 1 ).fill( 'Anna' );
	// Required boxes are for the server to check: the script does not know them.
	await page.locator( '.lbf-submit' ).nth( 1 ).click();
	const summary = page.locator( '.lbf-summary-errors' );
	await expect( summary ).toContainText( 'Accept the terms.' );
	await expect( box( page, 'terms', 1 ) ).toHaveAttribute( 'aria-invalid', 'true' );
	await expect( box( page, 'terms', 0 ) ).not.toHaveAttribute( 'aria-invalid', 'true' );
	await expect( page.locator( '.lbf-extra-error' ) ).toHaveCount( 2 );
	await summary.getByRole( 'link', { name: 'The code is wrong.' } ).click();
	await expect( box( page, 'code', 1 ) ).toBeFocused();
	await box( page, 'code', 1 ).fill( 'LBF' );
	await expect( page.locator( '.lbf-extra-error' ) ).toHaveCount( 1 );
	await fillBoxes( page, 1 );
	await page.locator( '.lbf-submit' ).nth( 1 ).click();
	await expect( page.locator( '.lbf-confirmation' ) ).toContainText( 'Thank you, Anna.' );
	expect( meta( site.forms.single )[ 'sample-boxes' ] ).toMatchObject( { terms: 'yes', code: 'LBF', size: 'l', seen: 'v1' } );
	expect( failed ).toEqual( [] );
} );

test( 'without JavaScript: the errors, and what was typed is there again', async ( { browser } ) => {
	const page = await ( await browser.newContext( { javaScriptEnabled: false } ) ).newPage();
	await open( page, 'twice' );
	await page.locator( '[name="liberonda_forms[who]"]' ).nth( 1 ).fill( 'Anna' );
	await fillBoxes( page, 1 );
	await box( page, 'why', 1 ).fill( 'bad' );
	await box( page, 'terms', 1 ).uncheck();
	// The browser itself holds back a required box.
	await page.locator( 'form' ).evaluateAll( ( all ) => all.forEach( ( el ) => ( el.noValidate = true ) ) );
	await page.locator( '.lbf-submit' ).nth( 1 ).click();
	await expect( page.locator( '.lbf-summary-errors' ) ).toContainText( 'Accept the terms.' );
	const failed = page.locator( '[name="lbfx[terms]"][aria-invalid="true"]' );
	await expect( failed ).toHaveCount( 1 );
	const prefix = ( await failed.getAttribute( 'id' ) ).replace( /terms$/, '' );
	await expect( page.locator( `[id="${ prefix }code"]` ) ).toHaveValue( 'LBF' );
	await expect( page.locator( `[id="${ prefix }size"]` ) ).toHaveValue( 'l' );
	await expect( page.locator( `[id="${ prefix }why"]` ) ).toHaveValue( 'bad' );
	// Beside the textarea too.
	await expect( page.locator( `[id="${ prefix }why-error"]` ) ).toHaveText( 'Say why.' );
	await expect( page.locator( '.lbf-extra-error' ) ).toHaveCount( 2 );
	await page.locator( '.lbf-summary-errors' ).getByRole( 'link', { name: 'Accept the terms.' } ).click();
	await expect( page.locator( `[id="${ prefix }terms"]` ) ).toBeFocused();
	await page.locator( `[id="${ prefix }why"]` ).fill( '\nBecause "<b>" & so.' );
	await page.locator( `[id="${ prefix }terms"]` ).check();
	await page.locator( `.lbf-submit[form="${ prefix.replace( /-x-$/, '' ) }"]` ).click();
	await expect( page.locator( '.lbf-confirmation' ) ).toContainText( 'Thank you, Anna.' );
	await page.context().close();
} );

for ( const javaScriptEnabled of [ true, false ] ) {
	test( `a form in parts, JavaScript ${ javaScriptEnabled ? 'on' : 'off' }: the link reaches its box`, async ( { browser } ) => {
		const page = await ( await browser.newContext( { javaScriptEnabled } ) ).newPage();
		await open( page, 'parts' );
		await page.locator( '[name="liberonda_forms[who]"]' ).fill( 'Anna' );
		await page.locator( 'form' ).evaluateAll( ( all ) => all.forEach( ( el ) => ( el.noValidate = true ) ) );
		await page.locator( '.lbf-submit' ).click();
		await page.locator( '.lbf-summary-errors' ).getByRole( 'link', { name: 'Accept the terms.' } ).click();
		await expect( box( page, 'terms' ) ).toBeFocused();
		await expect( box( page, 'terms' ) ).toHaveAttribute( 'aria-invalid', 'true' );
		await page.context().close();
	} );
}

test( 'several pages: the boxes come with the button', async ( { page } ) => {
	const failed = await open( page, 'multi' );
	await expect( box( page, 'terms' ) ).toBeHidden();
	await page.locator( '[name="liberonda_forms[who]"]' ).fill( 'Anna' );
	await page.locator( '.lbf-next' ).click();
	await expect( box( page, 'terms' ) ).toBeVisible();
	await page.locator( '.lbf-submit' ).click();
	await expect( page.locator( '.lbf-summary-errors' ) ).toContainText( 'Accept the terms.' );
	await fillBoxes( page );
	await page.locator( '.lbf-submit' ).click();
	await expect( page.locator( '.lbf-confirmation' ) ).toBeVisible();
	expect( failed ).toEqual( [] );
} );

for ( const js of [ true, false ] ) {
	test( `parts, the boxes where their block stands, JavaScript ${ js }`, async ( { browser } ) => {
		const page = await ( await browser.newContext( { javaScriptEnabled: js } ) ).newPage();
		const failed = await open( page, 'parts' );
		await expect( page.locator( '.lbf-extras' ) ).toHaveCount( 1 );
		await page.locator( '[name="liberonda_forms[who]"]' ).fill( 'Anna' );
		await box( page, 'terms' ).check();
		await page.locator( '.lbf-submit' ).click();
		await expect( page.locator( '.lbf-summary-errors' ) ).toContainText( 'The code is wrong.' );
		await expect( box( page, 'code' ) ).toHaveAttribute( 'aria-invalid', 'true' );
		await expect( box( page, 'terms' ) ).toBeChecked();
		await fillBoxes( page );
		await page.locator( '.lbf-submit' ).click();
		await expect( page.locator( '.lbf-confirmation' ) ).toContainText( 'Thank you, Anna.' );
		expect( meta( site.forms.single )[ 'sample-boxes' ].code ).toBe( 'LBF' );
		expect( failed ).toEqual( [] );
		await page.context().close();
	} );
}

test( 'a form nobody adds to loads nothing for it', async ( { page } ) => {
	await open( page, 'plain' );
	await expect( page.locator( '.lbf-extras' ) ).toHaveCount( 0 );
	await expect( page.locator( 'script[src*="extras"]' ) ).toHaveCount( 0 );
} );
