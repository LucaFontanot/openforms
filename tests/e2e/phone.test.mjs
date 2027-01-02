// The telephone numbers of assets/public/phone.js are those of Fields\Phone_Numbers.
// Run with: node --test tests/e2e/phone.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const read = ( path ) => readFileSync( new URL( path, import.meta.url ), 'utf8' );
const sandbox = { window: {} };
vm.runInNewContext( read( '../../assets/public/phone.js' ), sandbox );
const { phone } = sandbox.window.liberondaFormsTypes;
const cases = Object.entries( JSON.parse( read( '../vectors/phone.json' ) ) );

const number = ( typed, country, home ) =>
	phone.read( { key: 'tel', home }, {
		controls: () => [ { part: 'country', value: country }, { part: 'number', value: typed } ],
		part: ( el ) => el.part,
		figures: ( text ) => text.replace( /[\u0660-\u0669]/g, ( c ) => c.charCodeAt( 0 ) - 0x660 ),
	} );

test( 'every country is there', () => assert.ok( cases.length > 250, `${ cases.length } countries` ) );

for ( const [ country, numbers ] of cases ) {
	test( `numbers of ${ country || 'no country' }`, () => {
		for ( const [ typed, expected ] of Object.entries( numbers ) ) {
			assert.equal( number( typed, country, 'FR' === country ? 'IT' : '' ), expected, typed );
		}
	} );
}

test( 'the country of the field serves when none is chosen', () => assert.equal( number( '06 1234 5678', '', 'IT' ), '+390612345678' ) );
