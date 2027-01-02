import { h, useState, useEffect, useRef, __ } from '../wp';
import { Icon } from './icons';

let push = () => {};

// action: { label, run }, such as Undo.
export const toast = ( text, kind = 'ok', action = null ) => push( { id: Date.now() + Math.random(), text, kind, action } );

// One message at a time: a new one takes the place of the old one.
export function Toasts() {
	const [ item, setItem ] = useState( null );
	const timer = useRef();
	useEffect( () => {
		push = ( next ) => {
			window.clearTimeout( timer.current );
			setItem( next );
			timer.current = window.setTimeout( () => setItem( null ), next.kind === 'error' ? 8000 : next.action ? 7000 : 2500 );
		};
	}, [] );
	return (
		<div className="lbf-a-toasts" role="status" aria-live="polite">
			{ item && (
				<div key={ item.id } className={ `lbf-a-toast lbf-a-toast--${ item.kind }` }>
					<Icon name={ item.kind === 'error' ? 'warning' : 'check' } />
					<span>{ item.text }</span>
					{ item.action && <button type="button" className="lbf-a-toast__do" onClick={ () => {
						item.action.run();
						setItem( null );
					} }>{ item.action.label }</button> }
					{ item.kind === 'error' && <button type="button" onClick={ () => setItem( null ) } aria-label={ __( 'Close', 'liberonda-forms' ) }><Icon name="close" size={ 16 } /></button> }
				</div>
			) }
		</div>
	);
}
