// The calculations of assets/public/calc.js give the same results as Formula.php.
// Run with: node --test tests/e2e/calc.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const read = ( path ) => readFileSync( new URL( path, import.meta.url ), 'utf8' );
const sandbox = { window: {} };
vm.runInNewContext( read( '../../assets/public/calc.js' ), sandbox );
const calc = sandbox.window.liberondaFormsCalc;
const cases = JSON.parse( read( '../vectors/calc.json' ) ).filter( ( item ) => ! item.error );

test( 'there are enough cases', () => assert.ok( cases.length >= 60, `${ cases.length } cases` ) );

for ( const item of cases ) {
	test( item.name, () => {
		const look = ( key, part ) => calc.operand( item.fields[ key ], item.values[ key ], part );
		assert.equal( calc.result( item.tree, look, item.today, item.decimals ), item.expected );
	} );
}

test( 'one calculation uses another', () => {
	const list = [
		{ key: 'net', tree: [ '*', [ 'ref', 'chair', '' ], [ 'num', 2 ] ], decimals: 2 },
		{ key: 'total', tree: [ '+', [ 'ref', 'net', '' ], [ 'num', 1 ] ], decimals: 0 },
	];
	const out = calc.all( { list, fields: { chair: { type: 'number' }, net: { type: 'calculation' } } }, { chair: '2.5' }, '2026-03-15' );
	assert.deepEqual( JSON.parse( JSON.stringify( out ) ), { net: '5.00', total: '6' } );
} );

test( 'signs of a language', () => {
	assert.equal( calc.written( '-1234567.50', [ ',', '.' ], '%s €' ), '-1.234.567,50 €' );
	assert.equal( calc.written( 'words', [ ',', '.' ], '%s €' ), 'words' );
} );
