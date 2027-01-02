// The charts with an axis: lines over time and columns. Plain SVG, drawn at the width there is.
import { h, Fragment, useState, useRef, useLayoutEffect, __ } from '../wp';
import { num, ticks, rtl } from './format';

function useWidth( ref ) {
	const [ width, setWidth ] = useState( 640 );
	useLayoutEffect( () => {
		const read = () => ref.current && ref.current.clientWidth && setWidth( ref.current.clientWidth );
		read();
		if ( ! window.ResizeObserver ) {
			window.addEventListener( 'resize', read );
			return () => window.removeEventListener( 'resize', read );
		}
		const seen = new window.ResizeObserver( read );
		seen.observe( ref.current );
		return () => seen.disconnect();
	}, [] );
	return width;
}

// The same numbers as text, for who does not see or does not want a picture.
export const AsTable = ( { caption, head, rows } ) => (
	<details className="lbf-a-chart-table">
		<summary>{ __( 'Show as a table', 'liberonda-forms' ) }</summary>
		<div tabIndex={ 0 } role="region" aria-label={ caption }>
			<table>
				<caption className="screen-reader-text">{ caption }</caption>
				<thead><tr>{ head.map( ( t, i ) => <th key={ i } scope="col">{ t }</th> ) }</tr></thead>
				<tbody>{ rows.map( ( r, i ) => <tr key={ i }>{ r.map( ( c, j ) => ( j ? <td key={ j }>{ c }</td> : <th key={ j } scope="row">{ c }</th> ) ) }</tr> ) }</tbody>
			</table>
		</div>
	</details>
);

// What both charts share: the axis, one point at a time by pointer, touch or keyboard, and its box.
// points: { label, lines: [ { name, value, tone } ] }; draw( place ) gives the marks.
function Plot( { label, points, most, height, short, columns, draw } ) {
	const box = useRef();
	const width = useWidth( box );
	const [ at, setAt ] = useState( null );
	const flip = rtl();
	const marks = ticks( most );
	const top = marks[ marks.length - 1 ];
	const side = 12 + 7.5 * Math.max( ...marks.map( ( m ) => num( m ).length ) );
	const inner = Math.max( 40, width - side - 8 );
	const count = points.length;
	const slot = columns ? inner / count : inner / Math.max( 1, count - 1 );
	const along = ( i ) => ( columns ? ( i + 0.5 ) * slot : count > 1 ? i * slot : inner / 2 );
	const x = ( i ) => ( flip ? width - side - along( i ) : side + along( i ) );
	const y = ( v ) => 10 + ( height - 40 ) * ( 1 - v / top );
	const nearest = ( e ) => {
		const px = e.clientX - box.current.getBoundingClientRect().left;
		const from = flip ? width - side - px : px - side;
		return Math.max( 0, Math.min( count - 1, columns ? Math.floor( from / slot ) : Math.round( from / slot ) ) );
	};
	const onKey = ( e ) => {
		const now = at === null ? count - 1 : at;
		const ahead = flip ? 'ArrowLeft' : 'ArrowRight';
		const back = flip ? 'ArrowRight' : 'ArrowLeft';
		const next = { [ ahead ]: now + 1, [ back ]: now - 1, ArrowUp: now + 1, ArrowDown: now - 1, Home: 0, End: count - 1, PageUp: now + 7, PageDown: now - 7 }[ e.key ];
		if ( next !== undefined ) {
			e.preventDefault();
			setAt( Math.max( 0, Math.min( count - 1, next ) ) );
		} else if ( e.key === 'Escape' ) {
			setAt( null );
		}
	};
	// As many names under the axis as fit without touching.
	const wide = Math.max( ...points.map( ( p ) => ( p.tick || p.label ).length ) ) * 7 + 18;
	const every = Math.max( 1, Math.ceil( wide / Math.max( slot, 0.01 ) ) );
	const shown = at === null ? null : points[ Math.min( at, count - 1 ) ];
	const say = ( p ) => p.label + ': ' + p.lines.map( ( l ) => `${ l.name } ${ num( l.value ) }` ).join( ', ' );
	const left = shown ? x( Math.min( at, count - 1 ) ) : 0;
	return (
		<div
			className="lbf-a-plot"
			ref={ box }
			role="slider"
			tabIndex={ 0 }
			aria-label={ label }
			aria-orientation="horizontal"
			aria-valuemin={ 1 }
			aria-valuemax={ count }
			aria-valuenow={ ( at === null ? count - 1 : Math.min( at, count - 1 ) ) + 1 }
			aria-valuetext={ say( shown || points[ count - 1 ] ) }
			onKeyDown={ onKey }
			onFocus={ ( e ) => e.target.matches( ':focus-visible' ) && at === null && setAt( count - 1 ) }
			onBlur={ () => setAt( null ) }
			onPointerMove={ ( e ) => setAt( nearest( e ) ) }
			onPointerDown={ ( e ) => setAt( nearest( e ) ) }
			onPointerLeave={ ( e ) => e.pointerType === 'mouse' && setAt( null ) }
		>
			<svg width={ width } height={ height } viewBox={ `0 0 ${ width } ${ height }` } aria-hidden="true" focusable="false">
				{ marks.map( ( m ) => (
					<g key={ m }>
						<line className={ m ? 'lbf-a-plot__grid' : 'lbf-a-plot__base' } x1={ flip ? 8 : side } x2={ flip ? width - side : width - 8 } y1={ y( m ) } y2={ y( m ) } />
						<text className="lbf-a-plot__text" x={ flip ? width - side + 8 : side - 8 } y={ y( m ) + 4 } textAnchor={ flip ? 'start' : 'end' } direction="ltr">{ num( m ) }</text>
					</g>
				) ) }
				{ points.map( ( p, i ) => {
					if ( i % every ) {
						return null;
					}
					const edge = ! columns && i === 0;
					const end = ! columns && count > 1 && i === count - 1;
					return <text key={ i } className="lbf-a-plot__text" x={ x( i ) } y={ height - 8 } textAnchor={ edge ? ( flip ? 'end' : 'start' ) : end ? ( flip ? 'start' : 'end' ) : 'middle' } direction="ltr">{ p.tick || p.label }</text>;
				} ) }
				{ shown && ! columns && <line className="lbf-a-plot__cross" x1={ left } x2={ left } y1={ 10 } y2={ height - 30 } /> }
				{ draw( { x, y, slot, at } ) }
			</svg>
			{ shown && (
				<div className="lbf-a-plot__tip" aria-hidden="true" style={ { left: Math.max( 0, Math.min( width - 200, left > width / 2 ? left - 212 : left + 12 ) ) } }>
					<strong>{ shown.label }</strong>
					{ shown.lines.map( ( l, i ) => <span key={ i }>{ ! short && <i style={ { background: l.tone } } /> }<b>{ num( l.value ) }</b> { l.name }{ l.note && <small>{ l.note }</small> }</span> ) }
				</div>
			) }
		</div>
	);
}

