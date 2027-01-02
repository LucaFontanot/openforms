// The public form, on the shared test site of tests/env/setup.sh. It makes its own forms and pages
// and deletes them. The theme is chosen per request by a small must-use plugin written into the
// site's volume, so that nobody else using the site sees a change.
const { test, expect } = require( '@playwright/test' );
const { execFileSync } = require( 'node:child_process' );
const { readFileSync } = require( 'node:fs' );
const { join } = require( 'node:path' );
const { gzipSync } = require( 'node:zlib' );
const { signIn } = require( './admin-helpers' );
const AXE = require.resolve( 'axe-core/axe.min.js' );

const env = join( __dirname, '..', 'env' );
const inSite = ( args, input ) => execFileSync( 'docker', [ 'compose', 'exec', '-T', 'cli', ...args ], { cwd: env, input, encoding: 'utf8' } );
const php = ( code ) => inSite( [ 'wp', 'eval-file', '-' ], '<?php\n' + code );

const MU = `<?php
defined( 'ABSPATH' ) || exit;
if ( isset( $_GET['liberonda_forms_theme'] ) && in_array( $_GET['liberonda_forms_theme'], array( 'twentytwentyfive', 'twentytwentyone' ), true ) ) {
	foreach ( array( 'pre_option_template', 'pre_option_stylesheet' ) as $liberonda_forms_hook ) {
		add_filter( $liberonda_forms_hook, static function () {
			return $_GET['liberonda_forms_theme'];
		} );
	}
}
if ( isset( $_GET['liberonda_forms_outside'] ) ) {
	add_action( 'wp_body_open', static function () {
		liberonda_forms_part( (int) $_GET['liberonda_forms_outside'], 'field', array( 'field' => 'who' ) );
	} );
	add_action( 'wp_footer', static function () {
		liberonda_forms_part( (int) $_GET['liberonda_forms_outside'], 'field', array( 'field' => 'privacy' ) );
	}, 1 );
}
`;

const FIXTURES = `
use Liberonda\\Forms\\Forms;
$make = static function ( $doc, $publish = true ) {
	$id = Forms::create( $doc );
	if ( $publish ) {
		Forms::publish( $id );
	}
	return $id;
};
$opt = static function ( $list ) {
	$out = array();
	foreach ( $list as $value => $label ) {
		$out[] = array( 'value' => $value, 'label' => $label );
	}
	return $out;
};
$f = static function ( $type, $key, $label, $more = array() ) {
	return array( 'type' => $type, 'key' => $key, 'label' => $label ) + $more;
};
$req = array( 'required' => true );
$contact = array(
	'title'         => 'E2E contact',
	'fields'        => array(
		$f( 'text', 'who', 'Your name', $req ),
		$f( 'email', 'email', 'Email', $req ),
		$f( 'textarea', 'message', 'Message', $req ),
		$f( 'privacy', 'privacy', '', $req ),
	),
	'settings'      => array( 'copy' => array( 'mode' => 'always', 'email_field' => 'email' ) ),
	'confirmations' => array( array( 'message' => 'Thank you, {field:who}.' ) ),
);
$when = static function ( $field, $value ) {
	return array( 'match' => 'all', 'rules' => array( array( 'field' => $field, 'op' => 'is', 'value' => $value ) ) );
};
$rich = array(
	'title'         => 'E2E request',
	'settings'      => array( 'progress' => 'steps', 'submit' => 'Send request', 'copy' => array( 'mode' => 'ask', 'email_field' => 'email' ) ),
	'confirmations' => array( array( 'message' => 'Request received.' ) ),
	'fields'        => array(
		$f( 'name', 'name', 'Name', $req ),
		$f( 'email', 'email', 'Email', $req + array( 'width' => 'half', 'help' => 'We answer here.' ) ),
		$f( 'phone', 'phone', 'Telephone', array( 'country' => 'IT' ) ),
		$f( 'radio', 'kind', 'You are', $req + array( 'options' => $opt( array( 'person' => 'A person', 'company' => 'A company' ) ) ) ),
		$f( 'text', 'company', 'Company name', $req + array( 'logic' => array( array( 'action' => 'show', 'when' => $when( 'kind', 'company' ) ) ) ) ),
		$f( 'select', 'source', 'How did you find us?', array( 'width' => 'half', 'other' => true, 'options' => $opt( array( 'search' => 'Search engine', 'friend' => 'A friend' ) ) ) ),
		$f( 'number', 'people', 'People', array( 'width' => 'half', 'min' => '1', 'max' => '20' ) ),
		$f( 'checkboxes', 'topics', 'Topics', array( 'options' => $opt( array( 'web' => 'Web site', 'shop' => 'Online shop', 'other' => 'Something else' ) ) ) ),
		$f( 'section', 'when_s', 'When', array( 'help' => 'Choose what suits you.' ) ),
		$f( 'date', 'day', 'Day', array( 'width' => 'half' ) ),
		$f( 'mask', 'code', 'Customer code', array( 'width' => 'half', 'mask' => 'aa-999' ) ),
		$f( 'page', 'where', 'Address' ),
		$f( 'address', 'address', 'Address', $req ),
		$f( 'textarea', 'notes', 'Notes' ),
		$f( 'page', 'end', 'Confirm' ),
		$f( 'privacy', 'privacy', '', $req ),
	),
);
$rtl = array(
	'title'    => 'E2E rtl',
	'language' => 'he_IL',
	'fields'   => array( $f( 'text', 'who', 'שם', $req ), $f( 'email', 'email', 'דואר', array( 'label_position' => 'inside' ) ), $f( 'radio', 'r', 'בחירה', array( 'options' => $opt( array( 'a' => 'א', 'b' => 'ב' ) ) ) ) ),
);
$ids = array(
	'contact' => $make( $contact ),
	'rich'    => $make( $rich ),
	'rtl'     => $make( $rtl ),
	'dressed' => $make( array( 'title' => 'E2E dressed', 'design' => array( 'preset' => 'material', 'choice_variant' => 'cards' ), 'fields' => array_merge( $contact['fields'], array(
		$f( 'text', 'job', 'Your job', array( 'icon' => 'briefcase', 'tooltip' => 'What you do all day' ) ),
		$f( 'radio', 'size', 'Size', array( 'options' => $opt( array( 's' => 'Small', 'l' => 'Large' ) ) ) ),
	) ) ) + $contact ),
	'closed'  => $make( array( 'title' => 'E2E closed', 'fields' => array( $f( 'text', 'a', 'A' ) ), 'settings' => array( 'limit' => array( 'until' => '2001-01-01', 'message' => 'Registrations are <strong>over</strong>.' ) ) ) ),
	'draft'   => $make( $contact, false ),
);
$page = static function ( $slug, $content ) {
	return wp_insert_post( array( 'post_title' => $slug, 'post_name' => $slug, 'post_status' => 'publish', 'post_type' => 'page', 'post_content' => wp_slash( $content ) ) );
};
$block = static function ( $name, $attrs ) {
	return '<!-- wp:liberonda-forms/' . $name . ' ' . wp_json_encode( $attrs ) . ' /-->';
};
$c = $ids['contact'];
$pages = array(
	'contact' => $page( 'lbf-e2e-contact', $block( 'form', array( 'formId' => $c ) ) ),
	'twice'   => $page( 'lbf-e2e-twice', '[liberonda_forms id="' . $c . '"]' . "\\n\\n" . '[liberonda_forms id="' . $c . '"]' ),
	'parts'   => $page( 'lbf-e2e-parts', $block( 'messages', array( 'formId' => $c ) )
		. '<!-- wp:html --><form action="' . home_url( '/' ) . '">[liberonda_forms_part form="' . $c . '" part="field" key="email"]</form><!-- /wp:html -->'
		. '<!-- wp:paragraph --><p>Any text between the parts.</p><!-- /wp:paragraph -->'
		. $block( 'field', array( 'formId' => $c, 'fieldId' => Forms::published( $c )['fields'][2]['id'] ) )
		. $block( 'summary', array( 'formId' => $c ) )
		. '<!-- wp:liberonda-forms/condition ' . wp_json_encode( array( 'formId' => $c, 'when' => $when( 'who', 'vip' ) ) ) . ' --><!-- wp:paragraph --><p>Welcome back.</p><!-- /wp:paragraph --><!-- /wp:liberonda-forms/condition -->'
		. $block( 'submit', array( 'formId' => $c ) ) ),
	'rich'    => $page( 'lbf-e2e-rich', $block( 'form', array( 'formId' => $ids['rich'] ) ) ),
	'rtl'     => $page( 'lbf-e2e-rtl', $block( 'form', array( 'formId' => $ids['rtl'] ) ) ),
	'dressed' => $page( 'lbf-e2e-dressed', $block( 'form', array( 'formId' => $ids['dressed'] ) ) ),
	'closed'  => $page( 'lbf-e2e-closed', $block( 'form', array( 'formId' => $ids['closed'] ) ) . $block( 'form', array( 'formId' => $ids['draft'] ) ) ),
);
echo wp_json_encode( array( 'forms' => $ids, 'pages' => $pages ) );
`;

