// Entries, mail log and settings. Not side by side with admin.spec.js.
const { signIn, test, expect, path, BASE, SHOTS, name, open, close, quiet, go, shot, axe, keys, wp, api, field, choice, sample, create, italian, read, button, saved, notBody, pick, more, fold, mine } = require( './admin-helpers' );

test.describe.configure( { mode: 'serial' } );

let page;
test.beforeAll( async ( { browser } ) => {
	page = await open( browser );
} );
test.afterAll( close );

test( '15, 29, 30: spam levels first, numbers checked', async () => {
	await go( 'liberonda-forms-settings', '#spam' );
	await page.getByRole( 'radio', { name: /Strict/ } ).check();
	await page.getByText( 'More options' ).click();
	const quarantine = page.getByLabel( 'Put in quarantine from this many points' );
	await expect( quarantine ).toHaveValue( '40' );
	await quarantine.fill( '5' );
	await expect( page.getByText( 'From 20 to 100.' ) ).toBeVisible();
	await button( 'Save changes' ).click();
	await expect( page.locator( '.lbf-a-toast' ) ).toHaveCount( 1 );
	await expect( page.locator( '.lbf-a-toast--error' ) ).toContainText( 'spam numbers' );
	await axe( 'spam levels' );
	await shot( 'settings-spam-levels' );
	// Nothing was saved; leave without the question.
	await button( 'Discard' ).click();
} );
test( '9, 16, 21, 22: unread stays, unsaved text warns, expired session says so', async () => {
	const id = await create( `${ name } entries`, sample(), false );
	const entry = Number( wp( `echo Liberonda\\Forms\\Entries::create( array( 'form_id' => ${ id }, 'version' => 1, 'status' => 'new', 'data' => array( 'topic' => 'help', 'email' => 'a@example.com' ) ) );` ) );
	await go( 'liberonda-forms-entries&entry=' + entry );
	await expect.poll( async () => ( await api( `/entries/${ entry }` ) ).status ).toBe( 'read' );
	const leaving = () => page.evaluate( () => {
		const e = new window.Event( 'beforeunload', { cancelable: true } );
		window.dispatchEvent( e );
		return e.defaultPrevented;
	} );
	expect( await leaving() ).toBe( false );
	await page.getByLabel( 'Add a note' ).fill( 'half' );
	expect( await leaving() ).toBe( true );
	await page.getByLabel( 'Add a note' ).fill( '' );
	await button( 'Edit answers' ).click();
	await page.getByRole( 'textbox', { name: 'E-mail' } ).fill( 'b@example.com' );
	expect( await leaving() ).toBe( true );
	await go( 'liberonda-forms-entries&entry=' + entry );
	await button( 'Mark as unread' ).click();
	await page.waitForURL( /liberonda-forms-entries(?!.*entry=)/ );
	await expect( page.locator( '.lbf-a-table' ) ).toBeVisible();
	expect( ( await api( `/entries/${ entry }` ) ).status ).toBe( 'new' );

	// 4: choosing in the menu does nothing until Apply.
	await go( `liberonda-forms-entries&form_id=${ id }` );
	await page.getByRole( 'checkbox', { name: `Select entry ${ entry }`, exact: true } ).check();
	const menu = page.getByLabel( 'Action for the selected entries' );
	await menu.focus();
	await page.keyboard.press( 'ArrowDown' );
	await menu.selectOption( 'read' );
	expect( ( await api( `/entries/${ entry }` ) ).status ).toBe( 'new' );
	await button( 'Apply' ).click();
	await expect.poll( async () => ( await api( `/entries/${ entry }` ) ).status ).toBe( 'read' );
	await notBody();

	// 21: a failed filter request is said.
	await page.route( /admin(%2F|\/)entries/, ( route ) => route.abort() );
	await page.getByRole( 'button', { name: /^Quarantine/ } ).click();
	await expect( page.getByRole( 'alert' ).first() ).toBeVisible();
	await page.unroute( /admin(%2F|\/)entries/ );

	// 21: the session ran out while editing.
	await go( 'liberonda-forms&form=' + id );
	const cookies = await page.context().cookies();
	await page.context().clearCookies();
	await page.getByLabel( 'Form name' ).fill( 'After the break' );
	await button( 'Save' ).click();
	await expect( page.locator( '.lbf-a-toast--error' ) ).toContainText( 'Log in again in a new tab' );
	await page.context().addCookies( cookies );
	await button( 'Save' ).click();
	await saved();
	await button( 'Preview' ).click();
	await expect( page.frameLocator( 'dialog iframe' ).locator( '.lbf' ).first() ).toBeVisible();
	await page.keyboard.press( 'Escape' );
	await expect( button( 'Preview' ) ).toBeFocused();
} );
test( '20: who only reads entries sees form names and no closed doors', async ( { browser } ) => {
	const id = await create( `${ name } reader`, sample(), false );
	wp( `Liberonda\\Forms\\Entries::create( array( 'form_id' => ${ id }, 'version' => 1, 'status' => 'new', 'data' => array( 'email' => 'a@example.com' ) ) );` );
	const login = 'reader' + Date.now();
	const secret = 'local-test-' + Math.random().toString( 36 ).slice( 2 );
	const user = Number( wp( `$u = wp_insert_user( array( 'user_login' => '${ login }', 'user_pass' => '${ secret }', 'role' => 'subscriber' ) ); get_userdata( $u )->add_cap( 'liberonda_forms_read_entries' ); echo $u;` ) );
	const other = await browser.newPage();
	try {
		await signIn( other, login, secret );
		// Its own form only: others fill this list while the test runs.
		await other.goto( `${ BASE }/wp-admin/admin.php?page=liberonda-forms-entries&form_id=${ id }` );
		// One form chosen: its name is in the filter, not repeated in every row.
		await expect( other.getByRole( 'combobox', { name: 'Form' } ).locator( 'option:checked' ) ).toHaveText( `${ name } reader` );
		await expect( other.locator( '.lbf-a-table' ) ).toContainText( 'a@example.com' );
		await expect( other.locator( '#lbf-app a[href*="page=liberonda-forms&"], #lbf-app a[href*="liberonda-forms-mail"], #lbf-app a[href*="liberonda-forms-settings"]' ) ).toHaveCount( 0 );
		await expect( other.locator( '#lbf-app [role="alert"]' ) ).toHaveCount( 0 );
	} finally {
		await other.close();
		wp( `require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( ${ user } );` );
	}
} );
test( '32: lists are cards on a phone', async () => {
	// A new site has no mail: the list needs one of its own.
	const mail = Number( wp( `$GLOBALS['wpdb']->insert( $GLOBALS['wpdb']->prefix . 'liberonda_forms_mail', array( 'recipient' => 'a@example.com', 'subject' => 'Cards', 'body_html' => '', 'body_text' => 'x', 'headers' => '[]', 'status' => 'sent', 'last_error' => '', 'created_at' => gmdate( 'Y-m-d H:i:s' ) ) ); echo $GLOBALS['wpdb']->insert_id;` ) );
	await page.setViewportSize( { width: 390, height: 844 } );
	// The forms open as pictures; the list is chosen, and remembered.
	await go( 'liberonda-forms' );
	await page.getByRole( 'radio', { name: 'Cards' } ).check();
	await expect( page.locator( '.lbf-a-formcard' ).first() ).toBeVisible();
	expect( await page.evaluate( () => document.documentElement.scrollWidth - window.innerWidth ) ).toBeLessThanOrEqual( 0 );
	await axe( 'forms as pictures on a phone' );
	await page.getByRole( 'radio', { name: 'List' } ).check();
	for ( const [ where, list ] of [ [ 'liberonda-forms', 'forms' ], [ 'liberonda-forms-entries', 'entries' ], [ 'liberonda-forms-mail', 'mail' ] ] ) {
		await go( where );
		const cell = page.locator( `.lbf-a-cards--${ list } tbody td` ).first();
		expect( await cell.evaluate( ( el ) => window.getComputedStyle( el, '::before' ).content ) ).toBe( 'none' );
		expect( await page.evaluate( () => document.documentElement.scrollWidth - window.innerWidth ) ).toBeLessThanOrEqual( 0 );
		await axe( `${ list } on a phone` );
		if ( SHOTS ) {
			await page.screenshot( { path: path.join( SHOTS, `390-cards-${ list }.png` ), fullPage: true } );
		}
	}
	wp( `$GLOBALS['wpdb']->delete( $GLOBALS['wpdb']->prefix . 'liberonda_forms_mail', array( 'id' => ${ mail } ) );` );
	await page.setViewportSize( { width: 1280, height: 800 } );
	await go( 'liberonda-forms' );
	await page.getByRole( 'radio', { name: 'Cards' } ).check();
	await mine();
} );
test( 'additions: proxy notice, a failed message without recipient, the learned event', async () => {
	await page.route( /admin(%2F|\/)settings/, async ( route ) => {
		const reply = await route.fetch();
		await route.fulfill( { response: reply, json: { ...( await reply.json() ), proxy_suspected: true } } );
	} );
	await go( 'liberonda-forms-settings', '#spam' );
	await expect( page.locator( '#lbf-app' ) ).toContainText( 'come from the same address' );
	await page.getByText( 'More options' ).click();
	await expect( page.locator( '#lbf-app' ) ).toContainText( 'liberonda_forms_client_ip' );
	await axe( 'settings, behind a proxy' );
	await page.unroute( /admin(%2F|\/)settings/ );
	await page.route( /admin(%2F|\/)mail(\?|&|$)/, ( route ) => route.fulfill( { json: { items: [ { id: 999999, entry_id: 0, form_id: 0, kind: 'notification', recipient: '', subject: 'Nobody', status: 'failed', attempts: 0, last_error: 'No recipient address.', created_at: '2026-01-01 10:00:00' } ], total: 1, pages: 1 } } ) );
	await go( 'liberonda-forms-mail' );
	const row = page.locator( 'tr', { hasText: 'Nobody' } );
	await expect( row ).toContainText( 'No recipient address.' );
	await expect( row.getByRole( 'button', { name: /Send again/ } ) ).toHaveCount( 0 );
	await page.unroute( /admin(%2F|\/)mail(\?|&|$)/ );
} );

