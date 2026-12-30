// The page of the integrations, a service in a form from key to test, a captcha on a page.
// Services are invented by tests/fixtures/opf-fake-services; changes site settings and puts them back.
const { execFileSync } = require( 'child_process' );
const { test, expect, path, BASE, name, open, close, quiet, go, shot, axe, wp, api, field, create, read } = require( './admin-helpers' );

test.describe.configure( { mode: 'serial' } );

const cli = ( ...args ) => execFileSync( 'docker', [ 'compose', '-f', path.join( __dirname, '../env/docker-compose.yml' ), 'exec', '-T', 'cli', ...args ], { stdio: 'ignore' } );
const FAKE = 'wp-content/mu-plugins/opf-fake-services.php';
const TOUCHED = [ 'webhook', 'mailchimp', 'turnstile', '@webhook', '@mailchimp', '@turnstile', '@captcha' ].map( ( id ) => 'opf_integration_' + id );
let page, form, kept;

const asked = () => JSON.parse( wp( `echo wp_json_encode( (array) get_option( 'opf_fake_services', array() ) );` ) );
const drawer = () => page.locator( '.of-modal--drawer' );

test.beforeAll( async ( { browser } ) => {
	cli( 'cp', 'wp-content/plugins/openforms/tests/fixtures/opf-fake-services/opf-fake-services.php', FAKE );
	kept = wp( `echo base64_encode( wp_json_encode( array_map( 'get_option', array( ${ TOUCHED.map( ( n ) => `'${ n }'` ).join( ',' ) } ) ) ) );` );
	wp( `foreach ( array( ${ TOUCHED.map( ( n ) => `'${ n }'` ).join( ',' ) }, 'opf_fake_services' ) as $n ) { delete_option( $n ); }` );
	page = await open( browser );
	await go( 'openforms' );
	form = await create( `${ name } integrations`, [ field( 'f1', 'name', 'name', 'Your name' ), field( 'f2', 'email', 'email', 'Email' ), field( 'f3', 'text', 'company', 'Company' ), field( 'f4', 'privacy', 'ok', 'I agree' ) ] );
} );
test.afterAll( async () => {
	wp( `$k = json_decode( base64_decode( '${ kept }' ), true ); foreach ( array( ${ TOUCHED.map( ( n ) => `'${ n }'` ).join( ',' ) } ) as $i => $n ) { false === $k[ $i ] ? delete_option( $n ) : update_option( $n, $k[ $i ] ); } delete_option( 'opf_fake_services' );` );
	cli( 'rm', '-f', FAKE );
	await close();
} );

test( 'the page: search, kinds, and nothing connected', async () => {
	await go( 'openforms-integrations' );
	await expect( page.getByRole( 'heading', { name: 'E-mail marketing' } ) ).toBeVisible();
	expect( await page.locator( '.of-service' ).count() ).toBeGreaterThan( 60 );
	await axe( 'integrations-page' );
	await shot( 'integrations-page' );
	await page.getByRole( 'searchbox' ).fill( 'mailch' );
	await expect( page.locator( '.of-service' ) ).toHaveCount( 1 );
	await page.getByRole( 'searchbox' ).fill( 'no such thing' );
	await expect( page.getByText( 'No service with this name' ) ).toBeVisible();
	await page.getByRole( 'searchbox' ).fill( '' );
	await page.getByRole( 'button', { name: /^Chat/ } ).click();
	await expect( page.locator( '[data-of-service="slack"]' ) ).toBeVisible();
	await expect( page.locator( '[data-of-service="mailchimp"]' ) ).toHaveCount( 0 );
} );

