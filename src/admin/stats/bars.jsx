// Charts that are tables: the numbers stand beside the bars, so nothing has to be told twice.
import { h, Fragment, useState, __, sprintf } from '../wp';
import { boot } from '../api';
import { Button, cx } from '../ui';
import { num, percent, weekday } from './format';

const FEW = 8;

// rows: { label, n, url, value, tone }; of: what 100% is. onPick makes the names buttons.
export function Bars( { caption, rows, of, onPick, picked, unit } ) {
	const [ all, setAll ] = useState( false );
	const most = Math.max( 1, ...rows.map( ( r ) => r.n ) );
	const few = rows.length > FEW + 2 && ! all ? rows.slice( 0, FEW ) : rows;
	return (
		<Fragment>
			<table className="lbf-a-bars">
				<caption className="screen-reader-text">{ caption }</caption>
				<thead className="screen-reader-text"><tr><th scope="col">{ __( 'Name', 'liberonda-forms' ) }</th><th scope="col">{ unit || __( 'How many', 'liberonda-forms' ) }</th><th scope="col">{ __( 'Share', 'liberonda-forms' ) }</th></tr></thead>
				<tbody>
					{ few.map( ( r, i ) => (
						<tr key={ i } className={ cx( picked !== undefined && picked === r.value && 'is-on' ) }>
							<th scope="row">
								{ onPick && r.value ? <button type="button" onClick={ () => onPick( r.value ) } title={ __( 'Show only who answered this', 'liberonda-forms' ) }>{ r.label }</button> : r.url ? <a href={ r.url }>{ r.label }</a> : r.label }
								<span className="lbf-a-bars__bar" aria-hidden="true"><i style={ { inlineSize: ( 100 * r.n ) / most + '%', background: r.tone } } /></span>
							</th>
							<td>{ num( r.n ) }</td>
							<td>{ percent( r.n, of ) }</td>
						</tr>
					) ) }
				</tbody>
			</table>
			{ rows.length > FEW + 2 && <Button small kind="ghost" aria-expanded={ all } onClick={ () => setAll( ! all ) }>{ all ? __( 'Show fewer', 'liberonda-forms' ) : sprintf( __( 'Show all %d', 'liberonda-forms' ), rows.length ) }</Button> }
		</Fragment>
	);
}

// Views and what came of them. rows: { label, views, sent, url }.
export function Sources( { caption, first, rows } ) {
	const [ all, setAll ] = useState( false );
	const most = Math.max( 1, ...rows.map( ( r ) => Math.max( r.views, r.sent ) ) );
	const few = rows.length > FEW + 2 && ! all ? rows.slice( 0, FEW ) : rows;
	return (
		<Fragment>
			<table className="lbf-a-bars lbf-a-bars--wide">
				<caption className="screen-reader-text">{ caption }</caption>
				<thead><tr><th scope="col">{ first }</th><th scope="col">{ __( 'Views', 'liberonda-forms' ) }</th><th scope="col">{ __( 'Sent', 'liberonda-forms' ) }</th><th scope="col">{ __( 'Conversion', 'liberonda-forms' ) }</th></tr></thead>
				<tbody>
					{ few.map( ( r, i ) => (
						<tr key={ i }>
							<th scope="row">
								{ r.url ? <a href={ r.url }>{ r.label }</a> : r.label }
								<span className="lbf-a-bars__bar is-views" aria-hidden="true"><i style={ { inlineSize: ( 100 * r.views ) / most + '%' } } /></span>
								<span className="lbf-a-bars__bar" aria-hidden="true"><i style={ { inlineSize: ( 100 * r.sent ) / most + '%' } } /></span>
							</th>
							<td>{ num( r.views ) }</td>
							<td>{ num( r.sent ) }</td>
							<td>{ r.views ? percent( Math.min( r.sent, r.views ), r.views ) : '–' }</td>
						</tr>
					) ) }
				</tbody>
			</table>
			{ rows.length > FEW + 2 && <Button small kind="ghost" aria-expanded={ all } onClick={ () => setAll( ! all ) }>{ all ? __( 'Show fewer', 'liberonda-forms' ) : sprintf( __( 'Show all %d', 'liberonda-forms' ), rows.length ) }</Button> }
		</Fragment>
	);
}

// From seeing the form to sending it, and how many are lost at each step.
export function Steps( { steps } ) {
	const most = Math.max( 1, ...steps.map( ( s ) => s.n ) );
	return (
		<ol className="lbf-a-steps-chart">
			{ steps.map( ( s, i ) => {
				const lost = i ? steps[ i - 1 ].n - s.n : 0;
				return (
					<li key={ i }>
						{ i > 0 && <small>{ lost > 0 ? sprintf( __( '%1$s left here (%2$s)', 'liberonda-forms' ), num( lost ), percent( lost, steps[ i - 1 ].n ) ) : __( 'Nobody left here', 'liberonda-forms' ) }</small> }
						<span><b>{ s.label }</b><span>{ num( s.n ) } <em>{ percent( Math.min( s.n, steps[ 0 ].n ), steps[ 0 ].n ) }</em></span></span>
						<span className="lbf-a-bars__bar" aria-hidden="true"><i style={ { inlineSize: ( 100 * s.n ) / most + '%' } } /></span>
					</li>
				);
			} ) }
		</ol>
	);
}

