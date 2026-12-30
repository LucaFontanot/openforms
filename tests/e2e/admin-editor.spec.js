// Editing: forms of their own, no quarantine, mail or settings. May run beside the others.
const { test, expect, path, BASE, SHOTS, name, open, close, quiet, go, shot, axe, keys, wp, api, field, choice, sample, create, read, button, saved, notBody, pick, more, mine } = require( './admin-helpers' );

test.describe.configure( { mode: 'serial' } );

let page;
test.beforeAll( async ( { browser } ) => {
	page = await open( browser );
} );
test.afterAll( close );

test( '1, 8: a published form keeps Publish after an edit; reopening does not publish the draft', async () => {
	await page.setViewportSize( { width: 1280, height: 800 } );
	const id = await create( `${ name } live`, sample() );
	await button( 'Publish' ).click();
	await page.getByRole( 'dialog' ).getByRole( 'button', { name: 'Done' } ).click();
	await expect( button( 'Publish' ) ).toBeDisabled();
	await page.getByLabel( 'Form name' ).fill( `${ name } live 2` );
	await button( 'Save' ).click();
	await saved();
	await go( 'openforms&form=' + id );
	await expect( button( 'Publish' ) ).toBeEnabled();
	await expect( page.locator( '.of-editor__state' ) ).toHaveText( 'Saved, not published' );

	const version = ( await read( id ) ).version;
	await api( `/forms/${ id }/status`, { method: 'POST', data: { status: 'closed' } } );
	await go( 'openforms' );
	await page.getByLabel( `More actions for ${ name } live 2` ).click();
	await button( 'Reopen: accept answers again' ).click();
	await expect( page.locator( '.of-toast' ) ).toContainText( 'Reopened' );
	const after = await read( id );
	expect( after.status ).toBe( 'published' );
	expect( after.version ).toBe( version );
	expect( after.changed ).toBe( true );
} );
test( '2, 10: typing during a slow save stays, a busy button acts once', async () => {
	const id = await create( `${ name } slow`, sample() );
	let puts = 0;
	await page.route( /admin(%2F|\/)forms(%2F|\/)\d+/, async ( route ) => {
		if ( route.request().method() === 'PUT' || route.request().headers()[ 'x-http-method-override' ] === 'PUT' ) {
			puts++;
			await new Promise( ( done ) => setTimeout( done, 1200 ) );
		}
		await route.continue();
	} );
	const title = page.getByLabel( 'Form name' );
	await title.fill( 'First' );
	await button( 'Save' ).click();
	await expect( button( 'Save' ) ).toBeDisabled();
	await page.keyboard.press( 'Control+s' );
	await title.fill( 'First and more' );
	await expect( page.locator( '.of-toast' ) ).toContainText( 'Saved' );
	await expect( title ).toHaveValue( 'First and more' );
	await expect( page.locator( '.of-editor__state' ) ).toHaveText( 'Not saved' );
	expect( puts ).toBe( 1 );
	await button( 'Undo' ).click();
	await expect( title ).not.toHaveValue( 'First and more' );
	await page.unroute( /admin(%2F|\/)forms(%2F|\/)\d+/ );
	await button( 'Redo' ).click();
	await button( 'Save' ).click();
	await saved();
	expect( ( await read( id ) ).doc.title ).toBe( 'First and more' );
} );
test( '3: two tabs do not overwrite each other silently', async () => {
	const id = await create( `${ name } tabs`, sample() );
	const theirs = async ( title ) => {
		const now = await read( id );
		await api( `/forms/${ id }`, { method: 'PUT', data: { doc: { ...now.doc, title } } } );
	};
	const title = page.getByLabel( 'Form name' );
	const dialog = page.getByRole( 'dialog', { name: 'This form was changed elsewhere' } );
	await theirs( 'Theirs' );
	await title.fill( 'Mine' );
	await button( 'Save' ).click();
	await expect( dialog ).toBeFocused();
	const weight = await dialog.locator( '.of-modal__foot button, footer button' ).evaluateAll( ( all ) => all.map( ( b ) => window.getComputedStyle( b ).backgroundColor ) );
	expect( new Set( weight ).size ).toBe( 1 );
	await axe( 'conflict dialog', 'dialog' );
	await shot( 'conflict' );
	await dialog.getByRole( 'button', { name: 'Load that version' } ).click();
	await expect( title ).toHaveValue( 'Theirs' );
	await button( 'Undo' ).click();
	await expect( title ).toHaveValue( 'Mine' );
	await button( 'Save' ).click();
	await saved();
	await theirs( 'Theirs again' );
	await title.fill( 'Mine wins' );
	await button( 'Save' ).click();
	await dialog.getByRole( 'button', { name: 'Keep mine' } ).click();
	await saved();
	expect( ( await read( id ) ).doc.title ).toBe( 'Mine wins' );
} );
test( '4, 5, 6: menus wait for their button, choices keep their rules, used fields ask', async () => {
	const id = await create( `${ name } choices`, sample() );
	await pick( 'Topic' );
	const label = page.getByRole( 'textbox', { name: 'Choice 1' } );
	await label.fill( 'Sales team' );
	await label.blur();
	await page.getByRole( 'switch', { name: 'Saved values and conditions' } ).check();
	const more = page.locator( '.of-option__more' ).first();
	const value = more.getByRole( 'textbox', { name: 'Saved value' } );
	await value.fill( 'help' );
	await expect( page.getByRole( 'alert' ).filter( { hasText: 'already saves' } ) ).toBeVisible();
	await value.blur();
	await expect( value ).toHaveValue( 'help' );
	await value.fill( '' );
	await value.blur();
	await expect( page.getByRole( 'alert' ).filter( { hasText: 'cannot be empty' } ) ).toBeVisible();
	await value.fill( 'team' );
	// Ctrl+S with the text still in the box.
	await page.keyboard.press( 'Control+s' );
	await saved();
	const doc = ( await read( id ) ).doc;
	expect( doc.fields[ 0 ].options[ 0 ] ).toMatchObject( { value: 'team', label: 'Sales team' } );
	expect( doc.fields[ 1 ].logic[ 0 ].when.rules[ 0 ].value ).toBe( 'team' );

	await pick( 'Topic' );
	await page.locator( '.of-card.is-on' ).getByRole( 'button', { name: 'Remove', exact: true } ).click();
	const ask = page.getByRole( 'dialog', { name: 'Remove “Topic”?' } );
	await expect( ask ).toContainText( 'A rule of “Why”' );
	await ask.getByRole( 'button', { name: 'Cancel' } ).click();
	await expect( page.locator( '.of-card' ) ).toHaveCount( 3 );
	await notBody();
	await pick( 'E-mail' );
	await page.locator( '.of-card.is-on' ).getByRole( 'button', { name: 'Remove', exact: true } ).click();
	await expect( page.locator( '.of-card' ) ).toHaveCount( 2 );
	await notBody();
	await pick( 'Why' );
	await page.locator( '.of-card.is-on' ).getByRole( 'button', { name: 'Duplicate' } ).click();
	await expect( page.locator( '.of-card' ) ).toHaveCount( 3 );
	await notBody();
} );
test( '7, 11, 12, 13, 14: defaults, offered choices, refused settings, country names', async () => {
	const id = await create( `${ name } settings`, [ ...sample(), field( 'f4', 'date', 'when_', 'When' ), field( 'f5', 'country', 'land', 'Land' ) ] );
	await page.locator( '[data-of-type="privacy"]' ).click();
	await expect( page.getByRole( 'switch', { name: /Required/ } ).or( page.getByRole( 'checkbox', { name: /Required/ } ) ) ).toBeChecked();
	// 27: the text of the consent once in the canvas.
	const card = page.locator( '.of-card.is-on' );
	const text = ( await card.locator( '.of-card__sketch' ).innerText() ).trim().split( '\n' )[ 0 ];
	expect( ( await card.innerText() ).split( text ).length - 1 ).toBe( 1 );

	await pick( 'Topic' );
	await more();
	await page.getByRole( 'combobox', { name: 'Starting value' } ).selectOption( { label: 'Help' } );
	await pick( 'Land' );
	await more();
	await page.getByRole( 'combobox', { name: 'Starting value' } ).selectOption( { label: 'Italy' } );
	await pick( 'When' );
	await more();
	const min = page.getByLabel( /Earliest|Minimum|First/ ).first();
	await min.fill( '31/12/2027' );
	await expect( page.getByText( /Write a date like/ ) ).toBeVisible();
	await page.keyboard.press( 'Control+s' );
	await expect( page.locator( '.of-toast--error' ) ).toContainText( 'Write a date' );
	await expect( min ).toHaveValue( '31/12/2027' );
	await min.fill( '+1 day' );
	await button( 'Save' ).click();
	await saved();
	let doc = ( await read( id ) ).doc;
	expect( doc.fields.find( ( f ) => f.key === 'topic' ).default ).toBe( 'help' );
	expect( doc.fields.find( ( f ) => f.key === 'land' ).default ).toBe( 'IT' );
	expect( doc.fields.find( ( f ) => f.key === 'when_' ).min ).toBe( '+1 day' );

	await page.getByRole( 'tab', { name: 'Logic' } ).click();
	const rule = page.getByRole( 'group', { name: 'Rule 1' } );
	await rule.getByLabel( 'Field' ).selectOption( 'land' );
	await rule.getByLabel( 'Value' ).selectOption( { label: 'France' } );
	await rule.getByLabel( 'Field' ).selectOption( 'email' );
	await rule.getByLabel( 'Comparison' ).selectOption( { label: 'is one of' } );
	const list = rule.getByLabel( 'Values, separated by commas' );
	await expect( list ).toHaveValue( '' );
	await list.fill( 'a@b.it, c@d.it' );
	await page.keyboard.press( 'Control+s' );
	await saved();
	doc = ( await read( id ) ).doc;
	expect( doc.fields[ 1 ].logic[ 0 ].when.rules[ 0 ].value ).toEqual( [ 'a@b.it', 'c@d.it' ] );
} );
test( '17, 18, 19: no blank scroll, live issues, translations counted as written', async () => {
	await create( `${ name } empty`, [] );
	await expect( page.locator( '.of-issues' ).getByText( /problem|error/i ) ).toHaveCount( 0 );
	expect( await page.evaluate( () => document.documentElement.scrollHeight - window.innerHeight ) ).toBeLessThanOrEqual( 1 );
	await page.getByRole( 'tab', { name: 'Messages' } ).click();
	expect( await page.evaluate( () => document.documentElement.scrollHeight - window.innerHeight ) ).toBeLessThanOrEqual( 1 );
	await page.getByRole( 'tab', { name: 'Build' } ).click();
	// The problem goes away without saving, and comes back with Undo.
	await page.locator( '[data-of-type="text"]' ).click();
	await expect( page.locator( '.of-issues' ) ).not.toContainText( 'to fix before publishing', { timeout: 4000 } );
	await button( 'Undo' ).click();
	await expect( page.locator( '.of-issues' ) ).toContainText( 'to fix before publishing', { timeout: 4000 } );
	await button( 'Redo' ).click();
	await page.getByRole( 'tab', { name: 'Languages' } ).click();
	await page.getByLabel( 'Add a language' ).selectOption( 'it_IT' );
	await button( 'Add' ).click();
	await expect( page.locator( '#openforms-app' ) ).toContainText( 'The language of the page decides' );
	const count = page.getByRole( 'status' ).filter( { hasText: 'texts translated' } );
	await page.locator( '[data-of-path="settings.submit"]' ).fill( ' ' );
	await expect( count ).toContainText( /^1 of/ );
	await button( 'Save' ).click();
	await saved();
} );
test( '24, 25, 26: hidden value first, plain names', async () => {
	const note = { id: 'n1', name: 'Team', enabled: true, to: [ 'team@example.com' ], routes: [], cc: [], bcc: [], reply_to: '', subject: 'New', message: '{all_fields}', when: null };
	await create( `${ name } hidden`, [ field( 'f1', 'hidden', 'src', 'Source' ), field( 'f2', 'email', 'email', 'E-mail' ) ], true, { notifications: [ note ] } );
	await pick( 'Source' );
	await expect( page.getByRole( 'textbox', { name: 'Value', exact: true } ) ).toBeVisible();
	await expect( page.getByLabel( 'Label position' ) ).toHaveCount( 0 );
	await expect( page.getByLabel( 'Placeholder' ) ).toHaveCount( 0 );
	await page.getByRole( 'tab', { name: 'Messages' } ).click();
	const mail = page.locator( '.of-message' ).first();
	if ( ( await mail.getAttribute( 'open' ) ) === null ) {
		await mail.locator( 'summary' ).first().click();
	}
	await expect( mail.locator( '.of-routes legend' ) ).toContainText( 'Also send to' );
} );

