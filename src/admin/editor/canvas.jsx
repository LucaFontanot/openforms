// The form as visitors see it, with handles on top. The drawing itself is hidden from assistive
// technology: the list of cards over it says the same things and works from the keyboard.
import { h, useState, useRef, useEffect, useCallback, __, sprintf } from '../wp';
import { Button, Icon, Notice, cx } from '../ui';
import { Stage } from './stage';
import { useDrawn } from './draw';
import { elementOf, findMarks, freshen, addStubs, measure, markAt, markRect } from './marks';
import { Card } from './card';
import { Inline } from './inline';
import { QuickAdd } from './quick-add';
import { fieldLabel, fieldType } from './model';
import { flat, inside, scope } from './inside';

export const DEVICES = () => [
	{ value: 'desktop', title: __( 'Computer', 'liberonda-forms' ), icon: 'desktop-size' },
	{ value: 'tablet', title: __( 'Tablet', 'liberonda-forms' ), icon: 'tablet-size' },
	{ value: 'phone', title: __( 'Phone', 'liberonda-forms' ), icon: 'phone-size' },
];

// The least width a form is drawn at: where the panel has less room the drawing is made smaller,
// so that fields side by side on a page stay side by side here.
// The style sheet of the forms widens quarters and thirds in less than 40rem.
const DRAWN = { desktop: 700, tablet: 600, phone: 0 };

