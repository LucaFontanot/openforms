// Starting points for a new form, each shown as the form it will be.
import { h, useState, useEffect, useRef, __ } from '../../wp';
import { get } from '../../api';
import { Icon, Loading, cx } from '../../ui';
import { FormThumb } from '../../look/thumb';
import { examplesText } from '../../examples-note';

// Asked for once, when the gallery opens for the first time.
let asked = null;
const ask = () => {
	asked = asked || get( '/templates' );
	asked.catch( () => ( asked = null ) );
	return asked;
};

// In a window of its own the search has the focus, once the list is there.
export function Templates( { onPick, busy, focus } ) {
	const search = useRef();
	const [ text, setText ] = useState( '' );
	const [ group, setGroup ] = useState( '' );
	const [ all, setAll ] = useState( null );
	const [ failed, setFailed ] = useState( false );
	useEffect( () => {
		let gone = false;
		ask().then( ( out ) => ! gone && setAll( out ), () => ! gone && setFailed( true ) );
		return () => {
			gone = true;
		};
	}, [] );
	useEffect( () => {
		if ( all && focus && search.current ) {
			search.current.focus();
		}
	}, [ all ] );
	const list = all ? all.templates : [];
	const groups = all ? all.categories : [];
	const q = text.trim().toLowerCase();
	const kinds = Object.fromEntries( groups.map( ( g ) => [ g.id, g.name ] ) );
	// Every word, in any order; the name of the kind counts too.
	const has = ( t ) => {
		const words = [ t.name, t.description, t.words, kinds[ t.category ] ].join( ' ' ).toLowerCase();
		return q.split( /\s+/ ).every( ( one ) => words.includes( one ) );
	};
	const found = list.filter( ( t ) => ( ! group || t.category === group ) && has( t ) );
	return (
		<div className="of-newform">
			{ list.length > 6 && (
				<div className="of-newform__bar">
					<div className="of-inspector__find"><Icon name="search" size={ 16 } /><input ref={ search } type="search" className="of-input" value={ text } placeholder={ __( 'Search: booking, quote, survey…', 'openforms' ) } aria-label={ __( 'Search the ready forms', 'openforms' ) } onChange={ ( e ) => setText( e.target.value ) } /></div>
					{ groups.length > 1 && <div className="of-chips" role="group" aria-label={ __( 'Kinds of forms', 'openforms' ) }>
						{ [ { id: '', name: __( 'All', 'openforms' ) }, ...groups ].map( ( g ) => <button key={ g.id } type="button" aria-pressed={ group === g.id } className={ cx( group === g.id && 'is-on' ) } onClick={ () => setGroup( g.id ) }>{ g.name }</button> ) }
					</div> }
				</div>
			) }
			<ul className="of-templates">
				{ ! q && ! group && (
					<li>
						<button type="button" data-of-template="empty" disabled={ !! busy } onClick={ () => onPick( { id: '' } ) }>
							<span className="of-thumb of-thumb--empty" aria-hidden="true"><Icon name="plus" size={ 32 } /></span>
							<strong>{ __( 'Empty form', 'openforms' ) }</strong>
							<span>{ __( 'Start from a blank page.', 'openforms' ) }</span>
						</button>
					</li>
				) }
				{ found.map( ( t ) => (
					<li key={ t.id }>
						<button type="button" data-of-template={ t.id } disabled={ !! busy } onClick={ () => onPick( t ) }>
							<FormThumb what={ { template: t.id } } />
							<strong>{ t.name }</strong>
							{ t.description && <span>{ t.description }</span> }
							{ t.examples && <span className="of-templates__note"><Icon name="info" size={ 16 } />{ examplesText() }</span> }
						</button>
					</li>
				) ) }
			</ul>
			{ ! all && ! failed && <Loading /> }
			{ failed && <p className="of-muted" role="alert">{ __( 'The ready forms could not be loaded. Close this window and open it again, or start from an empty form.', 'openforms' ) }</p> }
			{ all && ! found.length && ( q || group ) && <p className="of-muted" role="status">{ __( 'No ready form has that name. Start from an empty one, or try another word.', 'openforms' ) }</p> }
		</div>
	);
}
