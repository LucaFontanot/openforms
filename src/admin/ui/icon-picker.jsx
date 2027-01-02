// The icon library: found by name, by meaning or by subject.
import { h, useState, useEffect, useMemo, __, sprintf } from '../wp';
import { boot } from '../api';
import { recall, remember } from './memory';
import { Popover } from './popover';
import { Icon } from './icons';
import { cx } from './index';

let library = null;
let asking = null;
const ask = () => {
	asking = asking || window.wp.apiFetch( { path: ( ( boot().modules || {} ).icons || {} ).route || '/liberonda-forms/v1/admin/icons' } ).then( ( out ) => ( library = out ) );
	asking.catch( () => ( asking = null ) );
	return asking;
};

export function useIcons() {
	const [ all, setAll ] = useState( library );
	const [ failed, setFailed ] = useState( false );
	useEffect( () => {
		let gone = false;
		! library && ask().then( ( out ) => ! gone && setAll( out ), () => ! gone && setFailed( true ) );
		return () => {
			gone = true;
		};
	}, [] );
	return { all, failed };
}

export function LibraryIcon( { name, size = 20 } ) {
	const { all } = useIcons();
	const shape = all && all.shapes[ name ];
	// The shapes are files of the plugin, not something people write.
	return <svg className="lbf-a-icon" width={ size } height={ size } viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" focusable="false" dangerouslySetInnerHTML={ { __html: shape || '' } } />;
}

const RECENT = 'icons';
const MOST = 240;

function Grid( { value, onPick } ) {
	const { all, failed } = useIcons();
	const [ text, setText ] = useState( '' );
	const [ group, setGroup ] = useState( '' );
	const q = text.trim().toLowerCase();
	const names = useMemo( () => {
		if ( ! all ) {
			return [];
		}
		const from = all.groups.filter( ( g ) => q || ! group || g.id === group );
		const list = from.flatMap( ( g ) => Object.entries( g.icons ).filter( ( [ name, words ] ) => ! q || ( name + ' ' + words + ' ' + g.label ).toLowerCase().includes( q ) ).map( ( [ name ] ) => name ) );
		return [ ...new Set( list ) ].sort( ( a, b ) => ( q ? b.startsWith( q ) - a.startsWith( q ) : 0 ) );
	}, [ all, q, group ] );
	const recent = q || group ? [] : recall( RECENT ).filter( ( n ) => all && all.shapes[ n ] );
	const cell = ( name ) => (
		<button key={ name } type="button" className={ cx( value === name && 'is-on' ) } aria-pressed={ value === name } aria-label={ name.replace( /-/g, ' ' ) } title={ name.replace( /-/g, ' ' ) } onClick={ () => onPick( name ) }><LibraryIcon name={ name } size={ 20 } /></button>
	);
	return (
		<div className="lbf-a-icons">
			<div className="lbf-a-icons__bar">
				<input data-lbf-a-first type="search" className="lbf-a-input" value={ text } placeholder={ __( 'Search icons', 'liberonda-forms' ) } aria-label={ __( 'Search icons', 'liberonda-forms' ) } onChange={ ( e ) => setText( e.target.value ) } />
				<select className="lbf-a-input lbf-a-select" value={ group } aria-label={ __( 'Subject', 'liberonda-forms' ) } disabled={ !! q } onChange={ ( e ) => setGroup( e.target.value ) }>
					<option value="">{ __( 'All subjects', 'liberonda-forms' ) }</option>
					{ ( all ? all.groups : [] ).map( ( g ) => <option key={ g.id } value={ g.id }>{ g.label }</option> ) }
				</select>
			</div>
			{ failed && <p className="lbf-a-muted" role="alert">{ __( 'The icons did not load. Close this and try again.', 'liberonda-forms' ) }</p> }
			<div className="lbf-a-icons__list">
				{ recent.length > 0 && <div className="lbf-a-icons__grid lbf-a-icons__grid--recent" role="group" aria-label={ __( 'Used before', 'liberonda-forms' ) }>{ recent.map( cell ) }</div> }
				<div className="lbf-a-icons__grid" role="group" aria-label={ __( 'Icons', 'liberonda-forms' ) }>{ names.slice( 0, MOST ).map( cell ) }</div>
				{ names.length > MOST && <p className="lbf-a-muted">{ __( 'Search or choose a subject to see more.', 'liberonda-forms' ) }</p> }
				{ all && ! names.length && <p className="lbf-a-muted">{ __( 'No icon has that name. Try another word, in English.', 'liberonda-forms' ) }</p> }
			</div>
		</div>
	);
}

export function IconPicker( { value, label, onChange, small } ) {
	const [ at, setAt ] = useState( null );
	const pick = ( name ) => {
		remember( RECENT, name, 16 );
		onChange( name );
		setAt( null );
	};
	return (
		<span className={ cx( 'lbf-a-iconpick', small && 'lbf-a-iconpick--small' ) }>
			<button type="button" aria-haspopup="dialog" aria-expanded={ !! at } aria-label={ value ? sprintf( __( '%1$s: %2$s', 'liberonda-forms' ), label, value.replace( /-/g, ' ' ) ) : sprintf( __( '%s: none', 'liberonda-forms' ), label ) } title={ label } onClick={ ( e ) => setAt( at ? null : e.currentTarget ) }>
				{ value ? <LibraryIcon name={ value } size={ 18 } /> : <Icon name={ small ? 'star' : 'plus' } size={ 16 } /> }
				{ ! small && <span>{ value ? value.replace( /-/g, ' ' ) : __( 'Choose', 'liberonda-forms' ) }</span> }
			</button>
			{ value && ! small && <button type="button" className="lbf-a-icobtn" onClick={ () => onChange( '' ) } aria-label={ sprintf( __( 'Remove: %s', 'liberonda-forms' ), label ) } title={ __( 'Remove', 'liberonda-forms' ) }><Icon name="close" size={ 14 } /></button> }
			{ at && (
				<Popover anchor={ at } side="side" width={ 324 } label={ label } onClose={ () => setAt( null ) }>
					<Grid value={ value } onPick={ pick } />
					{ value && small && <button type="button" className="lbf-a-textbtn" onClick={ () => {
						onChange( '' );
						setAt( null );
					} }><Icon name="close" size={ 14 } />{ __( 'No icon', 'liberonda-forms' ) }</button> }
				</Popover>
			) }
		</span>
	);
}
