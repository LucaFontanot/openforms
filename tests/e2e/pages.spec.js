// Public pages and blocks in the situations a real site puts them in: caches, optimisers,
// firewalls, other forms around them, old tabs. It makes its own forms and pages.
const { test, expect } = require( '@playwright/test' );
const { php, make, unmake, entries, calm, install, uninstall, editorPreferences } = require( './site' );
const { signIn } = require( './admin-helpers' );

const THEMES = [ 'twentytwentyfive', 'twentytwentyone' ];
let site;

const FIXTURES = `
$forms['contact'] = $c = $make( $contact_doc );
$choices = array(
	array( 'value' => 'alpha', 'label' => 'Alpha' ),
	array( 'value' => 'beta', 'label' => 'Beta', 'when' => $when( 'sw', 'yes' ) ),
);
$forms['choices'] = $o = $make( array( 'title' => 'E2E pages choices', 'fields' => array(
	$f( 'text', 'sw', 'Switch' ),
	$f( 'radio', 'r', 'Radio', $req + array( 'options' => $choices ) ),
	$f( 'select', 's', 'Select', $req + array( 'options' => $choices ) ),
	$f( 'checkboxes', 'c', 'Checks', $req + array( 'options' => $choices ) ),
), 'confirmations' => array( array( 'message' => 'Chosen.' ) ) ) );
$forms['limits'] = $l = $make( array( 'title' => 'E2E pages limits', 'fields' => array(
	$f( 'text', 'short', 'Short', array( 'maxlength' => 5 ) ),
	$f( 'date', 'day', 'Day', array( 'min' => 'today', 'max' => '+30 days' ) ),
	$f( 'daterange', 'stay', 'Stay', array( 'min' => 'today' ) ),
	$f( 'text', 'other', 'Other', $req ),
) ) );
$forms['looks'] = $k = $make( array( 'title' => 'E2E pages looks', 'fields' => array( $f( 'text', 'who', 'Name', $req ), $f( 'text', 'two', 'Second' ) ) ) );
$forms['pages'] = $pg = $make( array( 'title' => 'E2E pages steps', 'settings' => array( 'progress' => 'steps' ), 'fields' => array(
	$f( 'radio', 'kind', 'Kind', array( 'options' => array( array( 'value' => 'p', 'label' => 'P' ), array( 'value' => 'c', 'label' => 'C' ) ) ) ),
	$f( 'text', 'company', 'Company', array( 'logic' => array( array( 'action' => 'show', 'when' => $when( 'kind', 'c' ) ) ) ) ),
	$f( 'page', 'second', 'Second' ),
	$f( 'text', 'notes', 'Notes' ),
) ) );

$forms['hiding'] = $hd = $make( array( 'title' => 'E2E pages hiding', 'fields' => array(
	$f( 'text', 'hb', 'Hide B' ),
	$f( 'page', 'pa', 'A', array( 'logic' => array( array( 'action' => 'hide', 'when' => $when( 'ha', 'x' ) ) ) ) ),
	$f( 'text', 'a', 'In A' ),
	$f( 'page', 'pb', 'B', array( 'logic' => array( array( 'action' => 'hide', 'when' => $when( 'hb', 'x' ) ) ) ) ),
	$f( 'text', 'ha', 'Hide A' ),
	$f( 'page', 'pc', 'C' ),
	$f( 'text', 'c', 'In C' ),
) ) );

$parts = static function ( $form ) use ( $block, $ids ) {
	$out = '';
	foreach ( $ids( $form ) as $id ) {
		$out .= $block( 'field', array( 'formId' => $form, 'fieldId' => $id ) );
	}
	return $out . $block( 'submit', array( 'formId' => $form ) );
};
$outer = static function ( $inner ) {
	return '<!-- wp:html --><form id="outer" action="/"><input name="s"><!-- /wp:html -->' . $inner . '<!-- wp:html --></form><!-- /wp:html -->';
};
$pages['whole']       = $page( 'whole', $block( 'form', array( 'formId' => $c ) ) );
$pages['shortcodes']  = $page( 'shortcodes', '[liberonda_forms_part form="' . $c . '" part="messages"][liberonda_forms_part form="' . $c . '" part="field" key="who"][liberonda_forms_part form="' . $c . '" part="field" key="email"][liberonda_forms_part form="' . $c . '" part="field" key="message"][liberonda_forms_part form="' . $c . '" part="field" key="privacy"][liberonda_forms_part form="' . $c . '" part="submit"]' );
$pages['parts']       = $page( 'parts', $block( 'form', array( 'formId' => $c, 'parts' => true ), $block( 'messages', array( 'formId' => $c ) ) . $parts( $c ) ) );
$pages['nestedparts'] = $page( 'nestedparts', $outer( $parts( $c ) ) );
$pages['nestedwhole'] = $page( 'nestedwhole', $outer( $block( 'form', array( 'formId' => $c ) ) ) );
$pages['mixed']       = $page( 'mixed', $block( 'form', array( 'formId' => $c ) ) . '[liberonda_forms_part form="' . $c . '" part="field" key="who"][liberonda_forms_part form="' . $c . '" part="field" key="email"][liberonda_forms_part form="' . $c . '" part="field" key="message"][liberonda_forms_part form="' . $c . '" part="field" key="privacy"][liberonda_forms_part form="' . $c . '" part="submit"]' );
$pages['two']         = $page( 'two', $block( 'form', array( 'formId' => $c ) ) . $block( 'form', array( 'formId' => $c ) ) );
$pages['choices']     = $page( 'choices', $block( 'form', array( 'formId' => $o ) ) );
$pages['limits']      = $page( 'limits', $block( 'form', array( 'formId' => $l ) ) );
$pages['hiding']      = $page( 'hiding', $block( 'form', array( 'formId' => $hd ) ) );
$pages['steps']       = $page( 'steps', $block( 'form', array( 'formId' => $pg ) ) );
$by   = $ids( $c );
$rule = array( 'match' => 'all', 'rules' => array( array( 'field' => $by['who'], 'op' => 'is', 'value' => 'company' ) ) );
$fb   = static function ( $key ) use ( $block, $c, $by ) {
	return $block( 'field', array( 'formId' => $c, 'fieldId' => $by[ $key ] ) );
};
$pages['condition'] = $page( 'condition', $block( 'form', array( 'formId' => $c, 'parts' => true ), $fb( 'who' ) . $block( 'condition', array( 'formId' => $c, 'when' => $rule ), $fb( 'message' ) ) . $fb( 'email' ) . $fb( 'privacy' ) . $block( 'submit', array( 'formId' => $c ) ) ) );
foreach ( array( 'clean', 'soft', 'contrast' ) as $preset ) {
	$pages[ $preset ] = $page( $preset, $block( 'form', array( 'formId' => $k, 'design' => array( 'preset' => $preset ) ) ) );
}
`;

