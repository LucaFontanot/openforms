// The editor as it is used: the real form on the canvas, settings of a field, design, list of forms.
// Forms of its own; designs it saves are deleted.
const { test, expect, name, open, close, quiet, go, shot, axe, keys, api, field, choice, sample, create, read, button, saved, store, side, fold, pick } = require( './admin-helpers' );

test.describe.configure( { mode: 'serial' } );

let page;
test.beforeAll( async ( { browser } ) => {
	page = await open( browser );
} );
test.afterAll( close );

const drawn = ( selector ) => page.evaluate( ( s ) => [ ...document.querySelector( '.lbf-a-canvas .lbf-a-stagehost' ).shadowRoot.querySelectorAll( s ) ].map( ( el ) => el.textContent.trim() ), selector );

test( 'the canvas draws the real form and follows what is typed', async () => {
	await create( `${ name } canvas`, sample() );
	await pick( 'E-mail' );
	await page.getByRole( 'textbox', { name: 'Label', exact: true } ).fill( 'Your address' );
	await expect.poll( async () => ( await drawn( '.lbf-label' ) ).join( '|' ) ).toContain( 'Your address' );
	// Handles lie over their fields, a moment after the form was drawn again.
	const gap = () => page.evaluate( () => {
		const root = document.querySelector( '.lbf-a-canvas .lbf-a-stagehost' ).shadowRoot;
		const a = root.querySelector( '.lbf-field' ).getBoundingClientRect();
		const b = document.querySelector( '.lbf-a-card' ).getBoundingClientRect();
		return Math.abs( a.left - b.left ) + Math.abs( a.top - b.top );
	} );
	await expect.poll( gap ).toBeLessThan( 24 );
	await axe( 'canvas' );
	await shot( 'canvas' );
} );

test( 'the canvas shows the controls as visitors see them, before any script of the form', async () => {
	await create( `${ name } faces`, [
		field( 'f1', 'phone', 'tel', 'Telephone', { phone_look: 'combined', country: 'IT' } ),
		field( 'f2', 'quantity', 'many', 'Tickets' ),
		field( 'f3', 'slider', 'budget', 'Budget', { default: '40' } ),
		field( 'f4', 'file', 'cv', 'Your files' ),
		field( 'f5', 'signature', 'sign', 'Signature' ),
	] );
	await expect.poll( () => drawn( '.lbf-sign-hint' ) ).toEqual( [ 'Sign here with a finger, a pen or the mouse' ] );
	expect( await drawn( '.lbf-combo-face .lbf-dial' ) ).toEqual( [ '+39' ] );
	expect( ( await drawn( '.lbf-step:not([hidden])' ) ).length ).toBe( 2 );
	expect( await drawn( '.lbf-step[hidden]' ) ).toEqual( [] );
	expect( ( await drawn( '.lbf-files.lbf-files-live' ) ).length ).toBe( 1 );
	expect( await page.evaluate( () => document.querySelector( '.lbf-a-canvas .lbf-a-stagehost' ).shadowRoot.querySelector( '[data-lbf-slide]' ).style.getPropertyValue( '--lbf-to' ) ) ).toContain( '40%' );
	// Drawn again after a change, dressed again, and once.
	await pick( 'Tickets' );
	await page.getByRole( 'textbox', { name: 'Label', exact: true } ).fill( 'How many' );
	await expect.poll( async () => ( await drawn( '.lbf-label' ) ).join( '|' ) ).toContain( 'How many' );
	expect( ( await drawn( '.lbf-sign-pad' ) ).length ).toBe( 1 );
} );