test( 'refused addresses show on a sent mail; an unconfirmed one may have been delivered', async () => {
	const row = ( id, status, subject, last_error ) => ( { id, entry_id: 0, form_id: 0, kind: 'notification', recipient: 'a@example.com', subject, status, attempts: 1, last_error, created_at: '2026-01-01 10:00:00' } );
	await page.route( /admin(%2F|\/)mail(\?|&|$)/, ( route ) => route.fulfill( { json: { items: [
		row( 999998, 'sent', 'Partly', '[partly delivered] The server refused these addresses, so they did not get it: cc@example.com' ),
		row( 999997, 'failed', 'Unsure', '[may have been delivered] The mail server did not confirm that it took the message.' ),
	], total: 2, pages: 1 } } ) );
	await go( 'liberonda-forms-mail' );
	const partly = page.locator( 'tr', { hasText: 'Partly' } );
	await expect( partly ).toContainText( 'Sent' );
	await expect( partly ).toContainText( 'did not get it: cc@example.com' );
	await expect( partly ).not.toContainText( '[partly' );
	const unsure = page.locator( 'tr', { hasText: 'Unsure' } );
	await expect( unsure ).toContainText( 'May have been delivered' );
	await expect( unsure ).not.toContainText( '[may' );
	await axe( 'mail, partly and unsure' );
	await page.unroute( /admin(%2F|\/)mail(\?|&|$)/ );
} );

