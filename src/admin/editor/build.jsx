import { h, useState, useRef, __, sprintf, speak } from '../wp';
import { Choice, Confirm } from '../ui';
import { usesOf } from './rename';
import { newField, moveItem, uniqueKey, uid, fieldLabel, fieldType } from './model';
import { Palette } from './palette';
import { Canvas } from './canvas';
import { Inspector } from './inspector';
import { useDrag } from './drag';

export function Build( { doc, change, selected, setSelected, setTab, published, issues = [] } ) {
	const [ pane, setPane ] = useState( 'canvas' );
	const canvas = useRef();
	const [ doomed, setDoomed ] = useState( null );
	const fields = doc.fields;
	const set = ( next, tag ) => change( { ...doc, fields: next }, tag );

	const announce = ( field, at, total ) => speak( sprintf( __( '%1$s is now in position %2$d of %3$d', 'openforms' ), fieldLabel( field ), at + 1, total ) );

	const insert = ( type, at ) => {
		const field = newField( fields, type );
		const index = at === undefined ? ( selected && fields.some( ( f ) => f.id === selected ) ? fields.findIndex( ( f ) => f.id === selected ) + 1 : fields.length ) : at;
		const next = fields.slice();
		next.splice( index, 0, field );
		set( next );
		setSelected( field.id );
		setPane( 'canvas' );
		speak( sprintf( __( '%1$s added in position %2$d of %3$d', 'openforms' ), field.label, index + 1, next.length ) );
		window.requestAnimationFrame( () => {
			const card = canvas.current && canvas.current.querySelector( `[data-of-id="${ field.id }"]` );
			if ( card ) {
				card.scrollIntoView( { block: 'nearest' } );
				card.querySelector( '.of-card__pick' ).focus( { preventScroll: true } );
			}
		} );
	};

	const move = ( from, to ) => {
		if ( to < 0 || to >= fields.length || from === to ) {
			return;
		}
		set( moveItem( fields, from, to ) );
		announce( fields[ from ], to, fields.length );
	};

	const actions = {
		select: ( id ) => setSelected( id ),
		move,
		duplicate: ( i ) => {
			let id = uid( 'f' );
			while ( fields.some( ( f ) => f.id === id ) ) {
				id = uid( 'f' );
			}
			const copy = { ...JSON.parse( JSON.stringify( fields[ i ] ) ), id, key: uniqueKey( fields, fields[ i ].key ) };
			const next = fields.slice();
			next.splice( i + 1, 0, copy );
			set( next );
			setSelected( id );
			speak( sprintf( __( '%s duplicated', 'openforms' ), fieldLabel( copy ) ) );
			window.requestAnimationFrame( () => {
				const pick = canvas.current && canvas.current.querySelector( `[data-of-id="${ id }"] .of-card__pick` );
				pick && pick.focus();
			} );
		},
		remove: ( i ) => {
			const uses = usesOf( doc, fields[ i ] );
			if ( uses.length ) {
				setDoomed( { index: i, uses } );
			} else {
				discard( i );
			}
		},
	};

	// Focus goes to the field that takes the place of the removed one.
	const discard = ( i ) => {
		const gone = fields[ i ];
		set( fields.filter( ( f ) => f !== gone ) );
		setSelected( null );
		setDoomed( null );
		speak( sprintf( __( '%s removed. Use Undo to bring it back.', 'openforms' ), fieldLabel( gone ) ) );
		// After the dialog has given focus back.
		window.requestAnimationFrame( () => window.requestAnimationFrame( () => {
			const cards = canvas.current ? canvas.current.querySelectorAll( '.of-card__pick' ) : [];
			( cards[ Math.min( i, cards.length - 1 ) ] || canvas.current ).focus();
		} ) );
	};

	const drag = useDrag( canvas, ( source, at ) => {
		if ( source.type ) {
			insert( source.type, at );
			return;
		}
		const from = fields.findIndex( ( f ) => f.id === source.id );
		move( from, at > from ? at - 1 : at );
		setSelected( source.id );
	} );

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
			<Canvas innerRef={ canvas } doc={ doc } selected={ selected } actions={ actions } drag={ drag } onAdd={ insert } onOpen={ () => setPane( 'inspector' ) } />
			<Inspector doc={ doc } change={ change } field={ field } published={ published } issues={ issues } onRules={ () => setTab( 'logic' ) } onBack={ () => setPane( 'canvas' ) } />
			{ doomed && (
				<Confirm title={ sprintf( __( 'Remove “%s”?', 'openforms' ), fieldLabel( fields[ doomed.index ] ) ) } action={ __( 'Remove anyway', 'openforms' ) } onConfirm={ () => discard( doomed.index ) } onClose={ () => setDoomed( null ) }>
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
