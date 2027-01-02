// Translations. Needs GNU gettext and the test site (tests/env), whose WP-CLI reads PHP,
// block.json and JSX alike.
//
//   npm run i18n             renew languages/: the template, the .po, .mo, .l10n.php and .json
//   npm run i18n -- check    write nothing; fail when a file is old or a text is missing or wrong
//
// New texts are listed at the end of the run: write their msgstr in the .po and run it again.
//
// The scripts of the panel and of the block editor are built, so WordPress cannot match their
// sources to them: one JSON file for each script handle is written, with the texts of every
// source that esbuild puts into that script (includes/class-admin.php and class-blocks.php
// give wp_set_script_translations the folder where they are).
import * as esbuild from 'esbuild';
import { execFileSync } from 'node:child_process';
import { existsSync, mkdtempSync, readdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const DOMAIN = 'liberonda-forms';
const PLUGIN = '/var/www/html/wp-content/plugins/' + DOMAIN;
const POT = `languages/${ DOMAIN }.pot`;
// Script handle => its entry point, as in tools/build.mjs.
const SCRIPTS = { 'liberonda_forms_admin': 'src/admin/index.jsx', 'liberonda_forms_blocks': 'src/blocks/index.jsx' };

process.chdir( join( import.meta.dirname, '..' ) );
const check = process.argv[ 2 ] === 'check';
const tmp = mkdtempSync( join( tmpdir(), 'lbf-i18n-' ) );
const wrong = [];
const run = ( cmd, ...args ) => execFileSync( cmd, args, { encoding: 'utf8', maxBuffer: 1 << 26, stdio: [ 'ignore', 'pipe', 'pipe' ] } );
const file = ( name, text ) => {
	writeFileSync( join( tmp, name ), text );
	return join( tmp, name );
};

// Writes a file of languages/; a check only says that it is not what it should be.
function output( path, content ) {
	if ( existsSync( path ) && readFileSync( path ).equals( Buffer.from( content ) ) ) {
		return;
	}
	if ( check ) {
		wrong.push( `${ path } is not up to date` );
	} else {
		writeFileSync( path, content );
	}
}

// What counts in a template or a .po file. A new date or year alone is not a change, nor are the
// places where a long text is broken into lines: every version of gettext has its own.
const matter = ( text ) => text
	.replace( /^"POT-Creation-Date.*\n/m, '' )
	.replace( /^# Copyright \(C\) \d{4} /m, '# Copyright (C) ' )
	.replace( /"\n"/g, '' );

/** Entries of a .po file: { key, id, plural, text: [], refs: [], notes, fuzzy }. */
function entries( path ) {
	return run( 'msgattrib', '--no-wrap', '--no-obsolete', path ).split( '\n\n' ).slice( 1 ).filter( Boolean ).map( ( block ) => {
		const one = ( name ) => {
			const line = block.match( new RegExp( `^${ name } (".*")$`, 'm' ) );
			if ( ! line ) {
				return undefined;
			}
			// A text with line breaks goes on in the following lines.
			const more = block.slice( line.index + line[ 0 ].length ).match( /^(?:\n".*")*/ )[ 0 ];
			return ( line[ 1 ] + more ).split( '\n' ).map( ( s ) => JSON.parse( s ) ).join( '' );
		};
		const id = one( 'msgid' );
		const context = one( 'msgctxt' );
		const plural = one( 'msgid_plural' );
		const text = [];
		for ( let i = 0, form; ( form = one( `msgstr\\[${ i }\\]` ) ) !== undefined; i++ ) {
			text.push( form );
		}
		return {
			key: context === undefined ? id : context + '\u0004' + id,
			id,
			plural,
			text: plural === undefined ? [ one( 'msgstr' ) ] : text,
			refs: ( block.match( /^#: .*$/gm ) || [] ).flatMap( ( l ) => l.slice( 3 ).split( ' ' ) ),
			notes: ( block.match( /^#\. .*$/gm ) || [] ).map( ( l ) => l.slice( 3 ) ).join( ' ' ),
			fuzzy: /^#,.*\bfuzzy\b/m.test( block ),
		};
	} );
}

/** What is wrong with a translation; an empty list when nothing is. */
function problems( entry, forms ) {
	const plural = entry.plural !== undefined;
	const list = ( text, pattern ) => ( text.match( pattern ) || [] ).sort().join( ' ' );
	const rules = {
		placeholders: /%(?:\d+\$)?[sdf]|%%|\{[A-Za-z0-9_:.-]*\}/g,
		'HTML tags': /<\/?[a-z][^<>]*>/gi,
		'spaces at the ends': /^\s+|\s+$/g,
		'line breaks': /\n/g,
	};
	if ( entry.text.length !== ( plural ? forms : 1 ) ) {
		return [ `needs ${ plural ? forms : 1 } forms` ];
	}
	const out = [];
	entry.text.forEach( ( text, i ) => {
		for ( const [ name, pattern ] of Object.entries( rules ) ) {
			const wanted = list( plural && i ? entry.plural : entry.id, pattern );
			// Either English form is a fair model: the one for "1" may or may not say the number.
			const other = plural ? list( i ? entry.id : entry.plural, pattern ) : wanted;
			const found = list( text, pattern );
			if ( found !== wanted && ! ( i === 0 && found === other ) ) {
				out.push( `${ name }: expected "${ wanted }", found "${ found }"` );
			}
		}
	} );
	return out;
}

async function template() {
	// Reading all the sources takes more than the 128 MB PHP gives. What WP-CLI says goes to
	// stderr: it is shown when the command fails, and stdout holds the template alone.
	const pot = run( 'docker', 'compose', '-f', 'tests/env/docker-compose.yml', 'exec', '-T', 'cli', 'sh', '-c',
		`rm -f /tmp/${ DOMAIN }.pot; php -d memory_limit=1G "$(command -v wp)" i18n make-pot ${ PLUGIN } /tmp/${ DOMAIN }.pot --domain=${ DOMAIN } --slug=${ DOMAIN } --exclude=node_modules,tests,research,dist,docs,assets,tools >&2 && cat /tmp/${ DOMAIN }.pot` );
	const same = existsSync( POT ) && matter( pot ) === matter( readFileSync( POT, 'utf8' ) );
	if ( ! same ) {
		output( POT, pot );
	}
	return file( 'new.pot', pot );
}

/** The sources esbuild puts into each script. */
async function sources() {
	const out = {};
	for ( const [ handle, entry ] of Object.entries( SCRIPTS ) ) {
		const built = await esbuild.build( { entryPoints: [ entry ], bundle: true, write: false, metafile: true, outdir: tmp, jsxFactory: 'h', logLevel: 'silent', loader: { '.woff2': 'empty' } } );
		out[ handle ] = new Set( Object.keys( built.metafile.inputs ) );
	}
	return out;
}

function language( po, pot, inputs ) {
	const locale = po.slice( DOMAIN.length + 1, -3 );
	const path = `languages/${ po }`;
	const base = path.slice( 0, -3 );
	const merged = file( 'merged.po', run( 'msgmerge', '--quiet', '--no-fuzzy-matching', '--add-location=file', path, pot ) );
	const clean = file( 'clean.po', run( 'msgattrib', '--no-obsolete', merged ) );
	if ( matter( readFileSync( clean, 'utf8' ) ) !== matter( readFileSync( path, 'utf8' ) ) ) {
		output( path, readFileSync( clean ) );
	}
	const plurals = readFileSync( clean, 'utf8' ).match( /^"Plural-Forms: (.*)\\n"$/m )[ 1 ];
	const count = Number( plurals.match( /nplurals=(\d)/ )[ 1 ] );

	const all = entries( clean );
	const done = all.filter( ( e ) => ! e.fuzzy && e.text.every( Boolean ) );
	all.filter( ( e ) => ! done.includes( e ) ).forEach( ( e ) => wrong.push( `${ locale } missing ${ JSON.stringify( e.id ) }  ${ e.refs.join( ' ' ) }` ) );
	done.forEach( ( e ) => problems( e, count ).forEach( ( p ) => wrong.push( `${ locale } wrong ${ JSON.stringify( e.id ) }: ${ p }` ) ) );

	run( 'msgfmt', '--check', '-o', join( tmp, 'out.mo' ), clean );
	output( base + '.mo', readFileSync( join( tmp, 'out.mo' ) ) );

	// WordPress 6.5 and newer reads this file instead of the .mo, many times faster.
	const php = ( s ) => "'" + s.replace( /[\\']/g, '\\$&' ).replace( /[\0\u0004]/g, ( c ) => `' . "\\${ c === '\0' ? '0' : '4' }" . '` ) + "'";
	output( base + '.l10n.php', `<?php\nreturn array( 'domain' => '${ DOMAIN }', 'language' => '${ locale }', 'plural-forms' => ${ php( plurals ) }, 'messages' => array(\n` + done.map( ( e ) => `${ php( e.key ) } => ${ php( e.text.join( '\0' ) ) },\n` ).join( '' ) + ') );\n' );

	for ( const [ handle, used ] of Object.entries( inputs ) ) {
		const own = done.filter( ( e ) => e.refs.some( ( ref ) => used.has( ref ) ) );
		const messages = { '': { domain: 'messages', lang: locale, 'plural-forms': plurals }, ...Object.fromEntries( own.map( ( e ) => [ e.key, e.text ] ) ) };
		output( `${ base }-${ handle }.json`, JSON.stringify( { domain: 'messages', locale_data: { messages } } ) + '\n' );
	}
	console.log( `${ locale }: ${ done.length }/${ all.length } texts` );
}

try {
	const pot = await template();
	const inputs = await sources();
	for ( const po of readdirSync( 'languages' ).filter( ( name ) => name.endsWith( '.po' ) ) ) {
		language( po, pot, inputs );
	}
	if ( wrong.length ) {
		console.log( wrong.join( '\n' ) );
		process.exitCode = 1;
	}
} catch ( e ) {
	console.error( e.stderr || e.message || e );
	process.exitCode = 1;
} finally {
	rmSync( tmp, { recursive: true } );
}
