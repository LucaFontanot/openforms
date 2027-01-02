// The e-mail designer: ready e-mails, blocks, answers as chips, look, preview, confirmed address, settings.
const { test, expect, name, open, close, quiet, go, shot, axe, api, field, create, read, button, saved } = require( './admin-helpers' );

test.describe.configure( { mode: 'serial' } );

let page, id;
const fields = () => [ field( 'f1', 'name', 'name', 'Your name' ), field( 'f2', 'email', 'email', 'E-mail' ), field( 'f3', 'textarea', 'msg', 'Message' ) ];
const frame = () => page.frameLocator( '.lbf-a-mailpreview iframe' );
const part = ( label ) => page.getByRole( 'tablist', { name: 'Parts of the e-mail' } ).getByRole( 'tab', { name: label } ).click();
const save = async () => {
	await page.keyboard.press( 'Control+s' );
	await saved();
	return ( await read( id ) ).doc;
};

test.beforeAll( async ( { browser } ) => {
	page = await open( browser );
	await page.setViewportSize( { width: 1500, height: 900 } );
	id = await create( `${ name } e-mails`, fields(), false, { notifications: [ { id: 'n000001', name: 'Team', enabled: true, to: [ 'team@example.com' ], subject: 'New {form:title}', message: 'Hello\n{all_fields}' } ] } );
} );
test.afterAll( close );

test( 'an old message shows its preview and moves to the designer with its words', async () => {
	await go( 'liberonda-forms&form=' + id, '#messages' );
	await expect( page.locator( '.lbf-a-inboxrow__subject' ) ).toContainText( 'New' );
	await expect( page.locator( '.lbf-a-mailpreview iframe' ) ).toHaveAttribute( 'sandbox', '' );
	await expect( frame().locator( '.lbf-answers' ) ).toContainText( 'Maria Rossi' );
	await page.getByRole( 'radio', { name: 'Designer' } ).check();
	await expect( page.locator( '.lbf-a-mblock' ) ).toHaveCount( 2 );
	const note = ( await save() ).notifications[ 0 ];
	expect( note.format ).toBe( 'blocks' );
	expect( note.blocks.map( ( b ) => b.type ) ).toEqual( [ 'text', 'answers' ] );
	expect( note.message ).toContain( '{all_fields}' );
	await axe( 'e-mails' );
	await shot( 'emails' );
	await page.setViewportSize( { width: 1500, height: 900 } );
} );

test( 'an answer goes in as a chip; blocks are added, moved and removed with the keyboard', async () => {
	const text = page.locator( '.lbf-a-mblock[data-type="text"] [role="textbox"]' ).first();
	await text.click();
	await page.keyboard.press( 'Control+End' );
	await page.keyboard.type( ' from {' );
	await page.getByRole( 'combobox', { name: 'Search answers and details' } ).fill( 'your name' );
	await page.keyboard.press( 'Enter' );
	await expect( text.locator( '.lbf-a-tag' ) ).toHaveText( 'Your name' );
	await expect( frame().locator( 'body' ) ).toContainText( 'from Maria Rossi' );

	await page.locator( '.lbf-a-madd--last' ).last().getByRole( 'button' ).click();
	await page.getByRole( 'searchbox', { name: 'Search blocks' } ).fill( 'head' );
	await page.keyboard.press( 'Enter' );
	await page.keyboard.type( 'Good news' );
	const grip = page.locator( '.lbf-a-mblock[data-type="heading"] > .lbf-a-mblock__grip' );
	await grip.focus();
	await page.keyboard.press( 'ArrowUp' );
	await page.keyboard.press( 'ArrowUp' );
	let blocks = ( await save() ).notifications[ 0 ].blocks;
	expect( blocks.map( ( b ) => b.type ) ).toEqual( [ 'heading', 'text', 'answers' ] );
	expect( blocks[ 0 ].text ).toBe( 'Good news' );
	expect( blocks[ 1 ].html ).toContain( '{field:name}' );
	await grip.focus();
	await page.keyboard.press( 'Delete' );
	blocks = ( await save() ).notifications[ 0 ].blocks;
	expect( blocks.map( ( b ) => b.type ) ).toEqual( [ 'text', 'answers' ] );
} );

test( 'recipients, look and sending are kept', async () => {
	await part( 'Recipients' );
	await page.getByRole( 'textbox', { name: 'Send to', exact: true } ).fill( 'sales@example.com' );
	await page.keyboard.press( 'Enter' );
	await part( 'Look' );
	await page.getByRole( 'radio', { name: 'Banner' } ).check();
	await axe( 'look of an e-mail' );
	await part( 'Sending' );
	await page.getByRole( 'radio', { name: 'You accept the entry' } ).check();
	await page.getByRole( 'radio', { name: 'Later' } ).check();
	await page.getByLabel( 'How many' ).fill( '3' );
	await page.getByLabel( 'Unit', { exact: true } ).selectOption( 'days' );
	await axe( 'sending of an e-mail' );
	const note = ( await save() ).notifications[ 0 ];
	expect( note.to ).toEqual( [ 'team@example.com', 'sales@example.com' ] );
	expect( note.event ).toBe( 'approved' );
	expect( note.look.theme ).toBe( 'banner' );
	expect( note.delay ).toMatchObject( { mode: 'after', amount: 3, unit: 'days' } );
	await expect( page.locator( '.lbf-a-mailitem.is-on' ) ).toContainText( '3 days later' );
} );

