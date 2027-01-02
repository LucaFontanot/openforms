// The screens of a person who may translate forms and nothing else.
import { h, Fragment, useState, useEffect, __, _n, sprintf } from '../wp';
import { translations, screen } from '../api';
import { useLoad, useLeaveWarning, errorText } from '../hooks';
import { Page, Section, Select, Check, Badge, Empty, Table, Loaded, SaveBar, Notice, toast } from '../ui';
import { languageName, hasBuiltIn } from '../editor/languages';
import { useProposals, update, propose } from '../editor/propose';
import { TranslateRows, Proposer } from '../editor/translate-rows';

export function TranslateList() {
	const state = useLoad( () => translations( '/translations' ) );
	return (
		<Page title={ __( 'Translate forms', 'liberonda-forms' ) } intro={ __( 'Choose a form and a language.', 'liberonda-forms' ) }>
			<Loaded state={ state }>{ ( data ) => ( data.forms.length ? (
				<Section>
					<Table label={ __( 'Forms', 'liberonda-forms' ) } columns={ [
						{ key: 'title', label: __( 'Form', 'liberonda-forms' ), render: ( f ) => <a href={ screen( 'liberonda-forms', { form: f.id } ) }>{ f.title || __( 'Untitled', 'liberonda-forms' ) }</a> },
						{ key: 'languages', label: __( 'Languages', 'liberonda-forms' ), render: ( f ) => <Progress id={ f.id } languages={ f.languages } /> },
					] } rows={ data.forms } />
				</Section>
			) : <Empty icon="languages" title={ __( 'No forms yet', 'liberonda-forms' ) }>{ __( 'There is nothing to translate.', 'liberonda-forms' ) }</Empty> ) }</Loaded>
		</Page>
	);
}

function Progress( { id, languages } ) {
	const list = Object.entries( languages || {} );
	if ( ! list.length ) {
		return <span className="lbf-a-muted">{ __( 'No other language yet', 'liberonda-forms' ) }</span>;
	}
	return (
		<span className="lbf-a-row">
			{ list.map( ( [ l, n ] ) => (
				<a key={ l } href={ screen( 'liberonda-forms', { form: id, lang: l } ) }>
					{ languageName( l ) }{ ' ' }
					<Badge tone={ n.missing || n.pending ? 'warn' : 'ok' }>{ n.missing ? sprintf( _n( '%d missing', '%d missing', n.missing, 'liberonda-forms' ), n.missing ) : n.pending ? sprintf( _n( '%d to check', '%d to check', n.pending, 'liberonda-forms' ), n.pending ) : hasBuiltIn( l ) ? __( 'Complete', 'liberonda-forms' ) : __( 'Form texts complete', 'liberonda-forms' ) }</Badge>
				</a>
			) ) }
		</span>
	);
}

const leave = () => window.confirm( __( 'Your translations are not saved. Leave them behind?', 'liberonda-forms' ) );

// The plugin's own words are written and saved like the others, but are never missing.
const withStandard = ( out ) => ( {
	...out,
	texts: { ...out.texts, ...Object.fromEntries( Object.entries( out.standard || {} ).map( ( [ path, r ] ) => [ path, { ...r, label: r.group + ': ' + r.what } ] ) ) },
} );