test.beforeAll( () => {
	install();
	site = make( FIXTURES );
} );
test.afterAll( () => {
	unmake( site );
	uninstall();
} );
test.beforeEach( () => calm() );

const url = ( name, query = '' ) => `/lbf-p-${ name }/${ query ? '?' + query : '' }`;
const control = ( page, key, nth = 0 ) => page.locator( `[name="liberonda_forms[${ key }]"]` ).nth( nth );
const send = ( page, nth = 0 ) => page.locator( '.lbf-submit' ).nth( nth );
const count = () => entries( site.forms.contact ).length;
const noScript = async ( browser ) => ( await browser.newContext( { javaScriptEnabled: false } ) ).newPage();

async function open( page, address ) {
	await page.goto( address );
	await expect( page.locator( '.lbf-js' ).first() ).toBeAttached();
}

async function fill( page, who = 'Anna Verdi' ) {
	await control( page, 'who' ).fill( who );
	await control( page, 'email' ).fill( 'anna@example.test' );
	await control( page, 'message' ).fill( 'Hello, I would like some information about opening hours.' );
	await page.locator( '[name="liberonda_forms[privacy]"][type="checkbox"]' ).first().check();
}

test( 'choices with rules follow the answers', async ( { page } ) => {
	await open( page, url( 'choices' ) );
	const state = () =>
		page.evaluate( () => [ ...document.querySelectorAll( '[name^="liberonda_forms[r]"], [name^="liberonda_forms[c]"], [name="liberonda_forms[s]"] option' ) ]
			.filter( ( el ) => el.value )
			.map( ( el ) => `${ el.value }:${ el.disabled ? 'off' : 'on' }` )
			.join( ' ' ) );
	expect( await state() ).toBe( 'alpha:on beta:off alpha:on beta:off alpha:on beta:off' );
	await control( page, 'sw' ).fill( 'yes' );
	expect( await state() ).toBe( 'alpha:on beta:on alpha:on beta:on alpha:on beta:on' );
	await page.locator( '[name="liberonda_forms[r]"][value="beta"]' ).check();
	await control( page, 's' ).selectOption( 'beta' );
	await page.locator( '[name="liberonda_forms[c][]"][value="beta"]' ).check();
	await send( page ).click();
	await expect( page.locator( '.lbf-confirmation' ) ).toContainText( 'Chosen.' );
	expect( entries( site.forms.choices )[ 0 ] ).toMatchObject( { r: 'beta', s: 'beta', c: [ 'beta' ] } );
} );