test( 'connecting: the key is tested when it is saved, and never shown again', async () => {
	await go( 'openforms-integrations' );
	await page.locator( '[data-of-service="mailchimp"]' ).click();
	await expect( drawer().getByRole( 'heading', { name: 'How to connect it' } ) ).toBeVisible();
	await drawer().getByLabel( 'API key', { exact: true } ).fill( 'not-a-real-key-us21' );
	await drawer().getByRole( 'button', { name: 'Save', exact: true } ).click();
	await expect( drawer() ).toContainText( 'It works' );
	await expect( drawer() ).toContainText( 'Connected' );
	await expect( drawer().getByLabel( 'API key', { exact: true } ) ).toHaveValue( '' );
	await axe( 'integration-drawer', '.of-modal' );
	await shot( 'integration-drawer' );
	await drawer().getByRole( 'button', { name: 'Close' } ).click();
	await expect( page.getByRole( 'region', { name: 'Connected to this site' } ).locator( '[data-of-service="mailchimp"]' ) ).toBeVisible();
} );

test( 'in a form: values are filled in, the mapping is matched, a test shows the request', async () => {
	await go( `openforms&form=${ form }`, '#integrations' );
	await page.getByRole( 'button', { name: 'Add integration' } ).click();
	await page.locator( '.of-picker [data-of-service="mailchimp"]' ).click();
	const feed = page.locator( '[data-of-feed="mailchimp"]' );
	await expect( feed ).toContainText( 'Not complete' );
	await expect( feed.getByRole( 'textbox', { name: 'E-mail address' } ) ).toHaveValue( '{field:email}' );
	await feed.getByLabel( 'Audience' ).selectOption( { label: 'Newsletter' } );
	await feed.getByRole( 'button', { name: 'Match fields with the same name' } ).click();
	await expect( feed.locator( '.of-mapping li' ) ).toHaveCount( 2 );
	await feed.getByLabel( 'Only with the consent of the person' ).selectOption( 'ok' );
	await feed.getByRole( 'button', { name: 'Send a test with sample data' } ).click();
	await expect( feed.locator( '.of-try .of-notice--ok' ) ).toBeVisible();
	await expect( feed.locator( '.of-try' ) ).not.toContainText( 'was not met' );
	await feed.locator( '.of-try__request summary' ).first().click();
	await expect( feed.locator( '.of-try__request' ).first() ).toContainText( 'api.mailchimp.com' );
	await expect( feed ).not.toContainText( 'not-a-real-key' );
	await axe( 'form-integrations' );
	await shot( 'form-integrations' );
	await page.keyboard.press( 'Control+s' );
	await expect.poll( async () => ( ( await read( form ) ).doc.integrations.mailchimp || { feeds: [] } ).feeds.map( ( f ) => [ f.values.list, f.consent, f.custom ] ) ).toEqual( [ [ 'abc', 'ok', [ { name: 'FNAME', value: '{field:name.first}' }, { name: 'COMPANY', value: '{field:company}' } ] ] ] );
} );

test( 'a webhook that fails is shown with a way to try again', async () => {
	await api( '/integrations/webhook/settings', { method: 'PUT', data: { values: { channels: [ { name: 'Broken', url: 'https://hooks.opf.example/broken' } ] } } } );
	const channel = ( await api( '/integrations/webhook/settings' ) ).values.channels[ 0 ];
	expect( channel.url ).toBe( '' );
	const now = await read( form );
	await api( `/forms/${ form }`, { method: 'PUT', data: { revision: now.revision, doc: { ...now.doc, integrations: { webhook: { enabled: true, settings: {}, feeds: [ { id: 's0000aa', name: 'Mine', enabled: true, action: 'send', values: { channel: channel.id } } ] } } } } } );
	const entry = Number( wp( `OpenForms\\Forms::publish( ${ form } ); $e = OpenForms\\Api\\Entries::submit( ${ form }, array( 'name' => array( 'first' => 'Anna', 'last' => 'B' ), 'email' => 'anna@example.test', 'ok' => '1' ), array( 'spam_check' => false ) ); OpenForms\\Integrations::run(); echo is_wp_error( $e ) ? $e->get_error_message() : ( is_array( $e ) ? ( isset( $e['entry_id'] ) ? $e['entry_id'] : $e['id'] ) : $e );` ) );
	expect( entry ).toBeGreaterThan( 0 );
	await go( `openforms-entries&entry=${ entry }` );
	const run = page.locator( 'li[data-of-integration="webhook:s0000aa"]' );
	await expect( run ).toContainText( 'Webhook: Mine' );
	await expect( run ).toContainText( 'Failed' );
	await run.getByRole( 'button', { name: /Try again/ } ).click();
	await expect( run ).toContainText( 'Waiting' );
	await go( 'openforms-integrations&service=webhook' );
	await expect( drawer().getByRole( 'heading', { name: 'Recent activity' } ) ).toBeVisible();
	expect( asked().some( ( a ) => a.url.includes( 'hooks.opf.example/broken' ) && a.body.includes( 'Anna' ) ) ).toBe( true );
} );