test( 'keys: add with /, rewrite with F2, duplicate, delete, undo', async () => {
	await create( `${ name } keys`, sample() );
	const cards = page.locator( '.lbf-a-card' );
	await pick( 'E-mail' );
	const on = page.locator( '.lbf-a-card.is-on .lbf-a-card__pick' );
	await on.focus();
	await page.keyboard.press( '/' );
	await expect( page.locator( '.lbf-a-quick' ) ).toBeVisible();
	await axe( 'quick add', '.lbf-a-quick' );
	await page.keyboard.type( 'website' );
	await page.keyboard.press( 'Enter' );
	await expect( cards ).toHaveCount( 4 );
	await on.focus();
	await page.keyboard.press( 'F2' );
	await page.keyboard.press( 'Control+a' );
	await page.keyboard.type( 'Homepage' );
	await page.keyboard.press( 'Enter' );
	await expect( page.locator( '.lbf-a-card.is-on .lbf-a-card__label' ) ).toContainText( 'Homepage' );
	await on.focus();
	await page.keyboard.press( 'Control+d' );
	await expect( cards ).toHaveCount( 5 );
	await page.locator( '.lbf-a-card.is-on .lbf-a-card__pick' ).focus();
	await page.keyboard.press( 'Delete' );
	await expect( cards ).toHaveCount( 4 );
	await button( 'Undo' ).first().click();
	await expect( cards ).toHaveCount( 5 );
} );

test( 'nothing typed after F2 is lost, however slow the site draws', async () => {
	await create( `${ name } slow`, [ field( 'f1', 'email', 'email', 'E-mail' ) ] );
	await pick( 'E-mail' );
	const draws = /admin(%2F|\/)render(?!(%2F|\/)theme)/;
	await page.route( draws, async ( r ) => {
		await new Promise( ( done ) => setTimeout( done, 1500 ) );
		await r.continue().catch( () => {} );
	} );
	const on = page.locator( '.lbf-a-card.is-on .lbf-a-card__pick' );
	await on.focus();
	await page.keyboard.press( '/' );
	await expect( page.locator( '.lbf-a-quick' ) ).toBeVisible();
	await page.keyboard.type( 'website' );
	// A busy computer: what waits for the next frame comes when the person is typing already.
	await page.evaluate( () => {
		window.liberondaFormsFrame = window.requestAnimationFrame;
		window.requestAnimationFrame = ( work ) => setTimeout( () => work( window.performance.now() ), 400 );
	} );
	await page.keyboard.press( 'Enter' );
	await expect( page.locator( '.lbf-a-card' ) ).toHaveCount( 2 );
	await on.focus();
	await page.keyboard.press( 'F2' );
	await page.keyboard.press( 'Control+a' );
	// The drawing arrives while the word is being typed.
	await page.keyboard.type( 'Homepage', { delay: 300 } );
	await page.keyboard.press( 'Enter' );
	await expect( page.locator( '.lbf-a-card.is-on .lbf-a-card__label' ) ).toContainText( 'Homepage' );
	await page.evaluate( () => {
		window.requestAnimationFrame = window.liberondaFormsFrame;
	} );
	await page.unroute( draws );
} );

test( 'half fields stay side by side in a narrow panel, and a long form scrolls while dragging', async () => {
	await create( `${ name } drag`, [ field( 'f1', 'text', 'one', 'One', { width: 'half' } ), field( 'f2', 'text', 'two', 'Two', { width: 'half' } ), ...[ 3, 4, 5, 6, 7 ].map( ( n ) => field( 'f' + n, 'textarea', 'long' + n, 'Long ' + n ) ) ] );
	const cards = page.locator( '.lbf-a-card' );
	await expect.poll( async () => ( await cards.nth( 0 ).boundingBox() ).y - ( await cards.nth( 1 ).boundingBox() ).y ).toBe( 0 );
	await pick( 'Long 7' );
	const canvas = await page.locator( '.lbf-a-canvas' ).boundingBox();
	// hover() waits until the grip stays still: a place read while the form is still settling is missed.
	await page.locator( '.lbf-a-card.is-on .lbf-a-card__grip' ).hover();
	await page.mouse.down();
	await page.mouse.move( canvas.x + canvas.width / 2, canvas.y + 12, { steps: 8 } );
	// The pointer rests: the form goes on moving under it.
	await expect.poll( () => page.locator( '.lbf-a-canvas' ).evaluate( ( el ) => el.scrollTop ) ).toBe( 0 );
	await page.mouse.up();
	await expect.poll( async () => ( await keys() ).indexOf( 'Long 7' ) ).toBeLessThan( 2 );
} );

