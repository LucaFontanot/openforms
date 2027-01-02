// Payments as people meet them: the bill while the form is filled in, the page that says how to
// pay, and what the owner does in the panel. Only the bank transfer is used: no outside service.
const { test, expect } = require( '@playwright/test' );
const { php, make, unmake, calm } = require( './site' );
const { signIn, axe, fold } = require( './admin-helpers' );

let site;
let before = '';
const address = ( name ) => `/?page_id=${ site.pages[ name ] }`;

test.beforeAll( () => {
	before = php( `echo base64_encode( wp_json_encode( get_option( 'liberonda_forms_integration_bank' ) ) );` ).trim();
	php( `update_option( 'liberonda_forms_integration_bank', array( 'holder' => 'E2E Shop', 'account' => 'IT60X0542811101000000123456' ), false );` );
	site = make( `
		$pay = static function ( $title, $settings, $fields ) use ( $f, $req ) {
			return array(
				'title'         => $title,
				'fields'        => array_merge( array( $f( 'text', 'who', 'Your name', $req ) ), $fields, array( $f( 'payment', 'pay', 'To pay' ) ) ),
				'settings'      => array( 'payment' => $settings + array( 'enabled' => true, 'currency' => 'EUR', 'providers' => array( 'bank' ) ) ),
				'confirmations' => array( array( 'message' => 'Thank you, {field:who}.' ) ),
			);
		};
		$forms['gift'] = $make( $pay( 'E2E pay gift', array( 'source' => 'choice', 'choices' => array( '10', '25' ), 'min' => '5' ), array() ) );
		$forms['shop'] = $make( $pay( 'E2E pay shop', array( 'source' => 'total', 'codes' => array( array( 'code' => 'TEN', 'kind' => 'percent', 'value' => '10' ) ), 'tax' => true, 'tax_rate' => '22', 'tax_included' => false ), array( $f( 'product', 'mug', 'Mug', array( 'price' => '12.50', 'currency' => 'EUR', 'sold' => 'many' ) ) ) ) );
		foreach ( $forms as $name => $id ) {
			$pages[ $name ] = $page( 'pay-' . $name, '[liberonda_forms id="' . $id . '"]' );
		}
	` );
} );
test.beforeEach( () => calm() );
test.afterAll( () => {
	if ( site ) {
		php( `global $wpdb; foreach ( array( ${ Object.values( site.forms ).join( ',' ) } ) as $id ) { $wpdb->delete( Liberonda\\Forms\\Payments\\Store::table(), array( 'form_id' => $id ) ); }` );
	}
	unmake( site );
	php( `$old = json_decode( base64_decode( '${ before }' ), true ); if ( false === $old ) { delete_option( 'liberonda_forms_integration_bank' ); } else { update_option( 'liberonda_forms_integration_bank', $old, false ); }` );
} );

const payment = ( name ) => JSON.parse( php( `global $wpdb; echo wp_json_encode( $wpdb->get_row( $wpdb->prepare( 'SELECT id, uid, state, amount, currency, entry_id FROM %i WHERE form_id = %d ORDER BY id DESC LIMIT 1', Liberonda\\Forms\\Payments\\Store::table(), ${ site.forms[ name ] } ), ARRAY_A ) );` ) );

test( 'a gift: the bill follows the choice, and the next page says how to pay', async ( { page } ) => {
	await page.goto( address( 'gift' ) );
	const bill = page.locator( '[data-lbf-bill]' );
	await page.getByLabel( /Your name/ ).fill( 'Ada' );
	await page.getByText( /25\.00|25,00/ ).first().click();
	await expect( bill.locator( '.lbf-pay-total' ) ).toContainText( '25' );
	const other = page.locator( '.lbf-pay-own' );
	await other.fill( '3' );
	await expect( page.locator( 'input[type="radio"][value="other"]' ) ).toBeChecked();
	await page.waitForTimeout( 2000 );
	await page.locator( '.lbf-submit' ).click();
	await expect( page.locator( '.lbf-t-payment .lbf-error' ).first() ).toContainText( 'at least' );
	await other.fill( '40' );
	await expect( bill.locator( '.lbf-pay-total' ) ).toContainText( '40' );
	await axe( 'the bill', '.lbf', page );

	await page.locator( '.lbf-submit' ).click();
	await expect( page.getByRole( 'heading', { name: 'How to pay' } ) ).toBeVisible();
	await expect( page.locator( 'main' ) ).toContainText( 'IT60 X054 2811 1010 0000 0123 456' );
	await expect( page.locator( 'main' ) ).toContainText( '40.00' );
	expect( payment( 'gift' ) ).toMatchObject( { state: 'waiting', amount: '4000', currency: 'EUR' } );
	expect( await page.context().cookies() ).toHaveLength( 0 );
	await axe( 'the page of the payment', 'main', page );
	// The address shows what is to be paid, never the answers.
	await expect( page.locator( 'body' ) ).not.toContainText( 'Ada' );
} );

