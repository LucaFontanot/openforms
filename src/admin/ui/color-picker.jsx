// A colour with its opacity: shade, hue, code, the colours of the theme and those used before.
import { h, useState, useEffect, useRef, __, sprintf } from '../wp';
import { boot } from '../api';
import { read, hex, toHsv, fromHsv } from './colour';
import { Popover } from './popover';
import { Icon } from './icons';
import { cx } from './index';
import { remember, recall } from './memory';

const RECENT = 'colours';
const theme = () => ( ( boot().modules || {} ).preview || {} ).palette || [];
// A colour of the theme is kept by name, so that it follows the theme; here it is shown as it is now.
export const solidOf = ( v ) => ( ( v && theme().find( ( c ) => c.value === v ) ) || { color: v } ).color;

function Swatches( { label, list, value, onPick } ) {
	return list.length > 0 && (
		<div className="lbf-a-swatches" role="group" aria-label={ label }>
			<span>{ label }</span>
			<div>{ list.map( ( c ) => (
				<button key={ c.value + c.name } type="button" className={ cx( value === c.value && 'is-on' ) } style={ { '--c': c.color || c.value } } title={ c.name } aria-label={ c.name } onClick={ () => onPick( c.value ) } />
			) ) }</div>
		</div>
	);
}

function Panel( { value, fallback, onChange, onReset, label } ) {
	const start = read( solidOf( value ) ) || read( solidOf( fallback ) ) || { r: 0, g: 0, b: 0, a: 1 };
	const [ hsv, setHsv ] = useState( () => toHsv( start ) );
	const [ alpha, setAlpha ] = useState( start.a );
	const [ typed, setTyped ] = useState( value || hex( start ) );
	const sent = useRef( value );
	useEffect( () => {
		if ( value !== sent.current ) {
			const now = read( solidOf( value ) ) || read( solidOf( fallback ) );
			now && setHsv( toHsv( now ) );
			now && setAlpha( now.a );
			setTyped( value || ( now ? hex( now ) : '' ) );
			sent.current = value;
		}
	}, [ value ] );
	useEffect( () => () => sent.current && ! sent.current.startsWith( 'var(' ) && remember( RECENT, sent.current, 8 ), [] );
	const emit = ( v ) => {
		sent.current = v;
		setTyped( v );
		onChange( v );
	};
	const set = ( next, a = alpha ) => {
		setHsv( next );
		setAlpha( a );
		emit( hex( { ...fromHsv( next ), a } ) );
	};
	const pick = ( v ) => {
		const now = read( solidOf( v ) );
		if ( now ) {
			setHsv( toHsv( now ) );
			setAlpha( now.a );
		}
		emit( v );
	};
	const area = useRef();
	const at = ( e ) => {
		const r = area.current.getBoundingClientRect();
		set( { ...hsv, s: Math.min( 1, Math.max( 0, ( e.clientX - r.left ) / r.width ) ), v: 1 - Math.min( 1, Math.max( 0, ( e.clientY - r.top ) / r.height ) ) } );
	};
	const solid = hex( fromHsv( hsv ) );
	const recent = recall( RECENT ).map( ( c ) => ( { value: c, name: c } ) );
	return (
		<div className="lbf-a-colorpick">
			<div
				ref={ area }
				className="lbf-a-colorpick__area"
				role="slider"
				tabIndex={ 0 }
				aria-label={ sprintf( __( '%s, shade', 'liberonda-forms' ), label ) }
				aria-valuemin={ 0 }
				aria-valuemax={ 100 }
				aria-valuenow={ Math.round( hsv.s * 100 ) }
				aria-valuetext={ sprintf( __( 'Strength %1$d%%, light %2$d%%', 'liberonda-forms' ), Math.round( hsv.s * 100 ), Math.round( hsv.v * 100 ) ) }
				style={ { '--hue': hsv.h } }
				onPointerDown={ ( e ) => {
					e.currentTarget.setPointerCapture( e.pointerId );
					at( e );
				} }
				onPointerMove={ ( e ) => e.buttons && at( e ) }
				onKeyDown={ ( e ) => {
					const step = { ArrowRight: [ 1, 0 ], ArrowLeft: [ -1, 0 ], ArrowUp: [ 0, 1 ], ArrowDown: [ 0, -1 ] }[ e.key ];
					if ( step ) {
						e.preventDefault();
						const by = e.shiftKey ? 0.1 : 0.02;
						set( { ...hsv, s: Math.min( 1, Math.max( 0, hsv.s + step[ 0 ] * by ) ), v: Math.min( 1, Math.max( 0, hsv.v + step[ 1 ] * by ) ) } );
					}
				} }
			><i style={ { left: hsv.s * 100 + '%', top: ( 1 - hsv.v ) * 100 + '%', background: solid } } /></div>
			<input type="range" className="lbf-a-colorpick__hue" min="0" max="359" value={ Math.round( hsv.h ) } aria-label={ __( 'Hue', 'liberonda-forms' ) } onChange={ ( e ) => set( { ...hsv, h: Number( e.target.value ) } ) } />
			<input type="range" className="lbf-a-colorpick__alpha" min="0" max="100" value={ Math.round( alpha * 100 ) } style={ { '--c': solid } } aria-label={ __( 'Opacity', 'liberonda-forms' ) } onChange={ ( e ) => set( hsv, Number( e.target.value ) / 100 ) } />
			<div className="lbf-a-colorpick__row">
				<input
					data-lbf-a-first
					className="lbf-a-input"
					dir="ltr"
					value={ typed }
					spellCheck={ false }
					aria-label={ sprintf( __( '%s, colour code', 'liberonda-forms' ), label ) }
					onChange={ ( e ) => {
						setTyped( e.target.value );
						const v = e.target.value.trim();
						const now = read( v ) || ( /^[0-9a-f]{6}$/i.test( v ) && read( '#' + v ) );
						if ( now && ! /^#?[0-9a-f]{1,5}$/i.test( v ) ) {
							sent.current = hex( now );
							setHsv( toHsv( now ) );
							setAlpha( now.a );
							onChange( hex( now ) );
						}
					} }
					onBlur={ () => sent.current && setTyped( sent.current ) }
				/>
				<output>{ Math.round( alpha * 100 ) }%</output>
				{ window.EyeDropper && <button type="button" className="lbf-a-icobtn" title={ __( 'Pick from the screen', 'liberonda-forms' ) } aria-label={ __( 'Pick from the screen', 'liberonda-forms' ) } onClick={ () => new window.EyeDropper().open().then( ( out ) => pick( hex( read( out.sRGBHex ) ) ), () => {} ) }><Icon name="dropper" size={ 16 } /></button> }
			</div>
			<Swatches label={ __( 'Theme', 'liberonda-forms' ) } list={ theme() } value={ value } onPick={ pick } />
			<Swatches label={ __( 'Recent', 'liberonda-forms' ) } list={ recent } value={ value } onPick={ pick } />
			{ onReset && value && <button type="button" className="lbf-a-textbtn" onClick={ onReset }><Icon name="reset" size={ 14 } />{ __( 'Remove this colour', 'liberonda-forms' ) }</button> }
		</div>
	);
}

