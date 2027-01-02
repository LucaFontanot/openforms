// The table of what can be styled as groups of controls: for a whole form, or for one field of it.
import { h, __, sprintf } from '../wp';
import { Fold, Item } from '../ui/fold';
import { read, ratio } from '../ui/colour';
import { solidOf } from '../ui/color-picker';
import { rows, GROUPS, inherited, put } from './tokens';
import { TokenControl } from './control';

// What is read on what, and how much they must differ.
const PAIRS = {
	text: [ 'background', 4.5 ],
	label_color: [ 'background', 4.5 ],
	help_color: [ 'background', 4.5 ],
	error: [ 'background', 4.5 ],
	field_text: [ 'field_background', 4.5 ],
	border: [ 'field_background', 3 ],
	button_text: [ 'button_background', 4.5 ],
	button_hover_text: [ 'button_hover_background', 4.5 ],
	choice_checked_text: [ 'choice_checked_background', 4.5 ],
	tooltip_text: [ 'tooltip_background', 4.5 ],
};

function warningOf( key, design, under ) {
	const pair = PAIRS[ key ];
	// Said only of colours somebody chose here: the others are answered for by the style.
	if ( ! pair || ! ( design[ key ] || design[ pair[ 0 ] ] ) ) {
		return '';
	}
	const all = { ...under, ...design };
	const [ a, b ] = [ key, pair[ 0 ] ].map( ( k ) => read( solidOf( inherited( k, all ) ) ) );
	if ( ! a || ! b || a.a < 1 || b.a < 1 ) {
		return '';
	}
	const found = ratio( a, b );
	return found < pair[ 1 ] ? sprintf( __( 'Hard to read: contrast is %1$s to 1, it should be at least %2$s to 1.', 'liberonda-forms' ), found.toFixed( 1 ), pair[ 1 ] ) : '';
}

// design: what is chosen here. under: what holds when nothing is. scope 'field' leaves out what only a form has.
export function TokenGroups( { design, under, scope = 'form', only, open = [], name = 'look', onChange } ) {
	const list = rows().filter( ( r ) => scope !== 'field' || r.scope === 'both' );
	const write = ( key ) => ( value ) => onChange( put( design, key, value ), key );
	return GROUPS( scope ).filter( ( g ) => ! only || only.includes( g.id ) ).map( ( g ) => {
		const mine = list.filter( ( r ) => r.group === g.id );
		const changed = mine.filter( ( r ) => design[ r.key ] !== undefined && design[ r.key ] !== '' ).length;
		return mine.length > 0 && (
			<Fold key={ g.id } id={ name + '-' + g.id } title={ g.label } icon={ g.icon } note={ changed ? <span className="lbf-a-fold__count" title={ __( 'Changed here', 'liberonda-forms' ) }>{ changed }</span> : null } open={ open.includes( g.id ) }>
				{ mine.map( ( r ) => (
					<Item key={ r.key } words={ g.label + ' ' + r.label }>
						<TokenControl row={ r } value={ design[ r.key ] } fallback={ inherited( r.key, under ) } warning={ warningOf( r.key, design, under ) } onChange={ write( r.key ) } />
					</Item>
				) ) }
			</Fold>
		);
	} );
}