test( 'style cards pair up, inherited colours are true, the bar keeps its height', async () => {
	const id = await create( `${ name } bar`, sample() );
	await page.getByRole( 'tab', { name: 'Look' } ).click();
	const rows = async () => Object.values( ( await page.locator( '.of-presets label' ).evaluateAll( ( all ) => all.map( ( l ) => l.offsetTop ) ) ).reduce( ( n, top ) => ( { ...n, [ top ]: ( n[ top ] || 0 ) + 1 } ), {} ) );
	const chip = page.locator( '.of-look__color.is-theme .of-color__chip' ).first();
	expect( await chip.evaluate( ( el ) => window.getComputedStyle( el ).opacity ) ).toBe( '1' );
	await expect( page.locator( '.of-look__color.is-theme' ).first() ).toContainText( 'Inherited' );
	for ( const width of [ 1600, 1280, 1000, 783, 600, 390, 320 ] ) {
		await page.setViewportSize( { width, height: 800 } );
		expect( [ '2,2', '4' ], `style cards at ${ width }` ).toContain( String( await rows() ) );
	}
	await page.setViewportSize( { width: 390, height: 844 } );
	const bar = page.locator( '.of-editor__bar' );
	const height = async () => ( await bar.boundingBox() ).height;
	const draft = await height();
	await page.locator( '.of-editor__title' ).fill( `${ name } bar, with a longer title` );
	expect( await height() ).toBe( draft );
	await api( `/forms/${ id }/publish`, { method: 'POST', data: {} } );
	await go( 'openforms&form=' + id );
	await page.locator( '.of-editor__title' ).fill( 'Changed' );
	await expect( bar ).toContainText( 'Not saved' );
	expect( await height() ).toBe( draft );
	await shot( 'editor-bar' );
	await page.setViewportSize( { width: 390, height: 844 } );
	await button( 'Save' ).click();
	await expect( bar ).toContainText( 'Saved, not published' );
	expect( await height() ).toBe( draft );
	await page.setViewportSize( { width: 1280, height: 800 } );
} );

