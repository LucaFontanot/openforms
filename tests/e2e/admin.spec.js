// The panel on the shared test site (tests/env/setup.sh): one form from start to finish.
// Uses quarantine, mail and settings: not side by side with admin-data.spec.js.
const { test, expect, path, BASE, SHOTS, name, made, open, close, quiet, go, shot, axe, keys, wp, api, field, choice, sample, create, read, button, saved, store, notBody, pick, more, mine } = require( './admin-helpers' );

test.describe.configure( { mode: 'serial' } );

let page;
test.beforeAll( async ( { browser } ) => {
	page = await open( browser );
} );
test.afterAll( close );
let formId;

test( 'creates a form from a template', async () => {
	await go( 'liberonda-forms' );
	await axe( 'forms' );
	const start = page.getByRole( 'button', { name: 'New form' } );
	await expect( start.or( page.locator( '.lbf-a-templates' ) ).first() ).toBeVisible();
	if ( await start.count() ) {
		await start.click();
		await axe( 'new form dialog', 'dialog' );
	}
	await page.locator( '[data-lbf-a-template="contact"]' ).click();
	await page.waitForURL( /form=\d+/ );
	formId = Number( new URL( page.url() ).searchParams.get( 'form' ) );
	made.push( formId );
	await expect( page.locator( '.lbf-a-card' ).first() ).toBeVisible();
	await page.getByLabel( 'Form name' ).fill( name );
	await store();
	await go( 'liberonda-forms&form=' + formId );
} );
test( 'adds a field and reorders it with keyboard and mouse', async () => {
	await go( 'liberonda-forms&form=' + formId );
	const before = await page.locator( '.lbf-a-card' ).count();
	await page.locator( '[data-lbf-a-type="text"]' ).focus();
	await page.keyboard.press( 'Enter' );
	await expect( page.locator( '.lbf-a-card' ) ).toHaveCount( before + 1 );
	const label = page.getByRole( 'textbox', { name: 'Label', exact: true } );
	await label.fill( 'Company' );
	await expect.poll( async () => ( await keys() ).at( -1 ) ).toBe( 'Company' );

	// Keyboard: the move button, then Alt + arrow on the field itself.
	await page.locator( '.lbf-a-card.is-on' ).getByRole( 'button', { name: 'Move up' } ).focus();
	await page.keyboard.press( 'Enter' );
	await expect.poll( async () => ( await keys() ).at( -2 ) ).toBe( 'Company' );
	await expect( page.locator( '#a11y-speak-polite' ) ).toContainText( 'Company is now in position' );
	await page.locator( '.lbf-a-card.is-on .lbf-a-card__pick' ).focus();
	await page.keyboard.press( 'Alt+ArrowUp' );
	await expect.poll( async () => ( await keys() ).at( -3 ) ).toBe( 'Company' );

	// Mouse: drag the field to the top. The grip follows a moment after the list, once the form is
	// drawn again: wait until it rests, as a person does.
	let rest = -1;
	await expect.poll( async () => {
		const was = rest;
		rest = ( await page.locator( '.lbf-a-card.is-on .lbf-a-card__grip' ).boundingBox() ).y;
		return rest === was;
	}, { intervals: [ 250 ] } ).toBe( true );
	const from = await page.locator( '.lbf-a-card.is-on .lbf-a-card__grip' ).boundingBox();
	const to = await page.locator( '.lbf-a-card' ).first().boundingBox();
	await page.mouse.move( from.x + from.width / 2, from.y + from.height / 2 );
	await page.mouse.down();
	await page.mouse.move( to.x + 40, to.y + 30, { steps: 8 } );
	await page.mouse.move( to.x + 40, to.y + 4, { steps: 4 } );
	await page.mouse.up();
	await expect.poll( async () => ( await keys() )[ 0 ] ).toBe( 'Company' );

	// Mouse: drag a new field from the palette.
	const source = await page.locator( '[data-lbf-a-type="email"]' ).boundingBox();
	const first = await page.locator( '.lbf-a-card' ).first().boundingBox();
	await page.mouse.move( source.x + 20, source.y + 10 );
	await page.mouse.down();
	await page.mouse.move( first.x + 60, first.y + 4, { steps: 10 } );
	await page.mouse.up();
	await expect( page.locator( '.lbf-a-card' ) ).toHaveCount( before + 2 );

	// Undo takes it away again.
	await page.getByRole( 'button', { name: 'Undo' } ).click();
	await expect( page.locator( '.lbf-a-card' ) ).toHaveCount( before + 1 );

	await page.locator( '.lbf-a-card__pick' ).first().click();
	await axe( 'editor, build' );
	await shot( 'editor-build' );
	await store();
} );
test( 'adds a rule and tries it', async () => {
	await go( 'liberonda-forms&form=' + formId, '#logic' );
	await page.getByLabel( 'Add a rule for' ).selectOption( { label: 'Company' } );
	await expect( page.getByRole( 'group', { name: 'Rule 1' } ) ).toHaveCount( 0 );
	await page.getByRole( 'button', { name: 'Add', exact: true } ).click();
	const rule = page.getByRole( 'group', { name: 'Rule 1' } );
	const field = rule.getByLabel( 'Field' );
	const email = await field.locator( 'option' ).evaluateAll( ( options ) => options.find( ( o ) => /mail/i.test( o.textContent ) ).value );
	await field.selectOption( email );
	await rule.getByLabel( 'Comparison' ).selectOption( 'contains' );
	await rule.getByLabel( 'Value' ).fill( '@example.com' );
	await expect( page.locator( '.lbf-a-logic__sentence' ) ).toContainText( 'contains “@example.com”' );
	const tester = page.getByRole( 'complementary', { name: 'Try the rules' } );
	await expect( tester.locator( '.lbf-a-tester__field' ) ).toContainText( 'Hidden' );
	await tester.locator( 'input' ).first().fill( 'maria@example.com' );
	await expect( tester.locator( '.lbf-a-tester__field' ) ).toContainText( 'Visible' );
	await expect( tester.locator( '.lbf-a-tester__field' ) ).toContainText( 'Rule applies' );
	await axe( 'editor, logic' );
	await shot( 'editor-logic' );
	await page.keyboard.press( 'Control+s' );
	await expect( page.getByRole( 'button', { name: 'Save', exact: true } ) ).toBeDisabled();
} );
test( 'edits messages and shows an example', async () => {
	await go( 'liberonda-forms&form=' + formId, '#messages' );
	const frame = page.locator( '.lbf-a-mailpreview iframe' );
	await expect( frame ).toHaveAttribute( 'sandbox', '' );
	await axe( 'editor, messages' );
	await shot( 'editor-messages' );
} );
test( 'translates the form', async () => {
	await go( 'liberonda-forms&form=' + formId, '#languages' );
	await page.getByLabel( 'Add a language' ).selectOption( 'it_IT' );
	await page.getByRole( 'button', { name: 'Add', exact: true } ).click();
	const count = page.getByRole( 'status' ).filter( { hasText: 'texts translated' } );
	await expect( count ).toContainText( /^0 of/ );
	await page.locator( '[data-lbf-a-path="settings.submit"]' ).fill( 'Invia' );
	await expect( count ).toContainText( /^1 of/ );
	await axe( 'editor, languages' );
	await shot( 'editor-languages' );
	await store();
	const saved = await api( `/forms/${ formId }` );
	expect( saved.doc.translations.it_IT[ 'settings.submit' ] ).toBe( 'Invia' );
} );
test( 'changes the look and the settings, previews and publishes', async () => {
	await go( 'liberonda-forms&form=' + formId, '#look' );
	await page.getByRole( 'radio', { name: 'Soft', exact: true } ).check();
	await axe( 'editor, look' );
	await shot( 'editor-look' );
	await page.getByRole( 'tab', { name: 'Settings' } ).click();
	await axe( 'editor, settings' );
	await shot( 'editor-settings' );
	await page.getByRole( 'tab', { name: 'Build' } ).click();
	await page.getByRole( 'button', { name: 'Preview' } ).click();
	await expect( page.locator( 'dialog iframe' ) ).toBeVisible();
	const preview = page.getByRole( 'dialog', { name: 'Preview' } );
	await preview.getByRole( 'radio', { name: 'Phone' } ).check();
	// The page behind cannot be reached.
	expect( await page.evaluate( () => {
		const behind = document.querySelector( '.lbf-a-build input[type="radio"]' );
		behind.focus();
		return document.activeElement === behind;
	} ) ).toBe( false );
	await axe( 'preview dialog', '.lbf-a-preview__bar' );
	await shot( 'preview' );
	await page.keyboard.press( 'Escape' );
	await page.getByRole( 'button', { name: 'Publish', exact: true } ).click();
	await expect( page.locator( '.lbf-a-editor__bar .lbf-a-badge' ) ).toHaveText( 'Published' );
	await expect( page.locator( '.lbf-a-toast' ) ).toHaveCount( 1 );
	await expect( page.locator( '.lbf-a-toast' ) ).toContainText( 'Published' );
	// 23: after the first publish, how to put it on a page.
	const insert = page.getByRole( 'dialog', { name: 'Published: what to do next' } );
	await expect( insert ).toContainText( `[liberonda_forms id="${ formId }"]` );
	// The shortest way first, and it is the main button.
	await expect( insert.getByRole( 'heading', { name: /^On a / } ) ).toHaveText( [ 'On a new page', 'On a page you already have' ] );
	await expect( insert.getByRole( 'button', { name: 'Create a draft page with this form' } ) ).toHaveClass( /lbf-a-btn--primary/ );
	await axe( 'insert dialog', 'dialog' );
	await shot( 'insert' );
	await insert.getByRole( 'button', { name: 'Create a draft page with this form' } ).click();
	const link = insert.getByRole( 'link', { name: 'Open the draft page' } );
	const post = Number( new URL( await link.getAttribute( 'href' ) ).searchParams.get( 'post' ) );
	const made = await page.evaluate( ( p ) => window.wp.apiFetch( { path: `/wp/v2/pages/${ p }?context=edit` } ), post );
	expect( made.status ).toBe( 'draft' );
	expect( made.content.raw ).toContain( `wp:liberonda-forms/form {"formId":${ formId }}` );
	wp( `wp_delete_post( ${ post }, true );` );
	await insert.getByRole( 'button', { name: 'Done' } ).click();
	// 16: Publish is off now, so focus goes to a neighbour, never to the page.
	await expect.poll( () => page.evaluate( () => document.activeElement !== document.body ) ).toBe( true );
} );
test( 'releases an entry from quarantine', async () => {
	const mark = 'quarantined-' + Date.now();
	const id = Number( wp( `$id = Liberonda\\Forms\\Entries::create( array( 'form_id' => ${ formId }, 'version' => 1, 'status' => 'quarantine', 'data' => array( 'message' => '${ mark }', 'email' => 'bot@example.com' ), 'spam_score' => 80, 'spam_reasons' => array( array( 'code' => 'timing', 'points' => 40, 'text' => 'Filled in 0.4 seconds' ) ) ) ); Liberonda\\Forms\\Entries::note( $id, 'quarantined', 'event' ); echo $id;` ) );
	expect( id ).toBeGreaterThan( 0 );

	await go( 'liberonda-forms-entries', '' );
	await page.getByRole( 'button', { name: /^Quarantine/ } ).click();
	const row = page.locator( 'tr', { has: page.getByRole( 'checkbox', { name: `Select entry ${ id }`, exact: true } ) } );
	await expect( row ).toContainText( 'Filled in 0.4 seconds' );
	// One line each.
	for ( const label of [ /^Not spam/, /^Spam/ ] ) {
		expect( ( await row.getByRole( 'button', { name: label } ).boundingBox() ).height ).toBeLessThan( 40 );
	}
	await axe( 'quarantine' );
	await shot( 'entries-quarantine' );
	await row.getByRole( 'link' ).first().click();
	await expect( page.getByText( 'This entry is in quarantine because:' ) ).toBeVisible();
	await axe( 'entry in quarantine' );
	await shot( 'entry-quarantine' );
	await page.getByRole( 'button', { name: 'Not spam' } ).click();
	await expect( page.getByText( 'This entry is in quarantine because:' ) ).toHaveCount( 0 );
	expect( ( await api( `/entries/${ id }` ) ).status ).toMatch( /new|read/ );

	await page.getByRole( 'button', { name: 'Edit answers' } ).click();
	await page.getByRole( 'textbox', { name: 'Message' } ).fill( `${ mark } corrected` );
	await axe( 'entry being edited' );
	await shot( 'entry-edit' );
	await page.getByRole( 'button', { name: 'Save answers' } ).click();
	await expect( page.locator( '.lbf-a-answers' ) ).toContainText( `${ mark } corrected` );

	await page.getByLabel( 'Add a note' ).fill( 'Checked by the test' );
	await page.getByRole( 'button', { name: 'Save note' } ).click();
	await expect( page.locator( '.lbf-a-history' ) ).toContainText( 'Checked by the test' );
	wp( `Liberonda\\Forms\\Entries::note( ${ id }, 'learned', 'event' );` ) ;
	await go( 'liberonda-forms-entries&entry=' + id );
	await expect( page.locator( '.lbf-a-history' ) ).toContainText( 'The spam filter learned from this entry' );
	await axe( 'entry' );
	await shot( 'entry' );

	await go( `liberonda-forms-entries&form_id=${ formId }` );
	await expect( page.getByRole( 'checkbox', { name: `Select entry ${ id }`, exact: true } ) ).toBeVisible();
	await axe( 'entries' );
	await shot( 'entries' );
	const href = await page.getByRole( 'link', { name: 'Export CSV' } ).getAttribute( 'href' );
	const csv = await page.request.get( href );
	expect( csv.status() ).toBe( 200 );
	expect( await csv.text() ).toContain( mark );
} );
test( 'shows forms, mail log and settings without problems', async () => {
	await go( 'liberonda-forms' );
	await expect( page.getByRole( 'link', { name, exact: true } ) ).toBeVisible();
	await axe( 'forms list' );
	await page.getByLabel( `More actions for ${ name }` ).click();
	await axe( 'forms menu' );
	await shot( 'forms' );
	await go( 'liberonda-forms-mail' );
	await axe( 'mail log' );
	await shot( 'mail' );
	for ( const tab of [ 'design', 'email', 'spam', 'privacy' ] ) {
		await go( 'liberonda-forms-settings', '#' + tab );
		await axe( 'settings, ' + tab );
		await shot( 'settings-' + tab );
	}
} );
test( 'works at phone width and right to left', async () => {
	await page.setViewportSize( { width: 390, height: 844 } );
	await go( 'liberonda-forms&form=' + formId );
	const wide = () => page.evaluate( () => document.documentElement.scrollWidth - window.innerWidth );
	expect( await wide() ).toBeLessThanOrEqual( 0 );
	await page.getByRole( 'radio', { name: 'Add fields' } ).check();
	await expect( page.locator( '[data-lbf-a-type="text"]' ) ).toBeVisible();
	await axe( 'editor on a phone' );
	await shot( 'editor-phone-palette' );
	await page.setViewportSize( { width: 390, height: 844 } );
	await page.locator( '[data-lbf-a-type="text"]' ).click();
	await page.locator( '.lbf-a-card.is-on .lbf-a-card__edit' ).click();
	await expect( page.getByRole( 'textbox', { name: 'Label', exact: true } ) ).toBeVisible();
	await shot( 'editor-phone-field' );
	await page.setViewportSize( { width: 1280, height: 800 } );
	await go( 'liberonda-forms&form=' + formId );
	// As WordPress does for a right-to-left language: its own style sheets flip too.
	await page.evaluate( async () => {
		document.documentElement.dir = 'rtl';
		document.body.classList.add( 'rtl' );
		await Promise.all( [ ...document.querySelectorAll( 'link[href*="/wp-admin/css/"]' ) ].map( ( link ) => new Promise( ( done ) => {
			link.onload = done;
			link.onerror = done;
			link.href = link.href.replace( /(-rtl)?\.min\.css/, '-rtl.min.css' );
		} ) ) );
	} );
	await page.locator( '.lbf-a-card__pick' ).first().click();
	expect( await wide() ).toBeLessThanOrEqual( 0 );
	if ( SHOTS ) {
		await page.screenshot( { path: path.join( SHOTS, '1280-rtl.png' ) } );
	}
} );
test( '28: a message is read in a frame that runs nothing', async () => {
	const to = `frame${ Date.now() }@example.com`;
	wp( `Liberonda\\Forms\\Mailer::queue( array( 'form_id' => ${ formId }, 'kind' => 'notification', 'recipient' => '${ to }', 'subject' => 'Frame test', 'body_html' => '<p>Rich <b>words</b></p><script>alert(1)</script>', 'body_text' => 'Plain words' ) );` );
	await go( 'liberonda-forms-mail' );
	await page.locator( 'tr', { hasText: to } ).getByRole( 'button', { name: /Frame test/ } ).click();
	const dialog = page.getByRole( 'dialog' );
	await expect( dialog.locator( 'iframe' ) ).toHaveAttribute( 'sandbox', '' );
	await expect( page.frameLocator( 'dialog iframe' ).locator( 'b' ) ).toHaveText( 'words' );
	await expect( dialog.locator( '.lbf-a-mailtext' ) ).toHaveText( 'Plain words' );
	await axe( 'mail message', '.lbf-a-modal__head' );
	await shot( 'mail-open' );
	await page.keyboard.press( 'Escape' );
	await notBody();
} );
test( '31: the look is applied live to the real form', async () => {
	await go( 'liberonda-forms&form=' + formId, '#look' );
	const form = page.frameLocator( '.lbf-a-live iframe' ).locator( '.lbf' ).first();
	await expect( form ).toBeVisible();
	await page.getByRole( 'radio', { name: 'High contrast', exact: true } ).check();
	await expect( form ).toHaveClass( /lbf-p-contrast/ );
	await page.getByRole( 'radio', { name: 'Clean', exact: true } ).check();
	await expect( form ).toHaveClass( /lbf-p-clean/ );
	await expect( form ).not.toHaveClass( /lbf-p-contrast/ );
	await axe( 'look, live', '.lbf-a-designer' );
	await shot( 'editor-look-live' );
	await button( 'Undo' ).click();
} );
quiet();
