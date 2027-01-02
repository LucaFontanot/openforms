// Translating forms: the owner with proposals, and a person who may only translate.
// Own users and forms; may run beside the other files.
const { execFileSync } = require( 'child_process' );
const { signIn: enter, test, expect, path, BASE, name, open, close, quiet, go, shot, axe, wp, api, field, choice, create, read } = require( './admin-helpers' );

test.describe.configure( { mode: 'serial' } );

const cli = ( ...args ) => execFileSync( 'docker', [ 'compose', '-f', path.join( __dirname, '../env/docker-compose.yml' ), 'exec', '-T', 'cli', ...args ], { stdio: 'ignore' } );
const FAKE = 'wp-content/mu-plugins/liberonda-forms-fake-translator.php';
const users = [];
let admin;

const signIn = async ( browser, role, locale, caps ) => {
	const login = 'lbftr' + Date.now() + users.length;
	const secret = 'local-test-' + Math.random().toString( 36 ).slice( 2 );
	const add = caps.map( ( c ) => `get_userdata( $u )->add_cap( '${ c }' );` ).join( '' );
	users.push( Number( wp( `$u = wp_insert_user( array( 'user_login' => '${ login }', 'user_pass' => '${ secret }', 'role' => '${ role }', 'locale' => '${ locale }' ) ); ${ add } echo $u;` ) ) );
	const context = await browser.newContext( { viewport: { width: 1280, height: 800 }, reducedMotion: 'reduce' } );
	const other = await context.newPage();
	other.wrong = [];
	// WordPress's own profile screen, where a subscriber lands, raises one of its own.
	other.on( 'pageerror', ( e ) => /liberonda-forms/.test( other.url() ) && other.wrong.push( e.message ) );
	other.on( 'response', ( r ) => r.status() >= 400 && /liberonda-forms/.test( r.url() ) && other.wrong.push( r.status() + ' ' + r.url() ) );
	await enter( other, login, secret );
	return other;
};

const sums = ( title ) => create( `${ name } ${ title }`, [
	field( 'f1', 'text', 'name', 'Your name', { help: 'As on your card' } ),
	field( 'f2', 'radio', 'topic', 'Topic', { options: [ choice( 'sales', 'Sales' ), choice( 'help', 'Help' ) ] } ),
], false, { languages: [ 'en_US', 'it_IT' ] } );
const italianOf = async ( id ) => ( await read( id ) ).doc.translations.it_IT || {};
const box = ( on, p ) => on.locator( `[data-lbf-a-path="${ p }"]` );
const row = ( on, p ) => on.locator( `[data-lbf-a-row="${ p }"]` );
const ask = ( on ) => on.getByRole( 'button', { name: /^(Translate|Traduci)$/ } );
const tab = ( on, label ) => on.getByRole( 'tab', { name: label } ).click();

test.beforeAll( async ( { browser } ) => {
	cli( 'cp', 'wp-content/plugins/liberonda-forms/tests/fixtures/liberonda-forms-fake-translator/liberonda-forms-fake-translator.php', FAKE );
	admin = await open( browser );
	await go( 'liberonda-forms' );
} );
test.afterAll( async () => {
	cli( 'rm', '-f', FAKE );
	users.splice( 0 ).forEach( ( u ) => wp( `require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( ${ u } );` ) );
	await close();
} );

test( 'without Liberonda Translate nothing about it appears', async () => {
	const id = await sums( 'plain' );
	await go( `liberonda-forms&form=${ id }`, '#languages' );
	await expect( box( admin, 'title' ) ).toBeVisible();
	await expect( ask( admin ) ).toHaveCount( 0 );
	await go( 'liberonda-forms' );
} );