let site;
const THEMES = [ 'twentytwentyfive', 'twentytwentyone' ];
const url = ( page, theme = THEMES[ 0 ], more = '' ) => `/lbf-e2e-${ page }/?liberonda_forms_theme=${ theme }${ more }`;
const partsUrl = ( theme ) => url( 'parts', theme, `&liberonda_forms_outside=${ site.forms.contact }` );
// Entries of a form, the newest first, whatever the anti-bot thought of them.
const entries = ( name ) =>
	JSON.parse( php( `global $wpdb; echo wp_json_encode( array_map( static function ( $row ) { return json_decode( $row, true ); }, $wpdb->get_col( $wpdb->prepare( 'SELECT data FROM %i WHERE form_id = %d ORDER BY id DESC', Liberonda\\Forms\\Install::table( 'entries' ), ${ site.forms[ name ] } ) ) ) );` ) );

test.beforeAll( () => {
	inSite( [ 'sh', '-c', 'cat > wp-content/mu-plugins/lbf-e2e.php' ], MU );
	site = JSON.parse( php( FIXTURES ) );
} );

test.afterAll( () => {
	if ( site ) {
		php( `foreach ( ${ JSON.stringify( Object.values( site.forms ) ) } as $id ) { Liberonda\\Forms\\Forms::delete( $id ); }
			foreach ( ${ JSON.stringify( Object.values( site.pages ) ) } as $id ) { wp_delete_post( $id, true ); }` );
	}
	inSite( [ 'rm', '-f', 'wp-content/mu-plugins/lbf-e2e.php' ] );
} );

async function axe( page ) {
	await page.addScriptTag( { path: AXE } );
	const found = await page.evaluate( async () => {
		const result = await window.axe.run( { include: [ '.lbf' ] }, { runOnly: [ 'wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa', 'best-practice' ], rules: { region: { enabled: false } } } );
		return result.violations.map( ( v ) => `${ v.id }: ${ v.nodes.map( ( n ) => n.target.join( ' ' ) ).join( ', ' ) }` );
	} );
	expect( found ).toEqual( [] );
}

// A page with its form taken over by the script.
async function open( page, address ) {
	await page.goto( address );
	await expect( page.locator( 'form.lbf-form.lbf-js' ).first() ).toBeAttached();
}

const noScript = async ( browser ) => ( await browser.newContext( { javaScriptEnabled: false } ) ).newPage();
const field = ( page, key ) => page.locator( `.lbf-field[data-lbf-field="${ key }"]` ).first();
const sendButton = ( page ) => page.getByRole( 'button', { name: 'Send', exact: true } );