test( 'products, a discount code and the tax make the total of the server', async ( { page } ) => {
	await page.goto( address( 'shop' ) );
	await page.getByLabel( /Your name/ ).fill( 'Ada' );
	await page.locator( '.lbf-t-product input' ).first().fill( '2' );
	const total = page.locator( '.lbf-pay-total' );
	await expect( total ).toContainText( '30.50' );
	const code = page.getByLabel( 'Discount code' );
	await code.fill( 'nope' );
	await page.getByRole( 'button', { name: 'Apply' } ).click();
	await expect( page.locator( '[data-lbf-code-said]' ) ).toContainText( 'does not exist' );
	await code.fill( 'ten' );
	await page.getByRole( 'button', { name: 'Apply' } ).click();
	await expect( total ).toContainText( '27.45' );
	await page.waitForTimeout( 2000 );
	await page.locator( '.lbf-submit' ).click();
	await expect( page.getByRole( 'heading', { name: 'How to pay' } ) ).toBeVisible();
	await expect( page.locator( 'main' ) ).toContainText( '27.45' );
	expect( payment( 'shop' ).amount ).toBe( '2745' );
} );

test( 'without JavaScript it is paid too', async ( { browser } ) => {
	const context = await browser.newContext( { javaScriptEnabled: false } );
	const page = await context.newPage();
	await page.goto( address( 'gift' ) );
	await page.getByLabel( /Your name/ ).fill( 'Grace' );
	await page.locator( 'input[type="radio"]' ).first().check();
	await page.waitForTimeout( 3500 );
	await page.locator( '.lbf-submit' ).click();
	await expect( page.getByRole( 'heading', { name: 'How to pay' } ) ).toBeVisible();
	expect( payment( 'gift' ).amount ).toBe( '1000' );
	await context.close();
} );

test( 'an address nobody was given shows nothing', async ( { page } ) => {
	const answer = await page.goto( '/?liberonda_forms_pay=000000000000000000000000' );
	expect( answer.status() ).toBe( 404 );
} );

test( 'the owner sees the payment, and says that the money is there', async ( { page } ) => {
	await page.goto( address( 'gift' ) );
	await page.getByLabel( /Your name/ ).fill( 'Ada' );
	await page.locator( 'input[type="radio"]' ).first().check();
	await page.waitForTimeout( 2000 );
	await page.locator( '.lbf-submit' ).click();
	await expect( page.getByRole( 'heading', { name: 'How to pay' } ) ).toBeVisible();

	const link = page.url();
	await signIn( page, 'admin', 'admin' );
	await page.goto( `/wp-admin/admin.php?page=liberonda-forms-payments&form=${ site.forms.gift }` );
	const row = page.locator( '.lbf-a-cards--payments tbody tr' ).first();
	await expect( row ).toContainText( 'To be paid' );
	await axe( 'the page Payments', '#lbf-app', page );
	await row.getByRole( 'button' ).first().click();
	const drawer = page.getByRole( 'dialog', { name: 'Payment' } );
	await axe( 'one payment', '.lbf-a-modal--drawer', page );
	await drawer.getByRole( 'button', { name: 'Mark as paid' } ).click();
	await page.getByRole( 'dialog', { name: 'Has the money arrived?' } ).getByRole( 'button', { name: 'Mark as paid' } ).click();
	await expect( drawer.locator( '.lbf-a-pay__head' ) ).toContainText( 'Paid' );
	await drawer.getByRole( 'button', { name: 'Give money back' } ).click();
	await page.getByRole( 'dialog', { name: 'Give money back' } ).getByRole( 'button', { name: 'Write it down' } ).click();
	await expect( drawer.locator( '.lbf-a-pay__head' ) ).toContainText( 'Given back' );
	expect( payment( 'gift' ).state ).toBe( 'refunded' );

	await page.goto( `/wp-admin/admin.php?page=liberonda-forms-entries&entry=${ payment( 'gift' ).entry_id }` );
	await expect( page.locator( '[data-lbf-a-payment]' ) ).toContainText( 'Given back' );
	await page.goto( link );
	await expect( page.getByRole( 'heading', { name: 'This payment was given back' } ) ).toBeVisible();
} );

test( 'the tab Payments asks for little and keeps the rest folded', async ( { page } ) => {
	await signIn( page, 'admin', 'admin' );
	await page.goto( `/wp-admin/admin.php?page=liberonda-forms&form=${ site.forms.gift }` );
	await page.getByRole( 'tab', { name: 'Payments' } ).click();
	await expect( page.getByLabel( 'This form takes payments' ) ).toBeChecked();
	await expect( page.locator( '[data-lbf-a-way="bank"]' ) ).toContainText( 'You check it yourself' );
	await axe( 'the tab Payments', '.lbf-a-payment', page );
	await page.getByRole( 'radio', { name: 'Always the same' } ).check();
	await page.getByLabel( 'Amount', { exact: true } ).fill( '12,5x' );
	await expect( page.getByText( 'Write a number, such as 19.90.' ) ).toBeVisible();
	await page.getByLabel( 'Amount', { exact: true } ).fill( '12.50' );
	await fold( 'pay-codes', page );
	await page.getByRole( 'button', { name: 'Add a code' } ).click();
	await page.getByLabel( 'Code', { exact: true } ).fill( 'spring 10' );
	await expect( page.getByLabel( 'Code', { exact: true } ) ).toHaveValue( 'SPRING10' );
	await axe( 'the folds of the tab Payments', '.lbf-a-payment', page );
} );
