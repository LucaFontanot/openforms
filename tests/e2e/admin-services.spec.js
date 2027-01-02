// AI assistants, integrations of other plugins, history, fields of a plugin that is off, retry.
// Changes site settings (put back): does not run beside files that use the settings.
const { execFileSync } = require( 'child_process' );
const { signIn, test, expect, path, BASE, name, open, close, quiet, go, shot, axe, wp, api, field, create, read } = require( './admin-helpers' );

test.describe.configure( { mode: 'serial' } );

const cli = ( ...args ) => execFileSync( 'docker', [ 'compose', '-f', path.join( __dirname, '../env/docker-compose.yml' ), 'exec', '-T', 'cli', ...args ], { stdio: 'ignore' } );
const LOADER = 'wp-content/mu-plugins/liberonda-forms-crm-loader.php';
const login = 'lbftr' + Date.now();
const secret = 'local-test-' + Math.random().toString( 36 ).slice( 2 );
let admin, page, user, before, form;

test.beforeAll( async ( { browser } ) => {
	cli( 'cp', 'wp-content/plugins/liberonda-forms/tests/fixtures/liberonda-forms-crm-loader/liberonda-forms-crm-loader.php', LOADER );
	admin = await open( browser );
	await go( 'liberonda-forms' );
	before = ( await api( '/settings' ) ).ai;
	user = Number( wp( `echo wp_insert_user( array( 'user_login' => '${ login }', 'user_pass' => '${ secret }', 'role' => 'administrator', 'user_email' => '${ login }@example.test' ) );` ) );
	const context = await browser.newContext( { viewport: { width: 1280, height: 800 }, reducedMotion: 'reduce' } );
	page = await context.newPage();
	page.wrong = [];
	page.on( 'pageerror', ( e ) => page.wrong.push( e.message ) );
	page.on( 'response', ( r ) => r.status() >= 400 && /liberonda-forms/.test( r.url() ) && page.wrong.push( r.status() + ' ' + r.url() ) );
	await signIn( page, login, secret );
	form = await create( `${ name } services`, [ field( 'f1', 'text', 'name', 'Your name' ), field( 'f2', 'nobodys', 'stars', 'Your stars' ) ] );
} );
test.afterAll( async () => {
	await api( '/settings', { method: 'PUT', data: { ai: before } } );
	cli( 'rm', '-f', LOADER );
	wp( `delete_option( 'liberonda_forms_integration_sample-crm' ); require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( ${ user } );` );
	await close();
} );

const to = async ( on, query, hash = '' ) => {
	await on.goto( 'about:blank' );
	await on.goto( `${ BASE }/wp-admin/admin.php?page=${ query }${ hash }` );
	await on.locator( '#lbf-app > *' ).first().waitFor();
};

test( 'without a plugin that adds an integration nothing about other plugins appears', async () => {
	await to( admin, 'liberonda-forms-integrations' );
	await expect( admin.locator( '[data-lbf-a-service="webhook"]' ) ).toBeVisible();
	await expect( admin.getByRole( 'button', { name: /Other plugins/ } ) ).toHaveCount( 0 );
	await to( admin, `liberonda-forms&form=${ form }`, '#integrations' );
	await expect( admin.getByText( 'Entries stay on this site' ) ).toBeVisible();
	await expect( admin.getByRole( 'heading', { name: 'Other plugins' } ) ).toHaveCount( 0 );
} );

test( 'assistants: the state is said, reading answers carries its warning', async () => {
	await api( '/settings', { method: 'PUT', data: { ai: { enabled: true, entries: false } } } );
	await to( page, 'liberonda-forms-settings', '#assistants' );
	const state = page.getByRole( 'status' ).filter( { hasText: 'With these choices' } );
	await expect( state ).toContainText( 'cannot read any answer' );
	await expect( page.getByText( 'Name it in your privacy policy' ) ).toHaveCount( 0 );
	await page.getByRole( 'checkbox', { name: /read the answers/ } ).or( page.getByRole( 'switch', { name: /read the answers/ } ) ).check();
	await expect( page.getByText( 'Name it in your privacy policy' ) ).toBeVisible();
	await expect( state ).toContainText( 'and read answers' );
	await axe( 'assistants', '#lbf-app', page );
	await shot( 'assistants', page );
	await page.getByRole( 'button', { name: 'Save changes' } ).click();
	await expect.poll( async () => ( await api( '/settings' ) ).ai.entries ).toBe( true );
} );

