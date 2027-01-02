// Files, signature, order, tables, sliders and prices for "the browser never refuses what the
// server accepts" in form.spec.js: their fields, their values, and how a visitor gives them.
const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

// PHP, after $f and $options.
const FIELDS = `
$rows = array( array( 'value' => 'r1', 'label' => 'One' ), array( 'value' => 'r2', 'label' => 'Two' ) );
array_push(
	$fields,
	$f( 'slider', 'slider', array( 'min' => '-5', 'max' => '200', 'step' => '0.5' ) ),
	$f( 'range', 'range', array( 'min' => '0', 'max' => '200', 'step' => '1' ) ),
	$f( 'rating', 'rating', array( 'points' => 5, 'half' => true ) ),
	$f( 'scale', 'scale' ),
	$f( 'matrix', 'matrix', array( 'matrix_rows' => $rows, 'options' => $options ) ),
	$f( 'matrix', 'matrixmany', array( 'matrix_rows' => $rows, 'options' => $options, 'row_answer' => 'many' ) ),
	$f( 'ranking', 'ranking', array( 'options' => $options ) ),
	$f( 'toggle', 'toggle' ),
	$f( 'color', 'color' ),
	$f( 'color', 'swatches', array( 'swatches' => "#ff0000 Red\\n#00ff00 Green", 'only_swatches' => true ) ),
	$f( 'quantity', 'quantity', array( 'min' => '2', 'max' => '1300' ) ),
	$f( 'quantity', 'spare', array( 'min' => '2', 'required' => false ) ),
	$f( 'quantity', 'dozens', array( 'min' => '0', 'max' => '120', 'step' => '12' ) ),
	$f( 'product', 'product', array( 'price' => '9.90', 'min' => '0', 'max' => '200' ) ),
	$f( 'product', 'once', array( 'price' => '9.90', 'sold' => 'once' ) ),
	$f( 'file', 'file', array( 'kinds' => array( 'image' ), 'max_files' => 2 ) ),
	$f( 'signature', 'signature' ),
	$f( 'repeater', 'rows', array( 'min_rows' => 1, 'max_rows' => 3, 'fields' => array( $f( 'text', 'a', array( 'maxlength' => 10 ) ), $f( 'number', 'n', array( 'required' => false, 'min' => '1', 'max' => '200' ) ) ) ) ),
	$f( 'calculation', 'calculation', array( 'formula' => '{quantity} * 2', 'required' => false ) ),
	$f( 'serial', 'serial', array( 'required' => false ) )
);
`;

// The names of files become files that have arrived, as those of the browser do.
const ARRIVED = `
$arrived = static function ( $form, array $doc, $case ) {
	if ( 'file' !== $case[0] || ! is_array( $case[1] ) ) {
		return $case[1];
	}
	$field = array_column( $doc['fields'], null, 'key' )['file'];
	return array_map( static function ( $name ) use ( $form, $field ) {
		if ( ! Liberonda\\Forms\\Upload_Rules::named( $name, Liberonda\\Forms\\Upload_Rules::extensions( $field ) ) ) {
			return '!kind:' . $name;
		}
		$bytes = base64_decode( '${ PNG }' );
		$row   = Liberonda\\Forms\\Upload_Store::create( $form, 'file', $name, strlen( $bytes ) );
		file_put_contents( Liberonda\\Forms\\Upload_Store::path( $row ), $bytes );
		return Liberonda\\Forms\\Uploads::finish( $row, $field );
	}, $case[1] );
};
`;

// The site works these out: there is nothing to fill in, and what is posted for them is not read.
const GIVEN = [ 'calculation', 'serial' ];

function newCases( tricky ) {
	const cases = [];
	// What is typed gets every odd way to write; what is chosen has only its own values and a stranger.
	const written = [ ...tricky, '0', '00', '-0', '2.00', '2,00', '12', '24', '3.5', '4', '10', '200', '#1D4ED8', '#abc', '1d4ed8', ' #1d4ed8 ', '#12345g' ];
	for ( const v of written ) {
		for ( const key of [ 'color', 'quantity', 'spare', 'dozens', 'product' ] ) {
			cases.push( [ key, v ] );
		}
	}
	for ( const v of [ '', '0', '1', '3', '3.5', '5', '10', '12', '200', '-5', 'abc' ] ) {
		cases.push( [ 'slider', v ], [ 'range', { from: v, to: v } ], [ 'rating', v ], [ 'scale', v ], [ 'toggle', v ], [ 'once', v ] );
	}
	for ( const v of [ '', '#ff0000', '#00ff00', '#0000ff' ] ) {
		cases.push( [ 'swatches', v ] );
	}
	cases.push( [ 'matrix', { r1: '', r2: '' } ], [ 'matrix', { r1: 'a' } ], [ 'matrix', { r1: 'z', r2: 'a' } ] );
	cases.push( [ 'range', { from: '20', to: '10' } ], [ 'range', { from: '10', to: '20' } ], [ 'matrix', { r1: 'a', r2: 'b' } ] );
	cases.push( [ 'matrixmany', { r1: [ 'a', 'b' ], r2: [ 'b' ] } ], [ 'matrixmany', { r1: [ 'a' ] } ], [ 'matrixmany', { r1: [], r2: [] } ] );
	cases.push( [ 'ranking', [] ], [ 'ranking', [ 'a', 'b' ] ], [ 'ranking', [ 'b', 'a' ] ], [ 'ranking', [ 'a' ] ], [ 'ranking', [ 'a', 'a' ] ] );
	cases.push( [ 'file', [] ], [ 'file', [ 'one.png' ] ], [ 'file', [ 'one.png', 'two.PNG' ] ], [ 'file', [ 'Fòto di casa.png' ] ], [ 'file', [ 'one.php' ] ], [ 'file', [ 'one.png', 'one.svg' ] ], [ 'file', [ '1.png', '2.png', '3.png' ] ] );
	cases.push( [ 'signature', {} ], [ 'signature', { image: 'data:image/png;base64,' + PNG, mark: 'x' } ], [ 'signature', { typed: 'Ada Lovelace' } ], [ 'signature', { typed: '山田太郎' } ], [ 'signature', { typed: '   ' } ] );
	// The rows as they are posted; "_" says that a row was there.
	const rows = ( ...list ) => Object.fromEntries( list.map( ( row, n ) => [ String( n + 1 ), { _: '1', ...row } ] ) );
	for ( const v of written ) {
		cases.push( [ 'rows', rows( { a: 'x', n: v } ) ], [ 'rows', rows( { a: v, n: '' } ) ], [ 'rows', rows( { a: 'x', n: '5' }, { a: v, n: v } ) ] );
	}
	for ( const many of [ 1, 2, 3, 4 ] ) {
		cases.push( [ 'rows', rows( ...Array( many ).fill( { a: 'x', n: '7' } ) ) ] );
	}
	GIVEN.forEach( ( key ) => cases.push( [ key, '' ], [ key, '5' ], [ key, 'abc' ] ) );
	return cases;
}