// The chip and its code; the panel opens beside it.
export function ColorButton( { value, fallback, label, onChange, onReset, describedBy } ) {
	const [ at, setAt ] = useState( null );
	const shown = solidOf( value || fallback ) || '';
	const words = value ? ( value.startsWith( 'var(' ) ? ( theme().find( ( c ) => c.value === value ) || { name: __( 'Theme', 'liberonda-forms' ) } ).name : value ) : __( 'Auto', 'liberonda-forms' );
	return (
		<span className="lbf-a-colorbtn">
			<button type="button" className={ cx( ! value && 'is-inherited' ) } aria-haspopup="dialog" aria-expanded={ !! at } aria-label={ sprintf( __( '%1$s: %2$s', 'liberonda-forms' ), label, words ) } aria-describedby={ describedBy } onClick={ ( e ) => setAt( at ? null : e.currentTarget ) }>
				<i style={ { '--c': shown || 'transparent' } } className={ cx( ! shown && 'is-none' ) } />
				<span dir="ltr">{ words }</span>
			</button>
			{ at && <Popover anchor={ at } side="side" width={ 256 } label={ label } onClose={ () => setAt( null ) }><Panel value={ value } fallback={ fallback } label={ label } onChange={ onChange } onReset={ onReset && ( () => {
				onReset();
				setAt( null );
			} ) } /></Popover> }
		</span>
	);
}