async function fillContact( page, who = 'Ada Lovelace' ) {
	await field( page, 'who' ).locator( 'input' ).fill( who );
	await field( page, 'email' ).locator( 'input' ).fill( 'ada@example.test' );
	await field( page, 'message' ).locator( 'textarea' ).fill( `A message from ${ who }, long enough to be nobody else's.` );
	await field( page, 'privacy' ).locator( 'input' ).check();
}

for ( const theme of THEMES ) {
	test.describe( theme, () => {
		for ( const layout of [ 'whole', 'parts' ] ) {
			const address = () => ( 'whole' === layout ? url( 'contact', theme ) : partsUrl( theme ) );

			test( `${ layout }, without JavaScript: the server checks and confirms`, async ( { browser } ) => {
				const page = await noScript( browser );
				await page.goto( address() );
				await sendButton( page ).click();
				// The browser itself holds an empty required field back.
				await expect( page.locator( '.lbf-summary-errors' ) ).toHaveCount( 0 );
				expect( page.url() ).not.toContain( 'liberonda_forms_done' );

				const who = `No script ${ theme } ${ layout }`;
				await fillContact( page, who );
				await field( page, 'email' ).locator( 'input' ).fill( 'ada@invalid' );
				await sendButton( page ).click();
				await expect( page.locator( '.lbf-summary-errors' ) ).toContainText( 'Write an e-mail address' );
				await expect( field( page, 'who' ).locator( 'input' ) ).toHaveValue( who );
				await expect( field( page, 'email' ).locator( 'input' ) ).toHaveAttribute( 'aria-invalid', 'true' );

				await field( page, 'email' ).locator( 'input' ).fill( 'ada@example.test' );
				await field( page, 'privacy' ).locator( 'input' ).check();
				await sendButton( page ).click();
				await expect( page.locator( '.lbf-confirmation' ) ).toContainText( `Thank you, ${ who }.` );
				expect( page.url() ).toContain( 'liberonda_forms_done=' );
				expect( entries( 'contact' )[ 0 ] ).toMatchObject( { email: 'ada@example.test', privacy: '1', who } );
			} );

			test( `${ layout }, with JavaScript: checks, sends in place, no violations`, async ( { page } ) => {
				await open( page, address() );
				await axe( page );
				await sendButton( page ).click();
				const summary = page.locator( '.lbf-summary-errors' );
				await expect( summary ).toBeFocused();
				await expect( summary.getByRole( 'link' ) ).toHaveCount( 4 );
				await expect( field( page, 'who' ).locator( '.lbf-error' ) ).not.toBeEmpty();
				await axe( page );
				await summary.getByRole( 'link' ).first().click();
				await expect( page.locator( ':focus' ) ).toHaveAttribute( 'aria-invalid', 'true' );

				await page.evaluate( () => {
					window.seen = [];
					for ( const name of [ 'liberonda_forms:submit', 'liberonda_forms:success', 'liberonda_forms:change' ] ) {
						document.addEventListener( name, () => window.seen.push( name ) );
					}
					window.stayed = true;
				} );
				const who = `Script ${ theme } ${ layout }`;
				await fillContact( page, who );
				// An error goes away when it is put right.
				await expect( field( page, 'who' ).locator( '.lbf-error' ) ).toHaveCount( 0 );
				await sendButton( page ).click();
				const done = page.locator( '.lbf-confirmation' );
				await expect( done ).toContainText( `Thank you, ${ who }.` );
				await expect( done ).toBeFocused();
				await expect( page.locator( '.lbf-field:visible' ) ).toHaveCount( 0 );
				expect( await page.evaluate( () => window.stayed && window.seen.includes( 'liberonda_forms:submit' ) && window.seen.includes( 'liberonda_forms:success' ) ) ).toBe( true );
				expect( entries( 'contact' )[ 0 ].who ).toBe( who );
				await axe( page );
				// This form always sends the copy: it is not offered again.
				await expect( page.getByRole( 'button', { name: 'Send me a copy' } ) ).toHaveCount( 0 );
			} );
		}
	} );
}

test( 'the script and the server say the same words', async ( { page, browser } ) => {
	const errors = async ( p ) => {
		await p.locator( 'input[type="email"]' ).first().fill( 'nobody' );
		await sendButton( p ).click();
		await expect( p.locator( '.lbf-summary-errors' ) ).toBeVisible();
		return p.locator( '.lbf-error' ).allTextContents();
	};
	await open( page, url( 'contact' ) );
	const script = await errors( page );
	const plain = await noScript( browser );
	await plain.goto( url( 'contact' ) );
	// Without required attributes the browser lets the empty fields through to the server.
	await plain.locator( '[required]' ).evaluateAll( ( all ) => all.forEach( ( el ) => el.removeAttribute( 'required' ) ) ).catch( () => {} );
	await plain.locator( 'form.lbf-form' ).evaluate( ( form ) => ( form.noValidate = true ) );
	expect( await errors( plain ) ).toEqual( script );
} );

test( 'parts: the live summary and a conditional block follow the answers', async ( { page } ) => {
	await open( page, partsUrl( THEMES[ 0 ] ) );
	await expect( page.getByText( 'Welcome back.' ) ).toBeHidden();
	await field( page, 'who' ).locator( 'input' ).fill( 'VIP' );
	await expect( page.getByText( 'Welcome back.' ) ).toBeVisible();
	await field( page, 'message' ).locator( 'textarea' ).fill( '<img src=x> & co' );
	const answers = page.locator( '.lbf-answers' );
	await expect( answers ).toContainText( '<img src=x> & co' );
	await expect( answers.locator( 'img' ) ).toHaveCount( 0 );
} );

