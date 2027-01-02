// The special controls of the fields: telephone, searchable lists, calendar, choices, passwords,
// numbers, formatted text. Without a script the plain ones are there.
const { test, expect } = require( '@playwright/test' );
const { make, unmake, calm, install, uninstall } = require( './site' );

const FIXTURES = `
$list = static function ( $names ) {
	return array( 'options' => array_map( static function ( $v ) { return array( 'value' => $v, 'label' => $v ); }, $names ) );
};
$forms['main'] = $make( array( 'title' => 'E2E fields', 'fields' => array(
	$f( 'name', 'who', 'Name' ),
	$f( 'phone', 'tel', 'Phone', array( 'country' => 'IT' ) ),
	$f( 'email', 'mail', 'Mail' ),
	$f( 'password', 'pass', 'Password', array( 'show_button' => true, 'strength' => true ) ),
	$f( 'date', 'day', 'Day', array( 'blocked_days' => array( 'd0' ) ) ),
	$f( 'daterange', 'stay', 'Stay' ),
	$f( 'select', 'fruit', 'Fruit', array( 'searchable' => true ) + $list( array( 'Apple', 'Pear', 'Plum' ) ) ),
	$f( 'multiselect', 'many', 'Many', $list( array( 'Red', 'Green', 'Blue' ) ) ),
	$f( 'checkboxes', 'pick', 'Pick', array( 'select_all' => true, 'none' => true ) + $list( array( 'One', 'Two' ) ) ),
	$f( 'checkboxes', 'more', 'More', array( 'other' => true ) + $list( array( 'Tea' ) ) ),
	$f( 'number', 'qty', 'Quantity', array( 'stepper' => true, 'min' => 1, 'max' => 3 ) ),
	$f( 'richtext', 'story', 'Story' ),
	$f( 'text', 'from', 'From', array( 'default' => '{utm:source}' ) ),
), 'confirmations' => array( array( 'message' => 'Thank you.' ) ) ) );
$pages['main'] = $page( 'f-main', $block( 'form', array( 'formId' => $forms['main'] ) ) );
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

const PAGE = '/lbf-p-f-main/';
const box = ( page, name ) => page.locator( `[name="liberonda_forms[${ name }]"]` );

test( 'a new name field shows its two boxes and no title above them', async ( { page } ) => {
	await page.goto( PAGE );
	await expect( page.getByLabel( 'First name' ) ).toBeVisible();
	await expect( page.getByLabel( 'Last name' ) ).toBeVisible();
	const title = await page.locator( '[data-lbf-field="who"] legend' ).boundingBox();
	expect( title.width ).toBeLessThan( 3 );
} );

test( 'the telephone: country, flags only in the open list, spaces while typing', async ( { page } ) => {
	const flags = [];
	page.on( 'request', ( request ) => request.url().includes( 'flags.webp' ) && flags.push( request.url() ) );
	await page.goto( PAGE );
	const button = page.locator( '.lbf-dials .lbf-combo-button' );
	const number = page.locator( '[name="liberonda_forms[tel][number]"]' );
	await expect( button ).toContainText( '+39' );
	await number.pressSequentially( '3331234567' );
	await expect( number ).toHaveValue( '333 123 4567' );
	expect( flags ).toHaveLength( 0 );
	await button.press( 'Enter' );
	await expect.poll( () => flags.length ).toBe( 1 );
	await page.keyboard.type( 'fran' );
	await page.keyboard.press( 'Enter' );
	await expect( button ).toContainText( '+33' );
	await expect( page.locator( '[name="liberonda_forms[tel][country]"]' ) ).toHaveValue( 'FR' );
	await expect( number ).toBeFocused();
} );

test( 'the box of "Other" is there only when "Other" is chosen', async ( { page } ) => {
	await page.goto( PAGE );
	const field = page.locator( '[data-lbf-field="more"]' );
	const words = page.locator( '[name="liberonda_forms[more][other]"]' );
	const tick = field.getByRole( 'checkbox', { name: 'Other' } );
	await expect( words ).toBeHidden();
	await tick.check();
	await words.fill( 'Coffee' );
	await tick.uncheck();
	await expect( words ).toBeHidden();
	await expect( words ).toHaveValue( '' );
} );

test( 'lists are searched with the keyboard', async ( { page } ) => {
	await page.goto( PAGE );
	const field = page.locator( '[data-lbf-field="fruit"]' );
	await field.locator( '.lbf-combo-button' ).focus();
	await page.keyboard.type( 'pl' );
	await expect( field.getByRole( 'option' ) ).toHaveText( [ 'Plum', 'Apple' ] );
	await page.keyboard.press( 'Enter' );
	await expect( box( page, 'fruit' ) ).toHaveValue( 'Plum' );
	const many = page.locator( '[data-lbf-field="many"]' );
	await many.getByRole( 'combobox' ).click();
	await many.getByRole( 'option', { name: 'Red' } ).click();
	await many.getByRole( 'option', { name: 'Blue' } ).click();
	await page.keyboard.press( 'Escape' );
	await expect( many.locator( '.lbf-tag' ) ).toHaveCount( 2 );
	await page.keyboard.press( 'Backspace' );
	await expect( many.locator( 'select' ) ).toHaveValues( [ 'Red' ] );
} );

test( 'the calendar: arrows, days that are off, two days of a period', async ( { page } ) => {
	await page.goto( PAGE );
	const day = box( page, 'day' );
	await day.fill( '2030-01-05' );
	const field = page.locator( '[data-lbf-field="day"]' );
	await field.locator( '.lbf-cal-button' ).click();
	await expect( field.getByRole( 'dialog' ) ).toBeVisible();
	await expect( field.locator( '[data-day="2030-01-05"]' ) ).toBeFocused();
	await page.keyboard.press( 'ArrowRight' );
	await expect( field.locator( '[data-day="2030-01-06"]' ) ).toHaveAttribute( 'aria-disabled', 'true' );
	await page.keyboard.press( 'Enter' );
	await expect( day ).toHaveValue( '2030-01-05' );
	await page.keyboard.press( 'ArrowRight' );
	await page.keyboard.press( 'Enter' );
	await expect( day ).toHaveValue( '2030-01-07' );
	await expect( field.getByRole( 'dialog' ) ).toBeHidden();

	const stay = page.locator( '[data-lbf-field="stay"]' );
	await stay.locator( 'input[type="date"]' ).first().fill( '2030-03-10' );
	await stay.locator( '.lbf-cal-button' ).first().click();
	await stay.locator( '[data-day="2030-03-12"]' ).click();
	await stay.locator( '[data-day="2030-03-15"]' ).click();
	await expect( stay.locator( 'input[type="date"]' ).first() ).toHaveValue( '2030-03-12' );
	await expect( stay.locator( 'input[type="date"]' ).last() ).toHaveValue( '2030-03-15' );
} );

test.describe( 'with a finger', () => {
	test.use( { hasTouch: true, isMobile: true, viewport: { width: 390, height: 844 } } );
	test( 'ours opens, and the date can still be written', async ( { page } ) => {
		await page.goto( PAGE );
		const day = box( page, 'day' );
		await expect( day ).toBeEditable();
		await day.fill( '2030-01-05' );
		await day.tap();
		const dialog = page.locator( '[data-lbf-field="day"]' ).getByRole( 'dialog' );
		await expect( dialog ).toBeVisible();
		await dialog.locator( '[data-day="2030-01-08"]' ).tap();
		await expect( day ).toHaveValue( '2030-01-08' );
		await expect( dialog ).toBeHidden();
		await expect( day ).toBeEditable();
		await day.fill( '2030-01-09' );
		await expect( day ).toHaveValue( '2030-01-09' );
	} );
} );

test( 'help while typing', async ( { page } ) => {
	await page.goto( PAGE );
	await box( page, 'mail' ).fill( 'ann@gmial.com' );
	await box( page, 'mail' ).blur();
	await page.getByRole( 'button', { name: 'ann@gmail.com' } ).click();
	await expect( box( page, 'mail' ) ).toHaveValue( 'ann@gmail.com' );

	const pass = page.locator( '[data-lbf-field="pass"]' );
	await pass.locator( 'input' ).first().fill( 'password123' );
	await expect( pass.locator( '.lbf-strength' ) ).toHaveAttribute( 'data-score', '0' );
	await pass.locator( 'input' ).first().fill( 'Kr7!vw_Quoted-Lamp9' );
	await expect( pass.locator( '.lbf-strength' ) ).toHaveAttribute( 'data-score', '4' );
	await pass.locator( '.lbf-pass-show' ).click();
	await expect( pass.locator( 'input' ).first() ).toHaveAttribute( 'type', 'text' );

	const steps = page.locator( '[data-lbf-field="qty"] .lbf-step' );
	await steps.last().click();
	await expect( box( page, 'qty' ) ).toHaveValue( '1' );
	await steps.last().click();
	await steps.last().click();
	await expect( steps.last() ).toBeDisabled();
} );

test( 'all, none, and the formatted text', async ( { page } ) => {
	await page.goto( PAGE );
	const pick = page.locator( '[data-lbf-field="pick"]' );
	await pick.locator( '.lbf-choice-all input' ).check();
	await expect( pick.locator( 'input[value="One"], input[value="Two"]' ).last() ).toBeChecked();
	await pick.locator( 'input[value="__none__"]' ).check();
	await expect( pick.locator( 'input:checked' ) ).toHaveCount( 1 );
	const story = page.locator( '[data-lbf-field="story"]' );
	await story.locator( '.lbf-rich' ).click();
	await story.getByRole( 'button', { name: 'Bold' } ).click();
	await page.keyboard.type( 'Hi' );
	await expect( box( page, 'story' ) ).toHaveValue( /<(b|strong)>Hi/ );
} );

test( 'a value of the campaign starts the field', async ( { page } ) => {
	await page.goto( PAGE + '?utm_source=letter' );
	await expect( box( page, 'from' ) ).toHaveValue( 'letter' );
} );

test.describe( 'without a script', () => {
	test.use( { javaScriptEnabled: false } );
	test( 'the plain controls are there', async ( { page } ) => {
		await page.goto( PAGE );
		await expect( page.locator( '[name="liberonda_forms[tel][country]"]' ) ).toBeVisible();
		await expect( box( page, 'fruit' ) ).toBeVisible();
		await expect( box( page, 'day' ) ).toBeVisible();
		await expect( box( page, 'story' ) ).toBeVisible();
		await expect( box( page, 'from' ) ).toHaveValue( '' );
	} );
} );
