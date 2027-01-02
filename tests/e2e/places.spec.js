// Forms and their parts in several places of a page, while something else also runs the content
// and throws the result away. Whatever happens: no id twice, every form that shows can be sent,
// and nothing is left of what was thrown away.
const { test, expect } = require( '@playwright/test' );
const { php, make, unmake, entries, calm, install, uninstall } = require( './site' );

// LIBERONDA_FORMS_THEMES for an older WordPress, where the newest themes do not install.
const THEMES = ( process.env.LIBERONDA_FORMS_THEMES || 'twentytwentyfive,twentytwentyone' ).split( ',' );
const RUNS = [ '', 'head', 'body', 'title', 'thepost', 'excerpt', 'footer', 'head,body,title,thepost,excerpt,footer', 'body,body', 'inner', 'direct', 'inner,direct,body,excerpt' ];
const HEADERS = [ '', 'whole', 'parts' ];
const FOOTERS = [ '', 'whole' ];

const FIXTURES = `
$forms['form'] = $make( array( 'title' => 'E2E pages places', 'fields' => array( $f( 'text', 'who', 'Your name', $req ) ), 'confirmations' => array( array( 'message' => 'Thank you, {field:who}.' ) ) ) );
$id = $forms['form'];
$parts = $block( 'field', array( 'formId' => $id, 'fieldId' => $ids( $id )['who'] ) ) . $block( 'submit', array( 'formId' => $id ) );
$pages['whole'] = $page( 'pl-whole', $block( 'form', array( 'formId' => $id ) ) );
$pages['parts'] = $page( 'pl-parts', $parts );
$pages['codes'] = $page( 'pl-codes', '<!-- wp:shortcode -->[liberonda_forms_part form="' . $id . '" part="field" key="who"][liberonda_forms_part form="' . $id . '" part="submit"]<!-- /wp:shortcode -->' );
$pages['inform'] = $page( 'pl-inform', '<!-- wp:html --><form action="/"><!-- /wp:html -->' . $parts . '<!-- wp:html --></form><!-- /wp:html -->' );
$forms['back'] = $make( array( 'title' => 'E2E pages back', 'fields' => array( $f( 'text', 'who', 'Your name' ), $f( 'hidden', 'camp', 'Campaign', array( 'source' => 'param', 'param' => 'camp' ) ) ) ) );
$pages['back'] = $page( 'pl-back', $block( 'form', array( 'formId' => $forms['back'] ) ) );
$pages['loose'] = $page( 'pl-loose', '<!-- wp:html --><form action="/"><input name="s"></form><!-- /wp:html -->' . $parts );
foreach ( array( 'lbfloop one', 'lbfloop two' ) as $title ) {
	$pages[ $title ] = wp_insert_post( array( 'post_title' => $title, 'post_status' => 'publish', 'post_content' => wp_slash( '<!-- wp:paragraph --><p>lbfloop</p><!-- /wp:paragraph -->' . $parts ) ) );
}
$pages['loop'] = $page( 'pl-loop', '<!-- wp:query {"query":{"perPage":2,"postType":"post","inherit":false,"order":"asc","orderBy":"title","search":"lbfloop"}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-content /--><!-- /wp:post-template --></div><!-- /wp:query -->' );
`;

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

const address = ( name, query ) => `/lbf-p-pl-${ name }/?` + new URLSearchParams( { liberonda_forms_form: site.forms.form, ...query } );

// What is wrong with the page as the browser parses it.
const faults = ( page, url, forms ) =>
	page.evaluate( async ( [ from, wanted ] ) => {
		const document = new DOMParser().parseFromString( await ( await fetch( from ) ).text(), 'text/html' );
		const all = ( selector ) => [ ...document.querySelectorAll( selector ) ];
		const out = [];
		const ids = all( '[id^="lbf-"]' ).map( ( el ) => el.id );
		out.push( ...ids.filter( ( id, at ) => ids.indexOf( id ) !== at ).map( ( id ) => 'twice: ' + id ) );
		const shown = all( 'form.lbf-form' ).map( ( el ) => el.id );
		if ( shown.length !== wanted ) {
			out.push( `${ shown.length } forms, not ${ wanted }: ${ shown }` );
		}
		for ( const id of shown ) {
			for ( const [ what, selector ] of [ [ 'fields', `[name="liberonda_forms[who]"][form="${ id }"]` ], [ 'button', `.lbf-submit[form="${ id }"]` ], [ 'data', `script[data-lbf-data="${ id }"]` ] ] ) {
				const count = all( selector ).length;
				// Parts in the header and in the content are one copy, with a button in each.
				if ( 'button' === what ? ! count : 1 !== count ) {
					out.push( `${ id }: ${ count } ${ what }` );
				}
			}
		}
		for ( const el of all( '[data-lbf-form], script[data-lbf-data]' ) ) {
			const id = el.dataset.lbfForm || el.dataset.lbfData;
			if ( ! shown.includes( id ) ) {
				out.push( 'left over: ' + id );
			}
		}
		return [ ...new Set( out ) ];
	}, [ url, forms ] );

