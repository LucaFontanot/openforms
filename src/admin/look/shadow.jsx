// Shadows: ready ones, and one made by hand.
import { h, useState, __, sprintf } from '../wp';
import { Icon, Range, Switch, cx } from '../ui';
import { Popover } from '../ui/popover';
import { ColorButton } from '../ui/color-picker';

const PARTS = /^(inset )?(-?[\d.]+)(?:px)? (-?[\d.]+)(?:px)? ([\d.]+)(?:px)?(?: (-?[\d.]+)(?:px)?)? (\S.*)$/;
const read = ( text ) => {
	const m = PARTS.exec( String( text || '' ) );
	return m ? { inset: !! m[ 1 ], x: Number( m[ 2 ] ), y: Number( m[ 3 ] ), blur: Number( m[ 4 ] ), spread: Number( m[ 5 ] || 0 ), color: m[ 6 ] } : { inset: false, x: 0, y: 8, blur: 24, spread: 0, color: '#0f172a29' };
};
const write = ( s ) => `${ s.inset ? 'inset ' : '' }${ s.x }px ${ s.y }px ${ s.blur }px ${ s.spread }px ${ s.color }`;

export function ShadowPicker( { row, value, fallback, label, onChange } ) {
	const [ at, setAt ] = useState( null );
	const ready = Object.entries( row.choices || {} );
	const name = value ? row.choices[ value ] || __( 'Made by hand', 'liberonda-forms' ) : __( 'Auto', 'liberonda-forms' );
	const now = read( value && value !== 'none' ? value : '' );
	const set = ( patch ) => onChange( write( { ...now, ...patch } ) );
	return (
		<span className="lbf-a-shadowpick">
			<button type="button" className={ cx( 'lbf-a-input', ! value && 'is-unset' ) } aria-haspopup="dialog" aria-expanded={ !! at } aria-label={ sprintf( __( '%1$s: %2$s', 'liberonda-forms' ), label, name ) } onClick={ ( e ) => setAt( at ? null : e.currentTarget ) }>{ ( value || fallback ) && <i style={ { boxShadow: value || fallback } } /> }<span>{ name }</span><Icon name="chevron" size={ 14 } /></button>
			{ at && (
				<Popover anchor={ at } side="side" width={ 288 } label={ label } onClose={ () => setAt( null ) }>
					<div className="lbf-a-shadows">
						<div className="lbf-a-shadows__ready" role="group" aria-label={ __( 'Ready shadows', 'liberonda-forms' ) }>
							{ ready.map( ( [ css, text ] ) => <button key={ css } type="button" className={ cx( value === css && 'is-on' ) } aria-pressed={ value === css } onClick={ () => onChange( css ) }><i style={ { boxShadow: css } } />{ text }</button> ) }
						</div>
						<h3>{ __( 'By hand', 'liberonda-forms' ) }</h3>
						<Range label={ __( 'Sideways', 'liberonda-forms' ) } min={ -40 } max={ 40 } value={ now.x } onChange={ ( x ) => set( { x } ) } />
						<Range label={ __( 'Down', 'liberonda-forms' ) } min={ -40 } max={ 60 } value={ now.y } onChange={ ( y ) => set( { y } ) } />
						<Range label={ __( 'Softness', 'liberonda-forms' ) } min={ 0 } max={ 100 } value={ now.blur } onChange={ ( blur ) => set( { blur } ) } />
						<Range label={ __( 'Size', 'liberonda-forms' ) } min={ -30 } max={ 40 } value={ now.spread } onChange={ ( spread ) => set( { spread } ) } />
						<div className="lbf-a-shadows__row"><span>{ __( 'Colour', 'liberonda-forms' ) }</span><ColorButton value={ now.color } label={ __( 'Colour of the shadow', 'liberonda-forms' ) } onChange={ ( color ) => set( { color } ) } /></div>
						<Switch label={ __( 'Pressed in', 'liberonda-forms' ) } checked={ now.inset } onChange={ ( inset ) => set( { inset } ) } />
					</div>
				</Popover>
			) }
		</span>
	);
}