test( 'choices a rule takes away are forgotten, the others stay', async ( { page } ) => {
	await open( page, url( 'choices' ) );
	await control( page, 'sw' ).fill( 'yes' );
	await control( page, 's' ).selectOption( 'beta' );
	await control( page, 'sw' ).fill( 'no' );
	await expect( control( page, 's' ) ).toHaveValue( '' );
	await control( page, 's' ).selectOption( 'alpha' );
	await page.locator( '[name="liberonda_forms[r]"][value="alpha"]' ).check();
	await page.locator( '[name="liberonda_forms[c][]"][value="alpha"]' ).check();
	await send( page ).click();
	await expect( page.locator( '.lbf-confirmation' ) ).toContainText( 'Chosen.' );
} );

for ( const theme of THEMES ) {
	for ( const times of [ 1, 2 ] ) {
		test( `${ theme }: the content run ${ times } time(s) before the page prints`, async ( { page } ) => {
			for ( const name of [ 'whole', 'shortcodes', 'parts' ] ) {
				await open( page, url( name, `liberonda_forms_theme=${ theme }&liberonda_forms_early=${ times }` ) );
				await expect( page.locator( '.lbf-field' ), name ).toHaveCount( 4 );
				await expect( page.locator( 'form.lbf-form' ), name ).toHaveCount( 1 );
				await expect( page.locator( 'form.lbf-form' ), name ).toHaveAttribute( 'id', new RegExp( `^lbf-${ site.forms.contact }(-\\d+)?$` ) );
				await expect( page.locator( 'script[data-lbf-data]' ), name ).toHaveCount( 1 );
				calm();
				await fill( page );
				await send( page ).click();
				await expect( page.locator( '.lbf-confirmation' ), name ).toContainText( 'Thank you, Anna Verdi.' );
				expect( count(), name ).toBe( 1 );
			}
		} );
	}
}

const ANSWERS = {
	'a firewall page': { status: 403, contentType: 'text/html', body: '<h1>Forbidden</h1>' },
	'REST switched off': { status: 403, contentType: 'application/json', body: '{"code":"rest_disabled","message":"Restricted.","data":{"status":403}}' },
	'an HTML page': { status: 200, contentType: 'text/html', body: '<p>hi</p>' },
	'a fatal error': { status: 500, contentType: 'application/json', body: '{"code":"internal_server_error","message":"<p>There has been a critical error.</p>"}' },
	nothing: { status: 200, contentType: 'application/json', body: 'null' },
};

for ( const [ what, answer ] of Object.entries( ANSWERS ) ) {
	test( `REST answers with ${ what }: the browser posts the form itself`, async ( { page } ) => {
		await page.route( '**/liberonda-forms/v1/submit/**', ( route ) => route.fulfill( answer ) );
		await open( page, url( 'whole' ) );
		await fill( page );
		await send( page ).click();
		await expect( page.locator( '.lbf-confirmation' ) ).toContainText( 'Thank you, Anna Verdi.' );
		expect( page.url() ).toContain( 'liberonda_forms_done=' );
		expect( count() ).toBe( 1 );
	} );
}

test( 'the whole REST API blocked still sends', async ( { page } ) => {
	await page.route( '**/liberonda-forms/v1/**', ( route ) => route.fulfill( ANSWERS[ 'REST switched off' ] ) );
	await open( page, url( 'parts' ) );
	await fill( page );
	await send( page ).click();
	await expect( page.locator( '.lbf-confirmation' ) ).toContainText( 'Thank you, Anna Verdi.' );
	expect( count() ).toBe( 1 );
} );

test( 'a message stored before the answer broke is not stored twice', async ( { page } ) => {
	await page.route( '**/liberonda-forms/v1/submit/**', async ( route ) => {
		await route.fetch();
		await route.fulfill( ANSWERS[ 'a fatal error' ] );
	} );
	await open( page, url( 'whole' ) );
	await fill( page );
	await send( page ).click();
	await expect( page.locator( '.lbf-confirmation' ) ).toContainText( 'Thank you, Anna Verdi.' );
	expect( count() ).toBe( 1 );
} );

