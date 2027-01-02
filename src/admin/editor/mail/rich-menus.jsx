// What opens beside a text: the answers to insert, and the address of a link.
import { h, useState, useEffect, useId, __, sprintf } from '../../wp';
import { Button, cx } from '../../ui';
import { Popover } from '../../ui/popover';
import { tagList } from '../tags';

// Search an answer or a detail by its name.
export function TagMenu( { anchor, fields, onPick, onClose, all } ) {
	const [ find, setFind ] = useState( '' );
	const [ at, setAt ] = useState( 0 );
	const id = useId();
	const words = find.trim().toLowerCase();
	const groups = tagList( fields )
		.map( ( g ) => ( { ...g, items: g.items.filter( ( i ) => ( all || i.tag !== '{all_fields}' ) && ( ! words || i.label.toLowerCase().includes( words ) ) ) } ) )
		.filter( ( g ) => g.items.length );
	const flat = groups.flatMap( ( g ) => g.items );
	const on = Math.min( at, flat.length - 1 );
	const keys = ( e ) => {
		if ( e.key === 'ArrowDown' || e.key === 'ArrowUp' ) {
			e.preventDefault();
			setAt( ( on + ( e.key === 'ArrowDown' ? 1 : -1 ) + flat.length ) % ( flat.length || 1 ) );
		} else if ( e.key === 'Enter' ) {
			e.preventDefault();
			if ( flat[ on ] ) {
				onPick( flat[ on ].tag );
			}
		}
	};
	useEffect( () => {
		const el = document.getElementById( `${ id }-${ on }` );
		if ( el ) {
			el.scrollIntoView( { block: 'nearest' } );
		}
	}, [ on ] );
	return (
		<Popover anchor={ anchor } label={ __( 'Insert an answer or detail', 'liberonda-forms' ) } width={ 300 } onClose={ onClose }>
			<div className="lbf-a-tagmenu">
				<input
					className="lbf-a-input"
					type="search"
					role="combobox"
					aria-expanded="true"
					aria-controls={ id }
					aria-activedescendant={ flat.length ? `${ id }-${ on }` : undefined }
					aria-label={ __( 'Search answers and details', 'liberonda-forms' ) }
					placeholder={ __( 'Search answers and details', 'liberonda-forms' ) }
					value={ find }
					onChange={ ( e ) => {
						setFind( e.target.value );
						setAt( 0 );
					} }
					onKeyDown={ keys }
				/>
				<div id={ id } role="listbox" aria-label={ __( 'Answers and details', 'liberonda-forms' ) } className="lbf-a-tagmenu__list">
					{ groups.map( ( g ) => (
						<div key={ g.group } role="group" aria-label={ g.group }>
							<span aria-hidden="true">{ g.group }</span>
							{ g.items.map( ( i ) => {
								const n = flat.indexOf( i );
								return <div key={ i.tag } id={ `${ id }-${ n }` } role="option" aria-selected={ n === on } className={ cx( n === on && 'is-on' ) } onPointerMove={ () => n !== on && setAt( n ) } onClick={ () => onPick( i.tag ) }>{ i.label }</div>;
							} ) }
						</div>
					) ) }
				</div>
				{ ! flat.length && <p className="lbf-a-muted">{ __( 'Nothing has that name.', 'liberonda-forms' ) }</p> }
			</div>
		</Popover>
	);
}

// An address: https:// is added to a bare domain, mailto: to an e-mail address.
export const fullUrl = ( text ) => {
	const url = text.trim();
	if ( ! url || /^([a-z][a-z0-9+.-]*:|[/#{])/i.test( url ) ) {
		return url;
	}
	return /^[^\s/@]+@[^\s/@]+\.[a-z]{2,}$/i.test( url ) ? 'mailto:' + url : 'https://' + url;
};

// An address, or one of the addresses the form knows.
export function UrlText( { label, value, onChange, fields, optional } ) {
	const id = useId();
	const known = [
		{ tag: '{entry:link}', name: __( 'The entry, for you', 'liberonda-forms' ) },
		{ tag: '{download}', name: __( 'The file to download', 'liberonda-forms' ) },
		{ tag: '{pdf}', name: __( 'The PDF of the entry', 'liberonda-forms' ) },
		{ tag: '{site:url}', name: __( 'The site', 'liberonda-forms' ) },
		{ tag: '{page:url}', name: __( 'The page of the form', 'liberonda-forms' ) },
		...fields.filter( ( f ) => f.type === 'url' ).map( ( f ) => ( { tag: `{field:${ f.key }}`, name: f.label } ) ),
	];
	const chosen = known.some( ( k ) => k.tag === value );
	return (
		<div className="lbf-a-field">
			<label htmlFor={ id }>{ label }{ optional && <span className="lbf-a-field__opt">{ __( 'optional', 'liberonda-forms' ) }</span> }</label>
			<select className="lbf-a-input lbf-a-select" id={ id } value={ chosen ? value : 'own' } onChange={ ( e ) => onChange( e.target.value === 'own' ? '' : e.target.value ) }>
				<option value="own">{ __( 'An address I write', 'liberonda-forms' ) }</option>
				{ known.map( ( k ) => <option key={ k.tag } value={ k.tag }>{ k.name }</option> ) }
			</select>
			{ ! chosen && <input className="lbf-a-input" type="text" inputMode="url" dir="ltr" placeholder="https://" aria-label={ sprintf( __( '%s: address', 'liberonda-forms' ), label ) } value={ value } onChange={ ( e ) => onChange( e.target.value ) } onBlur={ ( e ) => fullUrl( e.target.value ) !== value && onChange( fullUrl( e.target.value ) ) } /> }
		</div>
	);
}

export function LinkBox( { anchor, url, fields, onSave, onClose } ) {
	const [ typed, setTyped ] = useState( url );
	return (
		<Popover anchor={ anchor } label={ __( 'Link', 'liberonda-forms' ) } width={ 340 } onClose={ onClose }>
			<form className="lbf-a-stack" onSubmit={ ( e ) => {
				e.preventDefault();
				e.stopPropagation();
				onSave( fullUrl( typed ) );
			} }>
				<UrlText label={ __( 'Where it leads', 'liberonda-forms' ) } value={ typed } onChange={ setTyped } fields={ fields } />
				<div className="lbf-a-row">
					<Button small kind="primary" type="submit">{ __( 'Save link', 'liberonda-forms' ) }</Button>
					{ url && <Button small kind="ghost" onClick={ () => onSave( '' ) }>{ __( 'Remove link', 'liberonda-forms' ) }</Button> }
				</div>
			</form>
		</Popover>
	);
}