test( 'filters fold away on a phone, search stays', async () => {
	await page.setViewportSize( { width: 390, height: 844 } );
	await go( 'liberonda-forms-entries' );
	await expect( page.getByLabel( 'Search' ) ).toBeVisible();
	await expect( page.getByLabel( 'From' ) ).toBeHidden();
	await shot( 'entries-folded' );
	await page.setViewportSize( { width: 390, height: 844 } );
	await button( 'Filters' ).click();
	await page.getByLabel( 'From' ).fill( '2026-01-01' );
	await expect( button( 'Filters (1)' ) ).toHaveAttribute( 'aria-expanded', 'true' );
	await axe( 'entries, filters open' );
	await button( 'Filters (1)' ).click();
	await expect( page.getByLabel( 'From' ) ).toBeHidden();
	await page.setViewportSize( { width: 1280, height: 800 } );
	await expect( page.getByLabel( 'From' ) ).toBeVisible();
	await expect( button( 'Filters (1)' ) ).toBeHidden();
} );

const entry = ( form, status, email ) => Number( wp( `echo Liberonda\\Forms\\Entries::create( array( 'form_id' => ${ form }, 'version' => 1, 'status' => '${ status }', 'data' => array( 'email' => '${ email }' ) ) );` ) );
// Holds requests back until told to let them go.
const hold = async ( pattern, wanted = () => true ) => {
	let release;
	const gate = new Promise( ( done ) => ( release = done ) );
	await page.route( pattern, async ( r ) => {
		if ( wanted( r.request() ) ) {
			await gate;
		}
		await r.continue();
	} );
	return async () => {
		release();
		await page.unrouteAll( { behavior: 'wait' } );
	};
};
const leaving = () => page.evaluate( () => {
	const e = new window.Event( 'beforeunload', { cancelable: true } );
	window.dispatchEvent( e );
	return e.defaultPrevented;
} );

