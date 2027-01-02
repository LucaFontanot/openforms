// One field on the canvas: where to pick it, move it, size it and add another one after it.
import { h, useState, __, sprintf } from '../wp';
import { Button, Icon, cx } from '../ui';
import { fieldType, fieldLabel, isUnknown } from './model';
import { sentence, ACTIONS } from './rules';
import { breaks, nearestWidth } from './rows';
import { isGroup } from './inside';

export const WIDTH_NAMES = () => ( {
	full: __( 'Full', 'liberonda-forms' ),
	'five-sixths': '5/6',
	'three-quarters': '3/4',
	'two-thirds': '2/3',
	half: '1/2',
	third: '1/3',
	quarter: '1/4',
	sixth: '1/6',
} );

// The edge that makes a field wider or narrower, in twelfths of the row.
function Edge( { field, columns, onWidth } ) {
	const [ width, setWidth ] = useState( null );
	const start = ( e ) => {
		if ( e.button !== 0 ) {
			return;
		}
		e.preventDefault();
		e.stopPropagation();
		const row = columns( field.id );
		const card = e.currentTarget.closest( '.lbf-a-card' ).getBoundingClientRect();
		const rtl = document.documentElement.dir === 'rtl';
		const el = e.currentTarget;
		el.setPointerCapture( e.pointerId );
		let now = field.width || 'full';
		const move = ( ev ) => {
			const wide = rtl ? card.right - ev.clientX : ev.clientX - card.left;
			const next = nearestWidth( ( wide / row.width ) * 12 );
			setWidth( next );
			if ( next !== now ) {
				now = next;
				onWidth( next );
			}
		};
		const end = () => {
			el.removeEventListener( 'pointermove', move );
			el.removeEventListener( 'pointerup', end );
			el.removeEventListener( 'pointercancel', end );
			setWidth( null );
		};
		if ( row ) {
			el.addEventListener( 'pointermove', move );
			el.addEventListener( 'pointerup', end );
			el.addEventListener( 'pointercancel', end );
		}
	};
	return (
		<span className="lbf-a-card__edge" aria-hidden="true" title={ __( 'Drag to change the width', 'liberonda-forms' ) } onPointerDown={ start }>
			{ width && <b dir="ltr">{ WIDTH_NAMES()[ width ] }</b> }
		</span>
	);
}

