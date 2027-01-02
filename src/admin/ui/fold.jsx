// Groups of settings that open and close, and a search that looks into all of them.
import { h, createContext, useContext, useState, useEffect, useRef, useId } from '../wp';
import { Icon } from './icons';
import { cx } from './index';
import { recall, keep } from './memory';

// What is being searched for in the panel around, in lowercase.
export const Find = createContext( '' );

// A group to open and bring into view: { id, n }, where n changes at every request.
export const Jump = createContext( null );

const KEY = 'folds';

export function Fold( { id, title, icon, note, open = true, children } ) {
	const q = useContext( Find );
	const body = useId();
	const [ shown, setShown ] = useState( () => recall( KEY, {} )[ id ] ?? open );
	const see = q ? true : shown;
	const jump = useContext( Jump );
	const ref = useRef();
	useEffect( () => {
		if ( jump && jump.id === id ) {
			setShown( true );
			const timer = window.setTimeout( () => {
				ref.current.scrollIntoView( { block: 'start', behavior: window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ? 'auto' : 'smooth' } );
				ref.current.querySelector( 'button' ).focus( { preventScroll: true } );
			}, 30 );
			return () => window.clearTimeout( timer );
		}
		return undefined;
	}, [ jump && jump.n ] );
	return (
		<section ref={ ref } className={ cx( 'lbf-a-fold', see && 'is-open', q && 'is-found' ) } data-lbf-a-fold={ id }>
			<h3>
				<button type="button" aria-expanded={ see } aria-controls={ body } disabled={ !! q } onClick={ () => {
					setShown( ! shown );
					keep( KEY, { ...recall( KEY, {} ), [ id ]: ! shown } );
				} }>
					{ icon && <Icon name={ icon } size={ 16 } /> }
					<span>{ title }</span>
					{ note && <small>{ note }</small> }
					<Icon name="chevron" size={ 16 } className="lbf-a-fold__chev" />
				</button>
			</h3>
			<div id={ body } hidden={ ! see } className="lbf-a-fold__body">{ see && children }</div>
		</section>
	);
}

// One setting; words: what people may call it. While searching only what matches is there.
export function Item( { words = '', children } ) {
	const q = useContext( Find );
	return q && ! String( words ).toLowerCase().includes( q ) ? null : <div className="lbf-a-item">{ children }</div>;
}