test( 'a name field: hidden label and boxes, as the owner asked', async () => {
	const id = await create( `${ name } label`, [ field( 'f1', 'name', 'who', 'Your name' ) ] );
	await pick( 'Your name' );
	const hide = page.getByRole( 'switch', { name: 'Hide the label' } );
	await hide.setChecked( true );
	await store();
	expect( ( await read( id ) ).doc.fields[ 0 ].label_position ).toBe( 'hidden' );
	await hide.setChecked( false );
	await expect.poll( async () => ( await drawn( '.lbf-field' ) ).join() ).toContain( 'Your name' );
} );

test( 'settings of a field: search, kind changed, icon, style and rule in place', async () => {
	const id = await create( `${ name } inspector`, sample() );
	await pick( 'Topic' );
	const find = page.getByRole( 'searchbox', { name: 'Search the settings of Topic' } );
	await find.fill( 'css class' );
	await expect( page.locator( '.lbf-a-inspector .lbf-a-item' ) ).toHaveCount( 1 );
	await find.fill( 'nothing like this' );
	await expect( page.locator( '.lbf-a-inspector__none' ) ).toBeVisible();
	await find.fill( '' );

	for ( const tab of [ 'Style', 'Rules', 'Advanced', 'Content' ] ) {
		await side( tab );
		await axe( `field settings, ${ tab }`, '.lbf-a-inspector' );
		await shot( 'field-' + tab.toLowerCase() );
	}
	await fold( 'field-icon' );
	await page.locator( '[data-lbf-a-fold="field-icon"] .lbf-a-iconpick > button' ).first().click();
	await page.locator( '.lbf-a-icons__grid button' ).first().click();
	await side( 'Style' );
	await fold( 'fieldlook-label' );
	await page.locator( '[data-lbf-a-fold="fieldlook-label"] .lbf-a-colorbtn > button' ).first().click();
	const code = page.locator( '.lbf-a-popover' ).getByRole( 'textbox' );
	await code.fill( '#123456' );
	await axe( 'colour panel', '.lbf-a-popover' );
	await page.keyboard.press( 'Escape' );
	await expect( page.locator( '.lbf-a-popover' ) ).toHaveCount( 0 );
	await store();
	const topic = ( await read( id ) ).doc.fields[ 0 ];
	expect( topic.icon ).not.toBe( '' );
	expect( Object.values( topic.style ) ).toContain( '#123456' );

	await page.locator( '.lbf-a-inspector .lbf-a-kind' ).click();
	await page.locator( '.lbf-a-popover' ).getByRole( 'button', { name: /^Menu/ } ).first().click();
	await store();
	const now = ( await read( id ) ).doc.fields[ 0 ];
	expect( now.type ).toBe( 'select' );
	expect( now.options.map( ( o ) => o.value ) ).toEqual( topic.options.map( ( o ) => o.value ) );
	expect( now.key ).toBe( topic.key );
} );

test( 'it saves by itself, and stops when somebody else changed the form', async () => {
	const id = await create( `${ name } autosave`, sample() );
	const title = page.getByLabel( 'Form name' );
	const state = page.locator( '.lbf-a-editor__state' );
	await title.fill( 'Kept without asking' );
	await expect( state ).toHaveText( 'Saved', { timeout: 15000 } );
	await expect( page.locator( '.lbf-a-toast' ) ).toHaveCount( 0 );
	expect( ( await read( id ) ).doc.title ).toBe( 'Kept without asking' );
	const now = await read( id );
	await api( `/forms/${ id }`, { method: 'PUT', data: { doc: { ...now.doc, title: 'Theirs' } } } );
	await title.fill( 'Mine' );
	await expect( state ).toContainText( 'changed elsewhere', { timeout: 15000 } );
	await expect( page.getByRole( 'dialog' ) ).toHaveCount( 0 );
	expect( ( await read( id ) ).doc.title ).toBe( 'Theirs' );
	await page.keyboard.press( 'Control+s' );
	await page.getByRole( 'dialog' ).getByRole( 'button', { name: 'Keep mine' } ).click();
	await saved();
} );

