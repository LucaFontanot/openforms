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
	back: 'M19 12H5 M11 6l-6 6 6 6',
};

export function Icon( { name, size = 20, className } ) {
	const d = extra[ name ] || brand[ name ] || brand.forms;
	return (
		<svg className={ `of-icon of-icon--${ name }${ className ? ' ' + className : '' }` } width={ size } height={ size } viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" focusable="false">
			<path d={ d } />
		</svg>
	);
}