async function fillFirstPage( page ) {
	await page.getByLabel( 'First name' ).fill( 'Grace' );
	await page.getByLabel( 'Last name' ).fill( 'Hopper' );
	await field( page, 'email' ).locator( 'input' ).fill( 'grace@example.test' );
	await page.getByLabel( 'A person' ).check();
}

test( 'pages: conditions, checks page by page, focus and progress', async ( { page } ) => {
	await open( page, url( 'rich' ) );
	const next = page.getByRole( 'button', { name: 'Next' } );
	const send = page.getByRole( 'button', { name: 'Send request' } );
	const title = page.locator( '.lbf-page-title:visible' );
	await expect( page.locator( '.lbf-page:visible' ) ).toHaveCount( 1 );
	await expect( send ).toBeHidden();
	await expect( field( page, 'company' ) ).toBeHidden();
	await axe( page );

	await next.click();
	await expect( page.locator( '.lbf-summary-errors' ) ).toBeFocused();
	await page.getByLabel( 'A company' ).check();
	await expect( field( page, 'company' ) ).toBeVisible();
	await expect( field( page, 'company' ).locator( 'input' ) ).toHaveAttribute( 'required', '' );
	await next.click();
	await expect( field( page, 'company' ).locator( '.lbf-error' ) ).toBeVisible();

	// A hidden required field does not stand in the way.
	await fillFirstPage( page );
	await field( page, 'people' ).locator( 'input' ).fill( '50' );
	await next.click();
	await expect( field( page, 'people' ).locator( '.lbf-error' ) ).toHaveText( 'Write 20 or less.' );
	await field( page, 'people' ).locator( 'input' ).fill( '3' );
	await field( page, 'code' ).locator( 'input' ).pressSequentially( 'ab123' );
	await expect( field( page, 'code' ).locator( 'input' ) ).toHaveValue( 'ab-123' );
	await next.click();
	await expect( title ).toHaveText( 'Address' );
	await expect( title ).toBeFocused();
	await expect( page.locator( '.lbf-steps [aria-current="step"]' ) ).toHaveText( 'Address' );
	await page.getByRole( 'button', { name: 'Back' } ).click();
	await expect( page.getByLabel( 'First name' ) ).toHaveValue( 'Grace' );
	await next.click();

	// The country sets the parts and their names; what was typed stays.
	const address = field( page, 'address' );
	const part = ( name ) => address.locator( `[data-lbf-part="${ name }"]` );
	await part( 'country' ).locator( 'select' ).selectOption( 'IT' );
	await part( 'city' ).locator( 'input' ).fill( 'Trieste' );
	await part( 'country' ).locator( 'select' ).selectOption( 'US' );
	await expect( part( 'postcode' ).locator( 'label' ) ).toHaveText( /ZIP/i );
	await expect( part( 'state' ).locator( 'select' ) ).toBeVisible();
	await expect( part( 'city' ).locator( 'input' ) ).toHaveValue( 'Trieste' );
	await part( 'country' ).locator( 'select' ).selectOption( 'IT' );
	await expect( part( 'postcode' ).locator( 'label' ) ).not.toHaveText( /ZIP/i );
	await expect( part( 'city' ).locator( 'input' ) ).toHaveValue( 'Trieste' );
	const order = await address.locator( '[data-lbf-part]:visible' ).evaluateAll( ( all ) => all.map( ( el ) => el.dataset.lbfPart ) );
	expect( order.indexOf( 'postcode' ) ).toBeLessThan( order.indexOf( 'city' ) );
	await next.click();
	await expect( part( 'line1' ).locator( '.lbf-error' ) ).toBeVisible();
	await part( 'line1' ).locator( 'input' ).fill( 'Via Roma 1' );
	await part( 'postcode' ).locator( 'input' ).fill( '34121' );
	await part( 'state' ).locator( 'select' ).selectOption( 'TS' );
	await next.click();
	await expect( send ).toBeVisible();
	await expect( title ).toHaveText( 'Confirm' );
	await axe( page );
	await page.locator( '.lbf-t-privacy input' ).check();
	await send.click();
	await expect( page.locator( '.lbf-confirmation' ) ).toContainText( 'Request received.' );
	// The copy was not asked for before sending: it still can be.
	await page.getByRole( 'button', { name: 'Send me a copy' } ).click();
	await expect( page.locator( '.lbf-confirmation span[role="status"]' ) ).not.toBeEmpty();
	await axe( page );
	const saved = entries( 'rich' )[ 0 ];
	expect( saved ).toMatchObject( { people: '3', code: 'ab-123', kind: 'person' } );
	expect( saved.address.city ).toBe( 'Trieste' );
	expect( saved.company ).toBeUndefined();
} );

test( 'the telephone prefix selects the country', async ( { page } ) => {
	await open( page, url( 'rich' ) );
	const phone = field( page, 'phone' );
	await phone.locator( 'input[type="tel"]' ).pressSequentially( '+44 20 7946 0958' );
	await expect( phone.locator( 'select' ) ).toHaveValue( 'GB' );
} );

test( 'without JavaScript: every page and field shows, mask, telephone and address still work', async ( { browser } ) => {
	const page = await noScript( browser );
	await page.goto( url( 'rich' ) );
	await expect( page.locator( '.lbf-page:visible' ) ).toHaveCount( 3 );
	await expect( field( page, 'company' ) ).toBeVisible();
	await fillFirstPage( page );
	await field( page, 'phone' ).locator( 'input[type="tel"]' ).fill( '347 1234567' );
	await field( page, 'code' ).locator( 'input' ).fill( 'ab-123' );
	const part = ( name ) => field( page, 'address' ).locator( `[data-lbf-part="${ name }"] :is(input, select)` );
	await part( 'country' ).selectOption( 'IT' );
	await part( 'line1' ).fill( 'Via Roma 1' );
	await part( 'city' ).fill( 'Trieste' );
	await part( 'state' ).fill( 'Trieste' );
	await part( 'postcode' ).fill( '34121' );
	await page.locator( '.lbf-t-privacy input' ).check();
	await page.getByRole( 'button', { name: 'Send request' } ).click();
	await expect( page.locator( '.lbf-confirmation' ) ).toContainText( 'Request received.' );
	expect( entries( 'rich' )[ 0 ] ).toMatchObject( { phone: '+393471234567', code: 'ab-123' } );
} );

