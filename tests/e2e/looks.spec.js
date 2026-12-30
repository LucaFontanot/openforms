// What a visitor reads, on themes that paint fields their own way: text against what is behind it,
// links that look like links, and fields side by side after "Split into blocks".
const { test, expect } = require( '@playwright/test' );
const { inSite, make, unmake, calm, install, uninstall, editorPreferences } = require( './site' );

const MU = `<?php
defined( 'ABSPATH' ) || exit;
if ( isset( $_GET['opf_dark'] ) ) {
	add_filter( 'theme_mod_respect_user_color_preference', '__return_true' );
}
if ( isset( $_GET['opf_evening'] ) ) {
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
$pages['looks'] = $page( 'l-looks', $block( 'form', array( 'formId' => $forms['looks'] ) ) );
`;

const THEMES = {
	'Twenty Twenty-One, dark': { query: 'opf_theme=twentytwentyone&opf_dark=1', scheme: 'dark' },
	'Twenty Twenty-One, light': { query: 'opf_theme=twentytwentyone', scheme: 'light' },
	'Twenty Twenty-Five': { query: '', scheme: 'light' },
	'Twenty Twenty-Five, Evening': { query: 'opf_evening=1', scheme: 'light' },
	'dark fields on a light page': { query: '', scheme: 'light', css: 'input, textarea, select { background: #222; color: #eee }' },
};

let site;
test.beforeAll( () => {
	install();
	inSite( [ 'sh', '-c', 'cat > wp-content/mu-plugins/opf-looks.php' ], MU );
	site = make( FIXTURES );
} );
test.afterAll( () => {
	unmake( site );
	inSite( [ 'rm', '-f', 'wp-content/mu-plugins/opf-looks.php' ] );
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
		document.querySelectorAll( '.opf-field :is(input[type="text"], input[type="date"], textarea, select, option)' ).forEach( ( el, i ) => {
			out[ `${ el.tagName } ${ i }` ] = ratio( el );
			if ( el.placeholder ) {
				out[ `placeholder ${ i }` ] = ratio( el, '::placeholder' );
			}
		} );
		document.querySelectorAll( '.opf-error' ).forEach( ( el, i ) => ( out[ `error ${ i }` ] = ratio( el ) ) );
		return out;
	} );

for ( const [ name, theme ] of Object.entries( THEMES ) ) {
	test( `typed text, placeholders and errors can be read: ${ name }`, async ( { page } ) => {
		await page.emulateMedia( { colorScheme: theme.scheme, reducedMotion: 'reduce' } );
		await page.goto( `/opf-p-l-looks/?${ theme.query }` );
		if ( theme.css ) {
			await page.addStyleTag( { content: theme.css } );
		}
		await page.locator( '.opf-submit' ).click();
		await expect( page.locator( '.opf-error' ).first() ).toBeVisible();
		await page.locator( '[name="opf[person][first]"]' ).fill( 'Anna' );
		const read = await measure( page );
		// The variation really is the dark one.
		if ( name.endsWith( 'Evening' ) ) {
			await expect( page.locator( 'body' ) ).not.toHaveCSS( 'background-color', 'rgb(255, 255, 255)' );
		}
		expect( Object.keys( read ).length ).toBeGreaterThan( 7 );
		expect( Object.fromEntries( Object.entries( read ).filter( ( [ , value ] ) => value < 4.5 ) ) ).toEqual( {} );
		if ( 'Twenty Twenty-One, dark' === name ) {
			await expect( page.locator( 'body' ) ).toHaveClass( /is-dark-theme/ );
			await page.locator( '[name="opf[person][last]"]' ).fill( 'Verdi' );
			await page.locator( '[name="opf[who]"]' ).fill( 'Annie' );
			await page.locator( '[name="opf[msg]"]' ).fill( 'Good morning, is Tuesday free?' );
			await page.locator( '[name="opf[day]"]' ).fill( '2027-01-12' );
			await page.locator( '.opf-consent input' ).check();
			await page.locator( '.opf' ).screenshot( { path: process.env.OPF_SHOT || 'dist/looks-twentytwentyone-dark.png' } );
		}
	} );
}

test( 'the link of a consent is underlined also where a page builder strips links', async ( { page } ) => {
	await page.goto( '/opf-p-l-looks/' );
	await page.addStyleTag( { content: '.elementor a { text-decoration: none; box-shadow: none }' } );
	await page.evaluate( () => document.body.classList.add( 'elementor' ) );
	await expect( page.locator( '.opf-consent a' ) ).toHaveCSS( 'text-decoration-line', 'underline' );
} );

test( 'fields side by side stay so after "Split into blocks"', async ( { page } ) => {
	editorPreferences();
	await page.goto( '/wp-login.php' );
	await page.fill( '#user_login', 'admin' );
	await page.fill( '#user_pass', 'admin' );
	await page.click( '#wp-submit' );
	await page.waitForURL( '**/wp-admin/**' );
	await page.goto( '/wp-admin/post-new.php?post_type=page' );
	await page.waitForFunction( () => window.wp?.data?.select( 'core/block-editor' )?.getBlocks );
	await page.evaluate( ( formId ) => {
		const block = window.wp.blocks.createBlock( 'openforms/form', { formId } );
		window.wp.data.dispatch( 'core/block-editor' ).resetBlocks( [ block ] );
		window.wp.data.dispatch( 'core/block-editor' ).selectBlock( block.clientId );
	}, site.forms.row );
	await page.getByRole( 'button', { name: 'Split into blocks' } ).first().click();
	const tree = () =>
		page.evaluate( () => {
			const walk = ( block ) => [ block.name.replace( /^(core|openforms)\//, '' ) + ( block.attributes.width ? ' ' + block.attributes.width : '' ), ...block.innerBlocks.map( walk ) ];
			return window.wp.data.select( 'core/block-editor' ).getBlocks()[ 0 ].innerBlocks.map( walk );
		} );
	await expect.poll( tree ).toEqual( [ [ 'messages' ], [ 'columns', [ 'column 50%', [ 'field' ] ], [ 'column 50%', [ 'field' ] ] ], [ 'field' ], [ 'submit' ] ] );
} );
