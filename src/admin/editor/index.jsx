import { h, Fragment, useState, useEffect, __, _x, sprintf, speak } from '../wp';
import { Shortcuts } from './shortcuts';
import { boot, screen } from '../api';
import { useLoad } from '../hooks';
import { Button, Tabs, useTab, Loaded, Badge, Modal, Icon, cx } from '../ui';
import { Drop } from '../ui/popover';
import { missing } from './model';
import { flat } from './inside';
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
import { After, asked } from './after';
import { FormIntegrations } from './form-integrations';
import { DisplayTab } from './display';
import { PaymentTab } from './payment';
import { Preview } from './preview';
import { Issues } from './issues';
import { Commands } from './commands';
import { ExamplesNote } from '../examples-note';

export const STATUS = () => ( {
	draft: { tone: 'neutral', label: __( 'Draft', 'openforms' ) },
	published: { tone: 'ok', label: __( 'Published', 'openforms' ) },
	closed: { tone: 'warn', label: __( 'Closed', 'openforms' ) },
} );

const stateText = ( dirty, auto, meta ) => {
	if ( auto === 'saving' ) {
		return __( 'Saving…', 'openforms' );
	}
	if ( dirty ) {
		return { stopped: __( 'Not saved: the form was changed elsewhere', 'openforms' ), failed: __( 'Not saved: the site did not answer', 'openforms' ) }[ auto ] || __( 'Not saved', 'openforms' );
	}
	return meta.changed && meta.status === 'published' ? __( 'Saved, not published', 'openforms' ) : auto === 'saved' ? __( 'Saved', 'openforms' ) : '';
};

export function Editor( { id } ) {
	const state = useLoad( `/forms/${ id }` );
	return <Loaded state={ state }>{ ( form ) => <Workspace key={ form.id } form={ form } /> }</Loaded>;
}

