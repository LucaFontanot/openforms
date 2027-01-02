import { h, Fragment, useState, useEffect, __, _n, sprintf, speak } from '../wp';
import { boot, translations } from '../api';
import { Section, Button, Select, Check, Badge, Empty, Notice } from '../ui';
import { texts, missing, fieldLabel } from './model';
import { flat } from './inside';
import { sourceHash } from './md5';
import { useProposals, useMarks, update, propose } from './propose';
import { TranslateRows, Proposer } from './translate-rows';

const COMMON = 'en_US en_GB it_IT fr_FR de_DE es_ES pt_PT pt_BR nl_NL pl_PL ro_RO el sv_SE da_DK fi nb_NO cs_CZ sk_SK hu_HU sl_SI hr bg_BG uk ru_RU tr_TR ar he_IL fa_IR hi_IN zh_CN zh_TW ja ko_KR'.split( ' ' );

// Sentences whose original changed after they were translated.
export const stale = ( doc, lang ) => {
	const map = ( doc.translations || {} )[ lang ] || {};
	const marks = ( doc.translation_sources || {} )[ lang ] || {};
	return texts( doc ).filter( ( t ) => map[ t.path ] && marks[ t.path ] && marks[ t.path ] !== sourceHash( t.text ) );
};

// Writes some translations, each with the mark of the original it was made from.
const written = ( doc, lang, list ) => {
	const map = { ...( ( doc.translations || {} )[ lang ] || {} ) };
	const marks = { ...( ( doc.translation_sources || {} )[ lang ] || {} ) };
	list.forEach( ( { path, text, source } ) => {
		if ( text ) {
			map[ path ] = text;
			marks[ path ] = sourceHash( source );
		} else {
			delete map[ path ];
			delete marks[ path ];
		}
	} );
	return { ...doc, translations: { ...doc.translations, [ lang ]: map }, translation_sources: { ...doc.translation_sources, [ lang ]: marks } };
};

// Proposals that nobody has read or saved yet.
const unread = ( doc, lang, marks = {} ) => {
	const map = ( doc.translations || {} )[ lang ] || {};
	return texts( doc ).filter( ( t ) => map[ t.path ] && marks[ t.path ] === map[ t.path ] ).length;
};

export function languageName( locale ) {
	const known = ( boot().languages || {} )[ locale ];
	if ( known ) {
		return known;
	}
	try {
		const ui = ( boot().locale || 'en_US' ).replace( '_', '-' );
		const name = new Intl.DisplayNames( [ ui ], { type: 'language' } ).of( locale.split( '_' ).slice( 0, 2 ).join( '-' ) );
		return name.charAt( 0 ).toUpperCase() + name.slice( 1 );
	} catch ( e ) {
		return locale;
	}
}

// Whether the plugin's own texts (parts of names, errors, the copy e-mail) exist in a language.
export const hasBuiltIn = ( locale ) => /^en(_|$)/.test( locale ) || ( boot().built_in || [] ).includes( locale );

