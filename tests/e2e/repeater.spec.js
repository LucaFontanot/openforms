// Repeating groups: rows are added, removed with a way back, duplicated and moved; the controls in
// a new row work; errors reach the right one; the same without JavaScript; and the editor.
const { test, expect } = require( '@playwright/test' );
const { make, unmake, entries, calm } = require( './site' );
const panel = require( './admin-helpers' );

let site;
const address = ( name ) => `/?page_id=${ site.pages[ name ] }`;
const rows = ( page ) => page.locator( '[data-lbf-rows] > [data-lbf-row]' );
const titles = ( page ) => rows( page ).locator( '.lbf-row-title' ).allTextContents();
const name = ( page, n ) => rows( page ).nth( n ).getByLabel( /^Name/ );
const names = ( page ) => page.evaluate( () => [ ...document.querySelectorAll( '[data-lbf-rows] > [data-lbf-row] input[name$="[name]"]' ) ].map( ( el ) => el.value ) );
const send = async ( page ) => {
	await page.waitForTimeout( 2000 );
	await page.locator( '.lbf-submit' ).click();
};

test.beforeAll( () => {
	site = make( `
		$people = static function ( $more = array() ) use ( $f, $req ) {
			return $f( 'repeater', 'people', 'People', $more + array(
				'row_title' => 'Person {n}',
				'add_text'  => 'Add a person',
				'max_rows'  => 4,
				'fields'    => array(
					$f( 'text', 'name', 'Name', $req ),
					$f( 'number', 'price', 'Price' ),
					$f( 'text', 'why', 'Reason', array( 'logic' => array( array( 'action' => 'show', 'when' => array( 'match' => 'all', 'rules' => array( array( 'field' => 'price', 'op' => 'gt', 'value' => '100' ) ) ) ) ) ) ),
				),
			) );
		};
		$thanks = array( array( 'message' => 'Thank you.' ) );
		$total  = $f( 'calculation', 'total', 'Total', array( 'formula' => 'sum( {people.price} ) + {people}', 'decimals' => 0 ) );
		$many   = $f( 'text', 'group', 'Group name', array( 'logic' => array( array( 'action' => 'show', 'when' => array( 'match' => 'all', 'rules' => array( array( 'field' => 'people', 'op' => 'gt', 'value' => '1' ) ) ) ) ) ) );
		$forms['people'] = $make( array( 'title' => 'E2E rows', 'fields' => array( $people(), $many, $total ), 'confirmations' => $thanks ) );
		$forms['count']  = $make( array( 'title' => 'E2E rows counted', 'fields' => array( $f( 'number', 'many', 'How many' ), $people( array( 'rows_from' => 'many' ) ) ), 'confirmations' => $thanks ) );
		$forms['kinds']  = $make( array( 'title' => 'E2E rows kinds', 'fields' => array( $people( array( 'layout' => 'table', 'start_rows' => 0, 'fields' => array(
			$f( 'phone', 'tel', 'Telephone', array( 'phone_look' => 'combined', 'country' => 'IT' ) ),
			$f( 'rating', 'stars', 'Stars' ),
			$f( 'slider', 'much', 'How much' ),
			$f( 'quantity', 'tickets', 'Tickets' ),
			$f( 'select', 'city', 'City', array( 'searchable' => true, 'options' => array( array( 'label' => 'Rome', 'value' => 'rome' ), array( 'label' => 'Milan', 'value' => 'milan' ) ) ) ),
		) ) ) ), 'confirmations' => $thanks ) );
		foreach ( $forms as $name => $id ) {
			$pages[ $name ] = $page( 'rows-' . $name, '[liberonda_forms id="' . $id . '"]' );
		}
	` );
} );
test.beforeEach( () => calm() );
test.afterAll( () => unmake( site ) );