const leaving = () => page.evaluate( () => {
	const e = new window.Event( 'beforeunload', { cancelable: true } );
	window.dispatchEvent( e );
	return e.defaultPrevented;
} );
const route = ( when ) => ( { id: 'n1', name: 'Team', enabled: true, to: [ 'team@example.com' ], routes: [ { to: 'sales@example.com', when } ], cc: [], bcc: [], reply_to: '', subject: 'New', message: '{all_fields}', when: null } );
const salesRoute = route( { match: 'all', rules: [ { field: 'topic', part: '', op: 'is', value: 'sales' } ] } );
const putForm = /admin(%2F|\/)forms(%2F|\/)\d+/;
const isPut = ( request ) => request.method() === 'PUT' || request.headers()[ 'x-http-method-override' ] === 'PUT';
const checkRoute = /admin(%2F|\/)forms(%2F|\/)check/;

test( 're-check 2: a choice in use is not lost without a question', async () => {
	const id = await create( `${ name } used`, sample(), true, { notifications: [ salesRoute ] } );
	await pick( 'Topic' );
	await button( 'Remove choice 1' ).click();
	const ask = page.getByRole( 'dialog', { name: 'Remove choices of “Topic”?' } );
	await expect( ask ).toContainText( 'A recipient of the e-mail “Team”' );
	await expect( ask ).toContainText( 'A rule of “Why”' );
	await ask.getByRole( 'button', { name: 'Cancel' } ).click();
	await expect( page.getByRole( 'textbox', { name: 'Choice 2' } ) ).toBeVisible();

	// Words changed in place keep the saved value; a new line gets one of its own.
	await button( 'Paste a list' ).click();
	await page.getByLabel( 'Choices, one per line' ).fill( 'Sales team\nHelp' );
	await button( 'Use this list' ).click();
	await button( 'Save' ).click();
	await saved();
	expect( ( await read( id ) ).doc.fields[ 0 ].options.map( ( o ) => o.value ) ).toEqual( [ 'sales', 'help' ] );
	// Same words elsewhere keep their value; no two values are ever the same.
	await button( 'Paste a list' ).click();
	await page.getByLabel( 'Choices, one per line' ).fill( 'help\nSales team\nSales team' );
	await button( 'Use this list' ).click();
	await button( 'Save' ).click();
	await saved();
	expect( ( await read( id ) ).doc.fields[ 0 ].options.map( ( o ) => o.value ) ).toEqual( [ 'help', 'sales', 'sales_team' ] );

	await button( 'Paste a list' ).click();
	await page.getByLabel( 'Choices, one per line' ).fill( 'Help' );
	await button( 'Use this list' ).click();
	await expect( ask ).toContainText( 'A recipient' );
	await ask.getByRole( 'button', { name: 'Cancel' } ).click();
	await button( 'Cancel' ).click();

	// A warning about a choice that is gone leads to where it is compared.
	await page.route( checkRoute, ( r ) => r.fulfill( { json: { issues: [ { level: 'warning', code: 'missing_option', message: 'A choice is gone.', field: 'topic', value: 'x', where: 'notification.n1' } ] } } ) );
	await page.getByLabel( 'Form name' ).fill( 'Checked again' );
	await expect( page.locator( '.of-issues' ) ).toContainText( '1 thing' );
	await page.locator( '.of-issues button' ).first().click();
	await page.getByRole( 'button', { name: /A choice is gone/ } ).click();
	await expect( page.getByRole( 'tab', { name: 'Messages' } ) ).toHaveAttribute( 'aria-selected', 'true' );
	await page.unroute( checkRoute );
} );