test( 're-check 1: nothing that is not shown can be acted on', async () => {
	const id = await create( `${ name } bin`, sample(), false );
	const old = entry( id, 'trash', 'old@example.com' );
	const kept = entry( id, 'trash', 'kept@example.com' );
	await go( `liberonda-forms-entries&form_id=${ id }&status=trash` );
	const box = ( n ) => page.getByRole( 'checkbox', { name: `Select entry ${ n }`, exact: true } );
	const letGo = await hold( /admin(%2F|\/)entries(\?|&)/ );
	await page.getByLabel( 'Search' ).fill( 'kept' );
	await expect( box( old ) ).toBeDisabled();
	await expect( page.getByRole( 'checkbox', { name: 'Select all' } ) ).toBeDisabled();
	await letGo();
	await expect( box( old ) ).toHaveCount( 0 );
	await box( kept ).check();
	await expect( page.locator( '.lbf-a-bulk' ) ).toContainText( '1 selected' );
	// Dealt with elsewhere meanwhile: said, and the list is read again.
	await api( '/entries/bulk', { method: 'POST', data: { ids: [ kept ], action: 'delete' } } );
	await page.getByLabel( 'Action for the selected entries' ).selectOption( 'restore' );
	await button( 'Apply' ).click();
	await expect( page.locator( '.lbf-a-toast--error' ) ).toContainText( 'already dealt with' );
	await expect( box( kept ) ).toHaveCount( 0 );
	await expect( page.locator( '.lbf-a-bulk' ) ).toHaveCount( 0 );
	expect( ( await api( `/entries/${ old }` ) ).status ).toBe( 'trash' );
} );

test( 're-check 3, 6: settings send only what changed; More options stays open', async () => {
	await go( 'liberonda-forms' );
	const stored = await api( '/settings' );
	// Nothing is written on the shared site: the answers are made here.
	const now = { ...stored, privacy: { ...stored.privacy, retention_days: 0 }, design: { accent: '#111111' } };
	let sent = null;
	await page.route( /admin(%2F|\/)settings/, async ( r ) => {
		const request = r.request();
		if ( request.method() === 'GET' ) {
			return r.fulfill( { json: now } );
		}
		sent = request.postDataJSON();
		return r.fulfill( { json: { ...now, mail: { ...now.mail, ...sent.mail }, design: sent.design || now.design } } );
	} );
	await go( 'liberonda-forms-settings', '#email' );
	// Changed in another tab after this one was opened.
	now.privacy = { ...now.privacy, retention_days: 90 };
	await page.getByLabel( 'Sender name' ).fill( 'Me' );
	await button( 'Save changes' ).click();
	await expect( page.locator( '.lbf-a-toast' ) ).toContainText( 'saved' );
	expect( sent ).toEqual( { mail: { from_name: 'Me' } } );
	await page.getByRole( 'tab', { name: 'Privacy and data' } ).click();
	await expect( page.getByLabel( 'Delete entries after this many days' ) ).toHaveValue( '90' );

	// A colour of mine is laid on the design as it is now, not as it was.
	await page.getByRole( 'tab', { name: 'Design' } ).click();
	now.design = { accent: '#111111', text: '#222222' };
	await fold( 'look-button' );
	await page.locator( '[data-lbf-a-token="button_background"] .lbf-a-colorbtn > button' ).click();
	await page.getByRole( 'textbox', { name: 'Background, colour code' } ).fill( '#333333' );
	await page.keyboard.press( 'Escape' );
	await button( 'Save changes' ).click();
	await expect.poll( () => sent.design ).toEqual( { accent: '#111111', text: '#222222', button_background: '#333333' } );

	await page.getByRole( 'tab', { name: 'Spam' } ).click();
	await more();
	const quarantine = page.getByLabel( 'Put in quarantine from this many points' );
	await quarantine.fill( '' );
	await quarantine.pressSequentially( '45' );
	await expect( quarantine ).toBeFocused();
	await expect( quarantine ).toBeVisible();
	await button( 'Discard' ).click();
	await page.unroute( /admin(%2F|\/)settings/ );
} );

