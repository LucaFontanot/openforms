import { h, useState, __, sprintf } from '../wp';
import { boot } from '../api';
import { Icon } from '../ui';

const GROUPS = () => ( {
	text: __( 'Text and contacts', 'openforms' ),
	choice: __( 'Choices', 'openforms' ),
	number: __( 'Numbers', 'openforms' ),
	date: __( 'Date and time', 'openforms' ),
	place: __( 'Places', 'openforms' ),
	consent: __( 'Consent', 'openforms' ),
	structure: __( 'Layout', 'openforms' ),
	data: __( 'Hidden data', 'openforms' ),
} );

// The usual ones first, the rest as the server lists them.
const ORDER = 'text textarea name email phone url richtext username password mask number currency radio checkboxes select multiselect yesno date time daterange address country state postcode privacy terms section page html hidden'.split( ' ' );
const rank = ( t ) => ( ORDER.indexOf( t.type ) + 1 ) || ORDER.length + 1;

export function Palette( { onAdd, drag } ) {
	const [ search, setSearch ] = useState( '' );
	const q = search.trim().toLowerCase();
	const types = boot().field_types.filter( ( t ) => ! q || t.name.toLowerCase().includes( q ) || t.type.includes( q ) );
	return (
		<aside className="of-palette" aria-label={ __( 'Add a field', 'openforms' ) }>
			<div className="of-palette__search">
				<Icon name="search" size={ 18 } />
				<input type="search" className="of-input" value={ search } onChange={ ( e ) => setSearch( e.target.value ) } placeholder={ __( 'Search fields', 'openforms' ) } aria-label={ __( 'Search fields', 'openforms' ) } />
			</div>
			{ Object.entries( GROUPS() ).map( ( [ group, name ] ) => {
				const list = types.filter( ( t ) => t.group === group ).sort( ( a, b ) => rank( a ) - rank( b ) );
				if ( ! list.length ) {
					return null;
				}
				return (
					<div key={ group } className="of-palette__group">
						<h2>{ name }</h2>
						<ul>
							{ list.map( ( t ) => (
								<li key={ t.type }>
									<button
										type="button"
										data-of-type={ t.type }
										onPointerDown={ ( e ) => e.pointerType === 'mouse' && drag.start( e, { type: t.type } ) }
										onClick={ () => drag.clicked() && onAdd( t.type ) }
									>
										<Icon name={ t.icon } size={ 18 } />
										<span>{ t.name }</span>
									</button>
								</li>
							) ) }
						</ul>
					</div>
				);
			} ) }
			{ ! types.length && <p className="of-muted">{ __( 'No field has that name.', 'openforms' ) }</p> }
		</aside>
	);
}
