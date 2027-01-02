import { h, useState, useRef, useEffect, __, _n, sprintf, speak } from '../wp';
import { Choice, Confirm, toast } from '../ui';
import { usesOf, copyOf, movedTexts } from './rename';
import { newField, moveItem, uniqueKey, uid, fieldLabel, fieldType } from './model';
import { Palette } from './palette';
import { Canvas, DEVICES } from './canvas';
import { Inspector } from './inspector';
import { Several } from './several';
import { useDrag } from './drag';
import { beside } from './rows';
import { countUse } from './catalogue';
import { relabel } from './options-edit';
import { flat, inside, groupOf, listOf, withList, mapFields, editField, without, allowed, MOST_INSIDE } from './inside';

export function Build( { doc, change, selected, setSelected, setTab, formId, published, issues = [] } ) {
	const [ pane, setPane ] = useState( 'canvas' );
	const [ device, setDevice ] = useState( 'desktop' );
	const canvas = useRef();
	const [ doomed, setDoomed ] = useState( null );
	// Fields picked together with the selected one.
	const [ also, setAlso ] = useState( [] );
	const fields = doc.fields;
	const all = flat( fields );
	const find = ( id ) => all.find( ( f ) => f.id === id );
	const group = [ ...new Set( [ ...( selected ? [ selected ] : [] ), ...also ] ) ].filter( find );
	const set = ( next, tag ) => change( { ...doc, fields: next }, tag );
	const focusCard = ( id ) => window.requestAnimationFrame( () => {
		const card = canvas.current && canvas.current.querySelector( `[data-lbf-a-id="${ id }"]` );
		if ( card ) {
			card.scrollIntoView( { block: 'nearest' } );
			// On a busy computer the frame comes late: who types over a word already keeps the keyboard.
			if ( ! document.activeElement || ! document.activeElement.closest( '.lbf-a-inline' ) ) {
				card.querySelector( '.lbf-a-card__pick' ).focus( { preventScroll: true } );
			}
		}
	} );

	const announce = ( field, at, total ) => speak( sprintf( __( '%1$s is now in position %2$d of %3$d', 'liberonda-forms' ), fieldLabel( field ), at + 1, total ) );

	// into: the id of a repeating group. Without a place, it goes after the selected field.
	const insert = ( type, at, side, into ) => {
		const field = newField( fields, type );
		const group = into ? find( into ) : at === undefined ? groupOf( fields, selected ) : null;
		const fits = group && allowed( type ) && group.fields.length < MOST_INSIDE;
		const list = fits ? group.fields : fields;
		const near = list.findIndex( ( f ) => f.id === ( group && ! fits ? group.id : selected ) );
		let next = list.slice();
		if ( side && ( fits || ! group ) ) {
			next = beside( list, field, side.id, side.side );
		} else {
			next.splice( at !== undefined && ( fits || ! group ) ? at : near < 0 ? list.length : near + 1, 0, field );
		}
		set( withList( fields, fits ? group.id : null, next ) );
		countUse( type );
		setAlso( [] );
		setSelected( field.id );
		setPane( 'canvas' );
		speak( sprintf( __( '%1$s added in position %2$d of %3$d', 'liberonda-forms' ), fieldLabel( field ), next.indexOf( next.find( ( f ) => f.id === field.id ) ) + 1, next.length ) );
		focusCard( field.id );
	};

	const place = ( id, to ) => {
		const list = listOf( fields, id );
		const from = list.findIndex( ( f ) => f.id === id );
		if ( to < 0 || to >= list.length || from === to ) {
			return;
		}
		set( withList( fields, ( groupOf( fields, id ) || {} ).id, moveItem( list, from, to ) ) );
		announce( list[ from ], to, list.length );
	};
	const move = ( id, step ) => place( id, listOf( fields, id ).findIndex( ( f ) => f.id === id ) + step );

	// Into a repeating group, out of it, or from one to another: groupId is empty for the form.
	const transfer = ( id, groupId, at, side ) => {
		const field = find( id );
		const from = groupOf( fields, id );
		const to = groupId ? find( groupId ) : null;
		if ( to && ( ! allowed( field.type ) || to.fields.length >= MOST_INSIDE ) ) {
			return;
		}
		const rest = without( fields, [ id ] );
		const list = to ? rest.find( ( f ) => f.id === groupId ).fields : rest;
		let next = list.slice();
		if ( side ) {
			next = beside( list, field, side.id, side.side );
		} else {
			next.splice( at === undefined ? list.length : at, 0, field );
		}
		change( movedTexts( { ...doc, fields: withList( rest, groupId, next ) }, field.key, from && from.key, to && to.key ) );
		speak( to ? sprintf( __( '%1$s is now in “%2$s”', 'liberonda-forms' ), fieldLabel( field ), fieldLabel( to ) ) : sprintf( __( '%1$s is no longer in “%2$s”', 'liberonda-forms' ), fieldLabel( field ), fieldLabel( from ) ) );
	};

	const copies = ( ids ) => {
		const made = [];
		const taken = fields.slice();
		const newId = () => {
			let id = uid( 'f' );
			while ( flat( taken ).some( ( x ) => x.id === id ) ) {
				id = uid( 'f' );
			}
			taken.push( { id, key: '' } );
			return id;
		};
		const newKey = ( wanted ) => {
			const key = uniqueKey( taken, wanted );
			taken.push( { id: '', key } );
			return key;
		};
		// A group takes its fields with it.
		const twice = ( list ) => list.flatMap( ( f ) => {
			if ( ! ids.includes( f.id ) ) {
				return [ inside( f ).some( ( x ) => ids.includes( x.id ) ) ? { ...f, fields: twice( f.fields ) } : f ];
			}
			made.push( copyOf( f, newId, newKey ) );
			return [ f, made[ made.length - 1 ] ];
		} );
		set( twice( fields ) );
		setAlso( made.length > 1 ? made.map( ( f ) => f.id ) : [] );
		setSelected( made[ 0 ].id );
		speak( made.length > 1 ? sprintf( _n( '%d field duplicated', '%d fields duplicated', made.length, 'liberonda-forms' ), made.length ) : sprintf( __( '%s duplicated', 'liberonda-forms' ), fieldLabel( made[ 0 ] ) ) );
		focusCard( made[ 0 ].id );
	};

	const ask = ( ids ) => {
		const gone = flat( all.filter( ( f ) => ids.includes( f.id ) ) );
		const rest = { ...doc, fields: without( fields, ids ) };
		const uses = [ ...new Set( gone.flatMap( ( f ) => usesOf( { ...rest, fields: [ ...rest.fields, { ...f, fields: undefined } ] }, f, ( groupOf( fields, f.id ) || {} ).key ) ) ) ];
		if ( uses.length ) {
			setDoomed( { ids, uses } );
		} else {
			discard( ids );
		}
	};

	// Focus goes to the field that takes the place of the removed one.
	const discard = ( ids ) => {
		const gone = all.filter( ( f ) => ids.includes( f.id ) ).map( ( f ) => ( { f, i: listOf( fields, f.id ).indexOf( f ), group: ( groupOf( fields, f.id ) || {} ).id } ) ).filter( ( x ) => ! ids.includes( x.group ) );
		const first = all.indexOf( gone[ 0 ].f );
		set( without( fields, ids ) );
		setSelected( null );
		setAlso( [] );
		setDoomed( null );
		const text = gone.length > 1 ? sprintf( _n( '%d field removed', '%d fields removed', gone.length, 'liberonda-forms' ), gone.length ) : sprintf( __( '“%s” removed', 'liberonda-forms' ), fieldLabel( gone[ 0 ].f ) );
		// Only what was removed comes back: what was changed meanwhile stays.
		toast( text, 'ok', { label: __( 'Undo', 'liberonda-forms' ), run: () => change( ( now ) => {
			const next = gone.reduce( ( fieldsNow, { f, i, group: id } ) => {
				if ( flat( fieldsNow ).some( ( x ) => x.id === f.id ) ) {
					return fieldsNow;
				}
				const home = id && fieldsNow.find( ( x ) => x.id === id );
				const list = ( home ? home.fields : fieldsNow ).slice();
				list.splice( Math.min( i, list.length ), 0, { ...f, key: uniqueKey( fieldsNow, f.key ) } );
				return withList( fieldsNow, home && home.id, list );
			}, now.fields );
			return { ...now, fields: next };
		} ) } );
		// After the dialog has given focus back.
		window.requestAnimationFrame( () => window.requestAnimationFrame( () => {
			const cards = canvas.current ? canvas.current.querySelectorAll( '.lbf-a-card__pick' ) : [];
			( cards[ Math.min( first, cards.length - 1 ) ] || canvas.current ).focus();
		} ) );
	};

	const patch = ( ids, edit, tag ) => set( mapFields( fields, ( f ) => ( ids.includes( f.id ) ? { ...f, ...( typeof edit === 'function' ? edit( f ) : edit ) } : f ) ), tag );
	const select = ( id ) => {
		setAlso( [] );
		setSelected( id );
	};
	const actions = {
		select,
		move,
		transfer,
		add: insert,
		toggle: ( id ) => {
			if ( ! selected ) {
				select( id );
			} else if ( group.includes( id ) ) {
				const left = group.filter( ( x ) => x !== id );
				setSelected( left[ 0 ] || null );
				setAlso( left.slice( 1 ) );
			} else {
				setAlso( [ ...group.filter( ( x ) => x !== selected ), id ] );
			}
		},
		duplicate: ( id ) => copies( group.length > 1 && group.includes( id ) ? group : [ id ] ),
		remove: ( id ) => ask( group.length > 1 && group.includes( id ) ? group : [ id ] ),
		width: ( id, width ) => patch( [ id ], { width }, id + 'width' ),
		// Words typed on the form itself.
		write: ( owner, path, text ) => {
			const [ key, sub ] = path.split( '.' );
			change( ( now ) => {
				if ( owner === 'form' ) {
					return { ...now, settings: { ...now.settings, [ path ]: text } };
				}
				if ( key === 'options' ) {
					return relabel( now, owner, Number( sub ), text, published );
				}
				return { ...now, fields: editField( now.fields, owner, ( f ) => {
					if ( ! sub ) {
						return { ...f, [ key ]: text };
					}
					const map = { ...( f[ key ] || {} ), [ sub ]: text };
					if ( ! text || ( key === 'part_labels' && text === ( fieldType( f.type ).parts || {} )[ sub ] ) ) {
						delete map[ sub ];
					}
					return { ...f, [ key ]: map };
				} ) };
			}, owner + path );
		},
	};

	const drag = useDrag( canvas, ( source, target ) => {
		const side = target.side ? { id: target.id, side: target.side } : null;
		if ( source.type ) {
			insert( source.type, target.at, side, target.group );
			return;
		}
		if ( source.id === target.id ) {
			return;
		}
		const home = ( groupOf( fields, source.id ) || {} ).id || '';
		const list = listOf( fields, source.id );
		const from = list.findIndex( ( f ) => f.id === source.id );
		if ( home !== ( target.group || '' ) ) {
			transfer( source.id, target.group, target.at, side );
		} else if ( side ) {
			const next = beside( list, list[ from ], side.id, side.side );
			set( withList( fields, home, next ) );
			announce( list[ from ], next.findIndex( ( f ) => f.id === source.id ), next.length );
		} else {
			place( source.id, target.at > from ? target.at - 1 : target.at );
		}
		select( source.id );
	}, ( id ) => ( find( id ) || {} ).type );

	// Keys for what is picked, unless something is being typed.
	const live = useRef();
	live.current = { group, copies };
	useEffect( () => {
		const onKey = ( e ) => {
			if ( ( e.ctrlKey || e.metaKey ) && e.key.toLowerCase() === 'd' && live.current.group.length && ! e.target.closest( 'input, textarea, dialog' ) ) {
				e.preventDefault();
				live.current.copies( live.current.group );
			}
		};
		window.addEventListener( 'keydown', onKey );
		return () => window.removeEventListener( 'keydown', onKey );
	}, [] );

	const field = find( selected );

	return (
		<div className={ `lbf-a-build lbf-a-build--${ pane }` }>
			<div className="lbf-a-build__switch">
				<Choice label={ __( 'Show', 'liberonda-forms' ) } value={ pane } onChange={ setPane } options={ [
					{ value: 'palette', label: __( 'Add fields', 'liberonda-forms' ) },
					{ value: 'canvas', label: __( 'Form', 'liberonda-forms' ) },
					{ value: 'inspector', label: __( 'Field settings', 'liberonda-forms' ) },
				] } />
			</div>
			<Palette onAdd={ insert } drag={ drag } />
			<div className="lbf-a-build__middle">
				<div className="lbf-a-build__bar">
					<Choice label={ __( 'Screen size', 'liberonda-forms' ) } value={ device } onChange={ setDevice } options={ DEVICES().map( ( d ) => ( { ...d, label: <span className="screen-reader-text">{ d.title }</span> } ) ) } />
				</div>
				<Canvas innerRef={ canvas } doc={ doc } formId={ formId } device={ device } selected={ selected } group={ group } actions={ actions } drag={ drag } onAdd={ insert } onOpen={ () => setPane( 'inspector' ) } />
			</div>
			{ group.length > 1 ? (
				<Several fields={ all.filter( ( f ) => group.includes( f.id ) ) } onChange={ ( edit ) => patch( group, edit ) } onDuplicate={ () => copies( group ) } onRemove={ () => ask( group ) } onBack={ () => setPane( 'canvas' ) } />
			) : (
				<Inspector doc={ doc } change={ change } field={ field } actions={ actions } published={ published } issues={ issues } onRules={ () => setTab( 'logic' ) } onBack={ () => setPane( 'canvas' ) } />
			) }
			{ doomed && (
				<Confirm title={ doomed.ids.length > 1 ? sprintf( _n( 'Remove %d field?', 'Remove %d fields?', doomed.ids.length, 'liberonda-forms' ), doomed.ids.length ) : sprintf( __( 'Remove “%s”?', 'liberonda-forms' ), fieldLabel( find( doomed.ids[ 0 ] ) ) ) } action={ __( 'Remove anyway', 'liberonda-forms' ) } onConfirm={ () => discard( doomed.ids ) } onClose={ () => setDoomed( null ) }>
					<p>{ __( 'Other parts of the form use its answer and will stop working:', 'liberonda-forms' ) }</p>
					<ul className="lbf-a-reasons">{ doomed.uses.map( ( u ) => <li key={ u }>{ u }</li> ) }</ul>
				</Confirm>
			) }
			{ drag.ghost && (
				<div className="lbf-a-ghost" style={ { left: drag.ghost.x, top: drag.ghost.y } } aria-hidden="true">
					{ drag.ghost.source.type ? fieldType( drag.ghost.source.type ).name : fieldLabel( find( drag.ghost.source.id ) ) }
				</div>
			) }
		</div>
	);
}
