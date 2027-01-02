// Sending from the script when something goes wrong around it: the message is stored once.
const { test, expect } = require( '@playwright/test' );
const { make, unmake, entries, calm, install, uninstall } = require( './site' );

const FIXTURES = `
$forms['plain'] = $make( array( 'title' => 'E2E send', 'fields' => array( $f( 'text', 'who', 'Your name' ) ), 'confirmations' => array( array( 'message' => 'Thank <strong>you</strong>.' ) ) ) );
$pages['plain'] = $page( 'send', $block( 'form', array( 'formId' => $forms['plain'] ) ) );
`;

const SUBMIT = /liberonda-forms(\/|%2F)v1(\/|%2F)submit/;
const URL = '/lbf-p-send/';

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

const count = () => entries( site.forms.plain ).length;

// The names a multipart or an urlencoded body carries for one sending.
const sentBy = ( request ) =>
	Object.fromEntries( [ ...request.postData().matchAll( /(liberonda_forms_try|liberonda_forms_token)(?:"\r\n\r\n|=)([^\r&]*)/g ) ].map( ( found ) => [ found[ 1 ], decodeURIComponent( found[ 2 ] ) ] ) );

async function send( page, who = 'Anna' ) {
	await page.locator( '[name="liberonda_forms[who]"]' ).fill( who );
	await page.locator( '.lbf-submit' ).click();
}

for ( const [ name, policy, shown ] of [
	[ 'allowed', "require-trusted-types-for 'script'", 'strong' ],
	[ 'refused', "require-trusted-types-for 'script'; trusted-types 'none'", null ],
] ) {
	test( `Trusted Types, our policy ${ name }: stored once, thanked`, async ( { page } ) => {
		await page.route( /lbf-p-send/, async ( route ) => {
			const response = await route.fetch();
			await route.fulfill( { response, headers: { ...response.headers(), 'content-security-policy': policy } } );
		} );
		const before = count();
		let posts = 0;
		page.on( 'request', ( request ) => 'POST' === request.method() && ( SUBMIT.test( request.url() ) || request.url().includes( URL ) ) && posts++ );
		await page.goto( URL );
		await send( page );
		await expect( page.locator( '.lbf-confirmation' ) ).toBeVisible();
		if ( shown ) {
			await expect( page.locator( '.lbf-confirmation strong' ) ).toHaveText( 'you' );
		}
		await page.waitForTimeout( 1000 );
		expect( posts ).toBe( 1 );
		expect( count() ).toBe( before + 1 );
	} );
}

test( 'an ok answer without a confirmation is thanked, not sent again', async ( { page } ) => {
	await page.route( SUBMIT, async ( route ) => {
		const response = await route.fetch();
		const answer = await response.json();
		delete answer.confirmation;
		await route.fulfill( { response, json: answer } );
	} );
	const before = count();
	await page.goto( URL );
	await send( page );
	await expect( page.locator( '.lbf-confirmation' ) ).toBeVisible();
	await page.waitForTimeout( 1000 );
	expect( count() ).toBe( before + 1 );
} );

test( 'the script breaks on an answer: the browser posts with the same token and name', async ( { page } ) => {
	const sent = [];
	page.on( 'request', ( request ) => 'POST' === request.method() && sent.push( sentBy( request ) ) );
	await page.route( SUBMIT, ( route ) => route.fulfill( { json: { status: 'invalid', errors: { who: null } } } ) );
	const before = count();
	await page.goto( URL );
	await send( page );
	await expect( page.locator( '.lbf-confirmation' ) ).toBeVisible();
	expect( sent.length ).toBe( 2 );
	expect( sent[ 1 ] ).toEqual( sent[ 0 ] );
	expect( sent[ 1 ].liberonda_forms_try ).toMatch( /^[0-9a-f]{32}$/ );
	expect( count() ).toBe( before + 1 );
} );

for ( const blocked of [ false, true ] ) {
	test( `a dropped connection: the retry has the same name and token${ blocked ? ', none' : '' }`, async ( { page } ) => {
		if ( blocked ) {
			await page.route( /liberonda-forms(\/|%2F)v1(\/|%2F)token/, ( route ) => route.abort() );
		}
		const sent = [];
		await page.route( SUBMIT, ( route ) => {
			sent.push( sentBy( route.request() ) );
			return 1 === sent.length ? route.abort( 'connectionreset' ) : route.continue();
		} );
		await page.goto( URL );
		await send( page );
		await expect( page.locator( '.lbf-summary-errors' ) ).toBeVisible();
		await page.locator( '.lbf-submit' ).click();
		await expect( page.locator( '.lbf-confirmation' ) ).toBeVisible();
		expect( sent.length ).toBe( 2 );
		expect( sent[ 1 ] ).toEqual( sent[ 0 ] );
	} );
}

test( 'answers changed after a failure are a new message with a new token', async ( { page } ) => {
	const sent = [];
	await page.route( SUBMIT, async ( route ) => {
		sent.push( sentBy( route.request() ) );
		if ( 1 === sent.length ) {
			// Stored, and the answer lost on the way.
			await route.fetch();
			return route.abort( 'connectionreset' );
		}
		return route.continue();
	} );
	const before = count();
	await page.goto( URL );
	await send( page );
	await expect( page.locator( '.lbf-summary-errors' ) ).toBeVisible();
	await send( page, 'Bruno' );
	await expect( page.locator( '.lbf-confirmation' ) ).toBeVisible();
	expect( sent[ 1 ].liberonda_forms_try ).not.toBe( sent[ 0 ].liberonda_forms_try );
	expect( sent[ 1 ].liberonda_forms_token ).not.toBe( sent[ 0 ].liberonda_forms_token );
	expect( count() ).toBe( before + 2 );
} );

for ( const type of [ 'message', 'redirect' ] ) {
	test( `mail left waiting is asked to go, after the ${ type }`, async ( { page } ) => {
		const queued = [];
		page.context().on( 'request', ( request ) => /liberonda-forms(\/|%2F)v1(\/|%2F)queue/.test( request.url() ) && queued.push( request.method() ) );
		await page.route( SUBMIT, ( route ) =>
			route.fulfill( { json: { status: 'ok', queue: true, confirmation: 'redirect' === type ? { type, url: URL + '?after=1' } : { type, html: 'Done.' } } } )
		);
		await page.goto( URL );
		await send( page );
		if ( 'redirect' === type ) {
			await page.waitForURL( /after=1/ );
		} else {
			await expect( page.locator( '.lbf-confirmation' ) ).toContainText( 'Done.' );
		}
		await expect.poll( () => queued ).toEqual( [ 'POST' ] );
	} );
}

test( 'coming back after a redirect, the next message has a token of its own', async ( { page } ) => {
	const sent = [];
	let asked = 0;
	page.on( 'request', ( request ) => /liberonda-forms(\/|%2F)v1(\/|%2F)token/.test( request.url() ) && asked++ );
	// An address on the same page: it stays alive, as in the back/forward cache of the browser.
	await page.route( SUBMIT, ( route ) => {
		sent.push( sentBy( route.request() ) );
		return route.fulfill( { json: { status: 'ok', confirmation: { type: 'redirect', url: URL + '#thanks' } } } );
	} );
	await page.goto( URL );
	await send( page );
	await page.waitForURL( /#thanks/ );
	const before = asked;
	// The answer takes a while: the message waits for it and does not ask again.
	await page.route( /liberonda-forms(\/|%2F)v1(\/|%2F)token/, async ( route ) => {
		await new Promise( ( done ) => setTimeout( done, 800 ) );
		await route.continue();
	} );
	await page.evaluate( () => window.dispatchEvent( new PageTransitionEvent( 'pageshow', { persisted: true } ) ) );
	await expect.poll( () => asked ).toBe( before + 1 );
	await send( page, 'Bruno' );
	await expect.poll( () => sent.length ).toBe( 2 );
	expect( sent[ 1 ].liberonda_forms_token ).toBeTruthy();
	expect( sent[ 1 ].liberonda_forms_token ).not.toBe( sent[ 0 ].liberonda_forms_token );
	expect( sent[ 1 ].liberonda_forms_try ).not.toBe( sent[ 0 ].liberonda_forms_try );
	expect( asked ).toBe( before + 1 );
} );
