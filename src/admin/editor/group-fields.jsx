// The fields of a repeating group, as a short list: open, order, take away, add.
import { h, useRef, useState, __, sprintf } from '../wp';
import { Button, Icon, Select } from '../ui';
import { Grip, useSort } from './option-rows';
import { QuickAdd } from './quick-add';
import { fieldLabel, fieldType } from './model';
import { allowed, inside, MOST_INSIDE } from './inside';

export function GroupFields( { doc, field, actions } ) {
	const fields = inside( field );
	const list = useRef();
	const [ anchor, setAnchor ] = useState( null );
	const move = ( from, to ) => {
		actions.move( fields[ from ].id, to - from );
		window.requestAnimationFrame( () => {
			const grips = list.current ? list.current.querySelectorAll( '.of-grip' ) : [];
			grips[ to ] && grips[ to ].focus();
		} );
	};
	const sort = useSort( list, move );
	const others = doc.fields.filter( ( f ) => allowed( f.type ) );
	const full = fields.length >= MOST_INSIDE;
	return (
		<div className="of-groupfields">
			{ ! fields.length && <p className="of-muted">{ __( 'Add the fields that people fill in each time, such as a name and an age.', 'openforms' ) }</p> }
			<ul ref={ list } aria-label={ __( 'Fields of each one', 'openforms' ) }>
				{ fields.map( ( f, i ) => (
					<li key={ f.id } className={ sort.mark( i ) || undefined }>
						<Grip index={ i } total={ fields.length } name={ sprintf( __( 'Move %s', 'openforms' ), fieldLabel( f ) ) } sort={ sort } onMove={ move } />
						<button type="button" className="of-groupfields__open" onClick={ () => actions.select( f.id ) }>
							<Icon name={ fieldType( f.type ).icon } size={ 16 } />
							<span>{ fieldLabel( f ) }</span>
							<span className="screen-reader-text">{ __( '(open its settings)', 'openforms' ) }</span>
						</button>
						<Button small kind="ghost" icon="trash" onClick={ () => actions.remove( f.id ) } aria-label={ sprintf( __( 'Remove %s', 'openforms' ), fieldLabel( f ) ) } title={ __( 'Remove', 'openforms' ) } />
					</li>
				) ) }
			</ul>
			<Button small icon="plus" disabled={ full } onClick={ ( e ) => setAnchor( e.currentTarget ) }>{ __( 'Add a field', 'openforms' ) }</Button>
			{ others.length > 0 && ! full && <Select label={ __( 'Or bring in one that is in the form', 'openforms' ) } value="" onChange={ ( id ) => id && actions.transfer( id, field.id ) } options={ [ { value: '', label: __( 'Choose a field…', 'openforms' ) }, ...others.map( ( f ) => ( { value: f.id, label: fieldLabel( f ) } ) ) ] } /> }
			{ anchor && <QuickAdd anchor={ anchor } repeats label={ sprintf( __( 'Add a field inside “%s”', 'openforms' ), fieldLabel( field ) ) } onClose={ () => setAnchor( null ) } onPick={ ( type ) => {
				setAnchor( null );
				actions.add( type, undefined, null, field.id );
			} } /> }
		</div>
	);
}