test( 'rows are added, duplicated, moved and removed, with a way back', async ( { page } ) => {
	await page.goto( address( 'people' ) );
	await expect( rows( page ) ).toHaveCount( 1 );
	await name( page, 0 ).fill( 'Ada' );
	await page.getByRole( 'button', { name: 'Add a person' } ).click();
	await expect( rows( page ) ).toHaveCount( 2 );
	await expect( name( page, 1 ) ).toBeFocused();
	await name( page, 1 ).fill( 'Bob' );
	await page.getByRole( 'button', { name: 'Duplicate Person 2' } ).click();
	expect( await names( page ) ).toEqual( [ 'Ada', 'Bob', 'Bob' ] );
	await name( page, 2 ).fill( 'Cleo' );
	await page.getByRole( 'button', { name: 'Move Person 3 up' } ).click();
	expect( await names( page ) ).toEqual( [ 'Ada', 'Cleo', 'Bob' ] );
	expect( await titles( page ) ).toEqual( [ 'Person 1', 'Person 2', 'Person 3' ] );
	await expect( page.locator( '.lbf-t-repeater [role="status"]' ).first() ).toContainText( 'now number 2 of 3' );
	await page.getByRole( 'button', { name: 'Remove Person 1' } ).click();
	expect( await names( page ) ).toEqual( [ 'Cleo', 'Bob' ] );
	await page.getByRole( 'button', { name: 'Undo' } ).click();
	expect( await names( page ) ).toEqual( [ 'Ada', 'Cleo', 'Bob' ] );
	await page.getByRole( 'button', { name: 'Add a person' } ).click();
	await expect( page.getByRole( 'button', { name: 'Add a person' } ) ).toBeDisabled();
	await panel.axe( 'rows', '.lbf', page );
} );

test( 'a row is dragged to another place', async ( { page } ) => {
	await page.goto( address( 'people' ) );
	await name( page, 0 ).fill( 'Ada' );
	await page.getByRole( 'button', { name: 'Add a person' } ).click();
	await name( page, 1 ).fill( 'Bob' );
	const grip = rows( page ).nth( 1 ).locator( '.lbf-row-grip' );
	await grip.scrollIntoViewIfNeeded();
	const from = await grip.boundingBox();
	const to = await rows( page ).nth( 0 ).boundingBox();
	await page.mouse.move( from.x + from.width / 2, from.y + from.height / 2 );
	await page.mouse.down();
	await page.mouse.move( from.x, to.y + to.height / 2, { steps: 8 } );
	await page.mouse.move( from.x, to.y, { steps: 4 } );
	await page.mouse.up();
	expect( await names( page ) ).toEqual( [ 'Bob', 'Ada' ] );
} );

test( 'rules and totals follow the rows, and the filled ones are kept', async ( { page } ) => {
	await page.goto( address( 'people' ) );
	await expect( page.getByLabel( 'Group name' ) ).toBeHidden();
	await name( page, 0 ).fill( 'Ada' );
	await rows( page ).nth( 0 ).getByLabel( 'Price' ).fill( '120' );
	await expect( rows( page ).nth( 0 ).getByLabel( 'Reason' ) ).toBeVisible();
	await page.getByRole( 'button', { name: 'Add a person' } ).click();
	await name( page, 1 ).fill( 'Bob' );
	await rows( page ).nth( 1 ).getByLabel( 'Price' ).fill( '30' );
	await expect( rows( page ).nth( 1 ).getByLabel( 'Reason' ) ).toBeHidden();
	await expect( page.getByLabel( 'Group name' ) ).toBeVisible();
	await expect( page.locator( '.lbf-t-calculation' ) ).toContainText( '152' );
	// Nobody fills in the third: it is not sent.
	await page.getByRole( 'button', { name: 'Add a person' } ).click();
	await send( page );
	await expect( page.getByText( 'Thank you.' ) ).toBeVisible();
	const [ last ] = entries( site.forms.people );
	expect( last.people.map( ( row ) => row.name ) ).toEqual( [ 'Ada', 'Bob' ] );
	expect( last.total ).toBe( '152' );
} );

