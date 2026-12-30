// Saving and publishing one form: what was sent, what the server holds, who else changed it.
import { useState, useRef, useEffect, useMemo, __ } from '../wp';
import { get, put, post } from '../api';
import { errorText, useLeaveWarning } from '../hooks';
import { toast } from '../ui';
import { useHistory } from './model';
import { firstProblem } from './validate';
import { applyPending } from './pending';

// PHP sends an empty map as an empty list; the editor needs an object to write into.
const asObject = ( v ) => ( ! v || Array.isArray( v ) ? {} : v );
const normalize = ( doc ) => ( {
	...doc,
	design: asObject( doc.design ),
	translations: Object.fromEntries( Object.entries( asObject( doc.translations ) ).map( ( [ k, v ] ) => [ k, asObject( v ) ] ) ),
	translation_sources: Object.fromEntries( Object.entries( asObject( doc.translation_sources ) ).map( ( [ k, v ] ) => [ k, asObject( v ) ] ) ),
	integrations: Object.fromEntries( Object.entries( asObject( doc.integrations ) ).map( ( [ k, v ] ) => [ k, { ...v, settings: asObject( v.settings ) } ] ) ),
	fields: doc.fields || [],
	notifications: doc.notifications || [],
	confirmations: doc.confirmations || [],
} );

const metaOf = ( form ) => ( { status: form.status, version: Number( form.version ) || 0, revision: form.revision, changed: !! form.changed } );

// Two documents are the same when they differ only in empty things and in order.
const canon = ( v ) => {
	if ( Array.isArray( v ) ) {
		return v.map( canon );
	}
	if ( v && typeof v === 'object' ) {
		return Object.fromEntries( Object.keys( v ).sort().map( ( k ) => [ k, canon( v[ k ] ) ] ).filter( ( [ , x ] ) => ! ( x === '' || x === null || x === false || ( typeof x === 'object' && ! Object.keys( x ).length ) ) ) );
	}
	return typeof v === 'number' ? String( v ) : v;
};
const same = ( a, b ) => JSON.stringify( canon( a ) ) === JSON.stringify( canon( b ) );

// Boxes that hand over their text when left: leave them, then look at the document.
const flush = async () => {
	const el = document.activeElement;
	const typing = el && el.matches && el.matches( 'input, textarea' );
	if ( typing ) {
		el.blur();
	}
	await new Promise( ( done ) => window.setTimeout( done, 0 ) );
	if ( typing && el.isConnected ) {
		el.focus( { preventScroll: true } );
	}
};