test( 'a button pressed while it saves by itself does its work afterwards', async () => {
	const id = await create( `${ name } waits`, sample() );
	const title = page.getByLabel( 'Form name' );
	const state = page.locator( '.lbf-a-editor__state' );
	const puts = /admin(%2F|\/)forms(%2F|\/)\d+/;
	await page.route( puts, async ( r ) => {
		if ( r.request().method() === 'PUT' || r.request().headers()[ 'x-http-method-override' ] === 'PUT' ) {
			await new Promise( ( done ) => setTimeout( done, 1500 ) );
		}
		await r.continue().catch( () => {} );
	} );
	await title.fill( 'First words' );
	await expect( state ).toContainText( 'Saving', { timeout: 15000 } );
	await title.fill( 'Last words' );
	await button( 'Publish' ).click();
	await page.getByRole( 'dialog', { name: 'Published: what to do next' } ).getByRole( 'button', { name: 'Done' } ).click();
	const now = await read( id );
	expect( now.status ).toBe( 'published' );
	expect( now.doc.title ).toBe( 'Last words' );
	expect( now.changed ).toBeFalsy();
	await title.fill( 'For the preview' );
	await expect( state ).toContainText( 'Saving', { timeout: 15000 } );
	await button( 'Preview' ).click();
	await expect( page.locator( 'dialog iframe' ) ).toBeVisible();
	await page.keyboard.press( 'Escape' );
	await page.unroute( puts );
} );

test( 'the box that finds everything: a field, a setting of the design, a new field', async () => {
	await create( `${ name } find`, sample() );
	const box = page.getByRole( 'combobox', { name: 'Field, setting or action' } );
	const ask = async ( words ) => {
		await page.keyboard.press( 'Control+/' );
		await box.fill( words );
	};
	await ask( 'e-mail' );
	await axe( 'find anything', 'dialog' );
	await shot( 'find-anything' );
	await box.fill( 'add website' );
	await page.keyboard.press( 'Enter' );
	await expect( page.locator( '.lbf-a-card' ) ).toHaveCount( 4 );
	await ask( 'design round corners' );
	await page.keyboard.press( 'Enter' );
	await expect( page.locator( '.lbf-a-designer' ) ).toBeVisible();
	await ask( 'topic' );
	await page.keyboard.press( 'Enter' );
	await expect( page.locator( '.lbf-a-card.is-on .lbf-a-card__label' ) ).toContainText( 'Topic' );
} );

test( 'design: a value of its own, a saved design, export, CSS', async () => {
	const id = await create( `${ name } design`, sample() );
	await go( 'liberonda-forms&form=' + id, '#look' );
	const form = page.frameLocator( '.lbf-a-live iframe' ).locator( '.lbf' ).first();
	await expect( form ).toBeVisible();
	const radius = page.locator( '[data-lbf-a-token="radius"]' );
	await fold( 'look-box' );
	await radius.locator( '.lbf-a-measure__box input' ).fill( '18' );
	await page.keyboard.press( 'Enter' );
	await expect.poll( () => page.frameLocator( '.lbf-a-live iframe' ).locator( 'input[type="email"]' ).first().evaluate( ( el ) => window.getComputedStyle( el ).borderTopLeftRadius ) ).toBe( '18px' );

	await button( 'More for this design' ).click();
	await button( 'Save as a ready design' ).click();
	const dialog = page.getByRole( 'dialog', { name: 'Save this design' } );
	await dialog.getByLabel( 'Name' ).fill( name );
	await dialog.getByRole( 'button', { name: 'Save the design', exact: true } ).click();
	await expect( page.locator( '.lbf-a-presets' ).getByText( name, { exact: true } ) ).toBeVisible();
	await button( `Delete the design ${ name }` ).click();
	await expect( page.locator( '.lbf-a-presets' ).getByText( name, { exact: true } ) ).toHaveCount( 0 );

	await fold( 'look-css' );
	await page.getByLabel( 'CSS of this form' ).fill( '.lbf-label { letter-spacing: 3px; }' );
	await expect.poll( () => page.frameLocator( '.lbf-a-live iframe' ).locator( '.lbf-label' ).first().evaluate( ( el ) => window.getComputedStyle( el ).letterSpacing ) ).toBe( '3px' );
	await store();
	const { doc } = await read( id );
	expect( doc.design.radius ).toBe( '18px' );
	expect( doc.settings.css.code ).toContain( 'letter-spacing' );
	await axe( 'design', '.lbf-a-designer' );
	await shot( 'design' );
} );