const wanted = ( name, header, footer ) =>
	( 'whole' === header ? 1 : 0 ) + ( 'whole' === footer ? 1 : 0 ) + ( 'parts' === header ? 1 : 0 ) + 1;

for ( const theme of THEMES ) {
	test( `${ theme }: every run, header, content and footer`, async ( { page } ) => {
		test.setTimeout( 900000 );
		await page.goto( address( 'whole', {} ) );
		const wrong = [];
		for ( const runs of RUNS ) {
			for ( const header of HEADERS ) {
				for ( const footer of FOOTERS ) {
					for ( const name of [ 'whole', 'parts', 'codes' ] ) {
						const query = { liberonda_forms_theme: theme, liberonda_forms_runs: runs, liberonda_forms_header: header, liberonda_forms_footer: footer };
						const found = await faults( page, address( name, query ), wanted( name, header, footer ) );
						if ( found.length ) {
							wrong.push( `${ name } runs=${ runs } header=${ header } footer=${ footer }: ${ found.join( '; ' ) }` );
						}
					}
				}
			}
		}
		expect( wrong ).toEqual( [] );
	} );

	// Sends every form of the page, one visit each, and counts what arrives.
	for ( const [ name, header, footer ] of [ [ 'parts', 'whole', 'whole' ], [ 'whole', 'parts', 'whole' ], [ 'whole', 'whole', '' ] ] ) {
		test( `${ theme }: all sends, ${ name } content, ${ header } header, ${ footer || 'no' } footer`, async ( { page } ) => {
			const url = address( name, { liberonda_forms_theme: theme, liberonda_forms_runs: 'head,body,title,thepost,excerpt,footer', liberonda_forms_header: header, liberonda_forms_footer: footer } );
			const count = wanted( name, header, footer );
			const before = entries( site.forms.form ).length;
			for ( let n = 0; n < count; n++ ) {
				await page.goto( url );
				await page.locator( '[name="liberonda_forms[who]"]' ).nth( n ).fill( 'Anna ' + n );
				await page.locator( '.lbf-submit' ).nth( n ).click();
				await expect( page.locator( '.lbf-confirmation' ) ).toContainText( `Thank you, Anna ${ n }.` );
			}
			expect( entries( site.forms.form ).length ).toBe( before + count );
		} );
	}

	test( `${ theme }: a Query Loop of whole posts has one copy for each`, async ( { page } ) => {
		const url = address( 'loop', { liberonda_forms_theme: theme, liberonda_forms_runs: 'body,excerpt' } );
		await page.goto( url );
		expect( await faults( page, url, 2 ) ).toEqual( [] );
		for ( const n of [ 0, 1 ] ) {
			await page.goto( url );
			await page.locator( '[name="liberonda_forms[who]"]' ).nth( n ).fill( 'Loop' );
			await page.locator( '.lbf-submit' ).nth( n ).click();
			await expect( page.locator( '.lbf-confirmation' ) ).toContainText( 'Thank you, Loop.' );
		}
		expect( entries( site.forms.form ).length ).toBe( 2 );
	} );
}

// Sends the copy at that place and expects its own thanks, or its own errors.
async function sendOne( page, url, at, name ) {
	await page.goto( url );
	await page.locator( '[name="liberonda_forms[who]"]' ).nth( at ).fill( name );
	await page.locator( '.lbf-submit' ).nth( at ).click();
	await expect( page.locator( '.lbf-confirmation' ) ).toHaveCount( 1 );
	await expect( page.locator( '.lbf-confirmation' ) ).toContainText( `Thank you, ${ name }.` );
}

for ( const js of [ true, false ] ) {
	const open = async ( browser ) => ( await browser.newContext( { javaScriptEnabled: js } ) ).newPage();

	for ( const [ what, name, query, copies ] of [
		[ 'shortcode parts behind a table of contents', 'codes', { liberonda_forms_runs: 'inner' }, 1 ],
		[ 'block parts rendered and thrown away', 'parts', { liberonda_forms_runs: 'direct,inner' }, 1 ],
		[ 'the theme prints the form through the content filters', 'whole', { liberonda_forms_text: 'form' }, 2 ],
		[ 'the same, at the top', 'whole', { liberonda_forms_text: 'form', liberonda_forms_at: 'body' }, 2 ],
		[ 'words of the theme through the content filters, parts in a form of the content', 'inform', { liberonda_forms_text: 'hello', liberonda_forms_at: 'body' }, 1 ],
		[ 'the post shown twice', 'whole', { liberonda_forms_again: 1 }, 2 ],
		[ 'the post of parts shown twice', 'parts', { liberonda_forms_again: 1 }, 2 ],
		[ 'runs that happen only when the page is first shown', 'whole', { liberonda_forms_runs: 'body,inner,direct', liberonda_forms_getonly: 1, liberonda_forms_header: 'whole' }, 2 ],
	] ) {
		test( `${ what }: ids unique, every copy sends, JavaScript ${ js }`, async ( { browser } ) => {
			const page = await open( browser );
			const url = address( name, query );
			await page.goto( url );
			const ids = await page.locator( '[id^="lbf-"]' ).evaluateAll( ( all ) => all.map( ( el ) => el.id ) );
			expect( ids.filter( ( id, at ) => ids.indexOf( id ) !== at ) ).toEqual( [] );
			await expect( page.locator( '.lbf-submit' ) ).toHaveCount( copies );
			const before = entries( site.forms.form ).length;
			for ( let at = 0; at < copies; at++ ) {
				await sendOne( page, url, at, `Copy ${ at }` );
			}
			expect( entries( site.forms.form ).length ).toBe( before + copies );
			await page.context().close();
		} );
	}
}

