// Columns of entries, export and import, roles, add to a page, start value and error texts,
// notices of other plugins, small things. Own forms; roles are put back.
const { test, expect, BASE, name, open, close, quiet, go, shot, axe, wp, api, field, choice, create, read, pick, side, fold } = require( './admin-helpers' );
const fs = require( 'fs' );

test.describe.configure( { mode: 'serial' } );

let page, form, title;
const posts = [];
const entries = [];

const fields = () => [
	field( 'f1', 'text', 'name', 'Your name' ),
	field( 'f2', 'radio', 'topic', 'Topic', { options: [ choice( 'sales', 'Sales' ), choice( 'help', 'Help' ) ] } ),
	field( 'f3', 'textarea', 'msg', 'Message' ),
	field( 'f4', 'text', 'code', 'Secret code', { sensitive: true } ),
	field( 'f5', 'email', 'email', 'E-mail' ),
];

test.beforeAll( async ( { browser } ) => {
	page = await open( browser );
	await go( 'liberonda-forms' );
	title = `${ name } more`;
	form = await create( title, fields(), false );
} );
test.afterAll( async () => {
	entries.splice( 0 ).forEach( ( e ) => wp( `Liberonda\\Forms\\Entries::delete( ${ e } );` ) );
	posts.splice( 0 ).forEach( ( p ) => wp( `wp_delete_post( ${ p }, true );` ) );
	await close();
} );

const entry = ( status, data ) => {
	const id = Number( wp( `global $wpdb; $wpdb->insert( $wpdb->prefix . 'liberonda_forms_entries', array( 'form_id' => ${ form }, 'version' => 1, 'status' => '${ status }', 'lang' => 'en_US', 'data' => '${ JSON.stringify( data ) }', 'created_at' => current_time( 'mysql', true ), 'updated_at' => current_time( 'mysql', true ) ) ); echo $wpdb->insert_id;` ) );
	entries.push( id );
	return id;
};

test( 'the quarantine is named when the inbox is empty; an entry without answers says so', async () => {
	await api( `/forms/${ form }/publish`, { method: 'POST' } );
	const held = entry( 'quarantine', {} );
	await go( 'liberonda-forms-entries&form_id=' + form );
	await expect( page.getByRole( 'heading', { name: '1 entry waits in quarantine' } ) ).toBeVisible();
	await shot( 'inbox-quarantine' );
	await page.getByRole( 'button', { name: 'Open the quarantine' } ).click();
	await expect( page.locator( '.lbf-a-table tbody tr, .lbf-a-cards--entries tbody tr' ) ).toHaveCount( 1 );
	await go( 'liberonda-forms-entries&entry=' + held );
	await expect( page.getByText( 'No field was filled in.' ) ).toBeVisible();
	await expect( page.getByText( 'This entry is in quarantine. No reason was recorded.' ) ).toBeVisible();
	await axe( 'entry-empty' );
	await shot( 'entry-empty' );
} );

test( 'answers as columns: the usual four, then the choice of the person', async () => {
	entry( 'new', { name: 'Anna Verdi', topic: 'help', msg: 'A very long message '.repeat( 8 ), code: 'blue-42', email: 'anna@example.test' } );
	await go( 'liberonda-forms-entries&form_id=' + form );
	const head = page.locator( 'thead' );
	await expect( head ).toContainText( 'Your name' );
	await expect( head ).toContainText( 'Message' );
	await expect( head ).not.toContainText( 'Secret code' );
	await page.getByRole( 'button', { name: 'Columns' } ).click();
	const dialog = page.getByRole( 'dialog', { name: 'Columns of this list' } );
	await dialog.getByRole( 'checkbox', { name: 'Secret code (sensitive)' } ).check();
	await dialog.getByRole( 'button', { name: 'Move Secret code earlier' } ).click();
	await axe( 'columns-dialog', 'dialog' );
	await shot( 'columns-dialog' );
	await dialog.getByRole( 'button', { name: 'Show these' } ).click();
	await expect( head ).toContainText( 'Secret code' );
	await expect( page.locator( 'tbody' ) ).not.toContainText( 'blue-42' );
	await page.getByRole( 'button', { name: 'Show Secret code' } ).click();
	await expect( page.locator( 'tbody' ) ).toContainText( 'blue-42' );
	await axe( 'columns' );
	await shot( 'columns' );
	await page.getByRole( 'button', { name: 'Columns' } ).click();
	await dialog.getByRole( 'button', { name: 'Back to the usual ones' } ).click();
	await expect( head ).not.toContainText( 'Secret code' );
} );

