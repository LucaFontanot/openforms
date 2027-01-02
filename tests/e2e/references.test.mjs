// A new key, a new choice and a removal reach every place of a form that names a field.
// tests/vectors/references.json names "zz_target" in all of them; references-test.php fails when
// the document gets a setting that is not in there.
// Run with: node --test tests/e2e/references.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import vm from 'node:vm';
import * as esbuild from 'esbuild';

const at = ( path ) => fileURLToPath( new URL( path, import.meta.url ) );
const { outputFiles } = await esbuild.build( {
	stdin: { contents: "export * from './rename'; export { sourceHash } from './md5';", resolveDir: at( '../../src/admin/editor' ) },
	bundle: true,
	write: false,
	format: 'iife',
	globalName: 'editor',
	jsxFactory: 'h',
	jsxFragment: 'Fragment',
	inject: [ at( '../../src/admin/wp.js' ) ],
} );
const words = ( text ) => text;
const window = {
	TextEncoder,
	wp: { element: {}, i18n: { __: words, _x: words, _n: words, sprintf: ( text, ...all ) => text.replace( /%(?:\d\$)?[sd]/g, () => all.shift() ) } },
	liberondaFormsAdmin: { field_types: [ { type: 'quantity', name: 'Quantity', settings: [ { key: 'product_field', type: 'field' } ] }, { type: 'repeater', name: 'Repeating group', settings: [ { key: 'rows_from', type: 'field' } ] }, ...[ 'radio', 'text', 'select', 'calculation', 'address', 'state', 'postcode' ].map( ( type ) => ( { type, name: type, settings: [] } ) ) ] },
};
const sandbox = { window };
vm.runInNewContext( outputFiles[ 0 ].text + ';window.editor = editor;', sandbox );
const { renameKey, renameOption, usesOf, usesOfOptions, sourceHash } = window.editor;
const plain = ( value ) => JSON.parse( JSON.stringify( value ) );
const { doc } = JSON.parse( readFileSync( at( '../vectors/references.json' ), 'utf8' ) );
const target = doc.fields.find( ( f ) => f.key === 'zz_target' );
const count = ( value, name ) => ( JSON.stringify( value ).match( new RegExp( name + '(?![a-z0-9_])', 'g' ) ) || [] ).length;

const EVERYWHERE = [
	'A rule of “Plain”', 'A rule of “Pick”', 'The formula of “Total”', 'A setting of “Amount”', 'A setting of “Home”', 'A setting of “State”', 'A setting of “Zip”',
	'A setting of “People”', 'A rule of “Person”', 'The formula of “Fee”',
	'A recipient of the e-mail “Blocks”', 'Reply address of the e-mail “Blocks”', 'The text of the e-mail “Blocks”', 'A condition of the e-mail “Blocks”', 'The day the e-mail “Blocks” leaves', 'The text of the e-mail “Words”',
	'What the visitor sees after sending', 'What is sent to the integration “News”', 'What is sent to the integration “other-plugin”',
	'The limits of the form', 'The payment of the form', 'Save and continue later', 'The copy for the person who fills in the form', 'The e-mail that asks to confirm the address',
	...[ 'Give a file', 'Make a PDF', 'Add to the calendar', 'Make an account', 'Write a post', 'Ask for my approval', 'Show the entries on a page' ].map( ( step ) => `After sending: “${ step }”` ),
];

test( 'a new key is followed everywhere', () => {
	const next = plain( renameKey( doc, target.id, 'fresh' ) );
	assert.equal( count( next, 'zz_target' ), 0, 'the old key is nowhere' );
	assert.equal( count( next, 'fresh' ), count( doc, 'zz_target' ), 'the new one is in as many places' );
	assert.equal( count( next, 'zz_target_two' ), 1, 'a longer key is another key' );
	assert.deepEqual( plain( renameKey( next, target.id, 'zz_target' ) ).settings, doc.settings, 'nothing else moved' );
} );