test( 'the owner: proposals, undo, to check, errors, leaving a long wait', async ( { browser } ) => {
	const id = await sums( 'owner' );
	const other = await signIn( browser, 'administrator', 'en_US', [ 'liberonda_translate_translate' ] );
	await other.goto( `${ BASE }/wp-admin/admin.php?page=liberonda-forms&form=${ id }#languages` );
	await box( other, 'field.name.label' ).fill( 'Il tuo nome' );
	await ask( other ).click();
	await expect( box( other, 'field.name.help' ) ).toHaveValue( '[it] As on your card' );
	await expect( box( other, 'field.name.label' ) ).toHaveValue( 'Il tuo nome' );
	await expect( row( other, 'field.name.help' ) ).toContainText( 'Proposed, not checked yet' );
	await expect( row( other, 'field.name.label' ) ).not.toContainText( 'Proposed' );
	await axe( 'proposed translations', '#lbf-app', other );
	await shot( 'translate-proposed', other );
	await box( other, 'field.name.help' ).focus();
	await expect( row( other, 'field.name.help' ) ).not.toContainText( 'Proposed' );
	// One step back takes all of them away, and only them.
	await other.getByRole( 'button', { name: 'Undo' } ).click();
	await expect( box( other, 'field.name.help' ) ).toHaveValue( '' );
	await expect( box( other, 'title' ) ).toHaveValue( '' );
	await expect( box( other, 'field.name.label' ) ).toHaveValue( 'Il tuo nome' );
	await other.getByRole( 'button', { name: 'Redo' } ).click();
	await other.keyboard.press( 'Control+s' );
	await expect.poll( async () => ( await italianOf( id ) )[ 'field.name.help' ] ).toBe( '[it] As on your card' );
	await expect( other.getByText( 'Proposed, not checked yet' ) ).toHaveCount( 0 );

	// The original changes: the old translation stays, beside the new original.
	const rename = async ( from, to, text ) => {
		await tab( other, 'Build' );
		await other.locator( '.lbf-a-card__pick', { hasText: from } ).click();
		if ( to ) {
			await other.getByRole( 'textbox', { name: 'Label', exact: true } ).fill( to );
		}
		if ( text !== undefined ) {
			const head = other.locator( '[data-lbf-a-fold="field-help"] > h3 button' );
			if ( ( await head.getAttribute( 'aria-expanded' ) ) !== 'true' ) {
				await head.click();
			}
			await other.getByLabel( 'Help text', { exact: true } ).fill( text );
		}
		await tab( other, /Languages/ );
	};
	await rename( 'Your name', 'Your full name' );
	const label = row( other, 'field.name.label' );
	await expect( label ).toContainText( 'To check: the original changed' );
	await expect( label ).toContainText( 'Your full name' );
	await expect( box( other, 'field.name.label' ) ).toHaveValue( 'Il tuo nome' );
	await ask( other ).click();
	await expect( label ).toContainText( '[it] Your full name' );
	await expect( box( other, 'field.name.label' ) ).toHaveValue( 'Il tuo nome' );
	await axe( 'translations to check', '#lbf-app', other );
	await shot( 'translate-to-check', other );
	await label.getByRole( 'button', { name: 'Use it' } ).click();
	await expect( box( other, 'field.name.label' ) ).toHaveValue( '[it] Your full name' );
	await expect( label ).not.toContainText( 'To check' );

	// What fails or is left out is said.
	await box( other, 'field.name.help' ).fill( '' );
	await rename( 'Your full name', null, 'SKIPME' );
	await ask( other ).click();
	await expect( other.locator( '.lbf-a-propose .lbf-a-notice--warn' ) ).toContainText( '1 sentence could not be translated' );
	await expect( box( other, 'field.name.help' ) ).toHaveValue( '' );
	await rename( 'Your full name', null, 'FAILNOW' );
	await ask( other ).click();
	await expect( other.locator( '.lbf-a-propose .lbf-a-notice--fail' ) ).toContainText( 'The translation service said no.' );
	await shot( 'translate-failed', other );

	await rename( 'Your full name', null, 'SLOW' );
	const answer = other.waitForResponse( /translations(%2F|\/)propose/ );
	await ask( other ).click();
	// Elsewhere and back: it is still being waited for, and the wait can be given up.
	await tab( other, 'Build' );
	await tab( other, /Languages/ );
	await other.getByRole( 'button', { name: 'Stop waiting' } ).click();
	await expect( ask( other ) ).toBeEnabled();
	await answer;
	await expect( box( other, 'field.name.help' ) ).toHaveValue( '' );
	expect( other.wrong.filter( ( w ) => ! /^502/.test( w ) ) ).toEqual( [] );
	await other.context().close();
} );

