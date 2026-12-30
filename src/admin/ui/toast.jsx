import { h, useState, useEffect, useRef, __ } from '../wp';
import { Icon } from './icons';

let push = () => {};

export const toast = ( text, kind = 'ok' ) => push( { id: Date.now() + Math.random(), text, kind } );

// One message at a time: a new one takes the place of the old one.
export function Toasts() {
	const [ item, setItem ] = useState( null );
	const timer = useRef();
	useEffect( () => {
		push = ( next ) => {
			window.clearTimeout( timer.current );
			setItem( next );
			timer.current = window.setTimeout( () => setItem( null ), next.kind === 'error' ? 8000 : 2500 );
		};
	}, [] );
	return (
		<div className="of-toasts" role="status" aria-live="polite">
			{ item && (
				<div key={ item.id } className={ `of-toast of-toast--${ item.kind }` }>
					<Icon name={ item.kind === 'error' ? 'warning' : 'check' } />
					<span>{ item.text }</span>
					{ item.kind === 'error' && <button type="button" onClick={ () => setItem( null ) } aria-label={ __( 'Close', 'openforms' ) }><Icon name="close" size={ 16 } /></button> }
				</div>
			) }
		</div>
	);
}
