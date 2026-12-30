import { h, useState, useRef, useEffect, __, _n, sprintf, speak } from '../wp';
import { Choice, Confirm, toast } from '../ui';
import { usesOf } from './rename';
import { newField, moveItem, uniqueKey, uid, fieldLabel, fieldType } from './model';
import { Palette } from './palette';
import { Canvas, DEVICES } from './canvas';
import { Inspector } from './inspector';
import { Several } from './several';
import { useDrag } from './drag';
import { beside } from './rows';
import { countUse } from './catalogue';
import { relabel } from './options-edit';

export function Build( { doc, change, selected, setSelected, setTab, formId, published, issues = [] } ) {
	const [ pane, setPane ] = useState( 'canvas' );
	const [ device, setDevice ] = useState( 'desktop' );
	const canvas = useRef();
	const [ doomed, setDoomed ] = useState( null );
	// Fields picked together with the selected one.
	const [ also, setAlso ] = useState( [] );
	const fields = doc.fields;
	const group = [ ...new Set( [ ...( selected ? [ selected ] : [] ), ...also ] ) ].filter( ( id ) => fields.some( ( f ) => f.id === id ) );
	const set = ( next, tag ) => change( { ...doc, fields: next }, tag );
	const focusCard = ( id ) => window.requestAnimationFrame( () => {
		const card = canvas.current && canvas.current.querySelector( `[data-of-id="${ id }"]` );
		if ( card ) {
			card.scrollIntoView( { block: 'nearest' } );
			card.querySelector( '.of-card__pick' ).focus( { preventScroll: true } );
		}
	} );

	const announce = ( field, at, total ) => speak( sprintf( __( '%1$s is now in position %2$d of %3$d', 'openforms' ), fieldLabel( field ), at + 1, total ) );

	const insert = ( type, at, side ) => {
		const field = newField( fields, type );
		const index = at === undefined ? ( selected && fields.some( ( f ) => f.id === selected ) ? fields.findIndex( ( f ) => f.id === selected ) + 1 : fields.length ) : at;
		let next = fields.slice();
		if ( side ) {
			next = beside( fields, field, side.id, side.side );
		} else {
			next.splice( index, 0, field );
		}
		set( next );
		countUse( type );
		setAlso( [] );
		setSelected( field.id );
		setPane( 'canvas' );
		speak( sprintf( __( '%1$s added in position %2$d of %3$d', 'openforms' ), fieldLabel( field ), next.indexOf( next.find( ( f ) => f.id === field.id ) ) + 1, next.length ) );
		focusCard( field.id );
	};

	const move = ( from, to ) => {
		if ( to < 0 || to >= fields.length || from === to ) {
			return;
		}
		set( moveItem( fields, from, to ) );
		announce( fields[ from ], to, fields.length );
	};

	const copies = ( ids ) => {
		const next = [];
		const made = [];
		fields.forEach( ( f ) => {
			next.push( f );
			if ( ids.includes( f.id ) ) {
				let id = uid( 'f' );
				while ( fields.some( ( x ) => x.id === id ) ) {
					id = uid( 'f' );
				}
				const copy = { ...JSON.parse( JSON.stringify( f ) ), id, key: uniqueKey( [ ...fields, ...made ], f.key ) };
				made.push( copy );
				next.push( copy );
			}
		} );
		set( next );
		setAlso( made.length > 1 ? made.map( ( f ) => f.id ) : [] );
		setSelected( made[ 0 ].id );
		speak( made.length > 1 ? sprintf( _n( '%d field duplicated', '%d fields duplicated', made.length, 'openforms' ), made.length ) : sprintf( __( '%s duplicated', 'openforms' ), fieldLabel( made[ 0 ] ) ) );
		focusCard( made[ 0 ].id );
	};

	const ask = ( ids ) => {
		const gone = fields.filter( ( f ) => ids.includes( f.id ) );
		const rest = { ...doc, fields: fields.filter( ( f ) => ! ids.includes( f.id ) ) };
		const uses = [ ...new Set( gone.flatMap( ( f ) => usesOf( { ...rest, fields: [ ...rest.fields, f ] }, f ) ) ) ];
		if ( uses.length ) {
			setDoomed( { ids, uses } );
		} else {
			discard( ids );
		}
	};

	// Focus goes to the field that takes the place of the removed one.
	const discard = ( ids ) => {
		const gone = fields.map( ( f, i ) => ( { f, i } ) ).filter( ( x ) => ids.includes( x.f.id ) );
		const first = gone[ 0 ].i;
		set( fields.filter( ( f ) => ! ids.includes( f.id ) ) );
		setSelected( null );
		setAlso( [] );
		setDoomed( null );
		const text = gone.length > 1 ? sprintf( _n( '%d field removed', '%d fields removed', gone.length, 'openforms' ), gone.length ) : sprintf( __( '“%s” removed', 'openforms' ), fieldLabel( gone[ 0 ].f ) );
		// Only what was removed comes back: what was changed meanwhile stays.
		toast( text, 'ok', { label: __( 'Undo', 'openforms' ), run: () => change( ( now ) => {
			const next = now.fields.slice();
			gone.forEach( ( { f, i } ) => ! next.some( ( x ) => x.id === f.id ) && next.splice( Math.min( i, next.length ), 0, { ...f, key: uniqueKey( next, f.key ) } ) );
			return { ...now, fields: next };
		} ) } );
		// After the dialog has given focus back.
		window.requestAnimationFrame( () => window.requestAnimationFrame( () => {
			const cards = canvas.current ? canvas.current.querySelectorAll( '.of-card__pick' ) : [];
			( cards[ Math.min( first, cards.length - 1 ) ] || canvas.current ).focus();
		} ) );
	};

	const patch = ( ids, edit, tag ) => set( fields.map( ( f ) => ( ids.includes( f.id ) ? { ...f, ...( typeof edit === 'function' ? edit( f ) : edit ) } : f ) ), tag );
	const select = ( id ) => {
		setAlso( [] );
		setSelected( id );
	};
	const actions = {
		select,
		move,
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
		duplicate: ( i ) => copies( group.length > 1 && group.includes( fields[ i ].id ) ? group : [ fields[ i ].id ] ),
		remove: ( i ) => ask( group.length > 1 && group.includes( fields[ i ].id ) ? group : [ fields[ i ].id ] ),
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
				return { ...now, fields: now.fields.map( ( f ) => {
					if ( f.id !== owner ) {
						return f;
					}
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
			insert( source.type, target.at, side );
			return;
		}
		if ( source.id === target.id ) {
			return;
		}
		const from = fields.findIndex( ( f ) => f.id === source.id );
		if ( side ) {
			const next = beside( fields, fields[ from ], side.id, side.side );
			set( next );
			announce( fields[ from ], next.findIndex( ( f ) => f.id === source.id ), next.length );
		} else {
			move( from, target.at > from ? target.at - 1 : target.at );
		}
		select( source.id );
	}, ( id ) => ( fields.find( ( f ) => f.id === id ) || {} ).type );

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

	const field = fields.find( ( f ) => f.id === selected );

	return (
		<div className={ `of-build of-build--${ pane }` }>
			<div className="of-build__switch">
				<Choice label={ __( 'Show', 'openforms' ) } value={ pane } onChange={ setPane } options={ [
					{ value: 'palette', label: __( 'Add fields', 'openforms' ) },
					{ value: 'canvas', label: __( 'Form', 'openforms' ) },
					{ value: 'inspector', label: __( 'Field settings', 'openforms' ) },
				] } />
			</div>
			<Palette onAdd={ insert } drag={ drag } />
			<div className="of-build__middle">
				<div className="of-build__bar">
					<Choice label={ __( 'Screen size', 'openforms' ) } value={ device } onChange={ setDevice } options={ DEVICES().map( ( d ) => ( { ...d, label: <span className="screen-reader-text">{ d.title }</span> } ) ) } />
				</div>
				<Canvas innerRef={ canvas } doc={ doc } formId={ formId } device={ device } selected={ selected } group={ group } actions={ actions } drag={ drag } onAdd={ insert } onOpen={ () => setPane( 'inspector' ) } />
			</div>
			{ group.length > 1 ? (
				<Several fields={ fields.filter( ( f ) => group.includes( f.id ) ) } onChange={ ( edit ) => patch( group, edit ) } onDuplicate={ () => copies( group ) } onRemove={ () => ask( group ) } onBack={ () => setPane( 'canvas' ) } />
			) : (
				<Inspector doc={ doc } change={ change } field={ field } published={ published } issues={ issues } onRules={ () => setTab( 'logic' ) } onBack={ () => setPane( 'canvas' ) } />
			) }
			{ doomed && (
				<Confirm title={ doomed.ids.length > 1 ? sprintf( _n( 'Remove %d field?', 'Remove %d fields?', doomed.ids.length, 'openforms' ), doomed.ids.length ) : sprintf( __( 'Remove “%s”?', 'openforms' ), fieldLabel( fields.find( ( f ) => f.id === doomed.ids[ 0 ] ) ) ) } action={ __( 'Remove anyway', 'openforms' ) } onConfirm={ () => discard( doomed.ids ) } onClose={ () => setDoomed( null ) }>
					<p>{ __( 'Other parts of the form use its answer and will stop working:', 'openforms' ) }</p>
					<ul className="of-reasons">{ doomed.uses.map( ( u ) => <li key={ u }>{ u }</li> ) }</ul>
				</Confirm>
			) }
			{ drag.ghost && (
				<div className="of-ghost" style={ { left: drag.ghost.x, top: drag.ghost.y } } aria-hidden="true">
					{ drag.ghost.source.type ? fieldType( drag.ghost.source.type ).name : fieldLabel( fields.find( ( f ) => f.id === drag.ghost.source.id ) ) }
				</div>
			) }
		</div>
	);
}
