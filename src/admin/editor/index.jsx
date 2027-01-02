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
	draft: { tone: 'neutral', label: __( 'Draft', 'liberonda-forms' ) },
	published: { tone: 'ok', label: __( 'Published', 'liberonda-forms' ) },
	closed: { tone: 'warn', label: __( 'Closed', 'liberonda-forms' ) },
} );

const stateText = ( dirty, auto, meta ) => {
	if ( auto === 'saving' ) {
		return __( 'Saving…', 'liberonda-forms' );
	}
	if ( dirty ) {
		return { stopped: __( 'Not saved: the form was changed elsewhere', 'liberonda-forms' ), failed: __( 'Not saved: the site did not answer', 'liberonda-forms' ) }[ auto ] || __( 'Not saved', 'liberonda-forms' );
	}
	return meta.changed && meta.status === 'published' ? __( 'Saved, not published', 'liberonda-forms' ) : auto === 'saved' ? __( 'Saved', 'liberonda-forms' ) : '';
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
			speak( sprintf( __( 'Showing the field %s', 'liberonda-forms' ), field.label || field.key ) );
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
		{ id: 'build', label: __( 'Build', 'liberonda-forms' ), icon: 'forms' },
		{ id: 'logic', label: __( 'Logic', 'liberonda-forms' ), icon: 'logic' },
		{ id: 'messages', label: __( 'E-mails', 'liberonda-forms' ), icon: 'mail' },
		{ id: 'after', label: __( 'After sending', 'liberonda-forms' ), icon: 'check' },
		{ id: 'payment', label: __( 'Payments', 'liberonda-forms' ), icon: 'payment' },
		{ id: 'integrations', label: __( 'Integrations', 'liberonda-forms' ), icon: 'split' },
		{ id: 'languages', label: __( 'Languages', 'liberonda-forms' ), icon: 'languages', count: untranslated },
		{ id: 'look', label: __( 'Design', 'liberonda-forms' ), icon: 'palette' },
		{ id: 'display', label: __( 'Display', 'liberonda-forms' ), icon: 'display' },
		{ id: 'settings', label: __( 'Settings', 'liberonda-forms' ), icon: 'settings' },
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
		{ icon: 'preview', label: __( 'Preview', 'liberonda-forms' ), run: look, narrow: true },
		{ icon: 'undo', label: __( 'Undo', 'liberonda-forms' ), run: history.undo, off: ! history.canUndo, narrow: true },
		{ icon: 'redo', label: __( 'Redo', 'liberonda-forms' ), run: history.redo, off: ! history.canRedo, narrow: true },
		{ icon: 'search', label: __( 'Find anything', 'liberonda-forms' ), run: () => setFinding( true ), narrow: true },
		{ icon: 'check', label: __( 'Next steps', 'liberonda-forms' ), run: () => setSteps( true ), show: meta.status === 'published' },
		{ icon: 'chart', label: __( 'Statistics', 'liberonda-forms' ), run: () => window.location.assign( screen( 'liberonda-forms-statistics', { form_id: form.id } ) ), show: boot().can.read_entries },
		{ icon: 'info', label: __( 'Keyboard shortcuts', 'liberonda-forms' ), run: () => setSheet( true ), wide: true },
	];

	return (
		<div className={ `lbf-a-editor lbf-a-editor--${ tab }` }>
			<div className="lbf-a-editor__bar">
				<Button kind="ghost" icon="back" className="lbf-a-flip" href={ screen( 'liberonda-forms' ) } aria-label={ __( 'Back to all forms', 'liberonda-forms' ) } />
				<h1 className="screen-reader-text">{ __( 'Edit form', 'liberonda-forms' ) }</h1>
				<span className="lbf-a-editor__name" data-text={ doc.title || '' }><input className="lbf-a-editor__title" size="1" value={ doc.title || '' } aria-label={ __( 'Form name', 'liberonda-forms' ) } onChange={ ( e ) => change( { ...doc, title: e.target.value }, 'title' ) } /></span>
				<div className="lbf-a-editor__status">
					<Badge tone={ status.tone }>{ status.label }</Badge>
					<Issues issues={ quiet ? [] : issues } open={ listed } setOpen={ setListed } onGo={ goTo } />
					<span className={ cx( 'lbf-a-editor__state', ! dirty && 'is-saved' ) } role="status">
						{ stateText( dirty, state.auto, meta ) }
					</span>
				</div>
				<div className="lbf-a-editor__actions">
					<Button kind="ghost" icon="undo" className="lbf-a-flip lbf-a-editor__wide" disabled={ ! history.canUndo } onClick={ history.undo } aria-label={ __( 'Undo', 'liberonda-forms' ) } title={ __( 'Undo', 'liberonda-forms' ) } />
					<Button kind="ghost" icon="redo" className="lbf-a-flip lbf-a-editor__wide" disabled={ ! history.canRedo } onClick={ history.redo } aria-label={ __( 'Redo', 'liberonda-forms' ) } title={ __( 'Redo', 'liberonda-forms' ) } />
					<Button kind="ghost" icon="search" className="lbf-a-editor__wide" onClick={ () => setFinding( true ) } aria-keyshortcuts="Control+/ Meta+/" aria-label={ __( 'Find anything in the editor', 'liberonda-forms' ) } title={ __( 'Find anything (Ctrl+/)', 'liberonda-forms' ) } />
					<Drop label={ _x( 'More', 'button with more actions', 'liberonda-forms' ) } width={ 240 } button={ ( p ) => <Button kind="ghost" icon="more" aria-label={ _x( 'More', 'button with more actions', 'liberonda-forms' ) } title={ _x( 'More', 'button with more actions', 'liberonda-forms' ) } { ...p } /> }>
						{ ( close ) => (
							<ul className="lbf-a-ready lbf-a-ready--icons">
								{ more.filter( ( m ) => m.show !== false ).map( ( m ) => (
									<li key={ m.icon } className={ m.narrow ? 'lbf-a-editor__narrow' : m.wide ? 'lbf-a-editor__wide' : undefined }><button type="button" disabled={ m.off } onClick={ () => {
										close();
										m.run();
									} }><Icon name={ m.icon } size={ 18 } />{ m.label }</button></li>
								) ) }
							</ul>
						) }
					</Drop>
					<Button icon="preview" className="lbf-a-editor__wide" onClick={ look } title={ __( 'Preview', 'liberonda-forms' ) }><span className="lbf-a-editor__word">{ __( 'Preview', 'liberonda-forms' ) }</span></Button>
					<Button title={ __( 'Save (Ctrl+S)', 'liberonda-forms' ) } aria-keyshortcuts="Control+S Meta+S" onClick={ save } busy={ busy === 'save' } disabled={ ! dirty && ! waiting }>{ __( 'Save', 'liberonda-forms' ) }</Button>
					<Button kind="primary" onClick={ goLive } busy={ busy === 'publish' } disabled={ ! unpublished && ! waiting }>{ __( 'Publish', 'liberonda-forms' ) }</Button>
				</div>
			</div>
			<Tabs tabs={ tabs } value={ tab } onChange={ setTab } label={ __( 'Parts of the form', 'liberonda-forms' ) } />
			<ExamplesNote formId={ form.id } />
			<div className="lbf-a-editor__body" role="tabpanel" aria-label={ ( tabs.find( ( t ) => t.id === tab ) || tabs[ 0 ] ).label }>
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
				<Modal title={ __( 'This form was changed elsewhere', 'liberonda-forms' ) } size="small" neutral onClose={ state.closeConflict } error={ state.conflict.error } footer={ (
					<Fragment>
						<Button onClick={ state.loadTheirs }>{ __( 'Load that version', 'liberonda-forms' ) }</Button>
						<Button onClick={ state.keepMine }>{ __( 'Keep mine', 'liberonda-forms' ) }</Button>
					</Fragment>
				) }>
					<p>{ __( 'Someone saved it after you opened it, perhaps in another tab. Loading that version can be undone with Undo; keeping yours overwrites theirs.', 'liberonda-forms' ) }</p>
				</Modal>
			) }
		</div>
	);
}