export function Languages( { doc, change, formId, dirty, onPublish, live } ) {
	const others = ( doc.languages || [] ).filter( ( l ) => l !== doc.language );
	const [ picked, setPicked ] = useState( '' );
	const [ onlyMissing, setOnlyMissing ] = useState( false );
	const [ wanted, setWanted ] = useState( '' );
	const lang = others.includes( picked ) ? picked : others[ 0 ];
	const all = [ ...new Set( [ ...Object.keys( boot().languages || {} ), ...COMMON ] ) ].filter( ( l ) => l !== doc.language && ! others.includes( l ) );
	const add = ( l ) => {
		if ( l ) {
			change( { ...doc, languages: [ doc.language, ...others, l ] } );
			setPicked( l );
			setWanted( '' );
			speak( sprintf( __( '%s added', 'liberonda-forms' ), languageName( l ) ) );
		}
	};
	const remove = () => {
		const translations = { ...doc.translations };
		const marks = { ...doc.translation_sources };
		delete translations[ lang ];
		delete marks[ lang ];
		change( { ...doc, languages: [ doc.language, ...others.filter( ( l ) => l !== lang ) ], translations, translation_sources: marks } );
		setPicked( '' );
	};

	// Only the server knows whether another plugin can propose translations.
	// And only it knows the words the plugin puts in the form by itself. They follow each save.
	const [ canPropose, setCanPropose ] = useState( false );
	const [ standard, setStandard ] = useState( {} );
	useEffect( () => {
		let gone = false;
		if ( lang ) {
			translations( `/forms/${ formId }/translations?lang=${ lang }` ).then( ( out ) => {
				if ( ! gone ) {
					setCanPropose( !! out.can_propose );
					setStandard( { lang, rows: out.standard || {} } );
				}
			}, () => {} );
		}
		return () => {
			gone = true;
		};
	}, [ formId, lang, dirty ] );
	const store = formId + ':' + lang;
	const proposals = useProposals( store );
	// Saved means read: the marks of the proposals go.
	useEffect( () => {
		if ( ! dirty ) {
			others.forEach( ( l ) => update( formId + ':' + l, { marks: {}, notice: null } ) );
		}
	}, [ dirty ] );

	const everyMark = useMarks();
	const map = ( doc.translations || {} )[ lang ] || {};
	const old = new Set( lang ? stale( doc, lang ).map( ( t ) => t.path ) : [] );
	const rows = lang ? texts( doc ).map( ( r ) => ( {
		path: r.path,
		source: r.text,
		group: r.group,
		what: r.what,
		text: map[ r.path ] || '',
		stale: old.has( r.path ),
		proposed: !! map[ r.path ] && proposals.marks[ r.path ] === map[ r.path ],
		suggestion: proposals.suggestions[ r.path ],
	} ) ) : [];
	const gaps = rows.filter( ( r ) => ! r.text );
	const waiting = rows.filter( ( r ) => r.proposed ).length;
	const todo = rows.filter( ( r ) => ! r.text || r.stale );
	// The plugin's own words are never missing: they are translated already, and can be said otherwise.
	const own = new Set( rows.map( ( r ) => r.path ) );
	const byKey = Object.fromEntries( flat( doc.fields || [] ).map( ( f ) => [ f.key, f ] ) );
	// "field.people.fields.name.label" is about the field "name".
	const keyOf = ( path ) => ( /^field\.[^.]+\.fields\.([^.]+)\./.exec( path ) || [ '', path.split( '.' )[ 1 ] ] )[ 1 ];
	const ready = ! lang || standard.lang !== lang ? [] : Object.entries( standard.rows ).filter( ( [ path ] ) => ! own.has( path ) && byKey[ keyOf( path ) ] ).map( ( [ path, r ] ) => ( {
		path,
		source: r.source,
		original: '',
		group: fieldLabel( byKey[ keyOf( path ) ] ),
		what: r.what,
		text: map[ path ] || '',
		standard: r.standard,
		stale: !! map[ path ] && ( ( doc.translation_sources || {} )[ lang ] || {} )[ path ] !== sourceHash( '' ),
	} ) );
	const shown = onlyMissing ? todo : [ ...rows, ...ready ];
	const set = ( row, text ) => change( ( now ) => written( now, lang, [ { path: row.path, text, source: row.original ?? row.source } ] ), 'tr' + lang + row.path );
	const look = ( row ) => update( store, ( now ) => ( { marks: { ...now.marks, [ row.path ]: undefined } } ) );
	const ask = () => propose( store, {
		form: formId,
		lang,
		items: todo.map( ( r ) => ( { path: r.path, source: r.source, stale: r.stale } ) ),
		// What was typed or changed during the wait is left alone.
		apply: ( list ) => change( ( now ) => {
			const there = ( now.translations || {} )[ lang ] || {};
			const originals = Object.fromEntries( texts( now ).map( ( t ) => [ t.path, t.text ] ) );
			const free = list.filter( ( i ) => ! there[ i.path ] && originals[ i.path ] === i.source );
			return free.length && ( now.languages || [] ).includes( lang ) ? written( now, lang, free ) : now;
		} ),
	} );

	return (
		<div className="lbf-a-page lbf-a-languages">
			<Section title={ __( 'Languages of this form', 'liberonda-forms' ) } intro={ sprintf( __( 'The form is written in %s. The language of the page decides which version visitors see: the language of your site, or the one your multilingual plugin gives to that page. Where a translation is missing, they see the original.', 'liberonda-forms' ), languageName( doc.language ) ) }>
				<div className="lbf-a-languages__bar">
					<Select label={ __( 'Add a language', 'liberonda-forms' ) } value={ wanted } onChange={ setWanted } options={ [ { value: '', label: __( 'Choose…', 'liberonda-forms' ) }, ...all.map( ( l ) => ( { value: l, label: `${ languageName( l ) } (${ l })` } ) ) ] } />
					<Button disabled={ ! wanted } onClick={ () => add( wanted ) }>{ __( 'Add', 'liberonda-forms' ) }</Button>
					{ others.length > 0 && (
						<div className="lbf-a-languages__list" role="group" aria-label={ __( 'Translate into', 'liberonda-forms' ) }>
							{ others.map( ( l ) => {
								const n = missing( doc, l ).length;
								const check = stale( doc, l ).length;
								const read = unread( doc, l, everyMark[ formId + ':' + l ] );
								return (
									<button key={ l } type="button" className={ l === lang ? 'is-on' : '' } aria-pressed={ l === lang } onClick={ () => setPicked( l ) }>
										<span>{ languageName( l ) }</span>
										{ n > 0 && <Badge tone="warn">{ sprintf( _n( '%d missing', '%d missing', n, 'liberonda-forms' ), n ) }</Badge> }
										{ check > 0 && <Badge tone="warn">{ sprintf( _n( '%d to check', '%d to check', check, 'liberonda-forms' ), check ) }</Badge> }
										{ read > 0 && <Badge tone="info">{ sprintf( _n( '%d proposed, to read', '%d proposed, to read', read, 'liberonda-forms' ), read ) }</Badge> }
										{ ! n && ! check && ! read && ( hasBuiltIn( l ) ? <Badge tone="ok">{ __( 'Complete', 'liberonda-forms' ) }</Badge> : <Badge tone="ok">{ __( 'Form texts complete', 'liberonda-forms' ) }</Badge> ) }
										{ ! hasBuiltIn( l ) && <Badge tone="warn">{ __( 'Built-in texts in English', 'liberonda-forms' ) }</Badge> }
									</button>
								);
							} ) }
						</div>
					) }
				</div>
			</Section>
			{ ! lang ? (
				<Empty icon="languages" title={ __( 'One language for now', 'liberonda-forms' ) }>{ __( 'Add a language to translate labels, choices, messages and e-mails side by side.', 'liberonda-forms' ) }</Empty>
			) : (
				<Section title={ languageName( lang ) } actions={ <Button small kind="ghost" icon="trash" onClick={ remove }>{ __( 'Remove this language', 'liberonda-forms' ) }</Button> }>
					{ ! hasBuiltIn( lang ) && <Notice tone="warn">{ sprintf( __( 'Liberonda Forms has no translation for this language: names of boxes such as “First name” and the error messages are in English until you write them here; the e-mail with the copy stays in English. A language file liberonda-forms-%s.mo in wp-content/languages/plugins, with that WordPress language installed, translates the rest.', 'liberonda-forms' ), lang ) }</Notice> }
					{ onPublish && (
						<Notice tone="info">
							<span>{ live ? __( 'Visitors do not see your latest changes yet, translations included. They will once you publish.', 'liberonda-forms' ) : __( 'Visitors see this form and its translations once you publish it.', 'liberonda-forms' ) }</span>{ ' ' }
							<Button small onClick={ onPublish }>{ __( 'Publish', 'liberonda-forms' ) }</Button>
						</Notice>
					) }
					{ canPropose && <Proposer store={ store } state={ proposals } count={ todo.length } onAsk={ ask } /> }
					<div className="lbf-a-row lbf-a-spread">
						<Check label={ __( 'Show only what is missing or to check', 'liberonda-forms' ) } checked={ onlyMissing } onChange={ setOnlyMissing } />
						<p role="status">{ [ sprintf( __( '%1$d of %2$d texts translated', 'liberonda-forms' ), rows.length - gaps.length - waiting, rows.length ), waiting > 0 && sprintf( _n( '%d proposed, to read', '%d proposed, to read', waiting, 'liberonda-forms' ), waiting ) ].filter( Boolean ).join( ' · ' ) }</p>
					</div>
					{ ! shown.length && <p className="lbf-a-muted">{ __( 'Everything is translated.', 'liberonda-forms' ) }</p> }
					<TranslateRows rows={ shown } lang={ lang } from={ doc.language } onText={ set } onLook={ look } onConfirm={ ( row ) => set( row, row.text ) } onUse={ ( row ) => set( row, row.suggestion ) } />
				</Section>
			) }
		</div>
	);
}