test( 'a translation stays good when only the tag of its original changed', () => {
	const next = renameKey( doc, target.id, 'fresh' );
	const mail = next.notifications[ 0 ];
	assert.equal( next.translation_sources.it_IT[ 'notification.n000001.subject' ], sourceHash( mail.subject ) );
	assert.equal( next.translations.it_IT[ 'notification.n000001.subject' ], 'O {field:fresh}' );
	assert.equal( next.translation_sources.it_IT[ 'field.fresh.label' ], doc.translation_sources.it_IT[ 'field.zz_target.label' ] );
	const old = structuredClone( doc );
	old.translation_sources.it_IT[ 'notification.n000001.subject' ] = '000000000000';
	assert.equal( renameKey( old, target.id, 'fresh' ).translation_sources.it_IT[ 'notification.n000001.subject' ], '000000000000', 'one out of date stays out of date' );
} );

test( 'a field in a repeating group is followed too', () => {
	const people = doc.fields.find( ( f ) => f.key === 'people' );
	const told = structuredClone( doc );
	told.notifications[ 0 ].subject = '{field:people.1.person} {field:people.person} {field:person}';
	told.fields.find( ( f ) => f.key === 'total' ).formula = 'sum( {people.fee} )';
	told.translations.it_IT[ 'field.people.fields.person.label' ] = 'Persona';
	const named = plain( renameKey( told, people.fields[ 0 ].id, 'guest' ) );
	assert.equal( named.notifications[ 0 ].subject, '{field:people.1.guest} {field:people.guest} {field:guest}' );
	assert.equal( named.translations.it_IT[ 'field.people.fields.guest.label' ], 'Persona' );
	assert.equal( named.fields.find( ( f ) => f.key === 'people' ).fields[ 0 ].key, 'guest' );
	assert.equal( plain( renameKey( told, people.fields[ 1 ].id, 'cost' ) ).fields.find( ( f ) => f.key === 'total' ).formula, 'sum( {people.cost} )' );
	assert.equal( plain( renameKey( told, people.id, 'guests' ) ).fields.find( ( f ) => f.key === 'total' ).formula, 'sum( {guests.fee} )' );
	assert.equal( plain( renameKey( told, people.id, 'guests' ) ).translations.it_IT[ 'field.guests.fields.person.label' ], 'Persona' );
} );

test( 'a new choice is followed everywhere', () => {
	const next = plain( renameOption( doc, 'zz_target', 'zz_choice', 'better' ) );
	assert.equal( count( next, 'zz_choice' ), 0 );
	assert.equal( count( next, 'better' ), count( doc, 'zz_choice' ) );
} );

test( 'a removal says what it leaves behind', () => {
	assert.deepEqual( plain( usesOf( doc, target ) ).sort(), [ ...EVERYWHERE ].sort() );
	assert.deepEqual( plain( usesOf( doc, doc.fields.find( ( f ) => f.key === 'zip' ) ) ), [] );
	const rules = plain( usesOfOptions( doc, target, [ 'zz_choice' ] ) );
	[ 'A rule of “Plain”', 'A rule of “Pick”', 'A rule of “Person”', 'A recipient of the e-mail “Blocks”', 'A condition of the e-mail “Blocks”', 'What the visitor sees after sending', 'What is sent to the integration “News”', 'After sending: “Give a file”' ].forEach( ( use ) => assert.ok( rules.includes( use ), use ) );
	assert.deepEqual( plain( usesOfOptions( doc, target, [ 'elsewhere' ] ) ), [] );
} );

test( 'what is switched off is not in the way', () => {
	const off = structuredClone( doc );
	off.settings.optin.enabled = false;
	off.settings.pdf.enabled = false;
	off.notifications[ 0 ].delay.mode = 'now';
	const uses = plain( usesOf( off, target ) );
	[ 'The e-mail that asks to confirm the address', 'After sending: “Make a PDF”', 'The day the e-mail “Blocks” leaves' ].forEach( ( use ) => assert.ok( ! uses.includes( use ), use ) );
} );
