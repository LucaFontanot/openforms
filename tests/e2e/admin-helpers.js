// Shared by the panel specs: one signed-in page, forms of their own, axe and pictures.
const { test, expect } = require( '@playwright/test' );
const { execFileSync } = require( 'child_process' );
const path = require( 'path' );
const fs = require( 'fs' );

const BASE = process.env.LIBERONDA_FORMS_BASE || 'http://localhost:8150';
const SHOTS = process.env.LIBERONDA_FORMS_SHOTS || '';
const axeSource = fs.readFileSync( require.resolve( 'axe-core/axe.min.js' ), 'utf8' );

let page;
// Forms made by a test, removed when its file ends.
const made = [];
const problems = [];
const name = 'Panel test ' + Date.now();

const go = async ( query, hash = '' ) => {
	await page.goto( 'about:blank' );
	await page.goto( `${ BASE }/wp-admin/admin.php?page=${ query }${ hash }` );
	await expect( page.locator( '#lbf-app > *' ).first() ).toBeVisible();
	await expect( page.locator( '#lbf-app .lbf-a-loading' ) ).toHaveCount( 0 );
};

const shot = async ( label, on = page ) => {
	if ( ! SHOTS ) {
		return;
	}
	const width = on.viewportSize().width;
	for ( const [ w, h ] of [ [ 1280, 800 ], [ 390, 844 ] ] ) {
		await on.setViewportSize( { width: w, height: h } );
		await on.waitForTimeout( 250 );
		await on.screenshot( { path: path.join( SHOTS, `${ w }-${ label }.png` ), fullPage: w < 500 } );
	}
	await on.setViewportSize( { width, height: 800 } );
};