test( 're-check 4: what is typed while saving stays', async () => {
	const id = await create( `${ name } typing`, sample(), false );
	const n = entry( id, 'read', 'a@example.com' );
	await go( 'liberonda-forms-entries&entry=' + n );
	const note = page.getByLabel( 'Add a note' );
	let letGo = await hold( /notes/ );
	await note.fill( 'first' );
	await button( 'Save note' ).click();
	await note.fill( 'second, typed meanwhile' );
	await letGo();
	await expect( page.locator( '.lbf-a-history' ) ).toContainText( 'first' );
	await expect( note ).toHaveValue( 'second, typed meanwhile' );
	await note.fill( '' );

	await button( 'Edit answers' ).click();
	const email = page.getByRole( 'textbox', { name: 'E-mail' } );
	letGo = await hold( new RegExp( `entries(%2F|/)${ n }` ), ( r ) => r.method() !== 'GET' );
	await email.fill( 'b@example.com' );
	await button( 'Save answers' ).click();
	await email.fill( 'c@example.com' );
	expect( await leaving() ).toBe( true );
	await letGo();
	await expect( page.locator( '.lbf-a-toast' ) ).toContainText( 'not saved yet' );
	await expect( email ).toHaveValue( 'c@example.com' );
} );

test( 'an entry is corrected with the choices and times of its form; a search meets the filter chosen meanwhile', async () => {
	const id = await create( `${ name } choices`, [
		{ type: 'checkboxes', key: 'many', label: 'Many', options: [ { value: 'x', label: 'Ics' }, { value: 'y', label: 'Ypsilon' } ] },
		{ type: 'date', key: 'day', label: 'Visit', with_time: true },
	], false, { language: 'en_US' } );
	const n = Number( wp( `echo Liberonda\\Forms\\Entries::create( array( 'form_id' => ${ id }, 'version' => 1, 'status' => 'read', 'lang' => 'en_US', 'data' => array( 'many' => array( 'x', 'gone' ), 'day' => '2027-01-04 10:00' ) ) );` ) );
	await go( 'liberonda-forms-entries&entry=' + n );
	await button( 'Edit answers' ).click();
	await expect( page.getByLabel( 'Date', { exact: true } ) ).toHaveValue( '2027-01-04' );
	await expect( page.getByLabel( 'Time', { exact: true } ) ).toHaveValue( '10:00' );
	await expect( page.getByRole( 'checkbox', { name: 'gone' } ) ).toBeChecked();
	await page.getByRole( 'checkbox', { name: 'Ypsilon' } ).check();
	await page.getByLabel( 'Time', { exact: true } ).selectOption( '11:00' );
	await button( 'Save answers' ).click();
	await expect( page.locator( '.lbf-a-toast' ) ).toContainText( 'Answers changed' );
	const values = Object.fromEntries( ( await api( `/entries/${ n }` ) ).fields.map( ( f ) => [ f.key, f.value ] ) );
	expect( values ).toEqual( { many: [ 'x', 'gone', 'y' ], day: '2027-01-04 11:00' } );

	await go( 'liberonda-forms-entries' );
	await page.locator( 'input[type="search"]' ).first().fill( 'gone' );
	await page.getByLabel( 'Form', { exact: true } ).selectOption( String( id ) );
	await page.waitForURL( /s=gone/ );
	expect( page.url() ).toContain( `form_id=${ id }` );
} );

