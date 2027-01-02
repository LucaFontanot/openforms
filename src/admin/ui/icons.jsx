import { h } from '../wp';
import brand from '../../../assets/brand/icons.json';

// Glyphs the panel needs that are not part of the brand set.
const extra = {
	undo: 'M9 14 4 9l5-5 M4 9h10a6 6 0 0 1 0 12h-3',
	redo: 'm15 14 5-5-5-5 M20 9H10a6 6 0 0 0 0 12h3',
	up: 'M12 19V5 M6 11l6-6 6 6',
	down: 'M12 5v14 M6 13l6 6 6-6',
	info: 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18z M12 11v5 M12 8h.01',
	more: 'M5 12h.01 M12 12h.01 M19 12h.01',
	reset: 'M4 12a8 8 0 1 0 2.6-5.9 M4 4v4.5h4.5',
	dropper: 'm12 8 4 4 M10.5 9.5 5 15v4h4l5.5-5.5 M13 7l2.6-2.6a2.7 2.7 0 0 1 3.9 3.9L17 11z',
	wand: 'M5 19 15 9 M13 7l4 4 M18 3v4 M20 5h-4 M8 4v3 M9.5 5.5h-3 M19 14v3 M20.5 15.5h-3',
	link: 'M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1 M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1',
	image: 'M4 5h16v14H4z M4 16l5-5 4 4 3-3 4 4 M15.5 9h.01',
	paste: 'M9 4h6v3H9z M9 5.5H6V20h12V5.5h-3 M9 12h6 M9 16h4',
	download: 'M12 4v11 M7.5 11 12 15.5 16.5 11 M5 20h14',
	upload: 'M12 15.5V4.5 M7.5 9 12 4.5 16.5 9 M5 20h14',
	back: 'M19 12H5 M11 6l-6 6 6 6',
	payment: 'M3 6h18v12H3z M3 10h18 M7 14.5h4',
	display: 'M3 5h18v14H3z M3 9h18 M8 12.5h8v3.5H8z',
	save: 'M6 4h12v16l-6-4-6 4z',
	chart: 'M4 4v16h16 M8 16v-4 M12 16V8 M16 16v-6',
	repeat: 'M4 5h16v5H4z M4 14h9v5H4z M18 14v5 M15.5 16.5h5',
};

export function Icon( { name, size = 20, className } ) {
	const d = extra[ name ] || brand[ name ] || brand.forms;
	return (
		<svg className={ `lbf-a-icon lbf-a-icon--${ name }${ className ? ' ' + className : '' }` } width={ size } height={ size } viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" focusable="false">
			<path d={ d } />
		</svg>
	);
}