test( 'a failed network keeps what was typed, and a double click sends once', async ( { page } ) => {
	await open( page, url( 'contact' ) );
	await fillContact( page, 'Network test' );
	await page.route( '**/liberonda-forms/v1/submit/**', ( route ) => route.abort() );
	await sendButton( page ).click();
	await expect( page.locator( '.lbf-summary-errors' ) ).toContainText( 'was not sent' );
	await expect( field( page, 'who' ).locator( 'input' ) ).toHaveValue( 'Network test' );
	await page.unroute( '**/liberonda-forms/v1/submit/**' );

	const before = entries( 'contact' ).length;
	let posts = 0;
	page.on( 'request', ( request ) => ( posts += request.url().includes( '/submit/' ) ? 1 : 0 ) );
	await sendButton( page ).dblclick();
	await expect( page.locator( '.lbf-confirmation' ) ).toBeVisible();
	// A proof of work may add requests of its own, one after the other, never a second entry.
	expect( posts ).toBeGreaterThan( 0 );
	expect( entries( 'contact' ).length ).toBe( before + 1 );
} );

test( 'a script that cannot start leaves a working form', async ( { page } ) => {
	await page.addInitScript( () => ( window.CustomEvent = null ) );
	await page.goto( url( 'contact' ) );
	await fillContact( page, 'Broken at start' );
	await sendButton( page ).click();
	await expect( page.locator( '.lbf-confirmation' ) ).toContainText( 'Broken at start' );
} );

test( 'a script that breaks while sending lets the browser post', async ( { page } ) => {
	await open( page, url( 'contact' ) );
	await fillContact( page, 'Broken at send' );
	await page.evaluate( () => ( window.FormData = null ) );
	await sendButton( page ).click();
	await expect( page.locator( '.lbf-confirmation' ) ).toContainText( 'Broken at send' );
	expect( page.url() ).toContain( 'liberonda_forms_done=' );
} );

test( 'two copies of a form stay apart', async ( { page, browser } ) => {
	await open( page, url( 'twice' ) );
	const forms = page.locator( '.lbf-whole' );
	await expect( forms ).toHaveCount( 2 );
	const ids = await page.locator( '.lbf [id]' ).evaluateAll( ( all ) => all.map( ( el ) => el.id ) );
	expect( new Set( ids ).size ).toBe( ids.length );
	const second = forms.nth( 1 );
	await second.getByRole( 'button', { name: 'Send', exact: true } ).click();
	await expect( second.locator( '.lbf-summary-errors' ) ).toBeFocused();
	await expect( forms.nth( 0 ).locator( '.lbf-error' ) ).toHaveCount( 0 );
	await axe( page );

	const plain = await noScript( browser );
	await plain.goto( url( 'twice' ) );
	const other = plain.locator( '.lbf-whole' ).nth( 1 );
	await other.getByLabel( 'Your name' ).fill( 'Second copy' );
	await other.getByLabel( 'Email' ).fill( 'x@invalid' );
	await other.getByLabel( 'Message' ).fill( 'Hello there, this is the second one.' );
	await other.locator( '.lbf-t-privacy input' ).check();
	await other.getByRole( 'button', { name: 'Send', exact: true } ).click();
	await expect( other.locator( '.lbf-summary-errors' ) ).toBeVisible();
	await expect( plain.locator( '.lbf-whole' ).nth( 0 ).locator( '.lbf-summary-errors' ) ).toHaveCount( 0 );
	await expect( plain.locator( '.lbf-whole' ).nth( 0 ).getByLabel( 'Your name' ) ).toHaveValue( '' );
} );

for ( const theme of THEMES ) {
	test( `right to left on ${ theme }`, async ( { page } ) => {
		await open( page, url( 'rtl', theme ) );
		await expect( page.locator( '.lbf-whole' ) ).toHaveAttribute( 'dir', 'rtl' );
		const label = await field( page, 'who' ).locator( 'label' ).boundingBox();
		const box = await field( page, 'who' ).boundingBox();
		expect( box.x + box.width - ( label.x + label.width ) ).toBeLessThan( 4 );
		expect( await page.evaluate( () => document.documentElement.scrollWidth <= window.innerWidth ) ).toBe( true );
		await axe( page );
	} );
}

test( 'keyboard only', async ( { page } ) => {
	await open( page, url( 'contact' ) );
	await field( page, 'who' ).locator( 'input' ).focus();
	await page.keyboard.type( 'Keyboard person' );
	await page.keyboard.press( 'Tab' );
	await page.keyboard.type( 'keys@example.test' );
	await page.keyboard.press( 'Tab' );
	await page.keyboard.type( 'Written without touching a mouse at all.' );
	await page.keyboard.press( 'Tab' );
	await page.keyboard.press( 'Space' );
	await page.keyboard.press( 'Tab' );
	await expect( sendButton( page ) ).toBeFocused();
	await page.keyboard.press( 'Enter' );
	await expect( page.locator( '.lbf-confirmation' ) ).toBeFocused();
} );

test( 'Enter on an earlier page goes forward', async ( { page } ) => {
	await open( page, url( 'rich' ) );
	await fillFirstPage( page );
	await field( page, 'email' ).locator( 'input' ).press( 'Enter' );
	await expect( page.locator( '.lbf-page-title:visible' ) ).toHaveText( 'Address' );
} );