test( 'export to a file and import it again as a draft', async () => {
	await go( 'liberonda-forms' );
	await page.getByLabel( `More actions for ${ title }`, { exact: true } ).click();
	await page.getByRole( 'button', { name: 'Export to a file' } ).click();
	const out = page.getByRole( 'dialog', { name: 'Export this form' } );
	await expect( out.getByRole( 'checkbox' ) ).not.toBeChecked();
	await shot( 'export' );
	const [ download ] = await Promise.all( [ page.waitForEvent( 'download' ), out.getByRole( 'button', { name: 'Download the file' } ).click() ] );
	expect( download.suggestedFilename() ).toMatch( /\.liberonda-forms\.json$/ );
	const content = fs.readFileSync( await download.path(), 'utf8' );
	const file = JSON.parse( content );
	expect( file.liberonda_forms ).toBe( 1 );
	file.form.fields.push( { id: 'f9', type: 'nobodys', key: 'stars', label: 'Stars', logic: [] } );
	await page.getByRole( 'button', { name: 'Import a form' } ).click();
	const into = page.getByRole( 'dialog', { name: 'Import a form' } );
	await into.locator( 'input[type="file"]' ).setInputFiles( { name: 'x.json', mimeType: 'application/json', buffer: Buffer.from( 'not json' ) } );
	await into.getByRole( 'button', { name: 'Import', exact: true } ).click();
	await expect( into ).toContainText( 'not a form saved by Liberonda Forms' );
	await into.locator( 'input[type="file"]' ).setInputFiles( { name: 'x.json', mimeType: 'application/json', buffer: Buffer.from( JSON.stringify( file ) ) } );
	await into.getByRole( 'button', { name: 'Import', exact: true } ).click();
	const said = page.getByRole( 'dialog', { name: 'Imported as a draft' } );
	await expect( said.locator( 'li' ).first() ).toBeVisible();
	await axe( 'imported', 'dialog' );
	await shot( 'imported' );
	await said.getByRole( 'button', { name: 'Open the draft' } ).click();
	await page.waitForURL( /form=\d+/ );
	const copy = Number( new URL( page.url() ).searchParams.get( 'form' ) );
	expect( copy ).not.toBe( form );
	wp( `Liberonda\\Forms\\Forms::delete( ${ copy } );` );
} );

test( 'who can do what: roles are shown, administrators locked, a change is saved', async () => {
	await go( 'liberonda-forms-settings' );
	await page.getByRole( 'tab', { name: 'Who can do what' } ).click();
	const author = page.locator( '[data-lbf-a-role="author"]' );
	await expect( page.locator( '[data-lbf-a-role="administrator"] input' ).first() ).toBeDisabled();
	const box = author.getByRole( 'checkbox', { name: 'Translate forms' } );
	const was = await box.isChecked();
	try {
		await box.setChecked( ! was );
		await page.getByRole( 'button', { name: 'Save who can do what' } ).click();
		await expect( page.locator( '.lbf-a-toast' ) ).toContainText( 'Settings saved' );
		expect( ( await api( '/roles' ) ).roles.find( ( r ) => r.slug === 'author' ).translate ).toBe( ! was );
		await axe( 'roles' );
		await shot( 'roles' );
	} finally {
		await api( '/roles', { method: 'PUT', data: { roles: { author: { translate: was } } } } );
	}
} );

test( 'put it on a page you already have: shortcode shown for an old page, editor opened for blocks', async () => {
	const make = ( content, label ) => {
		const id = Number( wp( `echo wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => '${ name } ${ label }', 'post_content' => '${ content }' ) );` ) );
		posts.push( id );
		return id;
	};
	make( 'Plain old text', 'classic' );
	const blocks = make( '<!-- wp:paragraph --><p>Hello</p><!-- /wp:paragraph -->', 'blocks' );
	await go( 'liberonda-forms&form=' + form );
	await page.getByRole( 'button', { name: 'More', exact: true } ).click();
	await page.getByRole( 'button', { name: 'Next steps' } ).click();
	const dialog = page.getByRole( 'dialog', { name: 'Published: what to do next' } );
	await dialog.getByLabel( 'Search pages and posts' ).fill( `${ name } classic` );
	await dialog.getByRole( 'button', { name: /classic/ } ).click();
	await expect( dialog ).toContainText( 'is not written with blocks' );
	await expect( dialog ).toContainText( `[liberonda_forms id="${ form }"]` );
	await axe( 'next-steps', 'dialog' );
	await shot( 'next-steps' );
	await dialog.getByLabel( 'Search pages and posts' ).fill( `${ name } blocks` );
	await dialog.getByRole( 'button', { name: /blocks/ } ).click();
	await page.waitForURL( new RegExp( `post=${ blocks }&action=edit` ) );
	expect( wp( `echo get_post( ${ blocks } )->post_content;` ) ).not.toContain( 'liberonda-forms' );
} );

