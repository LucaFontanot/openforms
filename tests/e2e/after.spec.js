// After sending: the thank-you screen with a script, the file, the form that stays, the panel.
const { test, expect } = require( '@playwright/test' );
const { php, make, unmake, calm } = require( './site' );
const { signIn } = require( './admin-helpers' );

const ref = require( 'node:crypto' ).randomBytes( 16 ).toString( 'hex' ) + '.bin';
let site;

test.beforeAll( () => {
	site = make( `
		$ref = '${ ref }';
		Liberonda\\Forms\\After\\Vault::write( $ref, 'the guide' );
		$forms['after'] = $make( array(
			'title'         => 'E2E after',
			'fields'        => array( $f( 'text', 'who', 'Your name', $req ), $f( 'email', 'email', 'Email', $req ) ),
			'settings'      => array(
				'download' => array( 'enabled' => true, 'on_screen' => true, 'by_mail' => false, 'files' => array( array( 'id' => 'f1', 'kind' => 'private', 'name' => 'The guide', 'file' => 'guide.txt', 'size' => 9, 'ref' => $ref ) ) ),
				'pdf'      => array( 'enabled' => true, 'template' => 'letter', 'on_screen' => true ),
			),
			'confirmations' => array( array( 'message' => '<p>Thank you, {field:who}.</p>', 'summary' => true, 'keep' => true, 'buttons' => array( array( 'id' => 'b1', 'type' => 'print', 'label' => '' ), array( 'id' => 'b2', 'type' => 'again', 'label' => '' ) ) ) ),
		) );
		$forms['guide'] = Liberonda\\Forms\\Forms::create( array( 'title' => 'E2E guide' ) + Liberonda\\Forms\\Ready_Forms::doc( 'guide' ) );
		$pages['after'] = $page( 'after', '[liberonda_forms id="' . $forms['after'] . '"]' );
	` );
} );
test.beforeEach( () => calm() );
test.afterAll( () => {
	unmake( site );
	php( `Liberonda\\Forms\\After\\Vault::delete( '${ ref }' );` );
} );

const send = async ( page ) => {
	await page.goto( `/?page_id=${ site.pages.after }` );
	await page.getByLabel( /Your name/ ).fill( 'Ada' );
	await page.getByLabel( /Email/ ).fill( 'ada@example.test' );
	await page.waitForTimeout( 3000 );
	await page.locator( '.lbf-submit' ).click();
	await expect( page.locator( '.lbf-confirmation' ) ).toContainText( 'Thank you, Ada.' );
};

test( 'gives the file and the document, and keeps the form', async ( { page } ) => {
	await send( page );
	const box = page.locator( '.lbf-after' );
	await expect( box.locator( '.lbf-after-summary' ) ).toContainText( 'ada@example.test' );
	await expect( box.getByRole( 'button', { name: 'Print' } ) ).toBeVisible();

	const file = await page.request.get( await box.getByRole( 'link', { name: /The guide/ } ).getAttribute( 'href' ), { headers: { Range: 'bytes=4-8' } } );
	expect( file.status() ).toBe( 206 );
	expect( await file.text() ).toBe( 'guide' );
	expect( file.headers()[ 'content-disposition' ] ).toContain( 'guide.txt' );
	expect( file.headers()[ 'cache-control' ] ).toContain( 'no-store' );

	await expect( box.locator( '.lbf-after-kind' ) ).toHaveText( 'TXT' );
	await expect( box.locator( '.lbf-after-until' ) ).toContainText( 'The link works until' );

	const pdf = await page.request.get( await box.getByRole( 'link', { name: 'Download the PDF' } ).getAttribute( 'href' ) );
	expect( pdf.headers()[ 'content-type' ] ).toContain( 'application/pdf' );
	expect( ( await pdf.body() ).subarray( 0, 5 ).toString() ).toBe( '%PDF-' );

	await expect( page.getByLabel( /Your name/ ) ).toBeVisible();
	await expect( page.getByLabel( /Your name/ ) ).toHaveValue( '' );
} );

test( 'a changed link opens a page that explains, not a file', async ( { page } ) => {
	const answer = await page.goto( '/?liberonda_forms_download=nonsense' );
	expect( answer.status() ).toBe( 404 );
	await expect( page.locator( 'body' ) ).toContainText( 'no longer valid' );
} );

test( 'the tab lists the steps and opens one in place', async ( { page } ) => {
	await signIn( page, 'admin', 'admin' );
	await page.goto( `/wp-admin/admin.php?page=liberonda-forms&form=${ site.forms.after }` );
	await page.getByRole( 'tab', { name: /After sending/ } ).click();
	const step = page.locator( '#lbf-a-step-download' );
	await expect( step ).toBeVisible();
	await step.locator( '.lbf-a-then__head button' ).first().click();
	await expect( step ).toHaveClass( /is-open/ );
} );

test( 'a form that gives a file is not published without one', async ( { page } ) => {
	await signIn( page, 'admin', 'admin' );
	await page.goto( `/wp-admin/admin.php?page=liberonda-forms&form=${ site.forms.guide }` );
	await page.getByRole( 'button', { name: 'Publish', exact: true } ).click();
	await page.getByRole( 'button', { name: /Show me.*choose the file to give/ } ).click();
	const step = page.locator( '#lbf-a-step-download' );
	await expect( step ).toHaveClass( /is-open/ );
	await expect( step.getByText( 'Choose the file to give.' ) ).toHaveCount( 1 );
	await step.locator( 'input[type="file"]' ).setInputFiles( { name: 'my-guide.txt', mimeType: 'text/plain', buffer: Buffer.from( 'the guide' ) } );
	await expect( step.getByLabel( 'Name the person reads' ) ).toHaveValue( 'My guide' );
	await expect( step.getByText( 'Choose the file to give.' ) ).toHaveCount( 0 );
	await page.getByRole( 'button', { name: 'Publish', exact: true } ).click();
	await expect( page.getByRole( 'dialog', { name: /Published/ } ) ).toBeVisible();
	php( `
		$file = Liberonda\\Forms\\Forms::get( ${ site.forms.guide } )['doc']['settings']['download']['files'][0];
		Liberonda\\Forms\\After\\Vault::delete( $file['ref'] );
	` );
} );