test( 'a closed form says so, a draft shows nothing to visitors', async ( { page } ) => {
	await page.goto( url( 'closed' ) );
	await expect( page.locator( '.lbf-notice' ) ).toHaveText( 'Registrations are over.' );
	await expect( page.locator( '.lbf-notice strong' ) ).toHaveCount( 1 );
	await expect( page.locator( '.lbf-field' ) ).toHaveCount( 0 );
	await expect( page.getByText( 'not published' ) ).toHaveCount( 0 );
} );

test( 'preview: the working copy sends nothing and asks for no token', async ( { page } ) => {
	await signIn( page, 'admin', 'admin' );
	const nonce = await page.evaluate( () => window.wpApiSettings?.nonce || '' ) || ( await ( await page.request.get( '/wp-admin/admin-ajax.php?action=rest-nonce' ) ).text() );
	const asked = [];
	page.on( 'request', ( request ) => request.url().includes( '/liberonda-forms/v1/' ) && asked.push( request.url() ) );
	await open( page, `/?liberonda_forms_preview=${ site.forms.draft }&_wpnonce=${ nonce }` );
	await sendButton( page ).click();
	await expect( page.locator( '.lbf-summary-errors' ) ).toBeFocused();
	await fillContact( page, 'Preview' );
	await sendButton( page ).click();
	await expect( page.locator( '.lbf-confirmation' ) ).toContainText( 'This is a preview.' );
	expect( asked ).toEqual( [] );
	expect( entries( 'draft' ) ).toEqual( [] );
} );

// Every file of ours that a page asks for, compressed.
const weigh = async ( page, address ) => {
	const sizes = {};
	page.on( 'request', ( request ) => {
		const at = new URL( request.url() ).pathname.split( 'plugins/liberonda-forms/' )[ 1 ];
		if ( at ) {
			sizes[ at ] = gzipSync( readFileSync( join( __dirname, '..', '..', at ) ), { level: 9 } ).length;
		}
	} );
	await open( page, address );
	await page.waitForLoadState( 'networkidle' );
	const total = Object.values( sizes ).reduce( ( a, b ) => a + b, 0 );
	console.log( 'weight', JSON.stringify( sizes ), 'total', total );
	const names = Object.keys( sizes ).map( ( at ) => at.split( '/' ).pop() );
	expect( names.some( ( name ) => name.endsWith( '.js' ) ) ).toBe( true );
	return { names, total };
};

test( 'weight: a contact form stays under 20 KB of compressed JavaScript and styles', async ( { page } ) => {
	const { names, total } = await weigh( page, url( 'contact' ) );
	expect( total ).toBeLessThan( 20 * 1024 );
	// The styles of other controls stay away.
	expect( names.filter( ( name ) => name.endsWith( '.css' ) ) ).toEqual( [ 'form.min.css' ] );
} );

test( 'weight: with a full design, icons and a tooltip it stays under 30 KB', async ( { page } ) => {
	const { names, total } = await weigh( page, url( 'dressed' ) );
	expect( names ).toContain( 'design.min.css' );
	expect( total ).toBeLessThan( 30 * 1024 );
} );

const parity = require( './parity-fields' );

// The check in the browser may let through what the server refuses, never the other way round.
const TRICKY = [
	'', '   ', '\u00a0', '\u00a0\u00a0abc\u00a0', 'a', 'abc', 'abcdef', 'a     b', 'abc     def', 'x'.repeat( 12 ), '  ab  ', 'a\u0001b\u0002c\u0003d',
	'123', '١٢٣', '۱۲۳', '१२३', '１２３', '١٢-abc', '12-ABC', 'ab-١٢٣', 'ab-१२३', '𝟏𝟐𝟑',
	'1٬234٫5', '١٬٢٣٤', '1,234.5', '1.234,5', '12,34,567', '1 234', '1\u202f234', '−5', '+5', '\u200f5', '５．５', '1，000', '007', '5.50',
	'José Ünal', 'Иван', 'محمد علي', '山田太郎', 'Zoë_1.b-c@d', '😀😀😀', '<b>abc</b>', '<p><strong>ab</strong> &amp; cd</p>', 'a &lt; b',
	'a@b.co', 'ada@bücher.de', 'ada@例え.jp', 'ada@xn--bcher-kva.de', 'ada@example。com', 'ADA@Example.COM', ' ada@example.com ', 'ü@example.com',
	'https://bücher.de/x', 'bücher.de', 'http://例え.jp/パス', 'example.com/a b', 'HTTPS://EXAMPLE.COM', 'https://user@example.com:8080/a?b=c#d',
	'09:05', '23:59', '2027-01-31', '2000-02-29', '+39 333 1234567', '٠٠٣٩ ٣٣٣ ١٢٣٤٥٦٧', '00100', '٠٠١٠٠', 'RM', 'IT', 'a', 'b', '1',
];

