// The shape every editable list shares: typed when left, moved with the grip or the arrows.
import { h, useState, useEffect, useRef, __, sprintf, speak } from '../wp';
import { Button, Icon, cx } from '../ui';
import { useLeaveWarning } from '../hooks';
import { moveItem } from './model';
import { value, unique } from './options-edit';

// Typed text that reaches the document only when the box is left.
export function Draft( { saved, onCommit, onEnter, check, className, ...rest } ) {
	const [ typed, setTyped ] = useState( saved );
	useEffect( () => setTyped( saved ), [ saved ] );
	const error = typed !== saved && check ? check( typed ) : '';
	useLeaveWarning( typed !== saved );
	// A refused text stays in the box, with the reason beside it.
	const commit = () => {
		if ( error ) {
			speak( error, 'assertive' );
		} else if ( typed !== saved ) {
			onCommit( typed );
		}
	};
	return (
		<span className="lbf-a-draft">
			<input
				className={ cx( 'lbf-a-input', className ) }
				value={ typed }
				aria-invalid={ error ? true : undefined }
				onChange={ ( e ) => setTyped( e.target.value ) }
				onBlur={ commit }
				onKeyDown={ ( e ) => {
					if ( e.key === 'Enter' ) {
						e.preventDefault();
						commit();
						onEnter && onEnter();
					}
				} }
				{ ...rest }
			/>
			{ error && <span className="lbf-a-mailerror" role="alert">{ error }</span> }
		</span>
	);
}

// Reorders the items of a list: onMove( from, to ). Give start() to the grip of each one.
export function useSort( list, onMove ) {
	const [ over, setOver ] = useState( null );
	const start = ( e, from ) => {
		if ( e.button !== 0 ) {
			return;
		}
		e.preventDefault();
		e.currentTarget.focus();
		let at = from;
		const rows = [ ...list.current.children ];
		const move = ( ev ) => {
			at = rows.reduce( ( n, row, i ) => {
				const r = row.getBoundingClientRect();
				return i !== from && ev.clientY > r.top + r.height / 2 ? Math.max( n, i > from ? i : i + 1 ) : n;
			}, 0 );
			setOver( { from, at } );
		};
		const end = ( ev ) => {
			window.removeEventListener( 'pointermove', move );
			window.removeEventListener( 'pointerup', end );
			window.removeEventListener( 'pointercancel', end );
			setOver( null );
			ev.type === 'pointerup' && at !== from && onMove( from, at );
		};
		window.addEventListener( 'pointermove', move );
		window.addEventListener( 'pointerup', end );
		window.addEventListener( 'pointercancel', end );
	};
	const mark = ( i ) => over && cx( over.from === i && 'is-moving', over.at === i && over.at < over.from && 'is-above', over.at === i && over.at > over.from && 'is-below' );
	return { start, mark };
}

export function Grip( { index, total, name, sort, onMove } ) {
	return (
		<button type="button" className="lbf-a-grip" aria-label={ name } title={ __( 'Drag, or use the arrow keys', 'liberonda-forms' ) } onPointerDown={ ( e ) => sort.start( e, index ) } onKeyDown={ ( e ) => {
			const to = index + ( { ArrowUp: -1, ArrowDown: 1 }[ e.key ] || 0 );
			if ( to !== index ) {
				e.preventDefault();
				to >= 0 && to < total && onMove( index, to );
			}
		} }><Icon name="drag" size={ 14 } /></button>
	);
}

// Named rows, such as those of a table of answers.
export function Rows( { label, value: rows, onChange } ) {
	const list = useRef();
	const focus = ( i, what ) => window.requestAnimationFrame( () => {
		const el = list.current && list.current.children[ i ];
		el && el.querySelector( what ).focus();
	} );
	const move = ( from, to ) => {
		onChange( moveItem( rows, from, to ) );
		focus( to, '.lbf-a-grip' );
	};
	const sort = useSort( list, move );
	const add = ( at ) => {
		const n = rows.length + 1;
		const next = rows.slice();
		next.splice( at, 0, { value: unique( rows, 'row_' + n ), label: sprintf( __( 'Row %d', 'liberonda-forms' ), n ) } );
		onChange( next );
		focus( at, 'input' );
	};
	const rename = ( i, text ) => onChange( rows.map( ( r, n ) => ( n === i ? { ...r, label: text, value: /^row_\d+$/.test( r.value ) && value( text ) ? unique( rows, value( text ), i ) : r.value } : r ) ) );
	return (
		<fieldset className="lbf-a-options">
			<legend>{ label }</legend>
			<ul ref={ list }>
				{ rows.map( ( r, i ) => (
					<li key={ r.value } className={ sort.mark( i ) || undefined }>
						<div className="lbf-a-option">
							<Grip index={ i } total={ rows.length } sort={ sort } onMove={ move } name={ sprintf( __( 'Move row %d', 'liberonda-forms' ), i + 1 ) } />
							<Draft saved={ r.label } aria-label={ sprintf( __( 'Row %d', 'liberonda-forms' ), i + 1 ) } onCommit={ ( text ) => rename( i, text ) } onEnter={ () => add( i + 1 ) } />
							<Button small kind="ghost" icon="close" onClick={ () => onChange( rows.filter( ( x, n ) => n !== i ) ) } aria-label={ sprintf( __( 'Remove row %d', 'liberonda-forms' ), i + 1 ) } />
						</div>
					</li>
				) ) }
			</ul>
			<Button small icon="plus" onClick={ () => add( rows.length ) }>{ __( 'Add a row', 'liberonda-forms' ) }</Button>
		</fieldset>
	);
}
