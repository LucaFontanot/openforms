// Puts the PDF library of the plugin in includes/lib, under a namespace of its own so that it
// never meets the copy of another plugin. Run by hand when the library is updated:
//   node tools/pdf-lib.mjs <work directory>
// It needs Docker (Composer runs in a container) and the network. The result is committed.
import { readable } from './pdf-fonts.mjs';
import { execFileSync } from 'node:child_process';
import { cpSync, existsSync, mkdirSync, readFileSync, readdirSync, rmSync, statSync, writeFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const VERSION = '8.3.3';
const PREFIX = 'LiberondaFormsLib';
const root = join( dirname( fileURLToPath( import.meta.url ) ), '..' );
const target = join( root, 'includes/lib/vendor-prefixed' );
const fonts = join( root, 'includes/lib/fonts' );
const work = resolve( process.argv[ 2 ] || '' );
if ( ! process.argv[ 2 ] ) {
	console.error( 'Give an empty directory to work in.' );
	process.exit( 1 );
}
mkdirSync( work, { recursive: true } );

const vendor = join( work, 'vendor' );
if ( ! existsSync( vendor ) ) {
	// PHP 7.4 is the oldest the plugin runs on: nothing newer may come in.
	writeFileSync( join( work, 'composer.json' ), JSON.stringify( { require: { 'mpdf/mpdf': VERSION }, config: { platform: { php: '7.4.33' }, 'allow-plugins': false } } ) );
	execFileSync( 'docker', [ 'run', '--rm', '-u', `${ process.getuid() }:${ process.getgid() }`, '-e', 'COMPOSER_HOME=/tmp', '-v', `${ work }:/app`, 'composer:2', 'install', '--no-dev', '--no-interaction', '--ignore-platform-req=ext-gd', '--ignore-platform-req=ext-mbstring' ], { stdio: 'inherit' } );
}

// Folder of the package => folder here, which is its namespace.
const PARTS = {
	'mpdf/mpdf/src': 'Mpdf/src',
	'mpdf/mpdf/data': 'Mpdf/data',
	'mpdf/psr-log-aware-trait/src': 'Mpdf/src/PsrLogAwareTrait',
	'mpdf/psr-http-message-shim/src': 'Mpdf/src/PsrHttpMessageShim',
	'psr/log/Psr/Log': 'Psr/Log',
	'psr/http-message/src': 'Psr/Http/Message',
	'myclabs/deep-copy/src/DeepCopy': 'DeepCopy',
	'setasign/fpdi/src': 'setasign/Fpdi',
};
// Not used: hyphenation, sorted indexes, debugging, and everything that opens a connection.
const DROP = [
	'Mpdf/data/collations', 'Mpdf/data/patterns', 'Mpdf/data/iccprofiles', 'Mpdf/data/out.php', 'Mpdf/data/lang2fonts.css',
	'Mpdf/data/linebrdictK.dat', 'Mpdf/data/linebrdictL.dat', 'Mpdf/src/OtlDump.php', 'Mpdf/src/TTFontFileAnalysis.php',
	'Mpdf/src/Http/CurlHttpClient.php', 'Mpdf/src/Http/SocketHttpClient.php', 'Psr/Log/Test', 'setasign/Fpdi/autoload.php',
	'setasign/Fpdi/Tcpdf', 'setasign/Fpdi/Tfpdf', 'setasign/Fpdi/TcpdfFpdi.php',
];
rmSync( target, { recursive: true, force: true } );
for ( const [ from, to ] of Object.entries( PARTS ) ) {
	mkdirSync( join( target, to ), { recursive: true } );
	cpSync( join( vendor, from ), join( target, to ), { recursive: true } );
}
DROP.forEach( ( name ) => rmSync( join( target, name ), { recursive: true, force: true } ) );
for ( const [ from, to ] of [ [ 'mpdf/mpdf/LICENSE.txt', 'Mpdf' ], [ 'mpdf/mpdf/CREDITS.txt', 'Mpdf' ], [ 'psr/log/LICENSE', 'Psr/Log' ], [ 'psr/http-message/LICENSE', 'Psr/Http' ], [ 'myclabs/deep-copy/LICENSE', 'DeepCopy' ], [ 'setasign/fpdi/LICENSE.txt', 'setasign' ] ] ) {
	cpSync( join( vendor, from ), join( target, to, from.split( '/' ).pop().replace( /\.txt$/, '' ) + '.txt' ) );
}

const names = '(Mpdf|setasign|Psr|DeepCopy)';
const walk = ( dir ) => readdirSync( dir ).flatMap( ( name ) => ( statSync( join( dir, name ) ).isDirectory() ? walk( join( dir, name ) ) : [ join( dir, name ) ] ) );
let count = 0;
for ( const file of walk( target ).filter( ( name ) => name.endsWith( '.php' ) ) ) {
	const code = readFileSync( file, 'utf8' );
	const next = code
		.replace( new RegExp( `^(\\s*namespace\\s+)${ names }(?=[\\\\;\\s])`, 'gm' ), `$1${ PREFIX }\\$2` )
		.replace( new RegExp( `(?<![A-Za-z0-9_\\\\$>])(\\\\?)${ names }\\\\(?=[A-Za-z])`, 'g' ), `$1${ PREFIX }\\$2\\` );
	writeFileSync( file, next );
	count++;
}
console.log( `${ count } files of mPDF ${ VERSION } under ${ PREFIX }` );

// Whole static fonts, as Google Fonts gives them to a browser without WOFF. All are under the
// SIL Open Font License 1.1, without a reserved name. Their layout tables are written again.
const OLD = { 'User-Agent': 'Mozilla/5.0 (Windows NT 6.1; rv:5.0) Gecko/20100101 Firefox/3.0' };
const FONTS = {
	NotoSans: [ 'Noto Sans:400,700,400italic,700italic', 'latin,latin-ext,cyrillic,greek,vietnamese' ],
	NotoSerif: [ 'Noto Serif:400,700,400italic', 'latin,latin-ext,cyrillic,greek,vietnamese' ],
	NotoSerifDisplay: [ 'Noto Serif Display:400,600,400italic', 'latin,latin-ext,cyrillic,greek,vietnamese' ],
	NotoNaskhArabic: [ 'Noto Naskh Arabic:400,700', 'arabic' ],
	NotoSansHebrew: [ 'Noto Sans Hebrew:400,700', 'hebrew' ],
	NotoSansThai: [ 'Noto Sans Thai:400,700', 'thai' ],
	NotoSansDevanagari: [ 'Noto Sans Devanagari:400,700', 'devanagari' ],
	NotoSansBengali: [ 'Noto Sans Bengali:400,700', 'bengali' ],
	NotoSansTamil: [ 'Noto Sans Tamil:400,700', 'tamil' ],
	NotoSansGeorgian: [ 'Noto Sans Georgian:400,700', 'georgian' ],
	NotoSansArmenian: [ 'Noto Sans Armenian:400,700', 'armenian' ],
};
mkdirSync( fonts, { recursive: true } );
for ( const [ name, [ family, subset ] ] of Object.entries( FONTS ) ) {
	const css = await ( await fetch( `https://fonts.googleapis.com/css?family=${ encodeURIComponent( family ) }&subset=latin,latin-ext,${ subset }`, { headers: OLD } ) ).text();
	for ( const [ , style, weight, url ] of css.matchAll( /font-style: (\w+);\s*font-weight: (\d+);[\s\S]*?src: url\((\S+?)\)/g ) ) {
		const file = `${ name }-${ weight }${ style === 'italic' ? 'i' : '' }.ttf`;
		if ( ! existsSync( join( fonts, file ) ) ) {
			writeFileSync( join( fonts, file ), readable( Buffer.from( await ( await fetch( url ) ).arrayBuffer() ) ) );
			console.log( file );
		}
	}
}