const parityPhp = ( cases, language ) => `
use Liberonda\\Forms\\Forms;
use Liberonda\\Forms\\Fields;
$f = static function ( $type, $key, $more = array() ) {
	return array( 'type' => $type, 'key' => $key, 'label' => $key, 'required' => true ) + $more;
};
$options = array( array( 'value' => 'a', 'label' => 'A' ), array( 'value' => 'b', 'label' => 'B' ) );
$fields = array(
	$f( 'text', 'text', array( 'minlength' => 3, 'maxlength' => 10 ) ),
	$f( 'textarea', 'textarea', array( 'minlength' => 3, 'maxlength' => 10 ) ),
	$f( 'richtext', 'richtext', array( 'minlength' => 3, 'maxlength' => 10 ) ),
	$f( 'number', 'number', array( 'min' => '1', 'max' => '2000000', 'decimals' => 1 ) ),
	$f( 'currency', 'currency' ),
	$f( 'mask', 'mask', array( 'mask' => 'aa-999' ) ),
	$f( 'mask', 'digits', array( 'mask' => '999' ) ),
	$f( 'username', 'username' ),
	$f( 'email', 'email' ),
	$f( 'email', 'twice', array( 'confirm' => true ) ),
	$f( 'password', 'password', array( 'confirm' => true ) ),
	$f( 'url', 'url' ),
	$f( 'date', 'date', array( 'min' => '2000-01-01', 'max' => '2030-12-31' ) ),
	$f( 'time', 'time', array( 'min' => '09:00', 'max' => '18:00' ) ),
	$f( 'daterange', 'daterange' ),
	$f( 'name', 'name' ),
	$f( 'address', 'address' ),
	$f( 'phone', 'phone', array( 'country' => 'IT' ) ),
	$f( 'postcode', 'postcode', array( 'country' => 'IT' ) ),
	$f( 'state', 'state', array( 'country' => 'IT' ) ),
	$f( 'country', 'country' ),
	$f( 'select', 'select', array( 'options' => $options ) ),
	$f( 'radio', 'radio', array( 'options' => $options, 'other' => true ) ),
	$f( 'checkboxes', 'checkboxes', array( 'options' => $options, 'min_choices' => 2 ) ),
	$f( 'multiselect', 'multiselect', array( 'options' => $options, 'max_choices' => 1 ) ),
	$f( 'privacy', 'privacy' ),
	$f( 'terms', 'terms' ),
	$f( 'yesno', 'yesno' ),
	// Limits that cannot be read are no limits, on both sides. Forms with them cannot be published
	// today, so they are written into the published version afterwards, as an old form has them.
	$f( 'number', 'numberlimit', array( 'min' => '771', 'max' => '772', 'decimals' => '3' ) ),
	$f( 'currency', 'currencylimit', array( 'min' => '771', 'max' => '772' ) ),
	$f( 'text', 'textlimit', array( 'minlength' => 773, 'maxlength' => 774 ) ),
	$f( 'textarea', 'arealimit', array( 'maxlength' => 774 ) ),
	$f( 'password', 'passlimit', array( 'minlength' => 773 ) ),
	$f( 'checkboxes', 'picklimit', array( 'options' => $options, 'min_choices' => 1, 'max_choices' => 2 ) ),
);
${ parity.FIELDS }
${ parity.ARRIVED }
$missing = array();
foreach ( Fields::all() as $name => $type ) {
	// What has to be paid is worked out again by the server, whatever the page says: payments.spec.js.
	if ( $type->is_input() && ! in_array( $name, array( 'hidden', 'payment' ), true ) && ! in_array( $name, array_column( $fields, 'type' ), true ) ) {
		$missing[] = $name;
	}
}
// The form has the fields of these cases only.
$asked  = array_flip( array( '${ [ ...new Set( cases.map( ( one ) => one[ 0 ] ) ) ].join( "', '" ) }' ) );
$fields = array_values( array_filter( $fields, static function ( $field ) use ( $asked ) { return isset( $asked[ $field['key'] ] ); } ) );
$id = Forms::create( array( 'title' => 'E2E parity', 'language' => '${ language }', 'fields' => $fields ) );
Forms::publish( $id );
global $wpdb;
$table  = Liberonda\\Forms\\Install::table( 'versions' );
$stored = json_decode( $wpdb->get_var( $wpdb->prepare( 'SELECT doc FROM %i WHERE form_id = %d', $table, $id ) ), true );
foreach ( $stored['fields'] as &$field ) {
	foreach ( array( 'min' => '1.000', 'max' => '2.000', 'minlength' => '1.000', 'maxlength' => '1.000', 'decimals' => '1.000', 'min_choices' => '2.000', 'max_choices' => '1.000' ) as $name => $bad ) {
		if ( 'limit' === substr( $field['key'], -5 ) && isset( $field[ $name ] ) && '' !== $field[ $name ] && $field[ $name ] ) {
			$field[ $name ] = $bad;
		}
	}
}
unset( $field );
$wpdb->update( $table, array( 'doc' => wp_json_encode( $stored ) ), array( 'form_id' => $id ) );
wp_cache_flush();
$doc = Forms::published( $id );
$server = array();
foreach ( json_decode( <<<'JSON'
${ JSON.stringify( cases ) }
JSON
, true ) as $case ) {
	list( , $errors ) = Liberonda\\Forms\\Answers::read( $doc, array( 'liberonda_forms' => array( $case[0] => $arrived( $id, $doc, $case ) ) ), '${ language }' );
	// Errors in a repeating group name the row too: "rows.1.a".
	$server[] = ! preg_grep( '/^' . $case[0] . '(\\.|$)/', array_keys( $errors ) );
}
$page = wp_insert_post( array( 'post_title' => 'lbf-e2e-parity', 'post_name' => 'lbf-e2e-parity', 'post_status' => 'publish', 'post_type' => 'page', 'post_content' => '[liberonda_forms id="' . $id . '"]' ) );
echo wp_json_encode( array( 'form' => $id, 'page' => $page, 'server' => $server, 'missing' => $missing ) );
`;