export function useForm( form, onProblem ) {
	const first = useMemo( () => normalize( form.doc ), [] );
	const history = useHistory( first );
	const { doc, change } = history;
	const [ saved, setSaved ] = useState( first );
	const [ meta, setMeta ] = useState( () => metaOf( form ) );
	const [ issues, setIssues ] = useState( form.issues || [] );
	const [ busy, setBusy ] = useState( '' );
	const [ conflict, setConflict ] = useState( null );
	const [ published, setPublished ] = useState( false );
	const dirty = useMemo( () => JSON.stringify( saved ) !== JSON.stringify( doc ), [ saved, doc ] );
	const live = useRef( {} );
	live.current = { ...live.current, doc, saved };
	const revision = useRef( form.revision );
	const running = useRef( false );
	useLeaveWarning( dirty );

	// Advice and problems follow the draft, not only the saved copy.
	const checked = useRef( first );
	useEffect( () => {
		if ( checked.current === doc ) {
			return undefined;
		}
		const timer = window.setTimeout( () => {
			checked.current = doc;
			post( '/forms/check', { id: form.id, doc } ).then( ( out ) => live.current.doc === doc && setIssues( out.issues || [] ), () => {} );
		}, 700 );
		return () => window.clearTimeout( timer );
	}, [ doc ] );

	// Sent without an answer: if the network lost it, the server may hold it all the same.
	const unanswered = useRef( [] );
	const write = async ( sent, force ) => {
		const body = () => ( { doc: sent, revision: revision.current, ...( force ? { force: true } : {} ) } );
		const earlier = unanswered.current;
		unanswered.current = [ ...earlier, sent ];
		try {
			return await put( `/forms/${ form.id }`, body() );
		} catch ( e ) {
			if ( ! e || e.code !== 'opf_conflict' ) {
				throw e;
			}
			const theirs = await get( `/forms/${ form.id }` );
			if ( ! earlier.some( ( mine ) => same( mine, normalize( theirs.doc ) ) ) ) {
				throw e;
			}
			// The other writer was this tab: carry on.
			revision.current = theirs.revision;
			return put( `/forms/${ form.id }`, body() );
		}
	};

	const store = async ( force ) => {
		const sent = live.current.doc;
		const result = await write( sent, force );
		unanswered.current = [];
		const clean = normalize( result.doc || sent );
		revision.current = result.revision;
		// The answer replaces the draft only when nothing was typed meanwhile.
		if ( live.current.doc === sent ) {
			history.replace( clean );
			checked.current = clean;
		}
		setSaved( clean );
		setIssues( result.issues || [] );
		setMeta( metaOf( result ) );
		return result;
	};

	const send = async ( force ) => {
		await post( `/forms/${ form.id }/publish`, { revision: revision.current, ...( force ? { force: true } : {} ) } ).then( ( out ) => {
			revision.current = out.revision;
			const before = meta.version;
			setMeta( metaOf( out ) );
			toast( __( 'Published. Visitors see this version now.', 'openforms' ) );
			if ( ! before ) {
				setPublished( true );
			}
		} );
	};

	// One request at a time, however fast the buttons are pressed.
	const run = async ( kind, force ) => {
		if ( running.current ) {
			return false;
		}
		running.current = true;
		try {
			await flush();
			if ( ! applyPending() ) {
				return false;
			}
			await new Promise( ( done ) => window.setTimeout( done, 0 ) );
			const wrong = firstProblem( live.current.doc );
			if ( wrong ) {
				toast( wrong.message, 'error' );
				onProblem( wrong.field, wrong.key );
				return false;
			}
			setBusy( kind );
			const changed = JSON.stringify( live.current.doc ) !== JSON.stringify( live.current.saved );
			let result = { issues };
			if ( changed || force ) {
				result = await store( force );
			} else if ( kind === 'preview' ) {
				// Renews the nonce the preview needs, after logging in again too.
				await get( `/forms/${ form.id }` );
			}
			if ( kind === 'publish' ) {
				const out = await post( '/forms/check', { id: form.id, doc: live.current.doc } ).catch( () => result );
				setIssues( out.issues || [] );
				if ( ( out.issues || [] ).some( ( i ) => i.level === 'error' ) ) {
					toast( __( 'Not published: fix the problems listed first.', 'openforms' ), 'error' );
					return false;
				}
				await send( force );
			} else if ( kind === 'save' && ( changed || force ) ) {
				toast( __( 'Saved. Visitors still see the last published version.', 'openforms' ) );
			}
			return true;
		} catch ( e ) {
			if ( e && e.code === 'opf_conflict' ) {
				setConflict( { kind, error: '' } );
			} else {
				if ( e && e.data && e.data.issues ) {
					setIssues( e.data.issues );
				}
				toast( errorText( e ), 'error' );
			}
			return false;
		} finally {
			running.current = false;
			setBusy( '' );
		}
	};

	// The other person's version goes on top of the history, so Undo brings mine back.
	const loadTheirs = async () => {
		try {
			const theirs = await get( `/forms/${ form.id }` );
			const clean = normalize( theirs.doc );
			revision.current = theirs.revision;
			change( clean );
			setSaved( clean );
			setIssues( theirs.issues || [] );
			setMeta( metaOf( theirs ) );
			setConflict( null );
		} catch ( e ) {
			setConflict( ( c ) => ( { ...c, error: errorText( e ) } ) );
		}
	};
	const keepMine = () => {
		const { kind } = conflict;
		setConflict( null );
		run( kind === 'preview' ? 'save' : kind, true );
	};

	return {
		history, doc, change, dirty, meta, issues, busy, conflict, published,
		closeConflict: () => setConflict( null ),
		closePublished: () => setPublished( false ),
		loadTheirs, keepMine,
		save: () => run( 'save' ),
		publish: () => run( 'publish' ),
		beforePreview: () => run( 'preview' ),
	};
}