test( 're-check 5: a pasted list is unsaved work', async () => {
	const id = await create( `${ name } paste`, sample() );
	await pick( 'Topic' );
	await button( 'Paste a list' ).click();
	const box = page.getByLabel( 'Choices, one per line' );
	expect( await leaving() ).toBe( false );
	await box.fill( 'Sales\nHelp\nOther' );
	expect( await leaving() ).toBe( true );
	await expect( button( 'Save' ) ).toBeEnabled();
	page.once( 'dialog', ( d ) => d.dismiss() );
	await pick( 'Why' );
	await expect( box ).toHaveValue( 'Sales\nHelp\nOther' );
	await box.focus();
	await page.keyboard.press( 'Control+s' );
	await expect( page.getByRole( 'textbox', { name: 'Choice 3' } ) ).toHaveValue( 'Other' );
	await saved();
	expect( ( await read( id ) ).doc.fields[ 0 ].options.length ).toBe( 3 );
	await button( 'Paste a list' ).click();
	await box.fill( 'Sales\nHelp\nOther\nMore' );
	page.once( 'dialog', ( d ) => d.accept() );
	await pick( 'Why' );
	await expect( box ).toHaveCount( 0 );
	// The listener goes once the new field has been drawn.
	await expect.poll( leaving ).toBe( false );
} );