test( 'site settings of an integration: the secret is never shown, empty keeps, remove clears', async () => {
	await to( page, 'liberonda-forms-integrations' );
	await page.locator( '[data-lbf-a-service="sample-crm"]' ).last().click();
	const own = page.locator( '.lbf-a-drawer[data-lbf-a-integration="sample-crm"]' );
	const key = own.getByLabel( 'API key', { exact: true } );
	const account = own.getByLabel( 'Account', { exact: true } );
	await expect( own ).toContainText( 'None is stored.' );
	await key.fill( 'not-a-real-key' );
	await own.getByRole( 'button', { name: 'Save', exact: true } ).click();
	await expect( own ).toContainText( 'One is stored and is never shown.' );
	await expect( key ).toHaveValue( '' );
	// The connection is still being tried: Enter does nothing while the button is busy.
	await expect( own.locator( 'button[aria-busy]' ) ).toHaveCount( 0 );
	await account.fill( 'north' );
	await account.press( 'Enter' );
	await expect( own.getByRole( 'button', { name: 'Save', exact: true } ) ).toBeDisabled();
	await expect( own ).toContainText( 'One is stored' );
	await axe( 'integrations', '.lbf-a-modal', page );
	await shot( 'integrations', page );
	await own.getByRole( 'button', { name: /Remove the stored/ } ).click();
	await expect( own ).toContainText( 'Will be removed when you save.' );
	await own.getByRole( 'button', { name: 'Save', exact: true } ).click();
	await expect( own ).toContainText( 'None is stored.' );
	await expect( account ).toHaveValue( 'north' );
} );

test( 'per form: switch, warning, choice saved; history; a field of a plugin that is off stays', async () => {
	await to( page, `liberonda-forms&form=${ form }`, '#integrations' );
	const own = page.locator( '.lbf-a-connection[data-lbf-a-integration="sample-crm"]' );
	await own.getByRole( 'checkbox', { name: /Sample CRM/ } ).or( own.getByRole( 'switch', { name: /Sample CRM/ } ) ).check();
	await expect( own ).toContainText( 'This service is not set up yet' );
	await own.getByLabel( 'List', { exact: true } ).selectOption( 'customers' );
	await expect( own.getByLabel( /Never offered/ ) ).toHaveCount( 0 );
	await axe( 'form-services', '#lbf-app', page );
	await shot( 'form-services', page );
	await page.keyboard.press( 'Control+s' );
	await expect.poll( async () => ( await read( form ) ).doc.integrations[ 'sample-crm' ] ).toEqual( { enabled: true, settings: { list: 'customers' } } );
	await page.getByRole( 'tab', { name: 'Settings' } ).click();

	await page.getByText( 'Changes made by AI assistants' ).click();
	await expect( page.getByText( 'Nothing yet.' ) ).toBeVisible();
	wp( `wp_set_current_user( ${ user } ); Liberonda\\Forms\\Form_Log::add( ${ form }, 'Added a field, through an AI assistant' );` );
	await page.getByText( 'Changes made by AI assistants' ).click();
	await page.getByText( 'Changes made by AI assistants' ).click();
	await expect( page.locator( '.lbf-a-history-box li' ) ).toContainText( 'Added a field, through an AI assistant' );
	await shot( 'form-history', page );

	await page.getByRole( 'tab', { name: 'Build' } ).click();
	const card = page.locator( '.lbf-a-card', { hasText: 'Your stars' } );
	await expect( card.locator( '.lbf-a-card__pick' ) ).toContainText( 'needs a plugin that is not active' );
	await card.locator( '.lbf-a-card__pick' ).click();
	await expect( page.getByRole( 'heading', { name: 'Field of another plugin' } ) ).toBeVisible();
	await axe( 'unknown-field', '#lbf-app', page );
	await shot( 'unknown-field', page );
	await page.locator( '.lbf-a-card__pick', { hasText: 'Your name' } ).click();
	await page.getByRole( 'textbox', { name: 'Label', exact: true } ).fill( 'Full name' );
	await page.keyboard.press( 'Control+s' );
	await expect.poll( async () => ( await read( form ) ).doc.fields.map( ( f ) => `${ f.type }:${ f.label }` ) ).toEqual( [ 'text:Full name', 'nobodys:Your stars' ] );
	await card.locator( '.lbf-a-card__pick' ).click();
	await card.getByRole( 'button', { name: /Delete|Remove/ } ).first().click();
	await expect( card ).toHaveCount( 0 );
} );

test( 'an entry whose integration failed can be tried again', async () => {
	const entry = Number( wp( `global $wpdb; $wpdb->insert( $wpdb->prefix . 'liberonda_forms_entries', array( 'form_id' => ${ form }, 'status' => 'new', 'lang' => 'en_US', 'created_at' => current_time( 'mysql', true ) ) ); $e = $wpdb->insert_id; $wpdb->insert( $wpdb->prefix . 'liberonda_forms_jobs', array( 'entry_id' => $e, 'form_id' => ${ form }, 'integration' => 'sample-crm', 'status' => 'failed', 'attempts' => 5, 'last_error' => 'Service unavailable', 'next_at' => current_time( 'mysql', true ), 'created_at' => current_time( 'mysql', true ) ) ); echo $e;` ) );
	try {
		await to( page, `liberonda-forms-entries&entry=${ entry }` );
		const run = page.locator( 'li[data-lbf-a-integration="sample-crm"]' );
		await expect( run ).toContainText( 'Failed' );
		await expect( run ).toContainText( 'Service unavailable' );
		await axe( 'entry-failed', '#lbf-app', page );
		await shot( 'entry-failed', page );
		await run.getByRole( 'button', { name: /Try again/ } ).click();
		await expect( run ).toContainText( 'Waiting' );
		await expect( run.getByRole( 'button' ) ).toHaveCount( 0 );
	} finally {
		wp( `Liberonda\\Forms\\Entries::delete( ${ entry } );` );
	}
	expect( page.wrong ).toEqual( [] );
} );

quiet();