test( 'a captcha: waits for consent, is checked, is asked again, and may be blocked', async ( { browser } ) => {
	await api( '/integrations/turnstile/settings', { method: 'PUT', data: { values: { site_key: 'site', secret_key: 'secret' } } } );
	const now = await read( form );
	await api( `/forms/${ form }`, { method: 'PUT', data: { revision: now.revision, doc: { ...now.doc, integrations: {}, fields: now.doc.fields.filter( ( f ) => f.key === 'email' ), settings: { ...now.doc.settings, captcha: { provider: 'turnstile', load: 'consent' } } } } } );
	const url = wp( `OpenForms\\Forms::publish( ${ form } ); $id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => '${ name }', 'post_content' => '[openforms id="${ form }"]' ) ); echo $id;` );
	const context = await browser.newContext();
	try {
		let token = 'bad-token';
		let loaded = 0;
		await context.route( 'https://challenges.cloudflare.com/**', ( route ) => {
			loaded++;
			const ready = new URL( route.request().url() ).searchParams.get( 'onload' );
			return route.fulfill( { contentType: 'text/javascript', body: `window.turnstile = { render: ( el, o ) => { window.again = () => setTimeout( () => o.callback( '${ token }' ), 20 ); el.textContent = 'fake check'; window.again(); return 1; }, reset: () => { window.resets = ( window.resets || 0 ) + 1; } }; window[ '${ ready }' ]();` } );
		} );
		const visitor = await context.newPage();
		await visitor.goto( `${ BASE }/?page_id=${ url }` );
		await expect( visitor.getByRole( 'button', { name: 'Allow and load the check' } ) ).toBeVisible();
		expect( loaded ).toBe( 0 );
		await visitor.getByLabel( /Email/ ).fill( 'anna@example.test' );
		await visitor.waitForTimeout( 3500 );
		await visitor.locator( '.opf-submit' ).click();
		await expect( visitor.locator( '.opf-captcha + .opf-extra-error' ) ).toContainText( 'Please complete the check' );
		await visitor.getByRole( 'button', { name: 'Allow and load the check' } ).click();
		await expect( visitor.getByText( 'fake check' ) ).toBeVisible();
		expect( loaded ).toBe( 1 );
		await visitor.waitForTimeout( 100 );
		await visitor.locator( '.opf-submit' ).click();
		await expect( visitor.locator( '.opf-captcha + .opf-extra-error' ) ).toContainText( 'complete it again' );
		token = 'good-token';
		await visitor.reload();
		await visitor.getByRole( 'button', { name: 'Allow and load the check' } ).click();
		await expect( visitor.getByText( 'fake check' ) ).toBeVisible();
		await visitor.getByLabel( /Email/ ).fill( 'anna@example.test' );
		await visitor.waitForTimeout( 3500 );
		// A mistake found on the page was never sent: the check that was passed still counts.
		await visitor.getByLabel( /Email/ ).fill( 'anna@' );
		await visitor.locator( '.opf-submit' ).click();
		await expect( visitor.locator( '.opf-summary-errors' ) ).toBeVisible();
		expect( await visitor.evaluate( () => window.resets || 0 ) ).toBe( 0 );
		await visitor.getByLabel( /Email/ ).fill( 'anna@example.test' );
		await visitor.locator( '.opf-submit' ).click();
		await expect( visitor.locator( '.opf-submit' ) ).toBeHidden();
	} finally {
		await context.close();
		wp( `wp_delete_post( ${ url }, true );` );
	}
} );

quiet();