export function TranslateForm( { id } ) {
	const [ lang, setLang ] = useState( new URLSearchParams( window.location.search ).get( 'lang' ) || '' );
	const [ data, setData ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ edits, setEdits ] = useState( {} );
	const [ saving, setSaving ] = useState( false );
	const [ conflict, setConflict ] = useState( null );
	// Sentences the server would not take, each with its reason.
	const [ refused, setRefused ] = useState( {} );
	const [ onlyTodo, setOnlyTodo ] = useState( false );
	const load = ( wanted ) => translations( `/forms/${ id }/translations` + ( wanted ? '?lang=' + wanted : '' ) ).then( withStandard );
	useEffect( () => {
		setError( '' );
		load( lang ).then( ( out ) => {
			setData( out );
			setLang( out.lang );
		}, ( e ) => setError( errorText( e ) ) );
	}, [ id ] );
	const dirty = Object.keys( edits ).length > 0;
	useLeaveWarning( dirty );
	const store = 'translator:' + id + ':' + lang;
	const proposals = useProposals( store );

	const choose = async ( next ) => {
		if ( dirty && ! leave() ) {
			return;
		}
		try {
			const out = await load( next );
			setEdits( {} );
			setConflict( null );
			setData( out );
			setLang( out.lang );
			window.history.replaceState( null, '', screen( 'liberonda-forms', { form: id, lang: out.lang } ) );
		} catch ( e ) {
			toast( errorText( e ), 'error' );
		}
	};

	const save = async () => {
		if ( ! dirty || saving ) {
			return;
		}
		setSaving( true );
		const sent = edits;
		try {
			const out = withStandard( await translations( `/forms/${ id }/translations`, 'PUT', { lang, revision: data.revision, texts: sent, sources: Object.fromEntries( Object.keys( sent ).map( ( p ) => [ p, data.texts[ p ].hash ] ) ) } ) );
			setData( out );
			// What was typed during the save waits for the next one.
			setEdits( ( now ) => Object.fromEntries( Object.entries( now ).filter( ( [ p, v ] ) => v !== sent[ p ] ) ) );
			setConflict( null );
			setRefused( {} );
			update( store, { marks: {}, notice: null } );
			toast( __( 'Translation saved', 'liberonda-forms' ) );
		} catch ( e ) {
			if ( e && ( e.code === 'liberonda_forms_conflict' || e.code === 'liberonda_forms_source_changed' ) ) {
				// Read the form again and keep what was typed, to be saved after a look.
				const out = await load( lang ).catch( () => null );
				if ( out ) {
					setConflict( Object.keys( sent ).filter( ( p ) => out.texts[ p ] && out.texts[ p ].hash !== data.texts[ p ].hash ) );
					setEdits( ( now ) => Object.fromEntries( Object.entries( now ).filter( ( [ p ] ) => out.texts[ p ] ) ) );
					setData( out );
				} else {
					toast( errorText( e ), 'error' );
				}
			} else {
				const why = ( e && e.data && e.data.refused ) || Object.fromEntries( ( ( e && e.data && ( e.data.paths || ( e.data.path && [ e.data.path ] ) ) ) || [] ).map( ( p ) => [ p, errorText( e ) ] ) );
				setRefused( why );
				toast( errorText( e ), 'error' );
			}
		} finally {
			setSaving( false );
		}
	};
	useEffect( () => {
		const onKey = ( e ) => {
			if ( ( e.ctrlKey || e.metaKey ) && e.key.toLowerCase() === 's' ) {
				e.preventDefault();
				save();
			}
		};
		window.addEventListener( 'keydown', onKey );
		return () => window.removeEventListener( 'keydown', onKey );
	} );

	if ( error || ! data ) {
		return <Page title={ __( 'Translate forms', 'liberonda-forms' ) }>{ error ? <Notice tone="fail">{ error }</Notice> : <p className="lbf-a-loading" role="status">{ __( 'Loading…', 'liberonda-forms' ) }</p> }</Page>;
	}
	const general = __( 'General', 'liberonda-forms' );
	const targets = Object.keys( data.languages || {} );
	const rows = Object.entries( data.texts || {} ).map( ( [ path, t ] ) => {
		// The name of the field may hold a colon, what the text is does not.
		const at = t.label.lastIndexOf( ': ' );
		const text = edits[ path ] ?? t.text;
		return {
			path,
			source: t.source,
			group: at > 0 && path.startsWith( 'field.' ) ? t.label.slice( 0, at ) : general,
			what: at > 0 && path.startsWith( 'field.' ) ? t.label.slice( at + 2 ) : t.label,
			text,
			stale: ( t.pending && edits[ path ] === undefined ) || ( !! conflict && conflict.includes( path ) && !! text ),
			proposed: !! text && proposals.marks[ path ] === text,
			suggestion: proposals.suggestions[ path ],
			standard: t.standard,
			error: refused[ path ],
		};
	} );
	const own = rows.filter( ( r ) => ! r.standard );
	const todo = own.filter( ( r ) => ! r.text || r.stale );
	const shown = onlyTodo ? todo : rows;
	const set = ( row, text ) => {
		setRefused( ( now ) => ( { ...now, [ row.path ]: undefined } ) );
		setConflict( ( now ) => now && now.filter( ( p ) => p !== row.path ) );
		setEdits( ( now ) => {
			const next = { ...now, [ row.path ]: text };
			// Back to what is stored: nothing to save, unless it was to check.
			if ( text === data.texts[ row.path ].text && ! data.texts[ row.path ].pending ) {
				delete next[ row.path ];
			}
			return next;
		} );
	};
	const look = ( row ) => update( store, ( now ) => ( { marks: { ...now.marks, [ row.path ]: undefined } } ) );
	const ask = () => propose( store, {
		form: id,
		lang,
		items: todo.map( ( r ) => ( { path: r.path, source: r.source, stale: r.stale } ) ),
		apply: ( list ) => setEdits( ( now ) => {
			const next = { ...now };
			list.forEach( ( i ) => ! ( next[ i.path ] ?? data.texts[ i.path ].text ) && ( next[ i.path ] = i.text ) );
			return next;
		} ),
	} );

	return (
		<Page title={ data.title || __( 'Untitled', 'liberonda-forms' ) } intro={ <a href={ screen( 'liberonda-forms' ) }>{ __( 'All forms', 'liberonda-forms' ) }</a> }>
			{ ! targets.length ? (
				<Empty icon="languages" title={ __( 'No other language yet', 'liberonda-forms' ) }>{ __( 'Ask the owner of the form to add a language.', 'liberonda-forms' ) }</Empty>
			) : (
				<div className="lbf-a-languages">
					<Section>
						<Select label={ __( 'Translate into', 'liberonda-forms' ) } value={ lang } onChange={ choose } options={ targets.map( ( l ) => ( { value: l, label: `${ languageName( l ) } (${ l })` } ) ) } />
						{ conflict && <Notice tone="warn">{ __( 'The form was changed while you were translating. What you typed is still here: read the originals again, then save.', 'liberonda-forms' ) }</Notice> }
						{ data.can_propose && <Proposer store={ store } state={ proposals } count={ todo.length } onAsk={ ask } /> }
						<div className="lbf-a-row lbf-a-spread">
							<Check label={ __( 'Show only what is missing or to check', 'liberonda-forms' ) } checked={ onlyTodo } onChange={ setOnlyTodo } />
							<p role="status">{ [ sprintf( __( '%1$d of %2$d texts translated', 'liberonda-forms' ), own.filter( ( r ) => r.text && ! r.proposed ).length, own.length ), rows.some( ( r ) => r.proposed ) && sprintf( _n( '%d proposed, to read', '%d proposed, to read', rows.filter( ( r ) => r.proposed ).length, 'liberonda-forms' ), rows.filter( ( r ) => r.proposed ).length ) ].filter( Boolean ).join( ' · ' ) }</p>
						</div>
						{ ! shown.length && <p className="lbf-a-muted">{ __( 'Everything is translated.', 'liberonda-forms' ) }</p> }
						<TranslateRows rows={ shown } lang={ lang } from={ data.language || 'en_US' } onText={ set } onLook={ look } onConfirm={ ( row ) => set( row, row.text ) } onUse={ ( row ) => set( row, row.suggestion ) } />
					</Section>
				</div>
			) }
			<SaveBar dirty={ dirty } saving={ saving } onSave={ save } onDiscard={ () => {
				setEdits( {} );
				update( store, { marks: {}, suggestions: {}, notice: null } );
			} } />
		</Page>
	);
}
