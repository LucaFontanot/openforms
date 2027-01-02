// Ready looks and those saved on this site, each shown on a small real form.
import { h, useState, __, sprintf } from '../wp';
import { boot, del } from '../api';
import { errorText } from '../hooks';
import { Icon, toast, cx } from '../ui';
import { recall, keep } from '../ui/memory';
import { presets } from './tokens';
import { Thumb, useLooks } from './thumb';

const LIKED = 'liked-designs';
export const saved = () => ( ( boot().modules || {} ).preview || {} ).saved || [];
export const setSaved = ( list ) => {
	boot().modules.preview = { ...( boot().modules.preview || {} ), saved: list };
};
const same = ( a, b ) => JSON.stringify( Object.entries( a ).sort() ) === JSON.stringify( Object.entries( b ).sort() );

export function Gallery( { value, onPick } ) {
	const [ group, setGroup ] = useState( '' );
	const [ liked, setLiked ] = useState( () => recall( LIKED ) );
	const [ , again ] = useState( 0 );
	const all = presets();
	const own = saved();
	const groups = [ ...new Map( all.map( ( p ) => [ p.category, p.category_label ] ) ) ];
	const mine = own.map( ( s ) => ( { id: 'own-' + s.id, own: s.id, label: s.name, design: s.design || {} } ) );
	const ready = all.map( ( p ) => ( { ...p, look: { preset: p.id } } ) );
	const list = ( group === 'own' ? mine : group === 'liked' ? ready.filter( ( p ) => liked.includes( p.id ) ) : group ? ready.filter( ( p ) => p.category === group ) : [ ...mine, ...ready ] );
	const looks = useLooks( Object.fromEntries( [ ...mine, ...ready ].map( ( p ) => [ p.id, p.look || p.design ] ) ) );
	const design = value || {};
	const ownOn = mine.find( ( p ) => Object.keys( p.design ).length && same( p.design, design ) );
	const on = ownOn ? ownOn.id : design.preset || 'theme';
	const heart = ( id ) => {
		const next = liked.includes( id ) ? liked.filter( ( x ) => x !== id ) : [ ...liked, id ];
		keep( LIKED, next );
		setLiked( next );
	};
	const remove = async ( p ) => {
		try {
			setSaved( ( await del( `/designs/${ p.own }` ) ).saved );
			toast( sprintf( __( 'Design “%s” deleted. Forms that use it keep it.', 'liberonda-forms' ), p.label ) );
			again( ( n ) => n + 1 );
		} catch ( e ) {
			toast( errorText( e ), 'error' );
		}
	};
	return (
		<div className="lbf-a-gallery">
			<div className="lbf-a-chips" role="group" aria-label={ __( 'Kinds of designs', 'liberonda-forms' ) }>
				{ [ [ '', __( 'All', 'liberonda-forms' ) ], ...( own.length ? [ [ 'own', __( 'Mine', 'liberonda-forms' ) ] ] : [] ), ...( liked.length ? [ [ 'liked', __( 'Favourites', 'liberonda-forms' ) ] ] : [] ), ...groups ].map( ( [ id, label ] ) => <button key={ id } type="button" aria-pressed={ group === id } className={ cx( group === id && 'is-on' ) } onClick={ () => setGroup( id ) }>{ label }</button> ) }
			</div>
			<fieldset className="lbf-a-presets">
				<legend className="screen-reader-text">{ __( 'Ready designs', 'liberonda-forms' ) }</legend>
				{ list.map( ( p ) => (
					<div key={ p.id } className={ cx( 'lbf-a-preset', on === p.id && 'is-on' ) }>
						<label title={ p.description }>
							<input type="radio" name="lbf-a-preset" checked={ on === p.id } onChange={ () => onPick( p ) } />
							<Thumb look={ looks[ p.id ] } />
							<span className="lbf-a-preset__name">{ p.label }</span>
						</label>
						{ p.own ? (
							<button type="button" className="lbf-a-icobtn lbf-a-preset__do" aria-label={ sprintf( __( 'Delete the design %s', 'liberonda-forms' ), p.label ) } title={ __( 'Delete', 'liberonda-forms' ) } onClick={ () => remove( p ) }><Icon name="trash" size={ 14 } /></button>
						) : (
							<button type="button" className={ cx( 'lbf-a-icobtn lbf-a-preset__do', liked.includes( p.id ) && 'is-liked' ) } aria-pressed={ liked.includes( p.id ) } aria-label={ sprintf( __( 'Favourite: %s', 'liberonda-forms' ), p.label ) } title={ __( 'Favourite', 'liberonda-forms' ) } onClick={ () => heart( p.id ) }><Icon name="star" size={ 14 } /></button>
						) }
					</div>
				) ) }
			</fieldset>
			{ ! list.length && <p className="lbf-a-muted">{ __( 'Nothing here yet.', 'liberonda-forms' ) }</p> }
		</div>
	);
}