test( 'a token request that never answers does not hold the message back', async ( { page } ) => {
	await page.clock.install();
	await page.route( '**/liberonda-forms/v1/token/**', () => {} );
	await open( page, url( 'whole' ) );
	await fill( page );
	const sent = page.waitForRequest( '**/liberonda-forms/v1/submit/**' );
	await send( page ).click();
	await page.clock.runFor( 6000 );
	await sent;
	await expect( page.locator( '.lbf-confirmation' ) ).toContainText( 'Thank you' );
	expect( count() ).toBe( 1 );
} );

for ( const hung of [ 'token too', 'submission only' ] ) {
	test( `a submission that never answers times out, and the retry makes no second entry (${ hung })`, async ( { page } ) => {
		await page.clock.install();
		let first = true;
		if ( 'token too' === hung ) {
			await page.route( '**/liberonda-forms/v1/token/**', ( route ) => ( first ? undefined : route.continue() ) );
		}
		await page.route( '**/liberonda-forms/v1/submit/**', async ( route ) => {
			if ( first ) {
				// The server gets it and stores it; the answer never arrives.
				await route.fetch();
				return;
			}
			await route.continue();
		} );
		await open( page, url( 'whole' ) );
		await fill( page );
		const sent = page.waitForRequest( '**/liberonda-forms/v1/submit/**' );
		await send( page ).click();
		await page.clock.runFor( 6000 );
		await sent;
		await expect.poll( count ).toBe( 1 );
		await page.clock.runFor( 31000 );
		await expect( page.locator( '.lbf-summary-errors' ) ).toContainText( 'Check the connection' );
		await expect( send( page ) ).toHaveText( 'Send' );
		first = false;
		await send( page ).click();
		await page.clock.runFor( 1000 );
		await expect( page.locator( '.lbf-confirmation' ) ).toContainText( 'Thank you' );
		expect( count() ).toBe( 1 );
	} );
}

test( 'no network keeps the message and posts nothing', async ( { page } ) => {
	await page.route( '**/liberonda-forms/v1/submit/**', ( route ) => route.abort() );
	await open( page, url( 'whole' ) );
	await fill( page );
	await send( page ).click();
	await expect( page.locator( '.lbf-summary-errors' ) ).toContainText( 'Check the connection' );
	await expect( control( page, 'who' ) ).toHaveValue( 'Anna Verdi' );
	expect( page.url() ).not.toContain( 'liberonda_forms_done' );
} );

for ( const theme of THEMES ) {
	for ( const name of [ 'nestedparts', 'nestedwhole' ] ) {
		test( `${ theme }: ${ name }, inside another form`, async ( { page } ) => {
			await open( page, url( name, `liberonda_forms_theme=${ theme }` ) );
			await fill( page );
			await send( page ).click();
			await expect( page.locator( '.lbf-confirmation' ) ).toContainText( 'Thank you, Anna Verdi.' );
			expect( new URL( page.url() ).search ).not.toContain( 's=' );
			expect( count() ).toBe( 1 );
		} );
	}
}

test( 'parts inside another form work without JavaScript too', async ( { browser } ) => {
	const page = await noScript( browser );
	await page.goto( url( 'nestedparts' ) );
	await fill( page );
	await send( page ).click();
	await expect( page.locator( '.lbf-confirmation' ) ).toContainText( 'Thank you, Anna Verdi.' );
	expect( count() ).toBe( 1 );
} );

for ( const js of [ true, false ] ) {
	test( `parts after a whole copy are a copy of their own, JavaScript ${ js }`, async ( { browser } ) => {
		const page = await ( await browser.newContext( { javaScriptEnabled: js } ) ).newPage();
		await page.goto( url( 'mixed' ) );
		await expect( page.locator( '.lbf-field' ) ).toHaveCount( 8 );
		const ids = await page.locator( '[id]' ).evaluateAll( ( all ) => all.map( ( el ) => el.id ).filter( ( id ) => id.startsWith( 'lbf-' ) ) );
		expect( new Set( ids ).size ).toBe( ids.length );
		await control( page, 'who', 1 ).fill( 'Anna Verdi' );
		await control( page, 'email', 1 ).fill( 'anna@example.com' );
		await control( page, 'message', 1 ).fill( 'Hello there.' );
		await control( page, 'privacy', 1 ).check();
		await send( page, 1 ).click();
		await expect( page.locator( '.lbf-confirmation' ) ).toContainText( 'Thank you, Anna Verdi.' );
		expect( count() ).toBe( 1 );
		await page.context().close();
	} );
}