export function Canvas( { innerRef, doc, formId, device = 'desktop', selected, group = [], actions, drag, onAdd, onOpen } ) {
	const fields = doc.fields;
	const all = flat( fields );
	const { drawn, failed, retry } = useDrawn( doc, formId );
	const sheet = useRef();
	const stage = useRef();
	const marks = useRef( new Map() );
	const last = useRef( {} );
	// The word being typed over, as long as it is: a new drawing may not have it.
	const kept = useRef( {} );
	const [ , redraw ] = useState( 0 );
	const [ boxes, setBoxes ] = useState( {} );
	const [ buttons, setButtons ] = useState( [] );
	const [ editing, setEditing ] = useState( null );
	const [ adding, setAdding ] = useState( null );
	const [ room, setRoom ] = useState( 0 );
	// On a small screen words must stay readable: the drawing takes the width there is.
	const zoom = room > 400 && room < DRAWN[ device ] ? Math.max( 0.6, Math.floor( ( room / DRAWN[ device ] ) * 100 ) / 100 ) : 1;
	const manyPages = fields.filter( ( f ) => f.type === 'page' ).length > 1 || fields.some( ( f, i ) => i > 0 && f.type === 'page' );

	const place = useCallback( () => {
		const { doc: now } = last.current;
		if ( ! now || ! stage.current || ! sheet.current ) {
			return;
		}
		const next = measure( stage.current, now, sheet.current );
		setBoxes( ( old ) => ( JSON.stringify( old ) === JSON.stringify( next ) ? old : next ) );
		const base = sheet.current.getBoundingClientRect();
		const found = [ 'back', 'next', 'submit' ].flatMap( ( key ) => {
			const mark = marks.current.get( 'form|' + key );
			const r = mark && mark.button.getBoundingClientRect();
			return r && r.width ? [ { key, x: Math.round( r.left - base.left ), y: Math.round( r.top - base.top ), w: Math.round( r.width ), h: Math.round( r.height ) } ] : [];
		} );
		setButtons( ( old ) => ( JSON.stringify( old ) === JSON.stringify( found ) ? old : found ) );
	}, [] );

	const onDraw = ( el ) => {
		const was = last.current;
		if ( ! drawn || ( was.drawn === drawn && was.doc === doc && was.device === device && was.editing === editing && was.pages === manyPages && was.zoom === zoom ) ) {
			return;
		}
		if ( was.drawn !== drawn ) {
			marks.current = findMarks( el, drawn.doc );
			editing && redraw( ( n ) => n + 1 );
		}
		last.current = { drawn, doc, device, editing, pages: manyPages, zoom };
		freshen( el, marks.current, doc );
		addStubs( el, doc );
		el.querySelectorAll( '.lbf-a-editing' ).forEach( ( n ) => n.classList.remove( 'lbf-a-editing' ) );
		const mark = editing && marks.current.get( editing );
		if ( mark ) {
			( mark.input || mark.node.parentElement ).classList.add( 'lbf-a-editing' );
		} else if ( editing ) {
			const stub = el.querySelector( `[data-lbf-a-stub="${ editing.split( '|' )[ 0 ] }"]` );
			stub && stub.classList.add( 'lbf-a-editing' );
		}
		place();
	};

	// Fonts, pictures and the width of the window move things after they are drawn.
	useEffect( () => {
		const watch = new window.ResizeObserver( () => {
			setRoom( sheet.current.offsetWidth );
			place();
		} );
		watch.observe( stage.current );
		watch.observe( sheet.current );
		document.fonts.ready.then( place );
		return () => watch.disconnect();
	}, [] );

	// A field just added has its true height only once it is drawn: show all of it then.
	const known = useRef( {} );
	useEffect( () => {
		const was = known.current;
		known.current = boxes;
		if ( selected && boxes[ selected ] && ! was[ selected ] && Object.keys( was ).length ) {
			const card = sheet.current.querySelector( `[data-lbf-a-id="${ selected }"]` );
			card && card.scrollIntoView( { block: 'nearest' } );
		}
	}, [ boxes ] );

	const editAt = ( field, e ) => {
		const id = markAt( marks.current, e.clientX, e.clientY, field.id );
		if ( id ) {
			setEditing( id );
		}
		return !! id;
	};
	// A field just added is not drawn yet, a label may be hidden or empty: the box then opens on the
	// card, so that nothing typed after the key is lost.
	const editLabel = ( field ) => {
		const { is_input: input, is_group: many } = fieldType( field.type );
		if ( marks.current.has( field.id + '|label' ) || input || many || field.type === 'page' || field.type === 'section' ) {
			setEditing( field.id + '|label' );
		}
	};
	const cardRect = ( id ) => {
		const { left, top, right, width } = sheet.current.querySelector( `[data-lbf-a-id="${ id }"]` ).getBoundingClientRect();
		return { left: left + 8, top: top + 8, right, width: Math.min( width - 80, 240 ), height: 24 };
	};
	const overWord = ( field, e ) => !! markAt( marks.current, e.clientX, e.clientY, field.id );
	const finish = ( back ) => {
		const owner = editing && editing.split( '|' )[ 0 ];
		setEditing( null );
		if ( back ) {
			window.requestAnimationFrame( () => {
				const el = sheet.current.querySelector( owner === 'form' ? `[data-lbf-a-button="${ editing.split( '|' )[ 1 ] }"]` : `[data-lbf-a-id="${ owner }"] .lbf-a-card__pick` );
				el && el.focus( { preventScroll: true } );
			} );
		}
	};
	// Tab goes to the next word of the same field.
	const nextWord = ( step ) => {
		const owner = editing.split( '|' )[ 0 ];
		const list = [ ...marks.current.keys() ].filter( ( id ) => id.startsWith( owner + '|' ) );
		const to = list[ list.indexOf( editing ) + step ];
		if ( to ) {
			setEditing( to );
		} else {
			finish( true );
		}
	};
	const columns = ( id ) => {
		const field = all.find( ( f ) => f.id === id );
		const el = field && elementOf( stage.current, field );
		return el ? el.parentElement.getBoundingClientRect() : null;
	};
	const bottom = Object.values( boxes ).reduce( ( y, b ) => Math.max( y, b.y + b.h ), 40 );
	let word = null;
	if ( editing ) {
		const [ owner ] = editing.split( '|' );
		if ( owner === 'form' || all.some( ( f ) => f.id === owner ) ) {
			word = marks.current.get( editing ) || ( kept.current.id === editing && kept.current.word ) || { card: owner };
		}
		kept.current = { id: editing, word };
	}

	return (
		<div className={ cx( 'lbf-a-canvas', drag.ghost && 'is-dragging' ) } ref={ innerRef } tabIndex={ -1 } role="region" aria-label={ __( 'Your form', 'liberonda-forms' ) } onPointerDown={ ( e ) => ( e.target === e.currentTarget || e.target === sheet.current ) && actions.select( null ) }>
			{ failed && <Notice tone="warn" action={ <Button small onClick={ retry }>{ __( 'Try again', 'liberonda-forms' ) }</Button> }>{ __( 'The drawing is not up to date: the site did not answer. Your changes are kept.', 'liberonda-forms' ) }</Notice> }
			<div className={ `lbf-a-canvas__sheet lbf-a-canvas__sheet--${ device }` } style={ { '--lbf-a-zoom': zoom, ...( zoom < 1 ? { '--lbf-a-air': '26px' } : {} ) } } ref={ sheet }>
				<Stage html={ fields.length && drawn ? drawn.html : '' } innerRef={ stage } onDraw={ onDraw } pages={ manyPages } />
				{ ! fields.length && (
					<div className={ cx( 'lbf-a-canvas__empty', drag.target !== null && 'is-target' ) }>
						<h2>{ __( 'Your form is empty', 'liberonda-forms' ) }</h2>
						<p>{ __( 'Pick a field from the list, or drag it here.', 'liberonda-forms' ) }</p>
						<Button kind="primary" icon="plus" onClick={ () => onAdd( 'text' ) }>{ __( 'Add a text field', 'liberonda-forms' ) }</Button>
					</div>
				) }
				<ul className="lbf-a-canvas__grid" aria-label={ __( 'Fields in order', 'liberonda-forms' ) }>
					{ fields.flatMap( ( x, n ) => [ { f: x, i: n, list: fields }, ...inside( x ).map( ( y, m ) => ( { f: y, i: m, list: x.fields, owner: x } ) ) ] ).map( ( { f, i, list, owner } ) => (
						<Card
							key={ f.id }
							field={ f }
							index={ i }
							fields={ list }
							known={ scope( fields, f ) }
							owner={ owner }
							box={ boxes[ f.id ] || { x: 40, y: bottom, w: 300, h: 40 } }
							on={ f.id === selected }
							grouped={ group.length > 1 && group.includes( f.id ) }
							alone={ group.length < 2 }
							editing={ !! editing && editing.startsWith( f.id + '|' ) }
							drag={ drag }
							actions={ actions }
							columns={ columns }
							onOpen={ onOpen }
							onEdit={ editAt }
							onLabel={ editLabel }
							overWord={ overWord }
							onPlus={ ( anchor ) => setAdding( f.type === 'repeater' ? { anchor, at: 0, into: f.id } : { anchor, at: i + 1, into: owner && owner.id, after: f } ) }
						/>
					) ) }
				</ul>
				{ fields.length > 0 && buttons.map( ( b ) => (
					<button key={ b.key } type="button" className="lbf-a-canvas__button" data-lbf-a-button={ b.key } style={ { left: b.x, top: b.y, width: b.w, height: b.h } } aria-label={ sprintf( __( 'Change the text of the button “%s”', 'liberonda-forms' ), doc.settings[ b.key ] || { submit: __( 'Send', 'liberonda-forms' ), next: __( 'Next', 'liberonda-forms' ), back: __( 'Back', 'liberonda-forms' ) }[ b.key ] ) } onClick={ () => setEditing( 'form|' + b.key ) } />
				) ) }
				{ word && <Inline key={ editing } zoom={ zoom } id={ editing } mark={ word } rect={ () => ( word.card ? cardRect( word.card ) : markRect( word ) ) } sheet={ sheet } doc={ doc } onWrite={ actions.write } onDone={ finish } onTab={ nextWord } /> }
			</div>
			{ fields.length > 0 && (
				<button type="button" className="lbf-a-canvas__more" onClick={ ( e ) => setAdding( { anchor: e.currentTarget, at: fields.length } ) }>
					<Icon name="plus" size={ 18 } />{ __( 'Add a field at the end', 'liberonda-forms' ) }<kbd aria-hidden="true">/</kbd>
				</button>
			) }
			{ adding && <QuickAdd anchor={ adding.anchor } label={ adding.after ? sprintf( __( 'Add a field after “%s”', 'liberonda-forms' ), fieldLabel( adding.after ) ) : adding.into ? sprintf( __( 'Add a field inside “%s”', 'liberonda-forms' ), fieldLabel( fields.find( ( f ) => f.id === adding.into ) ) ) : __( 'Add a field at the end', 'liberonda-forms' ) } repeats={ !! adding.into } onClose={ () => setAdding( null ) } onPick={ ( type ) => {
				setAdding( null );
				onAdd( type, adding.at, null, adding.into );
			} } /> }
		</div>
	);
}