test( 'an error stands at its field, in its row', async ( { page } ) => {
	await page.goto( address( 'people' ) );
	await name( page, 0 ).fill( 'Ada' );
	await page.getByRole( 'button', { name: 'Add a person' } ).click();
	await rows( page ).nth( 1 ).getByLabel( 'Price' ).fill( '5' );
	await send( page );
	await expect( rows( page ).nth( 1 ).locator( '.lbf-error' ).first() ).toBeVisible();
	await expect( name( page, 1 ) ).toHaveAttribute( 'aria-invalid', 'true' );
	await expect( name( page, 0 ) ).not.toHaveAttribute( 'aria-invalid', 'true' );
} );

test( 'as many rows as another answer says', async ( { page } ) => {
	await page.goto( address( 'count' ) );
	await expect( rows( page ) ).toHaveCount( 0 );
	await page.getByLabel( 'How many' ).fill( '3' );
	await expect( rows( page ) ).toHaveCount( 3 );
	await name( page, 2 ).fill( 'Cleo' );
	await page.getByLabel( 'How many' ).fill( '1' );
	await expect( rows( page ) ).toHaveCount( 1 );
	await page.getByLabel( 'How many' ).fill( '3' );
	await expect( rows( page ) ).toHaveCount( 3 );
	expect( await names( page ) ).toEqual( [ '', '', 'Cleo' ] );
	await expect( page.locator( '[data-lbf-row-add]' ) ).toHaveCount( 0 );
} );

test( 'the controls of a new row work like any other', async ( { page } ) => {
	const wrong = [];
	page.on( 'pageerror', ( e ) => wrong.push( e.message ) );
	await page.goto( address( 'kinds' ) );
	await expect( rows( page ) ).toHaveCount( 0 );
	await page.getByRole( 'button', { name: 'Add a person' } ).click();
	await page.getByRole( 'button', { name: 'Add a person' } ).click();
	for ( const n of [ 0, 1 ] ) {
		const row = rows( page ).nth( n );
		await expect( row.locator( '.lbf-dial' ).first() ).toHaveText( '+39' );
		await expect( row.locator( '.lbf-step:not([hidden])' ) ).toHaveCount( 2 );
		await expect( row.locator( '.lbf-t-select .lbf-combo-face' ) ).toHaveCount( 1 );
	}
	// Names and ids are of one row only.
	expect( await page.evaluate( () => {
		const ids = [ ...document.querySelectorAll( '.lbf [id]' ) ].map( ( el ) => el.id );
		return ids.filter( ( id, n ) => ids.indexOf( id ) !== n );
	} ) ).toEqual( [] );
	expect( wrong ).toEqual( [] );
} );

test( 'others can ask for a number of rows, and hear of each change', async ( { page } ) => {
	await page.addInitScript( () => {
		window.heard = [];
		document.addEventListener( 'liberonda_forms:rows', ( event ) => window.heard.push( event.detail ) );
		window.liberondaFormsModules = { ...window.liberondaFormsModules, probe: ( form, api ) => ( window.probe = window.probe || api ) };
	} );
	await page.goto( address( 'people' ) );
	await page.waitForFunction( () => window.probe );
	await page.evaluate( () => window.probe.rows( 'people', 3 ) );
	await expect( rows( page ) ).toHaveCount( 3 );
	await page.getByRole( 'button', { name: 'Remove Person 2' } ).click();
	expect( await page.evaluate( () => window.heard.slice( -2 ) ) ).toEqual( [ { key: 'people', count: 3, action: 'fit' }, { key: 'people', count: 2, action: 'remove' } ] );
} );

