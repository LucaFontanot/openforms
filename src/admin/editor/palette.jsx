import { h, useState, useRef, __, sprintf } from '../wp';
import { boot } from '../api';
import { Icon, cx } from '../ui';
import { recall, keep } from '../ui/memory';
import { search, grouped, about, liked, like, mostUsed } from './catalogue';
import { Sketch } from './sketch';

const CLOSED = 'palette-closed';

export function Palette( { onAdd, drag } ) {
	const [ text, setText ] = useState( '' );
	const [ stars, setStars ] = useState( liked );
	const [ closed, setClosed ] = useState( () => recall( CLOSED ) );
	const [ tip, setTip ] = useState( null );
	const wait = useRef();
	const found = search( text );
	const usual = mostUsed( 4 ).filter( ( t ) => ! stars.includes( t ) );
	const own = [ ...stars, ...usual ].map( ( type ) => boot().field_types.find( ( t ) => t.type === type ) ).filter( Boolean );
	const groups = text.trim() ? [ { id: 'found', name: __( 'Found', 'liberonda-forms' ), types: found } ] : [ ...( own.length ? [ { id: 'own', name: __( 'Yours', 'liberonda-forms' ), types: own } ] : [] ), ...grouped( found ) ];
	const fold = ( id ) => {
		const next = closed.includes( id ) ? closed.filter( ( x ) => x !== id ) : [ ...closed, id ];
		setClosed( next );
		keep( CLOSED, next );
	};
	const point = ( t, e ) => {
		window.clearTimeout( wait.current );
		const r = e.currentTarget.getBoundingClientRect();
		wait.current = window.setTimeout( () => setTip( { t, top: r.top, left: document.documentElement.dir === 'rtl' ? undefined : r.right + 12, right: document.documentElement.dir === 'rtl' ? window.innerWidth - r.left + 12 : undefined } ), tip ? 60 : 450 );
	};
	const leave = () => {
		window.clearTimeout( wait.current );
		setTip( null );
	};
	return (
		<aside className="lbf-a-palette" aria-label={ __( 'Add a field', 'liberonda-forms' ) } onScroll={ leave }>
			<div className="lbf-a-palette__search">
				<Icon name="search" size={ 16 } />
				<input type="search" className="lbf-a-input" value={ text } onChange={ ( e ) => setText( e.target.value ) } placeholder={ __( 'Search fields', 'liberonda-forms' ) } aria-label={ __( 'Search fields', 'liberonda-forms' ) } />
			</div>
			{ groups.map( ( g ) => {
				const open = g.id === 'found' || ! closed.includes( g.id );
				return g.types.length > 0 && (
					<div key={ g.id } className="lbf-a-palette__group">
						<h2>{ g.id === 'found' ? g.name : <button type="button" aria-expanded={ open } onClick={ () => fold( g.id ) }>{ g.name }<Icon name="chevron" size={ 14 } /></button> }</h2>
						{ open && (
							<ul>
								{ g.types.map( ( t ) => (
									<li key={ t.type }>
										<button
											type="button"
											className="lbf-a-palette__add"
											data-lbf-a-type={ g.id === 'own' ? undefined : t.type }
											onPointerDown={ ( e ) => {
												leave();
												e.pointerType === 'mouse' && drag.start( e, { type: t.type } );
											} }
											onPointerEnter={ ( e ) => e.pointerType === 'mouse' && ! drag.ghost && point( t, e ) }
											onPointerLeave={ leave }
											onClick={ () => drag.clicked() && onAdd( t.type ) }
										>
											<Icon name={ t.icon } size={ 20 } />
											<span>{ t.name }</span>
										</button>
										<button type="button" className={ cx( 'lbf-a-palette__star', stars.includes( t.type ) && 'is-on' ) } aria-pressed={ stars.includes( t.type ) } aria-label={ sprintf( __( 'Keep %s at the top', 'liberonda-forms' ), t.name ) } title={ __( 'Keep at the top', 'liberonda-forms' ) } onClick={ () => {
											like( t.type );
											setStars( liked() );
										} }><Icon name="star" size={ 13 } /></button>
									</li>
								) ) }
							</ul>
						) }
					</div>
				);
			} ) }
			{ ! found.length && <p className="lbf-a-muted">{ __( 'No field has that name.', 'liberonda-forms' ) }</p> }
			{ tip && ! drag.ghost && (
				<div className="lbf-a-tip" style={ { top: Math.min( tip.top, window.innerHeight - 170 ), left: tip.left, right: tip.right } } aria-hidden="true">
					<Sketch type={ tip.t } />
					<strong>{ tip.t.name }</strong>
					<p>{ about( tip.t.type ) }</p>
				</div>
			) }
		</aside>
	);
}