test( 'the page of an entry is about the person: name, else address, else number', async () => {
	const id = await create( `${ name } person`, [
		{ type: 'name', key: 'who', label: 'Name' },
		{ type: 'email', key: 'mail', label: 'E-mail' },
		{ type: 'toggle', key: 'news', label: 'News' },
	], false, { language: 'en_US' } );
	const add = ( data ) => Number( wp( `echo Liberonda\\Forms\\Entries::create( array( 'form_id' => ${ id }, 'version' => 1, 'status' => 'read', 'lang' => 'en_US', 'data' => ${ data } ) );` ) );
	const title = page.getByRole( 'heading', { level: 1 } );
	const reply = page.getByRole( 'link', { name: 'Reply', exact: true } );

	const full = add( `array( 'who' => array( 'first' => 'Ada', 'last' => 'Bruni' ), 'mail' => 'ada@example.com', 'news' => '1' )` );
	await go( 'liberonda-forms-entries&entry=' + full );
	await expect( title ).toHaveText( 'Ada Bruni' );
	await expect( page.locator( '.lbf-a-entry__about' ) ).toContainText( `Entry ${ full }` );
	await expect( page.locator( '.lbf-a-state' ) ).toHaveText( 'Status: Read' );
	await expect( reply ).toHaveAttribute( 'href', /^mailto:ada@example\.com\?subject=Re%3A%20/ );
	await expect( page.locator( '.lbf-a-entry__actions > *' ).first() ).toHaveText( 'Reply' );
	await expect( page.locator( '.lbf-a-answers .is-yes' ) ).toHaveText( 'Yes' );
	await axe( 'entry of a person' );

	await go( 'liberonda-forms-entries&entry=' + add( `array( 'mail' => 'ada@example.com' )` ) );
	await expect( title ).toHaveText( 'ada@example.com' );

	const bare = add( `array( 'news' => '1' )` );
	await go( 'liberonda-forms-entries&entry=' + bare );
	await expect( title ).toHaveText( `Entry ${ bare }` );
	await expect( reply ).toHaveCount( 0 );
} );

test( 'an e-mail with a look of its own is named under the common look, and can join it', async () => {
	const id = await create( `${ name } looks`, sample(), false, { notifications: [
		{ id: 'n1', name: 'First', to: [ 'a@example.com' ], subject: 'One', message: 'x' },
		{ id: 'n2', name: 'Second', to: [ 'b@example.com' ], subject: 'Two', message: 'x', confirmed: true, look: { theme: 'ribbon' } },
	], settings: { optin: { enabled: true, field: 'email' } } } );
	await go( 'liberonda-forms&form=' + id );
	await page.getByRole( 'tab', { name: 'E-mails' } ).click();
	await expect( page.locator( '.lbf-a-mailitem', { hasText: 'First' } ) ).toContainText( 'For every entry' );
	const waits = page.locator( '.lbf-a-mailitem', { hasText: 'Second' } );
	await expect( waits ).toContainText( 'Once the address is confirmed' );
	await expect( waits ).not.toContainText( 'For every entry' );
	await page.getByRole( 'button', { name: /^Look of the e-mails/ } ).click();
	await expect( page.getByText( '1 e-mail has its own look' ) ).toBeVisible();
	await button( 'Use the common look' ).click();
	await expect( page.getByText( 'has its own look' ) ).toHaveCount( 0 );
	await button( 'Undo' ).click();
	await expect( page.getByText( '1 e-mail has its own look' ) ).toBeVisible();
} );

test( 're-check 7: an entry already dealt with says so', async () => {
	const id = await create( `${ name } dealt`, sample(), false );
	const n = entry( id, 'quarantine', 'q@example.com' );
	await go( 'liberonda-forms-entries&entry=' + n );
	await expect( button( 'Not spam' ) ).toBeVisible();
	wp( `global $wpdb; $wpdb->update( Liberonda\\Forms\\Install::table( 'entries' ), array( 'status' => 'read' ), array( 'id' => ${ n } ) );` );
	await button( 'Not spam' ).click();
	await expect( page.locator( '.lbf-a-toast--error' ) ).toContainText( 'already dealt with' );
	await expect( button( 'Not spam' ) ).toHaveCount( 0 );
} );
const settingsOf = async ( id ) => ( await read( id ) ).doc.settings;
const aged = ( form ) => wp( `global $wpdb; $e = Liberonda\\Forms\\Entries::create( array( 'form_id' => ${ form }, 'version' => 1, 'status' => 'new', 'data' => array( 'topic' => 'help' ) ) ); $wpdb->update( Liberonda\\Forms\\Install::table( 'entries' ), array( 'created_at' => gmdate( 'Y-m-d H:i:s', time() - 40 * DAY_IN_SECONDS ) ), array( 'id' => $e ) );` );

