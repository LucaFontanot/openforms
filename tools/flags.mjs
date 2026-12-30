// Builds assets/public/flags.webp: the flags of the telephone field, from an unpacked copy of flag-icons.
//   npm pack flag-icons && tar xzf flag-icons-*.tgz && node tools/flags.mjs package
// The place of a flag comes from its two letters: column of the second, row of the first, 40 by 30 pixels each.
import { chromium } from '@playwright/test';
import { readdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const source = join( resolve( process.argv[ 2 ] || 'package' ), 'flags', '4x3' );
const target = join( dirname( fileURLToPath( import.meta.url ) ), '..', 'assets', 'public', 'flags.webp' );
const known = readFileSync( join( dirname( target ), '..', '..', 'includes', 'data', 'countries', 'index.php' ), 'utf8' );
const flags = readdirSync( source )
	.filter( ( name ) => /^[a-z]{2}\.svg$/.test( name ) && known.includes( `'${ name.slice( 0, 2 ).toUpperCase() }'` ) )
	.map( ( name ) => [ name.slice( 0, 2 ), 'data:image/svg+xml;base64,' + readFileSync( join( source, name ) ).toString( 'base64' ) ] );

const browser = await chromium.launch();
const page = await browser.newPage();
const sheet = await page.evaluate( async ( list ) => {
	const canvas = Object.assign( document.createElement( 'canvas' ), { width: 26 * 40, height: 26 * 30 } );
	const context = canvas.getContext( '2d' );
	for ( const [ code, address ] of list ) {
		const image = Object.assign( new Image(), { src: address, width: 640, height: 480 } );
		await image.decode();
		context.drawImage( image, ( code.charCodeAt( 1 ) - 97 ) * 40, ( code.charCodeAt( 0 ) - 97 ) * 30, 40, 30 );
	}
	return canvas.toDataURL( 'image/webp', 0.86 );
}, flags );
await browser.close();
writeFileSync( target, Buffer.from( sheet.split( ',' )[ 1 ], 'base64' ) );
console.log( `${ flags.length } flags` );