// fields: the list it stands in. known: what its rules can look at. owner: its repeating group.
export function Card( { field: f, index: i, fields, known, owner, box, on, grouped, alone, editing, drag, actions, columns, onOpen, onEdit, onLabel, overWord, onPlus } ) {
	const t = fieldType( f.type );
	const isPage = f.type === 'page';
	const structure = breaks( f );
	const many = isGroup( f );
	const rules = ( f.logic || [] ).map( ( r ) => `${ ( ACTIONS().find( ( a ) => a.value === r.action ) || {} ).short } ${ sentence( r.when, known ) }` );
	const pages = fields.slice( 0, i + 1 ).filter( ( x ) => x.type === 'page' ).length;
	const drop = drag.target && drag.target.id === f.id ? drag.target.edge : '';
	const name = f.type === 'privacy' || f.type === 'terms' ? t.name : structure && ! f.label ? ( isPage ? __( 'New page', 'liberonda-forms' ) : t.name ) : fieldLabel( f );
	return (
		<li
			data-lbf-a-index={ i }
			data-lbf-a-id={ f.id }
			data-lbf-a-group={ owner ? owner.id : undefined }
			data-lbf-a-whole={ many ? box.all || box.h : undefined }
			style={ { left: box.x, top: box.y, width: box.w, height: box.h, ...( many ? { '--whole': ( box.all || box.h ) + 'px' } : {} ) } }
			className={ cx( 'lbf-a-card', structure && 'lbf-a-card--break', many && 'lbf-a-card--group', on && 'is-on', grouped && 'is-grouped', editing && 'is-editing', box.y < 44 && 'is-first', drag.ghost && drag.ghost.source.id === f.id && 'is-dragging', drop && `is-drop-${ drop }` ) }
		>
			<button
				type="button"
				className="lbf-a-card__pick"
				aria-pressed={ on || grouped }
				onPointerDown={ ( e ) => e.pointerType === 'mouse' && drag.start( e, { id: f.id } ) }
				onPointerMove={ ( e ) => {
					e.currentTarget.style.cursor = on && overWord( f, e ) ? 'text' : '';
				} }
				onClick={ ( e ) => {
					if ( ! drag.clicked() ) {
						return;
					}
					if ( e.shiftKey || e.ctrlKey || e.metaKey ) {
						actions.toggle( f.id );
					} else if ( ! ( on && alone && e.detail && onEdit( f, e ) ) ) {
						actions.select( f.id );
					}
				} }
				onDoubleClick={ ( e ) => onEdit( f, e ) || onLabel( f ) }
				onKeyDown={ ( e ) => {
					const step = { ArrowUp: -1, ArrowDown: 1 }[ e.key ];
					if ( step && e.altKey ) {
						e.preventDefault();
						actions.select( f.id );
						actions.move( f.id, step );
					} else if ( e.key === '/' && ! e.ctrlKey && ! e.metaKey ) {
						e.preventDefault();
						onPlus( e.currentTarget );
					} else if ( e.key === 'F2' ) {
						e.preventDefault();
						actions.select( f.id );
						onLabel( f );
					} else if ( e.key === 'Delete' || e.key === 'Backspace' ) {
						e.preventDefault();
						actions.remove( f.id );
					}
				} }
			>
				<span className="lbf-a-card__label">
					<Icon name={ t.icon } size={ 14 } />
					<span>{ isPage && <b>{ sprintf( __( 'Page break: page %d starts here', 'liberonda-forms' ), pages ) } </b> }{ name }</span>
					{ owner && <span className="screen-reader-text"> { sprintf( __( 'in “%s”', 'liberonda-forms' ), fieldLabel( owner ) ) }</span> }
					{ f.required && <span className="screen-reader-text"> { __( 'Required', 'liberonda-forms' ) }</span> }
				</span>
				{ rules.length > 0 && <span className="lbf-a-card__flag" title={ rules.join( '. ' ) }><Icon name="logic" size={ 14 } /><span className="screen-reader-text">{ rules.join( '. ' ) }</span></span> }
				{ isUnknown( f ) && <span className="screen-reader-text">{ __( 'This field needs a plugin that is not active. Visitors do not see it; it is kept as it is.', 'liberonda-forms' ) }</span> }
			</button>
			<button type="button" className="lbf-a-card__grip" tabIndex={ -1 } aria-hidden="true" onPointerDown={ ( e ) => drag.start( e, { id: f.id } ) }>
				<Icon name="drag" size={ 16 } />
			</button>
			{ ! structure && f.type !== 'hidden' && ! isUnknown( f ) && <Edge field={ f } columns={ columns } onWidth={ ( width ) => actions.width( f.id, width ) } /> }
			<button type="button" className="lbf-a-card__plus" tabIndex={ on ? 0 : -1 } aria-label={ sprintf( many ? __( 'Add a field inside “%s”', 'liberonda-forms' ) : __( 'Add a field after “%s”', 'liberonda-forms' ), name ) } title={ __( 'Add a field here (/)', 'liberonda-forms' ) } onClick={ ( e ) => onPlus( e.currentTarget ) }><Icon name="plus" size={ 14 } /></button>
			{ on && alone && ! editing && (
				<div className="lbf-a-card__tools" role="group" aria-label={ sprintf( __( 'Actions for %s', 'liberonda-forms' ), fieldLabel( f ) ) }>
					<Button small kind="ghost" icon="up" aria-disabled={ i === 0 } onClick={ () => actions.move( f.id, -1 ) } aria-label={ __( 'Move up', 'liberonda-forms' ) } title={ __( 'Move up (Alt + arrow up)', 'liberonda-forms' ) } />
					<Button small kind="ghost" icon="down" aria-disabled={ i === fields.length - 1 } onClick={ () => actions.move( f.id, 1 ) } aria-label={ __( 'Move down', 'liberonda-forms' ) } title={ __( 'Move down (Alt + arrow down)', 'liberonda-forms' ) } />
					<Button small kind="ghost" icon="copy" onClick={ () => actions.duplicate( f.id ) } aria-label={ __( 'Duplicate', 'liberonda-forms' ) } title={ __( 'Duplicate (Ctrl+D)', 'liberonda-forms' ) } />
					<Button small kind="ghost" icon="trash" onClick={ () => actions.remove( f.id ) } aria-label={ __( 'Remove', 'liberonda-forms' ) } title={ __( 'Remove (Delete)', 'liberonda-forms' ) } />
					<Button small kind="ghost" icon="settings" className="lbf-a-card__edit" onClick={ onOpen }>{ __( 'Settings', 'liberonda-forms' ) }</Button>
				</div>
			) }
		</li>
	);
}