test( 'section 15: whole numbers of a form, English panel', async () => {
	const id = await create( `${ name } days`, sample(), false );
	aged( id );
	await go( `liberonda-forms&form=${ id }` );
	await page.getByRole( 'tab', { name: 'Settings' } ).click();
	const days = page.getByLabel( 'Delete entries after this many days' );
	await days.fill( '30' );
	await expect( page.locator( '.lbf-a-notice--warn' ) ).toContainText( 'up to 1 entry will be deleted' );
	await shot( 'retention-warning' );
	// In English "1.000" is one, with decimals: not a number of days.
	await days.fill( '1.000' );
	await expect( page.getByText( 'Write a whole number, without decimals.' ) ).toBeVisible();
	await page.keyboard.press( 'Control+s' );
	await expect( page.locator( '.lbf-a-toast--error' ) ).toContainText( '1.000' );
	await expect( days ).toHaveValue( '1.000' );
	expect( ( await settingsOf( id ) ).privacy?.retention_days || 0 ).toBe( 0 );
	await shot( 'retention-unreadable' );
	await days.fill( '1,000' );
	await expect( page.getByText( 'Read as 1000, not 1.' ) ).toBeVisible();
	await page.getByLabel( 'Stop after this many entries' ).fill( '2,500' );
	await page.keyboard.press( 'Control+s' );
	await expect.poll( async () => ( await settingsOf( id ) ).privacy.retention_days ).toBe( 1000 );
	expect( ( await settingsOf( id ) ).limit.entries ).toBe( 2500 );
} );

test( 'section 15: a number the server cannot read opens its place; days of a link', async () => {
	await create( `${ name } unreadable`, sample(), true, { settings: { privacy: { retention_days: '1.000' }, copy: { mode: 'always', delivery: 'link', days: 7 } } } );
	await page.locator( '.lbf-a-issues button' ).first().click();
	await page.locator( '.lbf-a-issuelist li button' ).filter( { hasText: /number|1\.000/i } ).first().click();
	await expect( page.getByRole( 'tab', { name: 'Settings' } ) ).toHaveAttribute( 'aria-selected', 'true' );
	await expect( page.getByLabel( 'Delete entries after this many days' ) ).toHaveValue( '1.000' );
	await page.getByLabel( 'Delete entries after this many days' ).fill( '0' );
	await page.getByRole( 'tab', { name: 'E-mails' } ).click();
	await page.getByRole( 'button', { name: /Copy of the answers/ } ).click();
	await page.getByLabel( 'Days the link works' ).fill( 'a week' );
	await page.keyboard.press( 'Control+s' );
	await expect( page.locator( '.lbf-a-toast--error' ) ).toContainText( 'a week' );
	await expect( page.getByLabel( 'Days the link works' ) ).toHaveValue( 'a week' );
} );

test( 'section 15: whole numbers of a form and of the site, Italian panel', async ( { browser } ) => {
	const id = await create( `${ name } giorni`, sample(), false );
	await go( 'liberonda-forms' );
	const before = ( await api( '/settings' ) ).privacy.retention_days;
	const { other, gone } = await italian( browser );
	try {
		await other.goto( `${ BASE }/wp-admin/admin.php?page=liberonda-forms&form=${ id }` );
		await other.locator( '.lbf-a-editor > .lbf-a-tabs' ).getByRole( 'tab' ).last().click();
		const days = other.locator( '#lbf-a-set-privacy input[inputmode="numeric"]' );
		// Here the comma is the decimal sign.
		await days.fill( '1,000' );
		await expect( other.locator( '.lbf-a-field--error' ) ).toHaveCount( 1 );
		await days.fill( '1.000' );
		await expect( other.getByText( 'Letto come 1000, non 1.' ) ).toBeVisible();
		await other.keyboard.press( 'Control+s' );
		await expect.poll( async () => ( await settingsOf( id ) ).privacy?.retention_days ).toBe( 1000 );

		// The rule of the site: a thousand days deletes nothing here, and is put back.
		await other.goto( `${ BASE }/wp-admin/admin.php?page=liberonda-forms-settings#privacy` );
		const site = other.locator( 'input[inputmode="numeric"]' ).first();
		await site.fill( '1,5' );
		await other.locator( '.lbf-a-savebar button' ).last().click();
		await expect( other.locator( '.lbf-a-toast--error' ) ).toBeVisible();
		await expect( site ).toHaveValue( '1,5' );
		await site.fill( '1.000' );
		await other.locator( '.lbf-a-savebar button' ).last().click();
		await expect.poll( async () => ( await api( '/settings' ) ).privacy.retention_days ).toBe( 1000 );
	} finally {
		await api( '/settings', { method: 'PUT', data: { privacy: { retention_days: before } } } );
		await gone();
	}
} );

quiet();
