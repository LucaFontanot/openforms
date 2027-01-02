import { useState, useEffect, useRef, useCallback, useMemo, __ } from './wp';
import { get } from './api';
import { toast } from './ui/toast';

// A session that ran out answers with an unknown nonce, or with a bare HTTP reply when the panel asks for a new one.
const loggedOut = ( e ) => !! e && ( e.code === 'rest_cookie_invalid_nonce' || e.code === 'rest_not_logged_in' || ( window.Response && e instanceof window.Response && [ 400, 401, 403 ].includes( e.status ) ) );

export const errorText = ( e ) => {
	if ( loggedOut( e ) ) {
		return __( 'You have been logged out. Log in again in a new tab, then save.', 'liberonda-forms' );
	}
	return ( e && e.message ) || __( 'The site did not answer. Check your connection and try again.', 'liberonda-forms' );
};

// Ask before leaving the page with something typed and not saved.
export function useLeaveWarning( active ) {
	useEffect( () => {
		if ( ! active ) {
			return undefined;
		}
		const warn = ( e ) => {
			e.preventDefault();
			e.returnValue = '';
		};
		window.addEventListener( 'beforeunload', warn );
		return () => window.removeEventListener( 'beforeunload', warn );
	}, [ active ] );
}

// Load a route once, with reload and local updates.
export function useLoad( path, params ) {
	// A function is a request of its own: asked once.
	const key = typeof path === 'function' ? 'own' : path + JSON.stringify( params || {} );
	const [ state, setState ] = useState( { data: null, error: null, loading: true } );
	const latest = useRef( key );
	const load = useCallback( () => {
		latest.current = key;
		setState( ( s ) => ( { ...s, loading: true } ) );
		return ( typeof path === 'function' ? path() : get( path, params ) ).then(
			( data ) => latest.current === key && setState( { data, error: null, loading: false, of: key } ),
			( error ) => latest.current === key && setState( ( s ) => ( { ...s, error, loading: false } ) )
		);
	}, [ key ] );
	useEffect( () => {
		load();
	}, [ load ] );
	const setData = useCallback( ( data ) => setState( { data, error: null, loading: false, of: latest.current } ), [] );
	// Stale: what is shown does not answer what is asked now.
	return { ...state, stale: state.loading || state.of !== key, reload: load, setData };
}

// Editable copy of saved data with undo, dirty state and a save action.
const isGroup = ( v ) => !! v && typeof v === 'object' && ! Array.isArray( v );

// The keys that differ, group by group. A key that was removed stays, as undefined.
export function changes( from, to ) {
	const out = {};
	new Set( [ ...Object.keys( from ), ...Object.keys( to ) ] ).forEach( ( k ) => {
		if ( isGroup( from[ k ] ) && isGroup( to[ k ] ) ) {
			const inner = changes( from[ k ], to[ k ] );
			if ( Object.keys( inner ).length ) {
				out[ k ] = inner;
			}
		} else if ( JSON.stringify( from[ k ] ) !== JSON.stringify( to[ k ] ) ) {
			out[ k ] = to[ k ];
		}
	} );
	return out;
}

export function applyChanges( target, patch ) {
	const out = { ...target };
	Object.entries( patch ).forEach( ( [ k, v ] ) => {
		if ( v === undefined ) {
			delete out[ k ];
		} else {
			out[ k ] = isGroup( v ) && isGroup( out[ k ] ) ? applyChanges( out[ k ], v ) : v;
		}
	} );
	return out;
}

export function useDraft( saved, onSave ) {
	const [ base, setBase ] = useState( saved );
	const [ draft, setDraft ] = useState( saved );
	const [ saving, setSaving ] = useState( false );
	const dirty = useMemo( () => JSON.stringify( base ) !== JSON.stringify( draft ), [ base, draft ] );
	const reset = useCallback( ( value ) => {
		setBase( value );
		setDraft( value );
	}, [] );

	useLeaveWarning( dirty );
	const latest = useRef( draft );
	latest.current = draft;

	const save = async () => {
		setSaving( true );
		const sent = draft;
		try {
			const result = await onSave( sent, base );
			const stored = result === undefined ? sent : result;
			setBase( stored );
			// What was typed while the request travelled stays, as unsaved, on top of the answer.
			setDraft( applyChanges( stored, changes( sent, latest.current ) ) );
			toast( __( 'Changes saved', 'liberonda-forms' ) );
			return true;
		} catch ( e ) {
			toast( errorText( e ), 'error' );
			return false;
		} finally {
			setSaving( false );
		}
	};
	return { draft, setDraft, dirty, saving, save, discard: () => setDraft( base ), reset };
}

// Set a nested value by path without mutating: setIn( obj, 'a.b', 1 ).
export function setIn( obj, path, value ) {
	const [ head, ...rest ] = Array.isArray( path ) ? path : path.split( '.' );
	const copy = Array.isArray( obj ) ? obj.slice() : { ...obj };
	copy[ head ] = rest.length ? setIn( copy[ head ] || {}, rest, value ) : value;
	return copy;
}

export const getIn = ( obj, path ) => path.split( '.' ).reduce( ( o, k ) => ( o === undefined || o === null ? undefined : o[ k ] ), obj );