test( 're-check 8: a refused name stays with its reason, a half-typed label warns', async () => {
	await create( `${ name } names`, sample() );
	await pick( 'Topic' );
	await page.getByRole( 'textbox', { name: 'Choice 1' } ).fill( 'Sal' );
	expect( await leaving() ).toBe( true );
	await page.getByRole( 'textbox', { name: 'Choice 1' } ).fill( 'Sales' );
	await more();
	const key = page.getByLabel( 'Field name in exports and e-mails' );
	await key.fill( 'email' );
	await page.keyboard.press( 'Control+s' );
	await expect( key ).toHaveValue( 'email' );
	await expect( page.getByText( 'This name is not valid' ) ).toBeVisible();
	expect( await leaving() ).toBe( true );
} );

test( 're-check 9: a save whose answer is lost blames nobody', async () => {
	const id = await create( `${ name } lost`, sample() );
	const title = page.getByLabel( 'Form name' );
	await page.route( putForm, async ( r ) => {
		if ( ! isPut( r.request() ) ) {
			return r.continue();
		}
		await r.fetch();
		return r.abort();
	} );
	await title.fill( 'Arrived, answer lost' );
	await button( 'Save' ).click();
	await expect( page.locator( '.of-toast--error' ) ).toBeVisible();
	await page.unroute( putForm );
	await title.fill( 'And the next change' );
	await button( 'Save' ).click();
	await saved();
	await expect( page.getByRole( 'dialog' ) ).toHaveCount( 0 );
	// The button is also disabled while the save is on its way.
	await expect.poll( async () => ( await read( id ) ).doc.title ).toBe( 'And the next change' );
} );