test( 'start value from the address, own error texts, other answer, saved values, shortcuts', async () => {
	await go( 'liberonda-forms&form=' + form );
	await pick( 'Your name' );
	await side( 'Advanced' );
	const start = page.getByRole( 'textbox', { name: 'Start value from the address' } );
	// A name the site reads itself is refused, with another one suggested.
	await start.fill( 'name' );
	await expect( page.locator( '.lbf-a-inspector' ) ).toContainText( 'your_name' );
	await start.fill( 'who' );
	const codes = page.locator( '.lbf-a-inspector' ).getByPlaceholder( 'The standard message' );
	// Empty, too short, too long, wrong form, number of a card, given already.
	await expect( codes ).toHaveCount( 6 );
	await page.getByRole( 'textbox', { name: 'Message when too short' } ).fill( 'Write a longer name.' );
	await axe( 'field-extras' );
	await shot( 'field-extras' );
	await pick( 'Secret code' );
	await expect( page.getByRole( 'textbox', { name: 'Start value from the address' } ) ).toHaveCount( 0 );
	await pick( 'Topic' );
	await side( 'Content' );
	await expect( page.getByRole( 'textbox', { name: 'Text of the other answer' } ) ).toHaveCount( 0 );
	await page.getByRole( 'switch', { name: 'Allow another answer' } ).check();
	await expect( page.getByRole( 'textbox', { name: 'Text of the other answer' } ) ).toBeVisible();
	await page.keyboard.press( 'Control+s' );
	await expect.poll( async () => ( await read( form ) ).doc.fields[ 0 ] ).toMatchObject( { prefill: 'who', errors: { minlength: 'Write a longer name.' } } );
	await page.getByRole( 'button', { name: 'More', exact: true } ).click();
	await page.getByRole( 'button', { name: 'Keyboard shortcuts' } ).click();
	await expect( page.getByRole( 'dialog', { name: 'Keyboard shortcuts' } ) ).toContainText( 'Undo' );
	await axe( 'shortcuts', 'dialog' );
	await shot( 'shortcuts' );
	await page.keyboard.press( 'Escape' );
} );

test( 'a notice of another plugin is shown as text, with a link only into wp-admin', async () => {
	const answer = { issues: [
		{ level: 'advice', code: 'plugin', plugin: 'Liberonda Privacy', message: '<b>Two consent boxes</b> will be shown.', url: `${ BASE }/wp-admin/options-general.php`, field: '' },
		{ level: 'advice', code: 'plugin', plugin: 'Elsewhere', message: 'Never a link out.', url: 'https://example.org/', field: '' },
	] };
	const check = /admin(%2F|\/)forms(%2F|\/)check/;
	await go( 'liberonda-forms&form=' + form );
	await page.route( check, ( r ) => r.fulfill( { json: answer } ) );
	await page.getByLabel( 'Form name' ).fill( `${ title }!` );
	const head = page.locator( '.lbf-a-issues__head' );
	await expect( head ).toContainText( '2 hints' );
	await head.click();
	const box = page.getByRole( 'dialog', { name: 'Problems in this form' } );
	await expect( box ).toContainText( '<b>Two consent boxes</b>' );
	await expect( box.locator( 'a' ) ).toHaveCount( 1 );
	await expect( box.locator( 'li' ).first() ).toContainText( 'Liberonda Privacy' );
	await axe( 'notices' );
	await shot( 'notices' );
	await page.keyboard.press( 'Escape' );
	await page.unroute( check );
	await page.getByRole( 'button', { name: 'Undo' } ).click();
} );

test( 'a consent is never set in advance: no start value, address or filling rule', async () => {
	const id = await create( `${ name } agreement`, [
		field( 'f1', 'text', 'name', 'Your name' ),
		field( 'f2', 'privacy', 'privacy', 'Privacy', { logic: [ { action: 'show', when: { match: 'all', rules: [ { field: 'name', op: 'filled', value: '' } ] } } ] } ),
	], false );
	await go( 'liberonda-forms&form=' + id );
	await page.locator( '.lbf-a-card__pick' ).nth( 1 ).click();
	await side( 'Advanced' );
	await expect( page.locator( '.lbf-a-inspector' ).getByText( 'Starting value' ) ).toHaveCount( 0 );
	await expect( page.getByRole( 'textbox', { name: 'Start value from the address' } ) ).toHaveCount( 0 );
	await page.getByRole( 'tab', { name: 'Logic' } ).click();
	const what = page.getByRole( 'combobox', { name: 'What happens' } );
	await expect( what.locator( 'option' ) ).not.toHaveCount( 0 );
	await expect( what.locator( 'option[value="set"]' ) ).toHaveCount( 0 );
} );