function Workspace( { form } ) {
	const [ tab, showTab ] = useTab( 'build' );
	const [ selected, select ] = useState( null );
	// A pasted list still in its box is not left behind without a word.
	const setTab = ( next, part = '' ) => {
		if ( next === tab || leavePending() ) {
			setFocus( part ? { id: 'look-' + part, n: Date.now() } : null );
			showTab( next );
		}
	};
	const setSelected = ( next ) => ( next === selected || leavePending() ) && select( next );
	const waiting = usePending();
	const [ preview, setPreview ] = useState( false );
	const [ sheet, setSheet ] = useState( false );
	const [ finding, setFinding ] = useState( false );
	const [ focus, setFocus ] = useState( null );
	const [ steps, setSteps ] = useState( false );
	const [ touched, setTouched ] = useState( false );
	const [ listed, setListed ] = useState( false );
	const [ stopped, setStopped ] = useState( 0 );
	const state = useForm( form, ( field, key ) => {
		if ( field ) {
			setSelected( field.id );
		}
		setTab( key === 'setting' ? 'settings' : ! field ? 'messages' : key === 'rule' ? 'logic' : 'build' );
	} );
	const { history, doc, change, dirty, meta, issues, busy, save, publish } = state;
	const all = flat( doc.fields );
	useStates( all );
	// What stops the publishing is listed, not only counted.
	useEffect( () => {
		if ( stopped && issues.some( ( i ) => i.level === 'error' ) ) {
			setListed( true );
		}
	}, [ stopped ] );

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
			} else if ( key === '/' ) {
				e.preventDefault();
				setFinding( true );
			} else if ( key === 'z' && ! typing ) {
				e.preventDefault();
				( e.shiftKey ? history.redo : history.undo )();
			}
		};
		window.addEventListener( 'keydown', onKey );
		return () => window.removeEventListener( 'keydown', onKey );
	} );

	const goTo = ( issue ) => {
		const field = all.find( ( f ) => f.key === issue.field );
		const where = issue.where || '';
		// A choice that is gone is put right where it is still compared with.
		const rules = issue.code === 'missing_option' && all.find( ( f ) => where === 'field.' + f.key );
		if ( /^after_/.test( issue.code ) || /^(confirmation\.|settings\.(download|pdf|calendar|account|post|approval|front)\b)/.test( where ) ) {
			asked.part = /^after_/.test( issue.code ) ? issue.code.slice( 6 ) : ( /^settings\.(\w+)/.exec( where ) || [] )[ 1 ] || 'screen';
			setTab( 'after' );
		} else if ( /^settings\.(payment|display)\b/.test( where ) || /^(display|payment)_/.test( issue.code ) ) {
			setTab( where.startsWith( 'settings.payment' ) || /^payment_/.test( issue.code ) ? 'payment' : 'display' );
		} else if ( where.startsWith( 'integration.' ) || /^feed_/.test( issue.code ) ) {
			setTab( 'integrations' );
		} else if ( issue.code === 'missing_option' && ! rules && where ) {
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
		{ id: 'messages', label: __( 'E-mails', 'openforms' ), icon: 'mail' },
		{ id: 'after', label: __( 'After sending', 'openforms' ), icon: 'check' },
		{ id: 'payment', label: __( 'Payments', 'openforms' ), icon: 'payment' },
		{ id: 'integrations', label: __( 'Integrations', 'openforms' ), icon: 'split' },
		{ id: 'languages', label: __( 'Languages', 'openforms' ), icon: 'languages', count: untranslated },
		{ id: 'look', label: __( 'Design', 'openforms' ), icon: 'palette' },
		{ id: 'display', label: __( 'Display', 'openforms' ), icon: 'display' },
		{ id: 'settings', label: __( 'Settings', 'openforms' ), icon: 'settings' },
	];
	const Panel = { build: Build, logic: Logic, messages: Messages, after: After, payment: PaymentTab, display: DisplayTab, integrations: FormIntegrations, languages: Languages, look: Look, settings: FormSettings }[ tab ] || Build;
	const unpublished = dirty || meta.status !== 'published' || meta.changed;
	// A form nobody has touched is not wrong yet.
	const quiet = ! touched && ! history.canUndo && ! history.canRedo && ! doc.fields.length;

	const goLive = async () => {
		setTouched( true );
		if ( ! ( await publish() ) ) {
			setStopped( ( n ) => n + 1 );
		}
	};
	const look = async () => ( await state.beforePreview() ) && setPreview( true );
	// On a phone the small actions of the bar are here too.
	const more = [
		{ icon: 'preview', label: __( 'Preview', 'openforms' ), run: look, narrow: true },
		{ icon: 'undo', label: __( 'Undo', 'openforms' ), run: history.undo, off: ! history.canUndo, narrow: true },
		{ icon: 'redo', label: __( 'Redo', 'openforms' ), run: history.redo, off: ! history.canRedo, narrow: true },
		{ icon: 'search', label: __( 'Find anything', 'openforms' ), run: () => setFinding( true ), narrow: true },
		{ icon: 'check', label: __( 'Next steps', 'openforms' ), run: () => setSteps( true ), show: meta.status === 'published' },
		{ icon: 'chart', label: __( 'Statistics', 'openforms' ), run: () => window.location.assign( screen( 'openforms-statistics', { form_id: form.id } ) ), show: boot().can.read_entries },
		{ icon: 'info', label: __( 'Keyboard shortcuts', 'openforms' ), run: () => setSheet( true ), wide: true },
	];

	return (
		<div className={ `of-editor of-editor--${ tab }` }>
			<div className="of-editor__bar">
				<Button kind="ghost" icon="back" className="of-flip" href={ screen( 'openforms' ) } aria-label={ __( 'Back to all forms', 'openforms' ) } />
				<h1 className="screen-reader-text">{ __( 'Edit form', 'openforms' ) }</h1>
				<span className="of-editor__name" data-text={ doc.title || '' }><input className="of-editor__title" size="1" value={ doc.title || '' } aria-label={ __( 'Form name', 'openforms' ) } onChange={ ( e ) => change( { ...doc, title: e.target.value }, 'title' ) } /></span>
				<div className="of-editor__status">
					<Badge tone={ status.tone }>{ status.label }</Badge>
					<Issues issues={ quiet ? [] : issues } open={ listed } setOpen={ setListed } onGo={ goTo } />
					<span className={ cx( 'of-editor__state', ! dirty && 'is-saved' ) } role="status">
						{ stateText( dirty, state.auto, meta ) }
					</span>
				</div>
				<div className="of-editor__actions">
					<Button kind="ghost" icon="undo" className="of-flip of-editor__wide" disabled={ ! history.canUndo } onClick={ history.undo } aria-label={ __( 'Undo', 'openforms' ) } title={ __( 'Undo', 'openforms' ) } />
					<Button kind="ghost" icon="redo" className="of-flip of-editor__wide" disabled={ ! history.canRedo } onClick={ history.redo } aria-label={ __( 'Redo', 'openforms' ) } title={ __( 'Redo', 'openforms' ) } />
					<Button kind="ghost" icon="search" className="of-editor__wide" onClick={ () => setFinding( true ) } aria-keyshortcuts="Control+/ Meta+/" aria-label={ __( 'Find anything in the editor', 'openforms' ) } title={ __( 'Find anything (Ctrl+/)', 'openforms' ) } />
					<Drop label={ _x( 'More', 'button with more actions', 'openforms' ) } width={ 240 } button={ ( p ) => <Button kind="ghost" icon="more" aria-label={ _x( 'More', 'button with more actions', 'openforms' ) } title={ _x( 'More', 'button with more actions', 'openforms' ) } { ...p } /> }>
						{ ( close ) => (
							<ul className="of-ready of-ready--icons">
								{ more.filter( ( m ) => m.show !== false ).map( ( m ) => (
									<li key={ m.icon } className={ m.narrow ? 'of-editor__narrow' : m.wide ? 'of-editor__wide' : undefined }><button type="button" disabled={ m.off } onClick={ () => {
										close();
										m.run();
									} }><Icon name={ m.icon } size={ 18 } />{ m.label }</button></li>
								) ) }
							</ul>
						) }
					</Drop>
					<Button icon="preview" className="of-editor__wide" onClick={ look } title={ __( 'Preview', 'openforms' ) }><span className="of-editor__word">{ __( 'Preview', 'openforms' ) }</span></Button>
					<Button title={ __( 'Save (Ctrl+S)', 'openforms' ) } aria-keyshortcuts="Control+S Meta+S" onClick={ save } busy={ busy === 'save' } disabled={ ! dirty && ! waiting }>{ __( 'Save', 'openforms' ) }</Button>
					<Button kind="primary" onClick={ goLive } busy={ busy === 'publish' } disabled={ ! unpublished && ! waiting }>{ __( 'Publish', 'openforms' ) }</Button>
				</div>
			</div>
			<Tabs tabs={ tabs } value={ tab } onChange={ setTab } label={ __( 'Parts of the form', 'openforms' ) } />
			<ExamplesNote formId={ form.id } />
			<div className="of-editor__body" role="tabpanel" aria-label={ ( tabs.find( ( t ) => t.id === tab ) || tabs[ 0 ] ).label }>
				<Panel doc={ doc } change={ change } selected={ selected } setSelected={ setSelected } formId={ form.id } setTab={ setTab } published={ meta.version > 0 } dirty={ dirty } issues={ issues } focus={ focus } onPublish={ unpublished ? goLive : undefined } live={ meta.status === 'published' } />
			</div>
			{ preview && <Preview formId={ form.id } title={ doc.title } onClose={ () => setPreview( false ) } /> }
			{ ( state.published || steps ) && <InsertDialog next formId={ form.id } title={ doc.title } onClose={ () => {
				setSteps( false );
				state.closePublished();
			} } /> }
			{ finding && <Commands doc={ doc } tabs={ tabs } onClose={ () => setFinding( false ) } go={ { setTab, setSelected, change, save, publish, undo: history.undo, redo: history.redo, preview: look, shortcuts: () => setSheet( true ) } } selected={ selected } /> }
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
