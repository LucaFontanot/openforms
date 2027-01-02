// What the parts of the tab "Display" share.
import { h } from '../../wp';
import { boot } from '../../api';

export const given = () => ( boot().modules || {} ).display || { types: [], terms: [], page: '', defaults: {} };

const GROUPS = [ 'one', 'layer', 'opens', 'where', 'who', 'stops' ];

// The settings of a form, whole also when it has none yet.
export function displayOf( doc ) {
	const usual = given().defaults;
	const mine = ( doc.settings || {} ).display || {};
	const out = { ...usual, ...mine };
	GROUPS.forEach( ( name ) => ( out[ name ] = { ...usual[ name ], ...mine[ name ] } ) );
	return out;
}

/* Drawings of what visitors see: a page in lines, and the form in its place. */

const LINES = <path d="M12 16h30M12 23h44M12 30h38M12 37h44M12 44h26" stroke="#c5d6cd" strokeWidth="3" strokeLinecap="round" />;
const VEIL = <path d="M4 11h88v41a4 4 0 0 1-4 4H8a4 4 0 0 1-4-4z" fill="#0f4a3c" opacity=".32" />;
const form = ( x, y, w, tall = 26 ) => (
	<g>
		<rect x={ x } y={ y } width={ w } height={ tall } rx="3" fill="#fff" stroke="#0f4a3c" strokeWidth="2" />
		<path d={ `M${ x + 5 } ${ y + 7 }h${ w - 10 }M${ x + 5 } ${ y + 13 }h${ w - 10 }` } stroke="#8fbfa8" strokeWidth="2.5" strokeLinecap="round" />
		<rect x={ x + 5 } y={ y + tall - 9 } width={ Math.min( 14, w - 10 ) } height="5" rx="1.5" fill="#ff6b4a" />
	</g>
);
const INSIDE = {
	together: <g>{ form( 26, 15, 44, 36 ) }<path d="M31 34h34" stroke="#8fbfa8" strokeWidth="2.5" strokeLinecap="round" /></g>,
	one: ( <g><path d="M24 23h34" stroke="#0f4a3c" strokeWidth="4" strokeLinecap="round" /><rect x="22" y="31" width="52" height="8" rx="2" fill="#fff" stroke="#0f4a3c" strokeWidth="1.8" /><rect x="22" y="44" width="15" height="6" rx="1.5" fill="#ff6b4a" /><path d="M4 12h34" stroke="#ffc145" strokeWidth="3" /></g> ),
	none: <g><path d="M12 17h44M12 24h34M12 51h44" stroke="#c5d6cd" strokeWidth="3" strokeLinecap="round" />{ form( 12, 29, 60, 18 ) }</g>,
	popup: <g>{ LINES }{ VEIL }{ form( 29, 18, 38, 30 ) }</g>,
	slide: <g>{ LINES }{ form( 59, 26, 29, 26 ) }</g>,
	panel: <g>{ LINES }{ VEIL }{ form( 60, 12, 31, 43 ) }</g>,
	screen: <g><path d="M5 12h86v39a4 4 0 0 1-4 4H9a4 4 0 0 1-4-4z" fill="#fff" />{ form( 29, 18, 38, 30 ) }<path d="m82 17 5 5m0-5-5 5" stroke="#0f4a3c" strokeWidth="1.8" strokeLinecap="round" /></g>,
	bar: <g>{ LINES }<path d="M4 43h88v9a4 4 0 0 1-4 4H8a4 4 0 0 1-4-4z" fill="#0f4a3c" /><path d="M12 49.500h38" stroke="#fff" strokeWidth="3" strokeLinecap="round" /><rect x="64" y="46" width="21" height="7" rx="2" fill="#ffc145" /></g>,
};
export const Sketch = ( { name } ) => (
	<svg className="lbf-a-show__art" viewBox="0 0 96 60" aria-hidden="true" focusable="false">
		<rect x="4" y="3" width="88" height="53" rx="4" fill="#fff" />
		{ INSIDE[ name ] }
		<path d="M4 11V7a4 4 0 0 1 4-4h80a4 4 0 0 1 4 4v4z" fill="#dfe9e3" />
		<rect x="4" y="3" width="88" height="53" rx="4" fill="none" stroke="#0f4a3c" strokeWidth="2" />
	</svg>
);

/* The looks of the progress between pages. */

const GREEN = '#0f4a3c';
const STEPS = {
	none: <path d="M8 15h48" stroke="#c5d6cd" strokeWidth="2" strokeDasharray="3 4" strokeLinecap="round" />,
	bar: <g><path d="M8 15h48" stroke="#c5d6cd" strokeWidth="5" strokeLinecap="round" /><path d="M8 15h22" stroke={ GREEN } strokeWidth="5" strokeLinecap="round" /></g>,
	percent: <g><path d="M8 21h48" stroke="#c5d6cd" strokeWidth="5" strokeLinecap="round" /><path d="M8 21h24" stroke={ GREEN } strokeWidth="5" strokeLinecap="round" /><text x="56" y="13" fontSize="10" fontWeight="700" textAnchor="end" fill={ GREEN }>50%</text></g>,
	steps: <g><path d="M12 15h40" stroke="#c5d6cd" strokeWidth="2" />{ [ 12, 32, 52 ].map( ( x, i ) => <g key={ x }><circle cx={ x } cy="15" r="7" fill={ i ? '#fff' : GREEN } stroke={ GREEN } strokeWidth="1.800" /><text x={ x } y="18.500" fontSize="9" fontWeight="700" textAnchor="middle" fill={ i ? GREEN : '#fff' }>{ i + 1 }</text></g> ) }</g>,
	dots: <g>{ [ 17, 32, 47 ].map( ( x, i ) => <circle key={ x } cx={ x } cy="15" r={ i ? 3.5 : 5 } fill={ i ? '#8fbfa8' : GREEN } /> ) }</g>,
	tabs: <g><path d="M5 22h54" stroke={ GREEN } strokeWidth="1.800" /><path d="M7 22V9h17v13z" fill={ GREEN } /><path d="M26 22V9h14v13M42 22V9h14v13" fill="none" stroke="#8fbfa8" strokeWidth="1.800" /></g>,
};
export const ProgressSketch = ( { name } ) => <svg className="lbf-a-show__steps" width="64" height="30" viewBox="0 0 64 30" aria-hidden="true" focusable="false">{ STEPS[ name ] }</svg>;