test( 'every text of the form, the standard words too, and a way to publish them', async () => {
	const id = await create( `${ name } standard`, [
		field( 'f1', 'name', 'name', 'Name', { required: true, tooltip: 'As on your card', part_labels: { first: 'Given name' }, part_placeholders: { first: 'Ada' } } ),
		field( 'f2', 'radio', 'topic', 'Topic', { options: [ { ...choice( 'sales', 'Sales' ), description: 'Prices and offers' } ] } ),
		field( 'f3', 'matrix', 'grid', 'Grid', { options: [ choice( 'good', 'Good' ) ], matrix_rows: [ { value: 'food', label: 'Food' } ] } ),
	], false, { languages: [ 'en_US', 'it_IT' ] } );
	wp( `Liberonda\\Forms\\Forms::publish( ${ id } );` );
	await go( `liberonda-forms&form=${ id }`, '#languages' );
	const last = 'field.name.part_labels.last';
	await expect( row( admin, last ) ).toContainText( 'Standard text, already translated' );
	// The panel lists what the server counts, no more and no less.
	const paths = JSON.parse( wp( `echo wp_json_encode( array_keys( Liberonda\\Forms\\Translations::texts( ${ id } ) ) );` ) );
	const seen = await admin.locator( '.lbf-a-translate__row' ).evaluateAll( ( all ) => all.filter( ( r ) => ! r.querySelector( 'small[id$="-d"]' ) ).map( ( r ) => r.dataset.lbfARow ) );
	expect( seen.sort() ).toEqual( paths.sort() );
	expect( paths ).toEqual( expect.arrayContaining( [ 'field.name.tooltip', 'field.name.part_labels.first', 'field.topic.option_description.sales', 'field.grid.matrix_rows.food' ] ) );
	await box( admin, last ).fill( 'Casato' );
	await expect( row( admin, last ) ).toContainText( 'Instead of the standard text' );
	const notice = admin.locator( '.lbf-a-languages .lbf-a-notice', { hasText: 'Visitors do not see your latest changes yet' } );
	await axe( 'standard texts', '#lbf-app' );
	await notice.getByRole( 'button', { name: 'Publish' } ).click();
	await expect( notice ).toHaveCount( 0 );
	expect( ( await italianOf( id ) )[ last ] ).toBe( 'Casato' );
	expect( JSON.parse( wp( `echo wp_json_encode( Liberonda\\Forms\\Forms::published( ${ id } )['translations']['it_IT'] );` ) )[ last ] ).toBe( 'Casato' );
	await admin.keyboard.press( 'Escape' );
	await go( 'liberonda-forms' );
} );