test( 'a required field inside hidden content is shown, not skipped', async ( { page } ) => {
	await open( page, url( 'condition' ) );
	await control( page, 'who' ).fill( 'Mario' );
	await control( page, 'email' ).fill( 'mario@example.test' );
	await page.locator( '[name="liberonda_forms[privacy]"][type="checkbox"]' ).check();
	await expect( control( page, 'message' ) ).toBeHidden();
	await send( page ).click();
	await expect( page.locator( '.lbf-summary-errors' ) ).toContainText( 'Message' );
	await expect( control( page, 'message' ) ).toBeVisible();
	await page.locator( '.lbf-summary-errors a' ).click();
	await expect( control( page, 'message' ) ).toBeFocused();
	// It does not vanish again while it is being filled in.
	await control( page, 'message' ).fill( 'Now that I can see it, here it is.' );
	await expect( control( page, 'message' ) ).toBeVisible();
	await send( page ).click();
	await expect( page.locator( '.lbf-confirmation' ) ).toContainText( 'Thank you, Mario.' );
	expect( count() ).toBe( 1 );
} );

test( 'a rule that names its field by id follows the answers', async ( { page } ) => {
	await open( page, url( 'condition' ) );
	await expect( control( page, 'message' ) ).toBeHidden();
	await control( page, 'who' ).fill( 'company' );
	await expect( control( page, 'message' ) ).toBeVisible();
} );

test( 'a script added between DOMContentLoaded and load still starts', async ( { page } ) => {
	await page.route( '**/lbf-p-steps/', async ( route ) => {
		const response = await route.fetch();
		let html = await response.text();
		const tag = html.match( /<script[^>]*public\/form(\.min)?\.js[^>]*><\/script>/ )[ 0 ];
		const src = tag.match( /src="([^"]+)"/ )[ 1 ];
		html = html.replace( tag, () => `<img src="/lbf-slow.png" alt=""><script>document.addEventListener('DOMContentLoaded',()=>setTimeout(()=>{const s=document.createElement('script');s.src=${ JSON.stringify( src ) };document.body.append(s)},50))</script>` );
		await route.fulfill( { response, body: html } );
	} );
	await page.route( '**/lbf-slow.png', async ( route ) => {
		await new Promise( ( done ) => setTimeout( done, 1500 ) );
		await route.fulfill( { status: 404, body: '' } );
	} );
	await page.goto( url( 'steps' ) );
	await expect( page.locator( 'form.lbf-js' ) ).toBeAttached();
	await expect( page.locator( '.lbf-page:visible' ) ).toHaveCount( 1 );
} );

test( 'the open page stays when a rule hides one before it, and gives way when it goes itself', async ( { page } ) => {
	await open( page, url( 'hiding' ) );
	const next = page.locator( '.lbf-actions [data-lbf-next]:visible' );
	await next.click();
	await expect( control( page, 'a' ) ).toBeVisible();
	await next.click();
	await expect( control( page, 'ha' ) ).toBeVisible();
	await control( page, 'ha' ).fill( 'x' );
	await expect( control( page, 'ha' ) ).toBeVisible();
	await expect( control( page, 'c' ) ).toBeHidden();
	await control( page, 'ha' ).fill( '' );
	await expect( control( page, 'ha' ) ).toBeVisible();
	// An answer of another page, changed by a script.
	await control( page, 'hb' ).evaluate( ( el ) => {
		el.value = 'x';
		el.dispatchEvent( new Event( 'input', { bubbles: true } ) );
	} );
	await expect( control( page, 'a' ) ).toBeVisible();
	await expect( page.locator( '.lbf-page:visible' ) ).toHaveCount( 1 );
} );

test( 'coming back with the Back button shows what the answers ask for', async ( { page } ) => {
	await page.addInitScript( () => addEventListener( 'unload', () => {} ) );
	await open( page, url( 'steps' ) );
	await page.locator( '[name="liberonda_forms[kind]"][value="c"]' ).check();
	await control( page, 'company' ).fill( 'ACME' );
	await page.goto( '/sample-page/' );
	await page.goBack();
	await expect( page.locator( '[name="liberonda_forms[kind]"][value="c"]' ) ).toBeChecked();
	await expect( control( page, 'company' ) ).toBeVisible();
	await expect( control( page, 'company' ) ).toHaveValue( 'ACME' );
} );

test( 'without JavaScript the error summary takes the focus', async ( { browser } ) => {
	for ( const name of [ 'whole', 'parts', 'shortcodes' ] ) {
		const page = await noScript( browser );
		await page.goto( url( name ) );
		await fill( page );
		await control( page, 'email' ).fill( 'anna@invalid' );
		await send( page ).click();
		await expect( page.locator( '.lbf-summary-errors' ), name ).toBeVisible();
		await expect( page.locator( '.lbf-messages:focus' ), name ).toHaveCount( 1 );
		await page.close();
	}
} );

