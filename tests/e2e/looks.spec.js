// What a visitor reads, on themes that paint fields their own way: text against what is behind it,
// links that look like links, and fields side by side after "Split into blocks".
const { test, expect } = require( '@playwright/test' );
const { inSite, make, unmake, calm, install, uninstall, editorPreferences } = require( './site' );
const { signIn } = require( './admin-helpers' );

const MU = `<?php
defined( 'ABSPATH' ) || exit;
if ( isset( $_GET['liberonda_forms_dark'] ) ) {
	add_filter( 'theme_mod_respect_user_color_preference', '__return_true' );
}
if ( isset( $_GET['liberonda_forms_evening'] ) ) {
	add_filter( 'wp_theme_json_data_user', static function ( $data ) {
		return $data->update_with( wp_json_file_decode( get_theme_file_path( 'styles/01-evening.json' ), array( 'associative' => true ) ) );
	} );
}
`;

const FIXTURES = `
$forms['looks'] = $make( array( 'title' => 'E2E looks', 'fields' => array(
	$f( 'name', 'person', 'Name', $req ),
	$f( 'text', 'who', 'Nickname', array( 'placeholder' => 'What friends say' ) ),
	$f( 'textarea', 'msg', 'Message', array( 'placeholder' => 'Write here', 'required' => true ) ),
	$f( 'select', 'pick', 'Pick', array( 'options' => array( array( 'value' => 'a', 'label' => 'Alpha' ) ) ) ),
	$f( 'date', 'day', 'Day' ),
	$f( 'terms', 'ok', 'I accept the [rules](https://example.org/rules).', array( 'required' => true ) ),
) ) );
$forms['row'] = $make( array( 'title' => 'E2E looks row', 'fields' => array( $f( 'name', 'person', 'Name', array( 'width' => 'half' ) ), $f( 'email', 'mail', 'Email', array( 'width' => 'half' ) ), $f( 'textarea', 'msg', 'Message' ) ) ) );
$forms['dress'] = $make( array( 'title' => 'E2E looks dress', 'design' => array( 'preset' => 'material' ), 'fields' => array(
	$f( 'text', 'who', 'Nickname', array( 'icon' => 'user', 'tooltip' => 'As friends call you', 'placeholder' => 'Annie' ) ),
	$f( 'radio', 'size', 'Size', array( 'style' => array( 'choice_variant' => 'pills' ), 'options' => array( array( 'value' => 's', 'label' => 'Small' ), array( 'value' => 'l', 'label' => 'Large' ) ) ) ),
) ) );
$forms['own'] = $make( array( 'title' => 'E2E looks own', 'design' => array( 'background' => '#fff8f0', 'button_background' => '#1b1b3a' ), 'fields' => array( $f( 'text', 'who', 'Nickname' ) ) ) );
$pages['own'] = $page( 'l-own', $block( 'form', array( 'formId' => $forms['own'] ) ) );
$pages['dress'] = $page( 'l-dress', $block( 'form', array( 'formId' => $forms['dress'] ) ) );
$pages['looks'] = $page( 'l-looks', $block( 'form', array( 'formId' => $forms['looks'] ) ) );
`;

const THEMES = {
	'Twenty Twenty-One, dark': { query: 'liberonda_forms_theme=twentytwentyone&liberonda_forms_dark=1', scheme: 'dark' },
	'Twenty Twenty-One, light': { query: 'liberonda_forms_theme=twentytwentyone', scheme: 'light' },
	'Twenty Twenty-Five': { query: '', scheme: 'light' },
	'Twenty Twenty-Five, Evening': { query: 'liberonda_forms_evening=1', scheme: 'light' },
	'dark fields on a light page': { query: '', scheme: 'light', css: 'input, textarea, select { background: #222; color: #eee }' },
};

let site;
test.beforeAll( () => {
	install();
	inSite( [ 'sh', '-c', 'cat > wp-content/mu-plugins/lbf-looks.php' ], MU );
	site = make( FIXTURES );
} );
test.afterAll( () => {
	unmake( site );
	inSite( [ 'rm', '-f', 'wp-content/mu-plugins/lbf-looks.php' ] );
	uninstall();
} );
test.beforeEach( () => calm() );

