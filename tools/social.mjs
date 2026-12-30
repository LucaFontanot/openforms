// Draws assets/mail/*.png: the marks of the networks in the e-mails, 32 by 32 pixels at three times the size.
//   node tools/social.mjs
// The round ground is part of the picture, because Outlook draws none behind it. Its grey can be seen on
// white and on dark paper, so one set serves every design and dark mode.
import { chromium } from '@playwright/test';
import { mkdirSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const target = join( dirname( fileURLToPath( import.meta.url ) ), '..', 'assets', 'mail' );
const line = ( d, width = 1.9 ) => `<path d="${ d }" fill="none" stroke="#fff" stroke-width="${ width }" stroke-linecap="round" stroke-linejoin="round"/>`;
const full = ( d ) => `<path d="${ d }" fill="#fff" fill-rule="evenodd"/>`;
const marks = {
	website: line( 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM3.400 9.500h17.200M3.400 14.500h17.200M12 3c-5 5.500-5 12.500 0 18M12 3c5 5.500 5 12.500 0 18', 1.6 ),
	facebook: full( 'M13.700 22v-8.700h2.900l.5-3.500h-3.400V7.700c0-1 .4-1.700 1.800-1.700h1.700V2.900c-.4-.1-1.500-.2-2.600-.2-2.700 0-4.400 1.600-4.400 4.500v2.600H7.200v3.500h3V22z' ),
	instagram: line( 'M8 3.500h8A4.500 4.500 0 0 1 20.500 8v8a4.500 4.500 0 0 1-4.500 4.500H8A4.500 4.500 0 0 1 3.500 16V8A4.500 4.500 0 0 1 8 3.500zM12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8z' ) + '<circle cx="16.900" cy="7.100" r="1.250" fill="#fff"/>',
	linkedin: full( 'M3.700 9h3.700v11.500H3.700zM5.550 3.300a2.150 2.150 0 1 1 0 4.300 2.150 2.150 0 0 1 0-4.300zM9.800 9h3.500v1.600c.6-1.100 1.900-1.900 3.600-1.900 3.200 0 4.400 1.900 4.400 5.200v6.600h-3.700v-6c0-1.600-.4-2.700-1.900-2.700s-2.200 1.100-2.200 2.700v6H9.800z' ),
	x: line( 'M4 4h4L20 20h-4zM4.500 20l6.300-7M19.300 4l-6 6.700', 1.7 ),
	youtube: full( 'M6 5.300h12a4 4 0 0 1 4 4v5.400a4 4 0 0 1-4 4H6a4 4 0 0 1-4-4V9.300a4 4 0 0 1 4-4zM10 8.800v6.400l5.600-3.200z' ),
	tiktok: full( 'M13 2.500h3.300c.3 2.300 1.700 3.800 4 4v3.300c-1.500 0-2.900-.4-4-1.200v6.700a6.200 6.200 0 1 1-6.200-6.200l.9.100v3.400a2.900 2.900 0 1 0 2 2.700z' ),
	pinterest: line( 'M9 21.200l2.800-11.700M7.700 13.700C5 10 7.400 4 12.600 4c5 0 6.800 4 5.600 7.700-1.200 3.700-5 4.900-7.300 2.300', 2.5 ),
	whatsapp: line( 'M3.500 20.500l1.300-4.300a8.700 8.700 0 1 1 3.200 3.100z', 1.9 ) + full( 'M8.900 7.600c.5-.3 1-.2 1.200.3l.7 1.600c.2.400 0 .7-.7 1.500.8 1.600 1.900 2.600 3.500 3.300.8-1 1.100-1.200 1.500-1l1.700.8c.4.200.5.5.3 1-.6 1.500-2.100 2.100-3.800 1.600-2.700-.8-4.800-2.900-5.500-5.400-.4-1.500.1-3 1.100-3.700z' ),
	telegram: full( 'M21.600 3.600c.5-.2.9.2.8.800l-3 14.800c-.2.800-.9 1-1.500.6l-4.600-3.400-2.300 2.300c-.5.400-1 .3-1.200-.4L8.200 13.300l-5.300-1.700c-.8-.3-.8-1 0-1.300zM9.700 12.900l.9 3.400.5-2.500 6.500-6.200z' ),
};

mkdirSync( target, { recursive: true } );
const browser = await chromium.launch();
const page = await browser.newPage( { viewport: { width: 96, height: 96 } } );
for ( const [ name, mark ] of Object.entries( marks ) ) {
	await page.setContent( `<style>body{margin:0}svg{display:block}</style><svg width="96" height="96" viewBox="0 0 32 32" xmlns="http://www.w3.org/2000/svg"><circle cx="16" cy="16" r="16" fill="#66737f"/><g transform="translate(7 7) scale(.75)">${ mark }</g></svg>` );
	writeFileSync( join( target, name + '.png' ), await page.screenshot( { omitBackground: true } ) );
}
await browser.close();
console.log( `${ Object.keys( marks ).length } pictures` );