test( 'without JavaScript the second copy confirms where it was sent', async ( { browser } ) => {
	const page = await noScript( browser );
	await page.goto( url( 'two' ) );
	const second = page.locator( `#lbf-${ site.forms.contact }-2` );
	await second.locator( '[name="liberonda_forms[who]"]' ).fill( 'Bea' );
	await second.locator( '[name="liberonda_forms[email]"]' ).fill( 'bea@example.test' );
	await second.locator( '[name="liberonda_forms[message]"]' ).fill( 'A message from the second copy on the page.' );
	await second.locator( '[name="liberonda_forms[privacy]"]' ).check();
	await second.locator( '.lbf-submit' ).click();
	await expect( second.locator( '.lbf-confirmation' ) ).toContainText( 'Thank you, Bea.' );
	await expect( page.locator( '.lbf-confirmation' ) ).toHaveCount( 1 );
	await expect( page.locator( '.lbf-messages:focus' ) ).toHaveCount( 1 );
} );

test( 'without JavaScript a typed entity comes back as typed', async ( { browser } ) => {
	const page = await noScript( browser );
	await page.goto( url( 'whole' ) );
	await fill( page, 'Fish &amp; &#91;chips&#93;' );
	await control( page, 'email' ).fill( 'anna@invalid' );
	await send( page ).click();
	await expect( control( page, 'who' ) ).toHaveValue( 'Fish &amp; &#91;chips&#93;' );
} );

test( 'a strict content security policy does not show the trap', async ( { page } ) => {
	await page.route( '**/lbf-p-whole/', async ( route ) => {
		const response = await route.fetch();
		await route.fulfill( { response, headers: { ...response.headers(), 'content-security-policy': "default-src 'self'; style-src 'self'; script-src 'self'" } } );
	} );
	await page.goto( url( 'whole' ) );
	const box = await page.locator( '.lbf-trap' ).boundingBox();
	expect( box.width ).toBeLessThanOrEqual( 1 );
	expect( box.height ).toBeLessThanOrEqual( 1 );
} );

for ( const preset of [ 'clean', 'soft', 'contrast' ] ) {
	test( `${ preset }: the border of an invalid field changes`, async ( { page } ) => {
		await open( page, url( preset ) );
		await send( page ).click();
		await expect( control( page, 'who' ) ).toHaveAttribute( 'aria-invalid', 'true' );
		await control( page, 'who' ).blur();
		const colour = ( key ) => control( page, key ).evaluate( ( el ) => getComputedStyle( el ).borderBlockEndColor );
		await expect.poll( async () => ( await colour( 'who' ) ) !== ( await colour( 'two' ) ) ).toBe( true );
	} );
}

// A day as the server writes it.
const shown = ( date, format ) =>
	php( `${ format ? `add_filter( 'pre_option_date_format', static function () { return '${ format.replace( /\\/g, '\\\\' ) }'; } );` : '' } echo Liberonda\\Forms\\Fields\\Date::show( '${ date }' );` ).trim();

// The day of the site (UTC on the test site), some days from today.
const day = ( from, add = 0 ) => new Date( from + add * 86400000 ).toISOString().slice( 0, 10 );

test( 'relative date limits are counted when the page is used, not when it was printed', async ( { page, browser } ) => {
	// A page kept by a cache for ten days.
	const later = Date.now() + 10 * 86400000;
	await page.clock.setFixedTime( later );
	await open( page, url( 'limits' ) );
	await expect( control( page, 'day' ) ).toHaveAttribute( 'min', day( later, -1 ) );
	await expect( control( page, 'day' ) ).toHaveAttribute( 'max', day( later, 31 ) );
	await expect( page.locator( '[name="liberonda_forms[stay][from]"]' ) ).toHaveAttribute( 'min', day( later, -1 ) );
	await control( page, 'other' ).fill( 'x' );
	await control( page, 'day' ).fill( day( later, -2 ) );
	await send( page ).click();
	const error = page.locator( '.lbf-field[data-lbf-field="day"] .lbf-error' );
	await expect( error ).toContainText( shown( day( later ) ) );
	// A day's difference is left to the server, whose clock counts.
	await control( page, 'day' ).fill( day( later, -1 ) );
	await expect( error ).toHaveCount( 0 );
	await control( page, 'day' ).fill( day( later, 30 ) );
	await expect( error ).toHaveCount( 0 );

	const plain = await noScript( browser );
	await plain.goto( url( 'limits' ) );
	await expect( control( plain, 'day' ) ).not.toHaveAttribute( 'min', /./ );
	// Without the script only the last day there is, so that a year has four figures.
	await expect( control( plain, 'day' ) ).toHaveAttribute( 'max', '9999-12-31' );
} );