test( 'a translator in an Italian panel, by keyboard: nothing but translations', async ( { browser } ) => {
	const id = await sums( 'translator' );
	const other = await signIn( browser, 'subscriber', 'it_IT', [ 'liberonda_forms_translate_forms', 'liberonda_translate_translate' ] );
	await other.goto( `${ BASE }/wp-admin/admin.php?page=liberonda-forms` );
	const menu = other.locator( '#toplevel_page_liberonda-forms' );
	await expect( menu ).toBeVisible();
	await expect( menu.locator( 'a[href*="liberonda-forms-"]' ) ).toHaveCount( 0 );
	const link = other.getByRole( 'link', { name: `${ name } translator` } );
	await expect( link ).toBeVisible();
	await axe( 'translator list', '#lbf-app', other );
	await shot( 'translator-list', other );
	await link.focus();
	await other.keyboard.press( 'Enter' );
	await expect( box( other, 'title' ) ).toBeVisible();
	await box( other, 'title' ).focus();
	await other.keyboard.type( 'Modulo' );
	await ask( other ).focus();
	await other.keyboard.press( 'Enter' );
	await expect( box( other, 'field.topic.option.help' ) ).toHaveValue( '[it] Help' );
	await expect( box( other, 'title' ) ).toHaveValue( 'Modulo' );
	await axe( 'translator form', '#lbf-app', other );
	await shot( 'translator-form', other );
	await other.keyboard.press( 'Control+s' );
	await expect.poll( async () => ( await italianOf( id ) )[ 'field.topic.option.help' ] ).toBe( '[it] Help' );
	expect( ( await italianOf( id ) ).title ).toBe( 'Modulo' );
	await expect( other.getByText( 'Proposta, non ancora controllata' ) ).toHaveCount( 0 );
	// The address Liberonda Translate links to lands on the same screen.
	await other.goto( 'about:blank' );
	await other.goto( `${ BASE }/wp-admin/admin.php?page=liberonda-forms#/forms/${ id }` );
	await expect( box( other, 'title' ) ).toHaveValue( 'Modulo' );
	expect( other.wrong ).toEqual( [] );
	await other.context().close();
} );

test( 'a translator without Liberonda Translate types; a change in between loses nothing', async ( { browser } ) => {
	const id = await sums( 'typist' );
	const other = await signIn( browser, 'subscriber', 'en_US', [ 'liberonda_forms_translate_forms' ] );
	await other.goto( `${ BASE }/wp-admin/admin.php?page=liberonda-forms&form=${ id }&lang=it_IT` );
	await expect( box( other, 'title' ) ).toBeVisible();
	await expect( ask( other ) ).toHaveCount( 0 );
	await box( other, 'field.name.label' ).fill( 'Il tuo nome' );
	// The owner changes that very sentence.
	const form = await read( id );
	form.doc.fields[ 0 ].label = 'Your surname';
	await api( `/forms/${ id }`, { method: 'PUT', data: { doc: form.doc } } );
	await other.getByRole( 'button', { name: 'Save changes' } ).click();
	await expect( other.getByText( 'What you typed is still here' ) ).toBeVisible();
	await expect( row( other, 'field.name.label' ) ).toContainText( 'Your surname' );
	await expect( row( other, 'field.name.label' ) ).toContainText( 'To check' );
	await expect( box( other, 'field.name.label' ) ).toHaveValue( 'Il tuo nome' );
	await shot( 'translator-conflict', other );
	await box( other, 'field.name.label' ).fill( 'Il tuo cognome' );
	await other.getByRole( 'button', { name: 'Save changes' } ).click();
	await expect.poll( async () => ( await italianOf( id ) )[ 'field.name.label' ] ).toBe( 'Il tuo cognome' );
	// A sentence the server will not take: the reason beside it, what was typed stays.
	const save = /forms(%2F|\/)\d+(%2F|\/)translations/;
	await other.route( save, ( r ) => r.request().method() === 'GET' ? r.continue() : r.fulfill( { status: 400, json: { code: 'liberonda_forms_shape', message: 'An address the original has not.', data: { status: 400, paths: [ 'field.name.help' ] } } } ) );
	await box( other, 'field.name.help' ).fill( 'see http://example.org' );
	await other.getByRole( 'button', { name: 'Save changes' } ).click();
	await expect( row( other, 'field.name.help' ).getByRole( 'alert' ) ).toHaveText( 'An address the original has not.' );
	await expect( box( other, 'field.name.help' ) ).toHaveValue( 'see http://example.org' );
	await shot( 'translator-refused', other );
	await other.unroute( save );
	expect( other.wrong.filter( ( w ) => ! /^(409|400)/.test( w ) ) ).toEqual( [] );
	await other.context().close();
} );
quiet();