function parityCases() {
	const cases = [];
	const add = ( key, value ) => cases.push( [ key, value ] );
	for ( const v of TRICKY ) {
		for ( const key of [ 'text', 'textarea', 'richtext', 'number', 'currency', 'mask', 'digits', 'username', 'email', 'url', 'date', 'time', 'phone', 'postcode', 'state', 'country', 'select', 'privacy', 'terms', 'yesno' ] ) {
			add( key, 'phone' === key ? { number: v, country: 'IT' } : v );
		}
		add( 'twice', { value: v, confirm: v } );
		add( 'password', { value: v, confirm: v } );
		add( 'name', { first: v, last: 'Rossi' } );
		add( 'name', { first: v, last: v } );
		for ( const part of [ 'line1', 'city', 'state', 'postcode' ] ) {
			add( 'address', { country: 'IT', line1: 'Via Roma 1', city: 'Roma', state: 'RM', postcode: '00100', [ part ]: v } );
		}
		add( 'daterange', { from: v, to: v } );
		add( 'radio', { other: v } );
	}
	add( 'twice', { value: 'ada@bücher.de', confirm: 'ada@xn--bcher-kva.de' } );
	add( 'twice', { value: 'Ada@Example.com', confirm: ' ada@example.COM ' } );
	add( 'daterange', { from: '2027-01-01', to: '2027-02-01' } );
	for ( const picked of [ [ 'a' ], [ 'b' ], [ 'a', 'b' ] ] ) {
		add( 'checkboxes', picked );
		add( 'multiselect', picked );
		add( 'radio', picked.slice( 0, 1 ) );
	}
	for ( const v of TRICKY ) {
		for ( const key of [ 'numberlimit', 'currencylimit', 'textlimit', 'arealimit' ] ) {
			add( key, v );
		}
		add( 'passlimit', v );
	}
	for ( const picked of [ [ 'a' ], [ 'a', 'b' ] ] ) {
		add( 'picklimit', picked );
	}
	// The box ticked is in the list above already, as the string "1".
	add( 'yesno', '0' );
	return cases;
}

// Numbers are written differently from language to language.
// Files, orders, tables and prices have a form of their own: every case checks the whole form again.
const PARITY = { '': parityCases, ', newer fields': () => parity.newCases( TRICKY ) };
for ( const language of [ 'en_US', 'it_IT' ] ) for ( const [ which, list ] of Object.entries( PARITY ) ) test( `the browser never refuses what the server accepts, ${ language }${ which }`, async ( { page } ) => {
	// Thousands of submissions, on a computer that may be busy with other tests.
	test.setTimeout( 240000 );
	const cases = list();
	const made = JSON.parse( php( parityPhp( cases, language ) ) );
	try {
		expect( made.missing, 'types without a case' ).toEqual( [] );
		await open( page, '/lbf-e2e-parity/' );
		let sent = 0;
		page.on( 'request', ( request ) => ( sent += 'POST' === request.method() && ! request.url().includes( '/liberonda-forms/v1/upload/' ) ? 1 : 0 ) );
		await page.evaluate( `window.liberondaFormsPng = '${ parity.PNG }'; window.liberondaFormsFill = ${ parity.lbfFill }` );
		const browser = await page.evaluate( async ( list ) => {
			const form = document.querySelector( 'form.lbf-form' );
			const one = async ( [ key, value ] ) => {
				form.reset();
				const controls = [ ...form.elements ].filter( ( el ) => el.name === `liberonda_forms[${ key }]` || el.name.startsWith( `liberonda_forms[${ key }][` ) );
				const given = await window.liberondaFormsFill( key, value );
				if ( undefined === given && ! controls.length ) {
					return 'absent';
				}
				let held = false;
				const picks = Array.isArray( value ) ? value : null;
				const set = ( part, text ) => {
					for ( const el of controls ) {
						const own = el.name.slice( key.length + 17 ).replace( /^\[|\]$/g, '' );
						if ( 'hidden' === el.type || ( null !== part && own !== part && ! ( 'value' === part && '' === own ) ) ) {
							continue;
						}
						if ( 'checkbox' === el.type || 'radio' === el.type ) {
							el.checked = picks ? picks.includes( el.value ) : el.value === text;
							held = held || el.checked;
						} else if ( 'SELECT' === el.tagName ) {
							[ ...el.options ].forEach( ( option ) => ( option.selected = picks ? picks.includes( option.value ) : option.value === text ) );
							held = held || [ ...el.options ].some( ( option ) => option.selected && '' !== option.value );
						} else {
							el.value = text;
							held = held || '' !== el.value;
						}
					}
				};
				if ( undefined !== given ) {
					held = given;
				} else if ( picks ) {
					set( null, '' );
				} else if ( 'string' === typeof value ) {
					set( 'value', value );
				} else {
					Object.entries( value ).forEach( ( [ part, text ] ) => set( part, text ) );
				}
				// What a control cannot hold cannot be typed either.
				const empty = '' === value || ( 'string' !== typeof value && Object.values( value ).every( ( v ) => '' === v ) );
				if ( ! held && ! empty ) {
					return 'cannot';
				}
				form.requestSubmit();
				return ! form.querySelector( `.lbf-field[data-lbf-field="${ key }"] .lbf-error:not([hidden])` );
			};
			const out = [];
			for ( const item of list ) {
				out.push( await one( item ) );
			}
			return out;
		}, cases );
		const stricter = cases.filter( ( one, i ) => false === browser[ i ] && made.server[ i ] );
		expect( stricter, 'refused here, accepted by the server' ).toEqual( [] );
		expect( sent ).toBe( 0 );
		const compared = browser.filter( ( verdict ) => 'boolean' === typeof verdict ).length;
		console.log( `parity: ${ compared } of ${ cases.length } cases compared` );
		expect( compared ).toBeGreaterThan( cases.length / 2 );
		// Those the site fills in: nothing on the page, nothing to refuse.
		const given = cases.map( ( one, i ) => [ one[ 0 ], browser[ i ], made.server[ i ] ] ).filter( ( [ key ] ) => parity.GIVEN.includes( key ) );
		expect( given.filter( ( [ , here, there ] ) => 'absent' !== here || ! there ) ).toEqual( [] );
		// Every field had at least one value that both sides looked at and the server accepts.
		const unseen = [ ...new Set( cases.map( ( one ) => one[ 0 ] ) ) ].filter(
			( key ) => ! parity.GIVEN.includes( key ) && ! cases.some( ( one, i ) => one[ 0 ] === key && 'boolean' === typeof browser[ i ] && made.server[ i ] )
		);
		expect( unseen, 'fields never compared on a good value' ).toEqual( [] );
	} finally {
		php( `Liberonda\\Forms\\Forms::delete( ${ made.form } ); wp_delete_post( ${ made.page }, true );` );
	}
} );
