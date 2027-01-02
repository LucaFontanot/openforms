// The logic engine of assets/public/form.js gives the same results as Logic.php.
// Run with: node --test tests/e2e/logic.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const read = ( path ) => readFileSync( new URL( path, import.meta.url ), 'utf8' );
const sandbox = { window: { addEventListener() {} }, document: { readyState: 'loading', addEventListener() {} } };
vm.runInNewContext( read( '../../assets/public/form.js' ), sandbox );
const logic = sandbox.window.liberondaFormsLogic;
const cases = JSON.parse( read( '../vectors/logic.json' ) );

test( 'there are enough cases', () => assert.ok( cases.length >= 40, `${ cases.length } cases` ) );

for ( const item of cases ) {
	test( item.name, () => {
		const state = logic.state( item.doc, item.values );
		for ( const [ key, expected ] of Object.entries( item.state ) ) {
			for ( const [ name, value ] of Object.entries( expected ) ) {
				// Objects from another realm are compared as JSON.
				const actual = JSON.parse( JSON.stringify( state[ key ][ name ] ?? null ) );
				// The fields of each row of a group; what their choices are is not in the cases.
				const shown = 'rows' === name ? actual.map( ( row ) => Object.fromEntries( Object.entries( row ).map( ( [ k, { options, ...rest } ] ) => [ k, rest ] ) ) ) : actual;
				assert.deepEqual( shown, value, `${ key }.${ name }` );
			}
		}
	} );
}
