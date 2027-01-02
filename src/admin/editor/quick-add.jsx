// A short searchable list of fields, opened between two fields or with "/".
import { h, useState, useRef, useEffect, useId, __ } from '../wp';
import { Icon, cx } from '../ui';
import { Popover } from '../ui/popover';
import { search, about } from './catalogue';
import { allowed } from './inside';

// repeats: only what may stand in a repeating group.
export function QuickAdd( { anchor, label, repeats, onPick, onClose } ) {
	const [ text, setText ] = useState( '' );
	const [ at, setAt ] = useState( 0 );
	const id = useId();
	const list = useRef();
	const found = search( text ).filter( ( t ) => ! repeats || allowed( t.type ) );
	const now = Math.min( at, found.length - 1 );
	useEffect( () => {
		const el = list.current && list.current.children[ now ];
		el && el.scrollIntoView( { block: 'nearest' } );
	}, [ now ] );
	return (
		<Popover anchor={ anchor } onClose={ onClose } label={ label } width={ 320 } className="lbf-a-quick">
			<div className="lbf-a-quick__search">
				<Icon name="search" size={ 16 } />
				<input
					data-lbf-a-first
					className="lbf-a-input"
					type="search"
					value={ text }
					placeholder={ __( 'Search fields', 'liberonda-forms' ) }
					aria-label={ label }
					role="combobox"
					aria-expanded="true"
					aria-autocomplete="list"
					aria-controls={ id }
					aria-activedescendant={ found[ now ] ? id + found[ now ].type : undefined }
					onChange={ ( e ) => {
						setText( e.target.value );
						setAt( 0 );
					} }
					onKeyDown={ ( e ) => {
						const step = { ArrowDown: 1, ArrowUp: -1 }[ e.key ];
						if ( step ) {
							e.preventDefault();
							setAt( ( now + step + found.length ) % found.length );
						} else if ( e.key === 'Enter' && found[ now ] ) {
							e.preventDefault();
							onPick( found[ now ].type );
						}
					} }
				/>
			</div>
			<ul ref={ list } id={ id } role="listbox" aria-label={ __( 'Fields', 'liberonda-forms' ) }>
				{ found.map( ( t, i ) => (
					<li key={ t.type } id={ id + t.type } role="option" aria-selected={ i === now } className={ cx( i === now && 'is-on' ) } onPointerMove={ () => setAt( i ) } onClick={ () => onPick( t.type ) }>
						<Icon name={ t.icon } size={ 18 } />
						<span><b>{ t.name }</b><small>{ about( t.type ) }</small></span>
					</li>
				) ) }
			</ul>
			{ ! found.length && <p className="lbf-a-muted">{ __( 'No field has that name.', 'liberonda-forms' ) }</p> }
		</Popover>
	);
}