// Contrast of each text against the colours painted behind it.
const measure = ( page ) =>
	page.evaluate( () => {
		const paint = Object.assign( document.createElement( 'canvas' ), { width: 1, height: 1 } ).getContext( '2d', { willReadFrequently: true } );
		const pixel = () => [ ...paint.getImageData( 0, 0, 1, 1 ).data ].slice( 0, 3 );
		const light = ( rgb ) => rgb.map( ( v ) => v / 255 ).map( ( v ) => ( v <= 0.04045 ? v / 12.92 : ( ( v + 0.055 ) / 1.055 ) ** 2.4 ) ).reduce( ( sum, v, i ) => sum + v * [ 0.2126, 0.7152, 0.0722 ][ i ], 0 );
		const ratio = ( el, pseudo ) => {
			const chain = [];
			for ( let node = el; node; node = node.parentElement ) {
				chain.unshift( getComputedStyle( node ).backgroundColor );
			}
			paint.globalAlpha = 1;
			paint.fillStyle = '#fff';
			paint.fillRect( 0, 0, 1, 1 );
			for ( const colour of chain ) {
				paint.fillStyle = colour;
				paint.fillRect( 0, 0, 1, 1 );
			}
			const behind = light( pixel() );
			const style = getComputedStyle( el, pseudo );
			paint.globalAlpha = pseudo ? Number( style.opacity ) : 1;
			paint.fillStyle = style.color;
			paint.fillRect( 0, 0, 1, 1 );
			const text = light( pixel() );
			return Math.round( ( ( Math.max( text, behind ) + 0.05 ) / ( Math.min( text, behind ) + 0.05 ) ) * 10 ) / 10;
		};
		const out = {};
		document.querySelectorAll( '.lbf-field :is(input[type="text"], input[type="date"], textarea, select, option)' ).forEach( ( el, i ) => {
			out[ `${ el.tagName } ${ i }` ] = ratio( el );
			if ( el.placeholder ) {
				out[ `placeholder ${ i }` ] = ratio( el, '::placeholder' );
			}
		} );
		document.querySelectorAll( '.lbf-error' ).forEach( ( el, i ) => ( out[ `error ${ i }` ] = ratio( el ) ) );
		return out;
	} );

for ( const [ name, theme ] of Object.entries( THEMES ) ) {
	test( `typed text, placeholders and errors can be read: ${ name }`, async ( { page } ) => {
		await page.emulateMedia( { colorScheme: theme.scheme, reducedMotion: 'reduce' } );
		await page.goto( `/lbf-p-l-looks/?${ theme.query }` );
		if ( theme.css ) {
			await page.addStyleTag( { content: theme.css } );
		}
		await page.locator( '.lbf-submit' ).click();
		await expect( page.locator( '.lbf-error' ).first() ).toBeVisible();
		await page.locator( '[name="liberonda_forms[person][first]"]' ).fill( 'Anna' );
		const read = await measure( page );
		// The variation really is the dark one.
		if ( name.endsWith( 'Evening' ) ) {
			await expect( page.locator( 'body' ) ).not.toHaveCSS( 'background-color', 'rgb(255, 255, 255)' );
		}
		expect( Object.keys( read ).length ).toBeGreaterThan( 7 );
		expect( Object.fromEntries( Object.entries( read ).filter( ( [ , value ] ) => value < 4.5 ) ) ).toEqual( {} );
		if ( 'Twenty Twenty-One, dark' === name ) {
			await expect( page.locator( 'body' ) ).toHaveClass( /is-dark-theme/ );
			await page.locator( '[name="liberonda_forms[person][last]"]' ).fill( 'Verdi' );
			await page.locator( '[name="liberonda_forms[who]"]' ).fill( 'Annie' );
			await page.locator( '[name="liberonda_forms[msg]"]' ).fill( 'Good morning, is Tuesday free?' );
			await page.locator( '[name="liberonda_forms[day]"]' ).fill( '2027-01-12' );
			await page.locator( '.lbf-consent input' ).check();
			await page.locator( '.lbf' ).screenshot( { path: process.env.LIBERONDA_FORMS_SHOT || 'dist/looks-twentytwentyone-dark.png' } );
		}
	} );
}

for ( const theme of [ '', 'twentytwentyone' ] ) {
	test( `icons, tooltips and moving labels ${ theme }`, async ( { page } ) => {
		await page.emulateMedia( { reducedMotion: 'reduce' } );
		await page.goto( `/lbf-p-l-dress/?liberonda_forms_theme=${ theme }` );
		const input = page.locator( '[name="liberonda_forms[who]"]' );
		const label = page.locator( '.lbf-float .lbf-label' );
		const top = async () => ( await label.boundingBox() ).y;
		const before = await top();
		await input.fill( 'Anna' );
		expect( await top() ).toBeLessThan( before - 5 );

		// The text starts after the icon.
		const icon = await page.locator( '.lbf-ico-mark svg' ).boundingBox();
		const box = await input.boundingBox();
		const padding = await input.evaluate( ( el ) => parseFloat( getComputedStyle( el ).paddingLeft ) );
		expect( box.x + padding ).toBeGreaterThanOrEqual( icon.x + icon.width );

		const tip = page.getByRole( 'tooltip', { includeHidden: true } );
		await expect( tip ).toBeHidden();
		await page.getByRole( 'button', { name: 'About: Nickname' } ).click();
		await expect( tip ).toBeVisible();
		await page.keyboard.press( 'Escape' );
		await expect( tip ).toBeHidden();

		await page.getByRole( 'radio', { name: 'Large' } ).focus();
		await page.keyboard.press( 'Space' );
		await expect( page.getByRole( 'radio', { name: 'Large' } ) ).toBeChecked();
	} );
}

