// Builds the panel and the blocks (React comes from WordPress, wp.element) and
// shrinks what visitors download. Entry points that do not exist are skipped.
import * as esbuild from 'esbuild';
import { existsSync, readdirSync, readFileSync, writeFileSync, watch as watchFiles } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

process.chdir( join( dirname( fileURLToPath( import.meta.url ) ), '..' ) );
const watch = process.argv.includes( '--watch' );

// As in Liberonda Privacy: JSX calls h(), which src/<name>/wp.js takes from wp.element.
function bundle( source, outdir, entries ) {
	const entryPoints = Object.fromEntries( Object.entries( entries ).filter( ( [ , file ] ) => existsSync( file ) ) );
	const shim = join( source, 'wp.js' );
	return Object.keys( entryPoints ).length ? {
		entryPoints,
		outdir,
		bundle: true,
		minify: ! watch,
		target: [ 'es2020', 'safari15' ],
		...( existsSync( shim )
			? { jsxFactory: 'h', jsxFragment: 'Fragment', inject: [ shim ] }
			: { jsxFactory: 'window.wp.element.createElement', jsxFragment: 'window.wp.element.Fragment' } ),
		external: [ '*.woff2' ],
		logLevel: 'info',
	} : null;
}

// The script and the style sheet of the forms are written in several files each: they are
// joined in the order of their names, so visitors download no module code and one file of
// each kind. They are made smaller below.
const JOINED = [
	[ 'src/public/form', '.js', 'assets/public/form.js' ],
	[ 'src/public/css', '.css', 'assets/public/form.css' ],
	[ 'src/public/design', '.css', 'assets/public/design.css' ],
];
for ( const [ pieces, kind, target ] of JOINED.filter( ( [ pieces ] ) => existsSync( pieces ) ) ) {
	const joinPieces = () => {
		const names = readdirSync( pieces ).filter( ( name ) => name.endsWith( kind ) ).sort();
		const joined = names.map( ( name ) => readFileSync( join( pieces, name ), 'utf8' ) ).join( '' );
		// Written only when it changes: the address of the file follows its date.
		if ( ! existsSync( target ) || readFileSync( target, 'utf8' ) !== joined ) {
			writeFileSync( target, joined );
		}
	};
	joinPieces();
	if ( watch ) {
		watchFiles( pieces, joinPieces );
	}
}

// Styles that only some forms need: each piece is a file of its own (class-style-parts.php).
const PARTS = 'src/public/parts';
const copyParts = () => {
	for ( const name of existsSync( PARTS ) ? readdirSync( PARTS ).filter( ( one ) => one.endsWith( '.css' ) ) : [] ) {
		const target = join( 'assets/public', name.replace( /^\d+-/, '' ) );
		const css = readFileSync( join( PARTS, name ), 'utf8' );
		if ( ! existsSync( target ) || readFileSync( target, 'utf8' ) !== css ) {
			writeFileSync( target, css );
		}
	}
};
copyParts();
if ( watch && existsSync( PARTS ) ) {
	watchFiles( PARTS, copyParts );
}

// What visitors download: plain scripts and styles, only made smaller.
const files = existsSync( 'assets/public' )
	? readdirSync( 'assets/public' ).filter( ( name ) => /\.(js|css)$/.test( name ) && ! /\.min\./.test( name ) )
	: [];
const visitors = files.length ? {
	entryPoints: files.map( ( name ) => join( 'assets/public', name ) ),
	outdir: 'assets/public',
	outExtension: { '.js': '.min.js', '.css': '.min.css' },
	minify: true,
	target: [ 'es2020', 'safari16.4' ],
	logLevel: 'info',
} : null;

const builds = [
	bundle( 'src/admin', 'assets/admin', { app: 'src/admin/index.jsx', style: 'src/admin/style.css' } ),
	bundle( 'src/blocks', 'assets/blocks', { index: 'src/blocks/index.jsx' } ),
	visitors,
].filter( Boolean );

for ( const options of builds ) {
	if ( watch ) {
		await ( await esbuild.context( options ) ).watch();
	} else {
		await esbuild.build( options );
	}
}