test( 'the day in a message looks as the server writes it, whatever the format', async ( { page } ) => {
	const later = Date.now() + 10 * 86400000;
	for ( const format of [ 'l, j \\d\\e F Y', 'D jS M y', 'd/m/Y (n)' ] ) {
		await page.clock.setFixedTime( later );
		await open( page, url( 'limits', 'liberonda_forms_format=' + encodeURIComponent( format ) ) );
		await control( page, 'other' ).fill( 'x' );
		await control( page, 'day' ).fill( day( later, -2 ) );
		await send( page ).click();
		await expect( page.locator( '.lbf-field[data-lbf-field="day"] .lbf-error' ), format ).toContainText( shown( day( later ), format ) );
	}
} );

// Every retry of one filled form carries the same name, so it is stored once without a token.
const BROKEN = {
	'by POST after a broken answer': async ( route ) => {
		await route.fetch();
		await route.fulfill( ANSWERS[ 'a fatal error' ] );
	},
	'by REST after a lost connection': async ( route ) => {
		await route.fetch();
		await route.abort();
	},
	'by REST after a timeout': async ( route ) => {
		await route.fetch();
	},
};

for ( const [ how, broken ] of Object.entries( BROKEN ) ) {
	test( `no token, no e-mail, short text: stored once, ${ how }`, async ( { page } ) => {
		await page.clock.install();
		const tries = [];
		let first = true;
		page.on( 'request', ( request ) => {
			const found = /name="liberonda_forms_try"\r\n\r\n([0-9a-f]*)/.exec( request.postData() || '' ) || /liberonda_forms_try=([0-9a-f]*)/.exec( request.postData() || '' );
			if ( found ) {
				tries.push( found[ 1 ] );
			}
		} );
		await page.route( '**/liberonda-forms/v1/token/**', ( route ) => route.fulfill( ANSWERS[ 'REST switched off' ] ) );
		await page.route( '**/liberonda-forms/v1/submit/**', ( route ) => ( first ? broken( route ) : route.continue() ) );
		await open( page, url( 'clean' ) );
		const before = entries( site.forms.looks ).length;
		await control( page, 'who' ).fill( 'Ann ' + how );
		await send( page ).click();
		if ( ! how.startsWith( 'by POST' ) ) {
			await expect.poll( () => entries( site.forms.looks ).length ).toBe( before + 1 );
			await page.clock.runFor( 31000 );
			await expect( page.locator( '.lbf-summary-errors' ) ).toContainText( 'Check the connection' );
			first = false;
			await send( page ).click();
		}
		await expect( page.locator( '.lbf-confirmation' ) ).toBeVisible();
		expect( entries( site.forms.looks ).length ).toBe( before + 1 );
		expect( tries.length ).toBeGreaterThan( 1 );
		expect( new Set( tries ).size ).toBe( 1 );
		expect( tries[ 0 ] ).toMatch( /^[0-9a-f]{32}$/ );
	} );
}

test( 'other answers, and a new sending after a success, take a new name', async ( { page } ) => {
	const tries = [];
	let broken = true;
	await page.route( '**/liberonda-forms/v1/submit/**', async ( route ) => {
		tries.push( /name="liberonda_forms_try"\r\n\r\n([0-9a-f]*)/.exec( route.request().postData() )[ 1 ] );
		await ( broken ? route.abort() : route.fulfill( { json: { status: 'ok', confirmation: { type: 'message', html: '<p>Fine</p>' } } } ) );
	} );
	await open( page, url( 'clean' ) );
	const refused = () => expect( page.locator( '.lbf-summary-errors' ) ).toContainText( 'Check the connection' );
	await control( page, 'who' ).fill( 'Ann' );
	await send( page ).click();
	await refused();
	await send( page ).click();
	await expect.poll( () => tries.length ).toBe( 2 );
	await control( page, 'who' ).fill( 'Bob' );
	broken = false;
	await send( page ).click();
	await expect( page.locator( '.lbf-confirmation' ) ).toBeVisible();
	// Back to the form as the browser kept it, and sent again.
	await page.evaluate( () => {
		window.dispatchEvent( new PageTransitionEvent( 'pageshow', { persisted: true } ) );
		document.querySelector( 'form.lbf-form' ).requestSubmit();
	} );
	await expect.poll( () => tries.length ).toBe( 4 );
	expect( tries[ 0 ] ).toBe( tries[ 1 ] );
	expect( new Set( tries ).size ).toBe( 3 );
} );