test( 'the link of a consent is underlined also where a page builder strips links', async ( { page } ) => {
	await page.goto( '/lbf-p-l-looks/' );
	await page.addStyleTag( { content: '.elementor a { text-decoration: none; box-shadow: none }' } );
	await page.evaluate( () => document.body.classList.add( 'elementor' ) );
	await expect( page.locator( '.lbf-consent a' ) ).toHaveCSS( 'text-decoration-line', 'underline' );
} );

test( 'fields side by side stay so after "Split into blocks"', async ( { page } ) => {
	editorPreferences();
	await signIn( page, 'admin', 'admin' );
	await page.goto( '/wp-admin/post-new.php?post_type=page' );
	await page.waitForFunction( () => window.wp?.data?.select( 'core/block-editor' )?.getBlocks );
	await page.evaluate( ( formId ) => {
		const block = window.wp.blocks.createBlock( 'liberonda-forms/form', { formId } );
		window.wp.data.dispatch( 'core/block-editor' ).resetBlocks( [ block ] );
		window.wp.data.dispatch( 'core/block-editor' ).selectBlock( block.clientId );
	}, site.forms.row );
	await page.getByRole( 'button', { name: 'Split into blocks' } ).first().click();
	const tree = () =>
		page.evaluate( () => {
			const walk = ( block ) => [ block.name.replace( /^(core|liberonda-forms)\//, '' ) + ( block.attributes.width ? ' ' + block.attributes.width : '' ), ...block.innerBlocks.map( walk ) ];
			return window.wp.data.select( 'core/block-editor' ).getBlocks()[ 0 ].innerBlocks.map( walk );
		} );
	await expect.poll( tree ).toEqual( [ [ 'messages' ], [ 'columns', [ 'column 50%', [ 'field' ] ], [ 'column 50%', [ 'field' ] ] ], [ 'field' ], [ 'submit' ] ] );
} );

// Pages cached by 0.1.0: the colours are in the HTML, and design.css, which has their rules now, is
// not asked for. The page of today is written as that version wrote it.
const DESIGN = /<link[^>]*liberonda_forms_design-css[^>]*>/g;
const older = ( html ) => html.replace( / lbf-f-\d+/g, '' );
const asked = ( page ) => {
	const list = [];
	page.on( 'request', ( request ) => /design(\.min)?\.css/.test( request.url() ) && list.push( request.url() ) );
	return list;
};
const colour = ( page, selector ) => page.locator( selector ).first().evaluate( ( el ) => getComputedStyle( el ).backgroundColor );
const cached = async ( page, change ) => {
	const url = `/?page_id=${ site.pages.own }`;
	const html = await ( await page.request.get( url ) ).text();
	expect( html ).toMatch( DESIGN );
	expect( html ).toMatch( / lbf-f-\d+/ );
	await page.route( ( address ) => address.pathname.includes( 'lbf-cached' ), ( route ) => route.fulfill( { contentType: 'text/html; charset=utf-8', body: change( html ) } ) );
	await page.goto( '/lbf-cached/', { waitUntil: 'networkidle' } );
};

test( 'a page cached by 0.1.0 gets the colours of the owner back, with one request', async ( { page } ) => {
	const list = asked( page );
	await cached( page, ( html ) => older( html ).replace( DESIGN, '' ) );
	await expect.poll( () => colour( page, '.lbf-whole' ) ).toBe( 'rgb(255, 248, 240)' );
	expect( await colour( page, '.lbf-submit' ) ).toBe( 'rgb(27, 27, 58)' );
	expect( list ).toHaveLength( 1 );
} );

test( 'a page of today asks for no second sheet of the designs', async ( { page } ) => {
	const list = asked( page );
	await page.goto( `/?page_id=${ site.pages.own }`, { waitUntil: 'networkidle' } );
	expect( await colour( page, '.lbf-whole' ) ).toBe( 'rgb(255, 248, 240)' );
	expect( list ).toHaveLength( 1 );
} );

test( 'the rules of the designs count, not the name of their file', async ( { page } ) => {
	const css = await ( await page.request.get( '/wp-content/plugins/liberonda-forms/assets/public/design.min.css' ) ).text();
	const list = asked( page );
	await cached( page, ( html ) => older( html ).replace( DESIGN, () => `<style>${ css }</style>` ) );
	expect( await colour( page, '.lbf-whole' ) ).toBe( 'rgb(255, 248, 240)' );
	expect( list ).toHaveLength( 0 );
} );

test( 'with the styles of the forms switched off, the script brings none', async ( { page } ) => {
	const list = asked( page );
	await cached( page, ( html ) => older( html ).replace( DESIGN, '' ).replace( /<link[^>]*id=.liberonda_forms_[^>]*>/g, '' ) );
	expect( list ).toHaveLength( 0 );
} );