const shade = ( n, most ) => ( n ? { '--lbf-a-heat': Math.round( 12 + ( 88 * n ) / most ) + '%' } : undefined );

// Days of the week against hours.
export function Hours( { hours } ) {
	const [ said, setSaid ] = useState( '' );
	const first = Number( boot().first_day ) || 0;
	const days = [ 0, 1, 2, 3, 4, 5, 6 ].map( ( n ) => ( n + first ) % 7 );
	const most = Math.max( 1, ...hours.flat() );
	const text = ( d, hour ) => sprintf( __( '%1$s, from %2$s: %3$s sent', 'liberonda-forms' ), weekday( d ), `${ hour }:00`, num( hours[ d ][ hour ] ) );
	const show = ( e ) => {
		const cell = e.target.closest( 'td' );
		cell && setSaid( cell.dataset.text );
	};
	return (
		<Fragment>
			<div className="lbf-a-heat-scroll" tabIndex={ 0 } role="region" aria-label={ __( 'Sent forms by day of the week and hour', 'liberonda-forms' ) }>
				<table className="lbf-a-heat" onPointerOver={ show } onPointerDown={ show } onPointerLeave={ () => setSaid( '' ) }>
					<thead><tr><td />{ hours[ 0 ].map( ( n, hour ) => <th key={ hour } scope="col" className={ hour % 3 ? 'is-minor' : '' }><span className="screen-reader-text">{ `${ hour }:00` }</span><span aria-hidden="true">{ hour % 3 ? '' : hour }</span></th> ) }</tr></thead>
					<tbody>
						{ days.map( ( d ) => (
							<tr key={ d }>
								<th scope="row"><abbr title={ weekday( d ) }>{ weekday( d, 'short' ) }</abbr></th>
								{ hours[ d ].map( ( n, hour ) => <td key={ hour } className={ n ? 'is-some' : '' } style={ shade( n, most ) } data-text={ text( d, hour ) }><span className="screen-reader-text">{ num( n ) }</span></td> ) }
							</tr>
						) ) }
					</tbody>
				</table>
			</div>
			<p className="lbf-a-heat-said lbf-a-muted" aria-hidden="true">{ said || __( 'The darker, the more forms were sent. Point at a square to read it.', 'liberonda-forms' ) }</p>
		</Fragment>
	);
}

// The answers to a table of questions: rows, columns and how many.
export function Matrix( { table, caption } ) {
	return (
		<div className="lbf-a-heat-scroll" tabIndex={ 0 } role="region" aria-label={ caption }>
			<table className="lbf-a-heat lbf-a-heat--answers">
				<caption className="screen-reader-text">{ caption }</caption>
				<thead><tr><td />{ table.columns.map( ( c, i ) => <th key={ i } scope="col">{ c }</th> ) }{ table.rating && <th scope="col">{ __( 'Average', 'liberonda-forms' ) }</th> }</tr></thead>
				<tbody>
					{ table.rows.map( ( r, i ) => (
						<tr key={ i }>
							<th scope="row">{ r.label }</th>
							{ r.cells.map( ( n, j ) => {
								const share = r.total ? n / r.total : 0;
								return <td key={ j } className={ cx( n && 'is-some', share > 0.5 && 'is-dark' ) } style={ shade( share, 1 ) }>{ num( n ) }<small>{ percent( n, r.total ) }</small></td>;
							} ) }
							{ table.rating && <td className="lbf-a-heat__mean">{ r.average || '–' }</td> }
						</tr>
					) ) }
				</tbody>
			</table>
		</div>
	);
}

// Parts of a whole in one bar. parts: { label, n, tone }.
export function Split( { parts, caption } ) {
	const sum = parts.reduce( ( a, p ) => a + p.n, 0 );
	return (
		<div className="lbf-a-split">
			<div aria-hidden="true">{ parts.filter( ( p ) => p.n ).map( ( p ) => <i key={ p.label } className={ 'is-' + p.tone } style={ { flexGrow: p.n } } /> ) }</div>
			<ul aria-label={ caption }>{ parts.map( ( p ) => <li key={ p.label }><i className={ 'is-' + p.tone } aria-hidden="true" />{ p.label } <b>{ num( p.n ) }</b> <span>{ percent( p.n, sum ) }</span></li> ) }</ul>
		</div>
	);
}