test( 'honest about built-in texts; a new page has no title; a new rule looks at a field', async () => {
	const id = await create( `${ name } audit`, [ field( 'f1', 'text', 'name', 'Your name' ), field( 'f2', 'text', 'why', 'Why' ) ], false );
	const { doc } = await read( id );
	const texts = { title: 'نموذج', 'field.name.label': 'الاسم', 'field.why.label': 'لماذا', 'settings.submit': 'إرسال' };
	await api( `/forms/${ id }`, { method: 'PUT', data: { doc: { ...doc, languages: [ doc.language, 'ar' ], translations: { ar: texts } } } } );
	await go( 'liberonda-forms&form=' + id );
	await page.getByRole( 'tab', { name: 'Languages' } ).click();
	await expect( page.locator( '.lbf-a-languages' ) ).toContainText( 'Built-in texts in English' );
	await expect( page.locator( '.lbf-a-languages' ) ).toContainText( 'liberonda-forms-ar.mo' );
	await expect( page.locator( '.lbf-a-languages__list' ).getByText( 'Complete', { exact: true } ) ).toHaveCount( 0 );
	await axe( 'languages-arabic' );
	await shot( 'languages-arabic' );
	await page.getByRole( 'tab', { name: 'Logic' } ).click();
	await page.getByRole( 'combobox', { name: 'Add a rule for' } ).selectOption( { label: 'Why' } );
	await page.getByRole( 'button', { name: 'Add', exact: true } ).click();
	await expect( page.getByRole( 'combobox', { name: 'Field', exact: true } ) ).toHaveValue( 'name' );
	await expect( page.locator( '.lbf-a-issues' ) ).not.toContainText( 'does not exist' );
	await page.getByRole( 'tab', { name: 'Build' } ).click();
	await page.getByRole( 'button', { name: 'New page', exact: true } ).click();
	await expect( page.getByRole( 'textbox', { name: 'Page title' } ) ).toHaveValue( '' );
	await expect( page.getByRole( 'textbox', { name: 'Page title' } ) ).toHaveAttribute( 'placeholder', 'New page' );
} );

test( 'a menu longer than the page scrolls alone, and a choice never moves the page', async () => {
	const longMenu = () => page.evaluate( () => {
		const menu = document.getElementById( 'adminmenu' );
		for ( let i = 0; menu.offsetHeight < 1500; i++ ) {
			const item = menu.querySelector( 'li.menu-top' ).cloneNode( true );
			item.id = 'long-menu-' + i;
			menu.append( item );
		}
		// WordPress measures its menu again.
		window.dispatchEvent( new Event( 'resize' ) );
	} );
	const place = () => page.evaluate( () => {
		const box = document.getElementById( 'wpbody' ).getBoundingClientRect();
		return { top: Math.round( box.top ), bottom: Math.round( box.bottom ), window: window.innerHeight };
	} );
	const down = async () => {
		await expect.poll( () => page.evaluate( () => {
			window.scrollTo( 0, 1e6 );
			return window.scrollY;
		} ) ).toBeGreaterThan( 300 );
	};
	const size = page.viewportSize();
	await page.setViewportSize( { width: 1280, height: 800 } );
	await go( 'liberonda-forms&form=' + form );
	await longMenu();
	const before = await place();
	await down();
	expect( await place(), 'the editor stays where it was' ).toEqual( before );
	await page.evaluate( () => window.scrollTo( 0, 0 ) );
	await page.getByRole( 'tab', { name: 'Design' } ).click();
	// Named by its bar: right after the click the switch of the Build screen is still there.
	const choice = page.locator( '.lbf-a-live__bar .lbf-a-choice label:visible' ).last();
	await choice.scrollIntoViewIfNeeded();
	const y = await page.evaluate( () => window.scrollY );
	await choice.click();
	expect( await page.evaluate( () => window.scrollY ) ).toBe( y );
	// Higher than the window, lower than the menu: its end is reached and stays.
	await go( 'liberonda-forms-settings' );
	await longMenu();
	await down();
	await expect.poll( async () => { const at = await place(); return at.bottom - at.window; } ).toBe( 0 );
	await page.setViewportSize( size );
	await go( 'liberonda-forms&form=' + form );
} );

quiet();