const amounts = () => [ field( 'f1', 'number', 'amount', 'Amount' ), field( 'f2', 'textarea', 'note', 'Note' ) ];
const box = ( on, label ) => on.getByRole( 'textbox', { name: label } );

test( 'numbers in an English panel', async () => {
	const id = await create( `${ name } numbers`, amounts() );
	await pick( 'Amount' );
	await more();
	const max = box( page, 'Largest number' );
	await max.fill( '1,000' );
	await expect( page.getByText( 'Read as 1000, not 1.' ) ).toBeVisible();
	const min = box( page, 'Smallest number' );
	await min.fill( '1.000' );
	await expect( page.getByText( 'Read as 1, not 1000.' ) ).toBeVisible();
	await min.fill( '2000.5' );
	await expect( page.getByText( 'Read as 2,000.5' ) ).toBeVisible();
	await button( 'Save' ).click();
	await saved();
	expect( ( await read( id ) ).doc.fields[ 0 ] ).toMatchObject( { min: '2000.5', max: '1000' } );
	await go( 'openforms&form=' + id );
	await pick( 'Amount' );
	await more();
	await expect( max ).toHaveValue( '1,000' );
	await expect( min ).toHaveValue( '2,000.5' );
	await max.fill( '12abc' );
	await expect( page.getByText( 'Write a number, for example' ) ).toBeVisible();
	await page.keyboard.press( 'Control+s' );
	await expect( page.locator( '.of-toast--error' ) ).toContainText( 'Write a number' );
	await expect( max ).toHaveValue( '12abc' );
	await max.fill( '5000' );

	// The server's complaint about a number opens its field.
	await page.route( checkRoute, ( r ) => r.fulfill( { json: { issues: [ { level: 'error', code: 'bad_number', message: 'Not a number.', field: 'amount', setting: 'max' } ] } } ) );
	await pick( 'Note' );
	await page.getByLabel( 'Form name' ).fill( 'Numbers again' );
	await expect( page.locator( '.of-issues' ) ).toContainText( '1 problem' );
	await page.locator( '.of-issues button' ).first().click();
	await page.getByRole( 'button', { name: /Not a number/ } ).click();
	await expect( page.getByRole( 'textbox', { name: 'Label', exact: true } ) ).toHaveValue( 'Amount' );
	await page.unroute( checkRoute );
} );