// Without JavaScript a form sent with a mistake comes back with the message beside itself.
for ( const [ what, query, at ] of [
	[ 'the second of two', { liberonda_forms_header: 'whole' }, 1 ],
	[ 'the first of two, with runs only when first shown', { liberonda_forms_header: 'whole', liberonda_forms_runs: 'body,inner,direct', liberonda_forms_getonly: 1 }, 0 ],
	[ 'the copy the theme printed', { liberonda_forms_text: 'form' }, 1 ],
] ) {
	test( `errors come back in the copy that was sent: ${ what }`, async ( { browser } ) => {
		const page = await ( await browser.newContext( { javaScriptEnabled: false } ) ).newPage();
		await page.goto( address( 'whole', query ) );
		// A space passes the browser and is empty for the server.
		await page.locator( '[name="liberonda_forms[who]"]' ).nth( at ).fill( ' ' );
		await page.locator( '.lbf-submit' ).nth( at ).click();
		await expect( page.locator( '.lbf-summary-errors' ) ).toHaveCount( 1 );
		const forms = await page.locator( '.lbf-submit' ).evaluateAll( ( all ) => all.map( ( el ) => el.form.id ) );
		const link = await page.locator( '.lbf-summary-errors a' ).first().getAttribute( 'href' );
		expect( link ).toBe( `#${ forms[ at ] }-who` );
		await page.context().close();
	} );
}

test( 'with the style sheet off, a run thrown away keeps the style', async ( { page } ) => {
	php( `$s = get_option( 'liberonda_forms_settings', array() ); $s['css'] = false; update_option( 'liberonda_forms_settings', $s );` );
	try {
		for ( const runs of [ 'thepost', 'inner', 'direct' ] ) {
			await page.goto( address( 'whole', { liberonda_forms_runs: runs } ) );
			await expect( page.locator( '.lbf-nojs' ) ).toBeHidden();
			expect( await page.evaluate( () => [ ...document.querySelectorAll( 'style' ) ].some( ( el ) => el.textContent.includes( '.lbf-nojs' ) ) ), runs ).toBe( true );
		}
	} finally {
		php( `$s = get_option( 'liberonda_forms_settings', array() ); unset( $s['css'] ); update_option( 'liberonda_forms_settings', $s );` );
	}
} );

test( 'back through the history, a hidden field takes its value of the address again', async ( { page } ) => {
	await page.goto( address( 'back', { camp: 'summer' } ) );
	await expect( page.locator( '[name="liberonda_forms[camp]"]' ) ).toHaveValue( 'summer' );
	await page.goto( '/' );
	await page.goBack();
	await expect( page.locator( '[name="liberonda_forms[camp]"]' ) ).toHaveValue( 'summer' );
} );

for ( const js of [ true, false ] ) {
	test( `another form in the content and no wp_footer, JavaScript ${ js }`, async ( { browser } ) => {
		const page = await ( await browser.newContext( { javaScriptEnabled: js } ) ).newPage();
		await page.goto( address( 'loose', { liberonda_forms_nofooter: 1 } ) );
		await page.locator( '[name="liberonda_forms[who]"]' ).fill( 'Anna' );
		await page.locator( '.lbf-submit' ).click();
		await expect( page.locator( '.lbf-confirmation' ) ).toContainText( 'Thank you, Anna.' );
		await page.context().close();
	} );
}

test( 'inside a form of the theme, without JavaScript, it says so', async ( { browser } ) => {
	const page = await ( await browser.newContext( { javaScriptEnabled: false } ) ).newPage();
	for ( const name of [ 'parts', 'whole' ] ) {
		await page.goto( address( name, { liberonda_forms_wrap: 1 } ) );
		await expect( page.locator( '.lbf-nojs' ), name ).toBeVisible();
		await page.goto( address( name, {} ) );
		await expect( page.locator( '.lbf-nojs' ), name ).toBeHidden();
	}
	await page.context().close();
} );