test( 'one click answers the person; a newsletter switches the confirmation on', async () => {
	await page.getByRole( 'button', { name: /Answer them at once/ } ).click();
	await expect( page.locator( '.lbf-a-inboxrow__subject' ) ).toHaveText( 'We received your message' );
	await button( 'Add an e-mail' ).click();
	await axe( 'ready e-mails', 'dialog' );
	await page.getByRole( 'button', { name: /^Newsletter welcome/ } ).click();
	const doc = await save();
	expect( doc.notifications.map( ( n ) => n.to[ 0 ] ) ).toEqual( [ 'team@example.com', '{field:email}', '{field:email}' ] );
	expect( JSON.stringify( doc.notifications ) ).not.toContain( ':@' );
	expect( doc.notifications[ 2 ].confirmed ).toBe( true );
	expect( doc.settings.optin.enabled ).toBe( true );
	await page.getByRole( 'button', { name: /Confirm the address/ } ).click();
	await expect( frame().getByText( 'Confirm my address' ) ).toBeVisible();
	await axe( 'confirm the address' );
} );

test( 'the confirmation switched on: e-mails to the person wait, those to the team leave', async () => {
	const note = ( key, to ) => ( { id: key, name: key, enabled: true, to: [ to ], subject: 'S', message: 'M' } );
	const other = await create( `${ name } confirmation`, fields(), false, { notifications: [ note( 'n000001', 'team@example.com' ), note( 'n000002', '{field:email}' ) ] } );
	await go( 'liberonda-forms&form=' + other, '#messages' );
	await page.getByRole( 'button', { name: /Confirm the address/ } ).click();
	const turn = page.getByRole( 'switch', { name: 'Ask the person to confirm the address' } ).or( page.getByRole( 'checkbox', { name: 'Ask the person to confirm the address' } ) );
	await turn.click();
	await page.keyboard.press( 'Control+s' );
	await saved();
	let doc = ( await read( other ) ).doc;
	expect( doc.settings.optin.enabled ).toBe( true );
	expect( doc.notifications.map( ( n ) => !! n.confirmed ) ).toEqual( [ false, true ] );
	// Off and on again asks for nothing more, and the team is never kept waiting.
	await turn.click();
	await turn.click();
	await page.keyboard.press( 'Control+s' );
	await saved();
	doc = ( await read( other ) ).doc;
	expect( doc.notifications.map( ( n ) => !! n.confirmed ) ).toEqual( [ false, true ] );
	await go( 'liberonda-forms&form=' + id, '#messages' );
} );

test( 'phone, dark and the plain text; the designer fits a phone', async () => {
	await page.getByRole( 'button', { name: /Confirm the address/ } ).click();
	await page.getByRole( 'radio', { name: 'Phone' } ).check();
	await expect( page.locator( '.lbf-a-mailstage.is-phone' ) ).toBeVisible();
	await page.getByRole( 'radio', { name: 'Dark' } ).check();
	await page.getByText( 'Plain text version' ).click();
	await expect( page.locator( '.lbf-a-mailplain pre' ) ).toContainText( 'Confirm my address' );
	await page.setViewportSize( { width: 390, height: 844 } );
	expect( await page.evaluate( () => document.documentElement.scrollWidth - window.innerWidth ) ).toBeLessThanOrEqual( 0 );
	await axe( 'e-mails on a phone' );
	await page.setViewportSize( { width: 1500, height: 900 } );
} );

test( 'the site has a look, a server without a visible password, and a log that can be searched', async () => {
	await go( 'liberonda-forms-settings', '#email' );
	await expect( page.frameLocator( '.lbf-a-brand__see iframe' ).locator( '.lbf-answers' ) ).toBeVisible();
	await page.getByRole( 'switch', { name: 'Send through my mail server' } ).check();
	await page.getByLabel( 'Service', { exact: true } ).selectOption( 'gmail' );
	await expect( page.getByLabel( 'Server', { exact: true } ) ).toHaveValue( 'smtp.gmail.com' );
	await axe( 'settings, e-mail' );
	// Not saved: the site is shared. The form warns about nothing, it has its own button.
	expect( JSON.stringify( await api( '/mail/server' ) ) ).not.toContain( '"password"' );
	await go( 'liberonda-forms-mail' );
	await page.getByLabel( 'Search', { exact: true } ).fill( 'nobody-has-this-address' );
	await expect( page.getByText( 'No e-mail matches' ) ).toBeVisible();
	await button( 'Show all' ).click();
	await expect( page.getByLabel( 'Search', { exact: true } ) ).toHaveValue( '' );
} );

quiet();
