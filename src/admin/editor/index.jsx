import { h, Fragment, useState, useEffect, __, sprintf, speak } from '../wp';
import { Shortcuts } from './shortcuts';
import { screen } from '../api';
import { useLoad } from '../hooks';
import { Button, Tabs, useTab, Loaded, Badge, Modal } from '../ui';
import { missing } from './model';
import { useForm } from './use-form';
import { usePending, leavePending } from './pending';
import { useStates } from './rules';
import { InsertDialog } from './insert';
import { Build } from './build';
import { Logic } from './logic';
import { Messages } from './messages';
import { Languages } from './languages';
import { Look } from './look';
import { FormSettings } from './form-settings';
import { Preview } from './preview';
import { Issues } from './issues';

export const STATUS = () => ( {
	draft: { tone: 'neutral', label: __( 'Draft', 'openforms' ) },
	published: { tone: 'ok', label: __( 'Published', 'openforms' ) },
	closed: { tone: 'warn', label: __( 'Closed', 'openforms' ) },
} );

export function Editor( { id } ) {
	const state = useLoad( `/forms/${ id }` );
	return <Loaded state={ state }>{ ( form ) => <Workspace key={ form.id } form={ form } /> }</Loaded>;
}

function Workspace( { form } ) {
	const [ tab, showTab ] = useTab( 'build' );
	const [ selected, select ] = useState( null );
	// A pasted list still in its box is not left behind without a word.
	const setTab = ( next ) => ( next === tab || leavePending() ) && showTab( next );
	const setSelected = ( next ) => ( next === selected || leavePending() ) && select( next );
	const waiting = usePending();
	const [ preview, setPreview ] = useState( false );
	const [ sheet, setSheet ] = useState( false );
	const [ steps, setSteps ] = useState( false );
	const [ touched, setTouched ] = useState( false );
	const state = useForm( form, ( field, key ) => {
		if ( field ) {
			setSelected( field.id );
		}
		setTab( key === 'setting' ? 'settings' : ! field ? 'messages' : key === 'rule' ? 'logic' : 'build' );
	} );
	const { history, doc, change, dirty, meta, issues, busy, save, publish } = state;
	useStates( doc.fields );

	useEffect( () => {
		const onKey = ( e ) => {
			if ( ! ( e.ctrlKey || e.metaKey ) ) {
				return;
			}
			const key = e.key.toLowerCase();
			const typing = e.target.closest && e.target.closest( 'input:not([type="checkbox"]):not([type="radio"]), textarea' );
			if ( key === 's' ) {
				e.preventDefault();
				save();
			} else if ( key === 'z' && ! typing ) {
				e.preventDefault();
				( e.shiftKey ? history.redo : history.undo )();
			}
		};
		window.addEventListener( 'keydown', onKey );
		return () => window.removeEventListener( 'keydown', onKey );
	} );

	const goTo = ( issue ) => {
		const field = doc.fields.find( ( f ) => f.key === issue.field );
		const where = issue.where || '';
		// A choice that is gone is put right where it is still compared with.
		const rules = issue.code === 'missing_option' && doc.fields.find( ( f ) => where === 'field.' + f.key );
		if ( issue.code === 'missing_option' && ! rules && where ) {
			setTab( where.startsWith( 'settings.' ) ? 'settings' : 'messages' );
		} else if ( rules ) {
			setSelected( rules.id );
			setTab( 'logic' );
		} else if ( issue.code === 'bad_number' && ! field ) {
			setTab( String( issue.setting ).startsWith( 'copy.' ) ? 'messages' : 'settings' );
		} else if ( field ) {
			setSelected( field.id );
			setTab( /circular|missing_field/.test( issue.code ) ? 'logic' : 'build' );
			speak( sprintf( __( 'Showing the field %s', 'openforms' ), field.label || field.key ) );
		} else if ( issue.code === 'missing_translations' ) {
			setTab( 'languages' );
		} else if ( where === 'settings.copy' ) {
			setTab( 'messages' );
		} else {
			setTab( issue.code === 'no_input' ? 'build' : 'messages' );
		}
	};
	const untranslated = ( doc.languages || [] ).filter( ( l ) => l !== doc.language ).reduce( ( n, l ) => n + missing( doc, l ).length, 0 );
	const status = STATUS()[ meta.status ] || STATUS().draft;
	const tabs = [
		{ id: 'build', label: __( 'Build', 'openforms' ), icon: 'forms' },
		{ id: 'logic', label: __( 'Logic', 'openforms' ), icon: 'logic' },
		{ id: 'messages', label: __( 'Messages', 'openforms' ), icon: 'mail' },
		{ id: 'languages', label: __( 'Languages', 'openforms' ), icon: 'languages', count: untranslated },
		{ id: 'look', label: __( 'Look', 'openforms' ), icon: 'palette' },
		{ id: 'settings', label: __( 'Settings', 'openforms' ), icon: 'settings' },
	];
	const Panel = { build: Build, logic: Logic, messages: Messages, languages: Languages, look: Look, settings: FormSettings }[ tab ] || Build;
	const unpublished = dirty || meta.status !== 'published' || meta.changed;
	// A form nobody has touched is not wrong yet.
	const quiet = ! touched && ! history.canUndo && ! history.canRedo && ! doc.fields.length;

	return (
		<div className={ `of-editor of-editor--${ tab }` }>
			<div className="of-editor__bar">
				<Button kind="ghost" icon="back" className="of-flip" href={ screen( 'openforms' ) } aria-label={ __( 'Back to all forms', 'openforms' ) } />
				<h1 className="screen-reader-text">{ __( 'Edit form', 'openforms' ) }</h1>
				<input className="of-editor__title" value={ doc.title || '' } aria-label={ __( 'Form name', 'openforms' ) } onChange={ ( e ) => change( { ...doc, title: e.target.value }, 'title' ) } />
				<div className="of-editor__status">
					<Badge tone={ status.tone }>{ status.label }</Badge>
					<span className="of-editor__state" role="status">
						{ dirty ? __( 'Not saved', 'openforms' ) : meta.changed && meta.status === 'published' ? __( 'Saved, not published', 'openforms' ) : '' }
					</span>
				</div>
				<div className="of-editor__actions">
					<Button kind="ghost" icon="undo" className="of-flip" disabled={ ! history.canUndo } onClick={ history.undo } aria-label={ __( 'Undo', 'openforms' ) } title={ __( 'Undo', 'openforms' ) } />
					<Button kind="ghost" icon="redo" className="of-flip" disabled={ ! history.canRedo } onClick={ history.redo } aria-label={ __( 'Redo', 'openforms' ) } title={ __( 'Redo', 'openforms' ) } />
					<Button icon="preview" onClick={ async () => ( await state.beforePreview() ) && setPreview( true ) }><span className="of-editor__wide">{ __( 'Preview', 'openforms' ) }</span><span className="screen-reader-text of-editor__narrow">{ __( 'Preview', 'openforms' ) }</span></Button>
					<Button kind="ghost" icon="info" className="of-editor__wide" onClick={ () => setSheet( true ) } aria-label={ __( 'Keyboard shortcuts', 'openforms' ) } title={ __( 'Keyboard shortcuts', 'openforms' ) } />
					{ meta.status === 'published' && <Button icon="check" onClick={ () => setSteps( true ) } title={ __( 'Next steps', 'openforms' ) }><span className="of-editor__wide">{ __( 'Next steps', 'openforms' ) }</span><span className="screen-reader-text of-editor__narrow">{ __( 'Next steps', 'openforms' ) }</span></Button> }
					<Button title={ __( 'Save (Ctrl+S)', 'openforms' ) } aria-keyshortcuts="Control+S Meta+S" onClick={ save } busy={ busy === 'save' } disabled={ ! dirty && ! waiting }>{ __( 'Save', 'openforms' ) }</Button>
					<Button kind="primary" onClick={ () => {
						setTouched( true );
						publish();
					} } busy={ busy === 'publish' } disabled={ ! unpublished && ! waiting }>{ __( 'Publish', 'openforms' ) }</Button>
				</div>
			</div>
			<Tabs tabs={ tabs } value={ tab } onChange={ setTab } label={ __( 'Parts of the form', 'openforms' ) } />
			<Issues issues={ quiet ? [] : issues } onGo={ goTo } />
			<div className="of-editor__body" role="tabpanel" aria-label={ ( tabs.find( ( t ) => t.id === tab ) || tabs[ 0 ] ).label }>
				<Panel doc={ doc } change={ change } selected={ selected } setSelected={ setSelected } formId={ form.id } setTab={ setTab } published={ meta.version > 0 } dirty={ dirty } issues={ issues } />
			</div>
			{ preview && <Preview formId={ form.id } title={ doc.title } onClose={ () => setPreview( false ) } /> }
			{ ( state.published || steps ) && <InsertDialog next formId={ form.id } title={ doc.title } onClose={ () => {
				setSteps( false );
				state.closePublished();
			} } /> }
			{ sheet && <Shortcuts onClose={ () => setSheet( false ) } /> }
			{ state.conflict && (
				<Modal title={ __( 'This form was changed elsewhere', 'openforms' ) } size="small" neutral onClose={ state.closeConflict } error={ state.conflict.error } footer={ (
					<Fragment>
						<Button onClick={ state.loadTheirs }>{ __( 'Load that version', 'openforms' ) }</Button>
						<Button onClick={ state.keepMine }>{ __( 'Keep mine', 'openforms' ) }</Button>
					</Fragment>
				) }>
					<p>{ __( 'Someone saved it after you opened it, perhaps in another tab. Loading that version can be undone with Undo; keeping yours overwrites theirs.', 'openforms' ) }</p>
				</Modal>
			) }
		</div>
	);
}