const axe = async ( label, include = '#lbf-app', on = page ) => {
	// Entrance animations would be measured half transparent.
	await on.waitForTimeout( 400 );
	await on.addScriptTag( { content: axeSource } );
	const found = await on.evaluate( async ( selector ) => {
		const result = await window.axe.run( selector, { runOnly: [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice' ], rules: { region: { enabled: false } } } );
		return result.violations.map( ( v ) => `${ v.id }: ${ v.nodes.slice( 0, 4 ).map( ( n ) => n.target.join( ' ' ) ).join( ' | ' ) }` );
	}, include );
	expect( found, `axe on ${ label }` ).toEqual( [] );
};

const keys = () => page.locator( '.lbf-a-canvas__grid > li .lbf-a-card__label > span:nth-child(2)' ).allTextContents();

const wp = ( code ) => execFileSync( 'docker', [ 'compose', '-f', path.join( __dirname, '../env/docker-compose.yml' ), 'exec', '-T', 'cli', 'wp', 'eval', code ], { encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'pipe' ] } ).trim();

const api = ( route, options = {} ) => page.evaluate( ( [ r, o ] ) => window.wp.apiFetch( { path: '/liberonda-forms/v1/admin' + r, ...o } ), [ route, options ] );

const field = ( id, type, key, label, more = {} ) => ( { id, type, key, label, logic: [], ...more } );
const choice = ( value, label ) => ( { value, label, when: null } );
const sample = () => [
	field( 'f1', 'radio', 'topic', 'Topic', { options: [ choice( 'sales', 'Sales' ), choice( 'help', 'Help' ) ] } ),
	field( 'f2', 'text', 'why', 'Why', { logic: [ { action: 'show', when: { match: 'all', rules: [ { field: 'topic', part: '', op: 'is', value: 'sales' } ] } } ] } ),
	field( 'f3', 'email', 'email', 'E-mail' ),
];

const create = async ( title, fields, open = true, extra = {} ) => {
	await go( 'liberonda-forms' );
	const out = await api( '/forms', { method: 'POST', data: { doc: { title, fields, ...extra } } } );
	made.push( out.id );
	if ( open ) {
		await go( 'liberonda-forms&form=' + out.id );
	}
	return out.id;
};
const read = ( id ) => api( `/forms/${ id }` );
const button = ( label ) => page.getByRole( 'button', { name: label, exact: true } );
// The button is off while the form is being sent too: the words beside the title say when it is done.
const saved = async () => {
	await expect( button( 'Save' ) ).toBeDisabled();
	await expect( page.locator( '.lbf-a-editor__state', { hasText: /Saving|Not saved/ } ) ).toHaveCount( 0 );
};
// The panel may have saved by itself a moment before: then there is nothing left to press.
const store = async () => {
	await page.keyboard.press( 'Control+s' );
	await saved();
};
// A tab of the settings of a field: Content, Style, Rules, Advanced.
const side = ( label ) => page.locator( '.lbf-a-inspector' ).getByRole( 'tab', { name: label } ).click();
// A closed group of settings, opened.
const fold = async ( id, on = page ) => {
	const head = on.locator( `[data-lbf-a-fold="${ id }"] > h3 button` );
	if ( ( await head.getAttribute( 'aria-expanded' ) ) !== 'true' ) {
		await head.click();
	}
};
const notBody = () => expect.poll( () => page.evaluate( () => document.activeElement !== document.body ) ).toBe( true );
const pick = ( label ) => page.locator( '.lbf-a-card__pick' ).filter( { has: page.locator( '.lbf-a-card__label > span:nth-child(2)' ).getByText( label, { exact: true } ) } ).click();
const more = async () => {
	const box = page.locator( 'details.lbf-a-more' ).filter( { has: page.locator( '> summary', { hasText: 'More options' } ) } ).first();
	if ( ( await box.getAttribute( 'open' ) ) === null ) {
		await box.locator( '> summary' ).click();
	}
};
const mine = async () => {
	for ( const id of made.splice( 0 ) ) {
		await api( `/forms/${ id }`, { method: 'DELETE' } ).catch( () => {} );
	}
};

// The sign-in page moves the focus to the name after a moment: typed too early, the password lands there.
const signIn = async ( on, login, secret ) => {
	await on.goto( `${ BASE }/wp-login.php` );
	await on.waitForFunction( () => document.activeElement && document.activeElement.id === 'user_login' );
	await on.fill( '#user_login', login );
	await on.fill( '#user_pass', secret );
	await on.click( '#wp-submit' );
	await on.waitForURL( /wp-admin/ );
};

const open = async ( browser ) => {
	page = await browser.newPage( { viewport: { width: 1280, height: 800 }, reducedMotion: 'reduce' } );
	page.on( 'pageerror', ( e ) => problems.push( e.message ) );
	// A draft has no public token; the script of the preview frame asks for one anyway.
	page.on( 'console', ( m ) => m.type() === 'error' && ! /favicon/.test( m.text() ) && ! /liberonda-forms\/v1\/token\//.test( m.location().url ) && problems.push( m.text() ) );
	await signIn( page, 'admin', 'admin' );
	return page;
};

const close = async () => {
	await go( 'liberonda-forms' );
	await mine().catch( () => {} );
	await page.close();
};

// Last test of every file.
const quiet = () => test( 'raises no script error', async () => {
	// The one refusal expected: the script planted in the stored mail of case 28.
	expect( problems.filter( ( p ) => ! /Failed to load resource|Blocked script execution in 'about:srcdoc'/.test( p ) ) ).toEqual( [] );
} );

// A second page signed in as a throwaway user whose panel is Italian.
const italian = async ( browser ) => {
	const login = 'italian' + Date.now();
	const secret = 'local-test-' + Math.random().toString( 36 ).slice( 2 );
	const user = Number( wp( `$u = wp_insert_user( array( 'user_login' => '${ login }', 'user_pass' => '${ secret }', 'role' => 'administrator', 'locale' => 'it_IT' ) ); echo $u;` ) );
	const other = await browser.newPage( { reducedMotion: 'reduce' } );
	await signIn( other, login, secret );
	const gone = async () => {
		await other.close();
		wp( `require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user( ${ user } );` );
	};
	return { other, gone };
};

module.exports = { signIn, italian, test, expect, path, BASE, SHOTS, name, made, open, close, quiet, go, shot, axe, keys, wp, api, field, choice, sample, create, read, button, saved, store, side, fold, notBody, pick, more, mine };