test( 'design: a complete look goes dark and comes back', async () => {
	const id = await create( `${ name } scheme`, sample(), true, { design: { preset: 'minimal' } } );
	await go( 'liberonda-forms&form=' + id, '#look' );
	const form = page.frameLocator( '.lbf-a-live iframe' ).locator( '.lbf' ).first();
	const paper = () => form.evaluate( ( el ) => window.getComputedStyle( el ).backgroundColor );
	await expect.poll( paper ).toBe( 'rgb(255, 255, 255)' );
	await expect( form ).toHaveClass( /lbf-flat/ );
	const side = ( label ) => page.locator( '.lbf-a-designer' ).getByRole( 'radio', { name: label, exact: true } ).first().check();
	await side( 'Dark' );
	await expect.poll( paper ).toBe( 'rgb(28, 28, 28)' );
	await expect( form ).not.toHaveClass( /lbf-flat/ );
	await side( 'As the page' );
	await expect.poll( paper ).toBe( 'rgb(255, 255, 255)' );
	await store();
	// The document holds the choice, never the colours made from it.
	expect( Object.keys( ( await read( id ) ).doc.design ).sort() ).toEqual( [ 'preset', 'scheme' ] );
} );

test( 'the list of forms: pictures, search, list, new form from the gallery', async () => {
	await create( `${ name } findme`, sample(), false );
	await go( 'liberonda-forms' );
	const cards = page.locator( '.lbf-a-formcard' );
	await expect( cards.first() ).toBeVisible();
	await page.getByRole( 'searchbox', { name: 'Search forms' } ).fill( `${ name } findme` );
	await expect( cards ).toHaveCount( 1 );
	await expect( cards.getByText( /\[liberonda_forms id="\d+"\]/ ) ).toBeVisible();
	await axe( 'forms as cards' );
	await shot( 'forms-cards' );
	await page.getByRole( 'radio', { name: 'List' } ).check();
	await expect( page.locator( '.lbf-a-cards--forms tbody tr' ) ).toHaveCount( 1 );
	await page.getByRole( 'radio', { name: 'Cards' } ).check();
	await page.getByRole( 'searchbox', { name: 'Search forms' } ).fill( 'no form has this name' );
	await button( 'Show all forms' ).click();
	await page.getByRole( 'button', { name: 'New form' } ).click();
	await expect( page.locator( '[data-lbf-a-template="empty"]' ) ).toBeVisible();
	await axe( 'gallery of forms', 'dialog' );
	await shot( 'forms-gallery' );
	await page.keyboard.press( 'Escape' );
} );

test( 'choices: ready list, details kept', async () => {
	const id = await create( `${ name } choices`, [ field( 'f1', 'radio', 'size', 'Size', { options: [ choice( 's', 'Small' ), choice( 'l', 'Large' ) ] } ) ] );
	await pick( 'Size' );
	await button( 'Details of choice 1' ).click();
	await page.getByRole( 'textbox', { name: 'Description', exact: true } ).fill( 'For one person' );
	await page.getByRole( 'textbox', { name: /^Amount for calculations/ } ).fill( '12.50' );
	await store();
	expect( ( await read( id ) ).doc.fields[ 0 ].options[ 0 ] ).toMatchObject( { value: 's', description: 'For one person', amount: '12.50' } );
	await button( 'Ready lists' ).click();
	await axe( 'ready lists', '.lbf-a-popover' );
	await page.keyboard.press( 'Escape' );
} );

quiet();