// Runs in the page. Gives a value as a visitor does: true when the field holds it, false when it
// cannot be given, undefined for a field that is filled in like any other.
async function lbfFill( key, value ) {
	const field = document.querySelector( `[data-lbf-field="${ key }"]` );
	const until = async ( done ) => {
		for ( let n = 0; ! done(); n++ ) {
			if ( n > 200 ) {
				throw new Error( `${ key }: nothing happens` );
			}
			await new Promise( ( next ) => setTimeout( next, 50 ) );
		}
	};
	if ( 'rows' === key ) {
		const wanted = Object.values( value );
		const rows = () => [ ...field.querySelectorAll( '[data-lbf-rows] > [data-lbf-row]' ) ];
		for ( let n = 0; n < 9 && rows().length !== wanted.length; n++ ) {
			( rows().length < wanted.length ? field.querySelector( '[data-lbf-row-add]' ) : rows().pop().querySelector( '.lbf-row-remove' ) ).click();
		}
		rows().forEach( ( row, n ) => [ 'a', 'n' ].forEach( ( part ) => {
			const input = row.querySelector( `[name$="[${ part }]"]` );
			input.value = wanted[ n ]?.[ part ] ?? '';
			input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		} ) );
		return rows().length === wanted.length;
	}
	if ( 'matrixmany' === key ) {
		field.querySelectorAll( 'input' ).forEach( ( el ) => ( el.checked = Object.entries( value ).some( ( [ row, picked ] ) => el.name.includes( `[${ row }]` ) && picked.includes( el.value ) ) ) );
		return true;
	}
	if ( 'ranking' === key ) {
		const list = field.querySelector( '[data-lbf-ranks]' );
		const order = () => [ ...list.querySelectorAll( '.lbf-rank' ) ].map( ( item ) => item.dataset.lbfValue );
		delete list.dataset.lbfOrdered;
		if ( ! value.length ) {
			return true;
		}
		if ( order()[ 0 ] === value[ 0 ] ) {
			const keep = field.querySelector( '.lbf-rank-keep' );
			keep.hidden = false;
			keep.click();
		} else {
			list.querySelectorAll( '.lbf-rank-move' )[ 1 ].click();
		}
		return JSON.stringify( order() ) === JSON.stringify( value );
	}
	if ( 'file' === key ) {
		for ( let gone; ( gone = field.querySelector( '.lbf-file .lbf-file-act:last-child' ) ); ) {
			gone.click();
		}
		if ( ! value.length ) {
			return true;
		}
		const all = new DataTransfer();
		const bytes = Uint8Array.from( atob( window.liberondaFormsPng ), ( one ) => one.charCodeAt( 0 ) );
		value.forEach( ( name ) => all.items.add( new File( [ bytes ], name, { type: 'image/png' } ) ) );
		const input = field.querySelector( 'input[type="file"]' );
		input.files = all.files;
		input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		await until( () => [ ...field.querySelectorAll( '.lbf-file' ) ].every( ( row ) => row.classList.contains( 'lbf-file-bad' ) || row.querySelector( 'input' ).value ) );
		return field.querySelectorAll( '.lbf-file' ).length === value.length;
	}
	if ( 'signature' === key ) {
		const [ draw, type ] = field.querySelectorAll( '.lbf-sign-ways button' );
		const name = field.querySelector( '.lbf-sign-typed input' );
		const canvas = field.querySelector( 'canvas' );
		// A pointer made by a script cannot be captured.
		canvas.setPointerCapture = () => {};
		type.click();
		name.value = value.typed || '';
		name.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		if ( 'typed' in value ) {
			return true;
		}
		draw.click();
		const clear = field.querySelector( '.lbf-sign-bar > button:last-child' );
		clear.click();
		if ( value.image ) {
			const box = canvas.getBoundingClientRect();
			for ( const [ kind, x ] of [ [ 'pointerdown', 20 ], [ 'pointermove', 60 ], [ 'pointermove', 90 ], [ 'pointerup', 90 ] ] ) {
				canvas.dispatchEvent( new PointerEvent( kind, { pointerId: 7, pointerType: 'mouse', bubbles: true, clientX: box.left + x, clientY: box.top + 40 } ) );
			}
		}
		return true;
	}
	return undefined;
}

module.exports = { PNG, FIELDS, ARRIVED, GIVEN, newCases, lbfFill };
