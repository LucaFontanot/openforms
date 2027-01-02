// Before a shorter retention is saved: how many of today's entries it would delete.
import { h, useState, useEffect, __, _n, sprintf } from './wp';
import { get } from './api';
import { Notice } from './ui';
import { isWhole } from './editor/number';

export function RetentionWarning( { days, form } ) {
	const [ found, setFound ] = useState( null );
	const ask = isWhole( days ) && days > 0 && days <= 36500;
	useEffect( () => {
		setFound( null );
		if ( ! ask ) {
			return undefined;
		}
		let live = true;
		const timer = window.setTimeout( () => {
			const last = new Date( Date.now() - days * 86400000 );
			const to = [ last.getFullYear(), last.getMonth() + 1, last.getDate() ].map( ( n ) => String( n ).padStart( 2, '0' ) ).join( '-' );
			// The daily cleaning deletes entries of every status.
			get( `/entries?status=all&per_page=1&to=${ to }${ form ? '&form=' + form : '' }` ).then(
				( out ) => live && setFound( { total: out.total, date: last.toLocaleDateString( document.documentElement.lang || undefined ) } ),
				() => live && setFound( { total: null } )
			);
		}, 400 );
		return () => {
			live = false;
			window.clearTimeout( timer );
		};
	}, [ days, form ] );
	let text = '';
	if ( found && found.total === null ) {
		text = __( 'Entries older than this will be deleted. They could not be counted.', 'liberonda-forms' );
	} else if ( found && found.total ) {
		text = form
			? sprintf( _n( 'After you publish, up to %1$d entry will be deleted: the one sent on or before about %2$s.', 'After you publish, up to %1$d entries will be deleted: those sent on or before about %2$s.', found.total, 'liberonda-forms' ), found.total, found.date )
			: sprintf( _n( 'After you save, up to %1$d entry will be deleted: the one sent on or before about %2$s. Forms with their own time follow theirs.', 'After you save, up to %1$d entries will be deleted: those sent on or before about %2$s. Forms with their own time follow theirs.', found.total, 'liberonda-forms' ), found.total, found.date );
	}
	return <div role="status">{ text && <Notice tone="warn">{ text }</Notice> }</div>;
}