test( 'without JavaScript there are spare rows, and mistakes come back in place', async ( { browser } ) => {
	const context = await browser.newContext( { javaScriptEnabled: false } );
	const page = await context.newPage();
	await page.goto( address( 'people' ) );
	const all = page.locator( '[data-lbf-rows] [data-lbf-row]' );
	await expect( all ).toHaveCount( 4 );
	await all.nth( 0 ).getByLabel( /^Name/ ).fill( 'Ada' );
	await all.nth( 2 ).getByLabel( 'Price' ).fill( '7' );
	await page.waitForTimeout( 3500 );
	await page.locator( '.lbf-submit' ).click();
	const wrong = page.locator( '[data-lbf-rows] [data-lbf-row]' ).filter( { has: page.locator( '[aria-invalid="true"]' ) } );
	await expect( wrong ).toHaveCount( 1 );
	await expect( wrong.getByLabel( 'Price' ) ).toHaveValue( /^7/ );
	await wrong.getByLabel( /^Name/ ).fill( 'Bob' );
	await page.waitForTimeout( 3500 );
	await page.locator( '.lbf-submit' ).click();
	await expect( page.getByText( 'Thank you.' ) ).toBeVisible();
	expect( entries( site.forms.people )[ 0 ].people.map( ( row ) => row.name ) ).toEqual( [ 'Ada', 'Bob' ] );
	await context.close();
} );

test.describe( 'the editor', () => {
	test.describe.configure( { mode: 'serial' } );
	let page;
	test.beforeAll( async ( { browser } ) => {
		page = await panel.open( browser );
	} );
	test.afterAll( panel.close );

	test( 'a field goes into a group, is set there, and comes out again', async () => {
		const id = await panel.create( `${ panel.name } rows`, [
			panel.field( 'f1', 'text', 'city', 'City' ),
			panel.field( 'f2', 'repeater', 'people', 'People', { fields: [ panel.field( 'f3', 'text', 'name', 'Name' ) ] } ),
		] );
		await panel.pick( 'People' );
		const list = page.locator( '.lbf-a-groupfields' );
		await expect( list.locator( 'li' ) ).toHaveCount( 1 );
		await panel.axe( 'fields of a group' );
		await list.getByLabel( 'Or bring in one that is in the form' ).selectOption( { label: 'City' } );
		await panel.store();
		const group = async () => ( await panel.read( id ) ).doc.fields.find( ( f ) => f.key === 'people' ).fields.map( ( f ) => f.key );
		expect( ( await group() ).sort() ).toEqual( [ 'city', 'name' ] );
		await panel.pick( 'People' );
		await list.getByRole( 'button', { name: /^Name/ } ).click();
		await page.getByRole( 'textbox', { name: 'Label', exact: true } ).fill( 'Full name' );
		await panel.store();
		expect( ( await panel.read( id ) ).doc.fields.find( ( f ) => f.key === 'people' ).fields.find( ( f ) => f.key === 'name' ).label ).toBe( 'Full name' );
		await panel.button( 'Take it out of the group' ).click();
		await panel.store();
		expect( await group() ).toEqual( [ 'city' ] );
	} );

	test( 'the fields of a group stand once in the drawing, and are chosen there', async () => {
		await panel.create( `${ panel.name } drawn`, [
			panel.field( 'g1', 'repeater', 'people', 'People', { start_rows: 2, fields: [ panel.field( 'g2', 'text', 'name', 'Name' ), panel.field( 'g3', 'number', 'age', 'Age' ) ] } ),
		] );
		const drawn = page.locator( '.lbf-a-stagehost' );
		await expect( drawn.locator( '.lbf-row' ) ).toHaveCount( 2 );
		await expect( drawn.locator( '.lbf-a-stub' ) ).toHaveCount( 0 );
		const box = await drawn.locator( '.lbf-row' ).first().locator( '.lbf-field' ).nth( 1 ).boundingBox();
		await page.mouse.click( box.x + box.width / 2, box.y + box.height - 8 );
		await expect( page.getByRole( 'textbox', { name: 'Label', exact: true } ) ).toHaveValue( 'Age' );
	} );

	panel.quiet();
} );