// series: { id, name, tone, values, before }.
export function Lines( { label, days, series, before } ) {
	const most = Math.max( 0, ...series.flatMap( ( s ) => [ ...s.values, ...( before ? s.before : [] ) ] ) );
	const points = days.map( ( d, i ) => ( {
		...d,
		lines: series.map( ( s ) => ( { name: s.name, value: s.values[ i ], tone: s.tone, note: before ? `(${ num( s.before[ i ] ) })` : '' } ) ),
	} ) );
	const path = ( values, x, y ) => values.map( ( v, i ) => `${ i ? 'L' : 'M' }${ x( i ).toFixed( 1 ) } ${ y( v ).toFixed( 1 ) }` ).join( '' );
	return (
		<Plot label={ label } points={ points } most={ most } height={ 280 } draw={ ( { x, y, at } ) => (
			<Fragment>
				{ before && series.map( ( s ) => <path key={ s.id } className="lbf-a-plot__before" d={ path( s.before, x, y ) } stroke={ s.tone } /> ) }
				{ series.map( ( s ) => <path key={ s.id } className="lbf-a-plot__line" d={ path( s.values, x, y ) } stroke={ s.tone } /> ) }
				{ series.map( ( s ) => ( days.length === 1 || at !== null ) && <circle key={ s.id } className="lbf-a-plot__dot" cx={ x( at ?? 0 ) } cy={ y( s.values[ at ?? 0 ] ?? 0 ) } r="5" fill={ s.tone } /> ) }
			</Fragment>
		) } />
	);
}

// bars: { label, n }.
export function Columns( { label, bars, name } ) {
	const most = Math.max( 0, ...bars.map( ( b ) => b.n ) );
	const points = bars.map( ( b ) => ( { label: b.label, lines: [ { name, value: b.n } ] } ) );
	return (
		<Plot short columns label={ label } points={ points } most={ most } height={ 200 } draw={ ( { x, y, slot, at } ) => bars.map( ( b, i ) => {
			const wide = Math.max( 1, Math.min( 44, slot - 2 ) );
			const high = y( 0 ) - y( b.n );
			const r = Math.min( 4, wide / 2, high );
			const l = x( i ) - wide / 2;
			// Round above, square where it stands.
			return b.n ? <path key={ i } className={ i === at ? 'lbf-a-plot__bar is-on' : 'lbf-a-plot__bar' } d={ `M${ l } ${ y( 0 ) }v${ -( high - r ) }q0 ${ -r } ${ r } ${ -r }h${ wide - 2 * r }q${ r } 0 ${ r } ${ r }v${ high - r }z` } /> : null;
		} ) } />
	);
}