test( 'a limit of characters counts characters, and cuts nothing', async ( { page, browser } ) => {
	await open( page, url( 'limits' ) );
	await control( page, 'short' ).pressSequentially( '😀😀😀😀😀' );
	await expect( control( page, 'short' ) ).toHaveValue( '😀😀😀😀😀' );
	await expect( page.locator( '.lbf-field[data-lbf-field="short"] .lbf-error' ) ).toHaveCount( 0 );
	await control( page, 'short' ).pressSequentially( '😀' );
	await expect( page.locator( '.lbf-field[data-lbf-field="short"] .lbf-error' ) ).toContainText( '5' );
	await control( page, 'short' ).press( 'Backspace' );
	await expect( page.locator( '.lbf-field[data-lbf-field="short"] .lbf-error' ) ).toHaveCount( 0 );
	await expect( page.locator( '.lbf [maxlength]' ) ).toHaveCount( 0 );

	const plain = await noScript( browser );
	await plain.goto( url( 'limits' ) );
	await control( plain, 'short' ).pressSequentially( '😀😀😀😀😀😀' );
	await expect( control( plain, 'short' ) ).toHaveValue( '😀😀😀😀😀😀' );
} );

test.describe( 'in the editor', () => {
	test.beforeEach( async ( { page } ) => {
		editorPreferences();
		await signIn( page, 'admin', 'admin' );
		await page.goto( '/wp-admin/post-new.php?post_type=page' );
		await page.waitForFunction( () => window.wp?.data?.select( 'core/block-editor' )?.getBlocks );
	} );

	const insert = ( page, list ) =>
		page.evaluate( ( blocks ) => {
			const build = ( [ name, attributes, inner = [] ] ) => window.wp.blocks.createBlock( name, attributes, inner.map( build ) );
			const made = blocks.map( build );
			window.wp.data.dispatch( 'core/block-editor' ).resetBlocks( made );
			window.wp.data.dispatch( 'core/block-editor' ).selectBlock( made[ 0 ].clientId );
		}, list );
	const canvas = ( page ) => page.frameLocator( 'iframe[name="editor-canvas"]' );
	const tree = ( page ) =>
		page.evaluate( () => {
			const [ first ] = window.wp.data.select( 'core/block-editor' ).getBlocks();
			return { parts: !! first.attributes.parts, inner: first.innerBlocks.length };
		} );

	test( 'one Undo takes back "Split into blocks"', async ( { page } ) => {
		await insert( page, [ [ 'liberonda-forms/form', { formId: site.forms.contact } ] ] );
		await expect( canvas( page ).locator( '.lbf-editor-preview .lbf-field' ).first() ).toBeVisible();
		await page.getByRole( 'button', { name: 'Split into blocks' } ).first().click();
		await expect.poll( () => tree( page ) ).toEqual( { parts: true, inner: 6 } );
		await page.evaluate( () => window.wp.data.dispatch( 'core/editor' ).undo() );
		await expect.poll( () => tree( page ) ).toEqual( { parts: false, inner: 0 } );
	} );

	test( 'a deleted form says that it was deleted', async ( { page } ) => {
		await insert( page, [ [ 'liberonda-forms/form', { formId: 999999 } ] ] );
		await expect( canvas( page ).locator( '[data-type="liberonda-forms/form"]' ) ).toContainText( 'was deleted' );
	} );

	test( 'a required field inside conditional content is pointed out', async ( { page } ) => {
		const id = site.forms.contact;
		const fields = await page.evaluate( ( form ) => window.liberondaFormsBlocks.forms.find( ( item ) => item.id === form ).fields, id );
		const fb = ( key ) => [ 'liberonda-forms/field', { formId: id, fieldId: fields.find( ( item ) => item.key === key ).id } ];
		await insert( page, [ [ 'liberonda-forms/form', { formId: id, parts: true }, [ fb( 'who' ), [ 'liberonda-forms/condition', { formId: id }, [ fb( 'message' ) ] ], fb( 'email' ), fb( 'privacy' ), [ 'liberonda-forms/submit', { formId: id } ] ] ] ] );
		await expect( canvas( page ).locator( '.lbf-warnings' ) ).toContainText( 'Required fields inside conditional content: Message' );
	} );
} );