test( 'numbers in an Italian panel', async ( { browser } ) => {
	const id = await create( `${ name } numeri`, amounts(), false );
	const login = 'italian' + Date.now();
	const secret = 'local-test-' + Math.random().toString( 36 ).slice( 2 );
	const user = Number( wp( `$u = wp_insert_user( array( 'user_login' => '${ login }', 'user_pass' => '${ secret }', 'role' => 'subscriber', 'locale' => 'it_IT' ) ); get_userdata( $u )->add_cap( 'opf_manage_forms' ); echo $u;` ) );
	const other = await browser.newPage();
	try {
		await other.goto( `${ BASE }/wp-login.php` );
		await other.fill( '#user_login', login );
		await other.fill( '#user_pass', secret );
		await other.click( '#wp-submit' );
		await other.waitForURL( /wp-admin/ );
		await other.goto( `${ BASE }/wp-admin/admin.php?page=openforms&form=${ id }` );
		const open = async ( label ) => {
			await other.locator( '.of-card__pick', { hasText: label } ).click();
			await other.locator( 'details.of-more > summary' ).filter( { hasText: /More options|Altre opzioni/ } ).first().click();
		};
		await open( 'Amount' );
		const max = other.locator( 'input[inputmode="decimal"]' ).nth( 1 );
		await max.fill( '1.000' );
		await expect( other.getByText( 'Letto come 1000, non 1.' ) ).toBeVisible();
		const min = other.locator( 'input[inputmode="decimal"]' ).nth( 0 );
		await min.fill( '2,5' );
		await other.keyboard.press( 'Control+s' );
		await expect.poll( async () => ( await read( id ) ).doc.fields[ 0 ].max ).toBe( '1000' );
		expect( ( await read( id ) ).doc.fields[ 0 ].min ).toBe( '2.5' );
		await other.reload();
		await open( 'Amount' );
		await expect( max ).toHaveValue( '1.000' );
		await expect( min ).toHaveValue( '2,5' );
	} finally {
		await other.close();
		wp( `require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( ${ user } );` );
	}
} );
const ruled = ( value = '' ) => {
	const when = ( op, v ) => ( { match: 'all', rules: [ { field: 'amount', part: '', op, value: v } ] } );
	return [
		field( 'f1', 'number', 'amount', 'Amount' ),
		field( 'f2', 'textarea', 'note', 'Note', { required: true, logic: [ { action: 'show', when: when( 'gt', value ), value: '' } ] } ),
		field( 'f3', 'text', 'code', 'Code', { logic: [ { action: 'show', when: { match: 'all', rules: [ { field: 'note', part: '', op: 'is', value: '' } ] }, value: '' } ] } ),
	];
};
const rules = async ( id ) => ( await read( id ) ).doc.fields[ 1 ].logic[ 0 ].when.rules[ 0 ];

test( 'numbers in rules, lists and sample answers', async () => {
	const id = await create( `${ name } rule numbers`, ruled() );
	await page.getByRole( 'tab', { name: 'Logic' } ).click();
	const group = page.getByRole( 'group', { name: 'Rule 1' } );
	const value = group.first().getByRole( 'textbox', { name: 'Value' } );
	await value.fill( '1,000' );
	await expect( page.getByText( 'Read as 1000, not 1.' ) ).toBeVisible();
	const tester = page.getByRole( 'complementary', { name: 'Try the rules' } );
	const amount = tester.getByRole( 'textbox', { name: 'Amount' } );
	await amount.fill( '500' );
	const note = tester.locator( '[data-of-key="note"]' );
	await expect( note ).toContainText( 'Hidden' );
	await amount.fill( '1,500' );
	await expect( note ).toContainText( 'Visible' );
	await expect( note ).toContainText( 'is more than “1,000”: the answer is 1,500' );
	await shot( 'rule-numbers' );
	await page.keyboard.press( 'Control+s' );
	await expect.poll( async () => ( await rules( id ) ).value ).toBe( '1000' );

	// A text field keeps what was typed.
	const code = group.nth( 1 ).getByRole( 'textbox', { name: 'Value' } );
	await code.fill( '1.000' );
	await page.keyboard.press( 'Control+s' );
	await expect.poll( async () => ( await read( id ) ).doc.fields[ 2 ].logic[ 0 ].when.rules[ 0 ].value ).toBe( '1.000' );

	// Unreadable text is said and not saved.
	await value.fill( 'molto' );
	await expect( page.getByText( 'Write a number, for example 10 or 2.5.' ) ).toBeVisible();
	await page.keyboard.press( 'Control+s' );
	await expect( page.getByText( 'A rule has “molto” where a number is needed.' ) ).toBeVisible();
	await shot( 'rule-numbers-error' );
	expect( ( await rules( id ) ).value ).toBe( '1000' );

	await value.fill( '10' );
	await group.first().getByRole( 'combobox', { name: 'Comparison' } ).selectOption( 'in' );
	const list = group.first().getByRole( 'textbox', { name: 'Values, separated by semicolons' } );
	await list.fill( '1,000; 2.50; 7' );
	await shot( 'rule-numbers-list' );
	await page.keyboard.press( 'Control+s' );
	await expect.poll( async () => ( await rules( id ) ).value ).toEqual( [ '1000', '2.5', '7' ] );
} );

