// Text that is typed but not yet part of the form, such as a pasted list of choices.
// Saving applies it; leaving it behind is asked about.
import { useState, useEffect, __ } from '../wp';

let holder = null;
const watchers = new Set();

export function setPending( next ) {
	holder = next;
	watchers.forEach( ( tell ) => tell( !! next ) );
}

export function usePending() {
	const [ waiting, setWaiting ] = useState( !! holder );
	useEffect( () => {
		watchers.add( setWaiting );
		return () => watchers.delete( setWaiting );
	}, [] );
	return waiting;
}

export const hasPending = () => !! holder;

// False when it could not be applied without a question.
export const applyPending = () => ( holder ? holder.apply() : true );

// True when it is fine to go elsewhere.
export const leavePending = () => {
	if ( ! holder ) {
		return true;
	}
	// eslint-disable-next-line no-alert
	if ( ! window.confirm( __( 'The pasted list is not used yet. Leave it behind?', 'liberonda-forms' ) ) ) {
		return false;
	}
	setPending( null );
	return true;
};