test( 'a number limit typed in Italian reaches a real submission', async ( { browser } ) => {
	const id = await create( `${ name } limite`, ruled(), false );
	const login = 'italian' + Date.now();
	const secret = 'local-test-' + Math.random().toString( 36 ).slice( 2 );
	const user = Number( wp( `$u = wp_insert_user( array( 'user_login' => '${ login }', 'user_pass' => '${ secret }', 'role' => 'subscriber', 'locale' => 'it_IT' ) ); get_userdata( $u )->add_cap( 'opf_manage_forms' ); echo $u;` ) );
	const other = await browser.newPage();
	const visitor = await browser.newPage();
	let shown = 0;
	try {
		await other.goto( `${ BASE }/wp-login.php` );
		await other.fill( '#user_login', login );
		await other.fill( '#user_pass', secret );
		await other.click( '#wp-submit' );
		await other.waitForURL( /wp-admin/ );
		await other.goto( `${ BASE }/wp-admin/admin.php?page=openforms&form=${ id }` );
		await other.getByRole( 'tab' ).nth( 1 ).click();
		const value = other.locator( '.of-rule input[inputmode="decimal"]' ).first();
		await value.fill( '1.000' );
		await expect( other.getByText( 'Letto come 1000, non 1.' ) ).toBeVisible();
		await other.locator( '.of-tester input[inputmode="decimal"]' ).fill( '1.500' );
		await expect( other.locator( '.of-tester [data-of-key="note"]' ) ).toContainText( '“1.000”' );
		await other.keyboard.press( 'Control+s' );
		await expect.poll( async () => ( await rules( id ) ).value ).toBe( '1000' );
		await other.reload();
		await other.getByRole( 'tab' ).nth( 1 ).click();
		await expect( value ).toHaveValue( '1.000' );

		// An older rule written the Italian way is shown as it is, with the error.
		const doc = ( await read( id ) ).doc;
		const old = await create( `${ name } vecchio`, ruled( '1.000' ), false );
		await other.goto( `${ BASE }/wp-admin/admin.php?page=openforms&form=${ old }` );
		await other.getByRole( 'tab' ).nth( 1 ).click();
		await expect( value ).toHaveValue( '1.000' );
		await expect( value ).toHaveAttribute( 'aria-invalid', 'true' );
		expect( ( await rules( old ) ).value ).toBe( '1.000' );
		expect( doc.fields[ 1 ].logic[ 0 ].when.rules[ 0 ].value ).toBe( '1000' );

		await api( `/forms/${ id }/publish`, { method: 'POST' } );
		shown = Number( wp( `echo wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Limit ${ id }', 'post_content' => '[openforms id="${ id }"]' ) );` ) );
		const at = `${ BASE }/?page_id=${ shown }`;
		for ( const [ typed, over ] of [ [ '500', false ], [ '1500', true ] ] ) {
			await visitor.goto( at );
			await visitor.getByLabel( 'Amount' ).fill( typed );
			await visitor.getByLabel( 'Amount' ).blur();
			await expect( visitor.getByLabel( 'Note' ) ).toBeVisible( { visible: over } );
		}
		// The server agrees: the note is required only above the limit.
		await visitor.locator( 'button[type="submit"]' ).click();
		await expect( visitor.getByLabel( 'Note' ) ).toHaveAttribute( 'aria-invalid', 'true' );
		await visitor.goto( at );
		await visitor.getByLabel( 'Amount' ).fill( '500' );
		await visitor.locator( 'button[type="submit"]' ).click();
		await expect( visitor.getByLabel( 'Amount' ) ).toBeHidden( { timeout: 15000 } );
	} finally {
		await visitor.close();
		await other.close();
		wp( `require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( ${ user } ); ${ shown ? `wp_delete_post( ${ shown }, true );` : '' }` );
	}
} );

quiet();
