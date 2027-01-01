// What belongs to the form as a whole and to no other tab.
import { h, useState, __ } from '../wp';
import { boot } from '../api';
import { History } from './connections';
import { Section, Text, Area, Switch, Choice, Num, Badge, Icon, cx } from '../ui';
import { RetentionWarning } from '../retention';
import { LimitSettings, Moment, limitsOn } from './limits';
import { DraftSettings, draftsOn } from './drafts';
import { ProgressSketch } from './display/kit';

export function FormSettings( { doc, change, formId } ) {
	const s = doc.settings;
	const set = ( patch, tag ) => change( { ...doc, settings: { ...s, ...patch } }, tag );
	const limit = { entries: 0, from: '', until: '', message: '', ...s.limit };
	const privacy = { retention_days: 0, store_ip: false, ...s.privacy };
	const spam = { enabled: true, ...s.spam };
	const limited = !! ( ( limit.entries && limit.entries !== '0' ) || limit.from || limit.until );
	const pages = doc.fields.some( ( f ) => f.type === 'page' );
	const [ at, setAt ] = useState( 'words' );
	const parts = [
		{ id: 'words', icon: 'forms', label: __( 'Buttons and pages', 'openforms' ) },
		{ id: 'labels', icon: 'text', label: __( 'Labels', 'openforms' ) },
		{ id: 'limits', icon: 'time', label: __( 'Opening and limits', 'openforms' ), on: limited || limitsOn( s ) },
		{ id: 'drafts', icon: 'save', label: __( 'Save and continue later', 'openforms' ), on: draftsOn( s ) },
		{ id: 'privacy', icon: 'privacy', label: __( 'Privacy', 'openforms' ), on: privacy.store_ip || Number( privacy.retention_days ) > 0 },
		{ id: 'spam', icon: 'shield', label: __( 'Spam', 'openforms' ) },
		{ id: 'data', icon: 'split', label: __( 'History', 'openforms' ) },
	];
	const go = ( id ) => {
		setAt( id );
		const el = document.getElementById( 'of-set-' + id );
		el.scrollIntoView( { block: 'start', behavior: window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ? 'auto' : 'smooth' } );
		el.focus( { preventScroll: true } );
	};
	const box = ( id, children ) => <div id={ 'of-set-' + id } tabIndex={ -1 } className="of-formsettings__part">{ children }</div>;
	return (
		<div className="of-page of-formsettings">
			<nav aria-label={ __( 'Form settings', 'openforms' ) }>
				<ul>{ parts.map( ( p ) => <li key={ p.id }><button type="button" className={ cx( at === p.id && 'is-on' ) } aria-current={ at === p.id || undefined } onClick={ () => go( p.id ) }><Icon name={ p.icon } size={ 18 } /><span>{ p.label }</span>{ p.on && <i title={ __( 'In use', 'openforms' ) } /> }</button></li> ) }</ul>
			</nav>
			<div className="of-formsettings__main">
				{ box( 'words', (
					<Section title={ __( 'Buttons and pages', 'openforms' ) } intro={ __( 'You can also click a button on the form and rewrite it there.', 'openforms' ) }>
						<div className="of-grid">
							<Text label={ __( 'Send button', 'openforms' ) } value={ s.submit } onChange={ ( v ) => set( { submit: v }, 'submit' ) } />
							<Text label={ __( 'Next button', 'openforms' ) } help={ pages ? undefined : __( 'Used when the form has more pages.', 'openforms' ) } value={ s.next } onChange={ ( v ) => set( { next: v }, 'next' ) } />
							<Text label={ __( 'Back button', 'openforms' ) } value={ s.back } onChange={ ( v ) => set( { back: v }, 'back' ) } />
						</div>
						<div className="of-stack of-mt">
							<Choice tiles label={ __( 'Progress between pages', 'openforms' ) } value={ s.progress } onChange={ ( v ) => set( { progress: v } ) } options={ [
								[ 'none', __( 'None', 'openforms' ) ],
								[ 'bar', __( 'Bar', 'openforms' ) ],
								[ 'percent', __( 'Percent', 'openforms' ) ],
								[ 'steps', __( 'Numbered steps', 'openforms' ) ],
								[ 'dots', __( 'Dots', 'openforms' ) ],
								[ 'tabs', __( 'Tabs', 'openforms' ) ],
							].map( ( [ value, label ] ) => ( { value, label, art: <ProgressSketch name={ value } /> } ) ) } />
						</div>
					</Section>
				) ) }
				{ box( 'labels', (
					<Section title={ __( 'Labels', 'openforms' ) } intro={ __( 'Each field can do otherwise, under Style.', 'openforms' ) }>
						<div className="of-stack">
							<Choice label={ __( 'Label position', 'openforms' ) } value={ s.label_position } onChange={ ( v ) => set( { label_position: v } ) } options={ [ { value: 'top', label: __( 'Above', 'openforms' ) }, { value: 'side', label: __( 'Beside', 'openforms' ) }, { value: 'inside', label: __( 'Inside the box', 'openforms' ) }, { value: 'hidden', label: __( 'Hidden', 'openforms' ) } ] } />
							<Switch label={ __( 'Mark required fields with an asterisk', 'openforms' ) } checked={ s.required_mark } onChange={ ( v ) => set( { required_mark: v } ) } />
						</div>
					</Section>
				) ) }
				{ box( 'limits', (
					<Section title={ __( 'Opening and limits', 'openforms' ) } actions={ limited ? <Badge tone="warn">{ __( 'In use', 'openforms' ) }</Badge> : null } intro={ __( 'Close the form by itself after a date or a number of entries.', 'openforms' ) }>
						<div className="of-stack">
							<div className="of-grid">
								<Moment label={ __( 'Open from', 'openforms' ) } timeLabel={ __( 'Opening time', 'openforms' ) } value={ limit.from } onChange={ ( v ) => set( { limit: { ...limit, from: v } } ) } />
								<Moment label={ __( 'Open until', 'openforms' ) } timeLabel={ __( 'Closing time', 'openforms' ) } value={ limit.until } onChange={ ( v ) => set( { limit: { ...limit, until: v } } ) } />
							</div>
							<Num label={ __( 'Stop after this many entries', 'openforms' ) } help={ __( '0 means no limit.', 'openforms' ) } min="0" value={ limit.entries } onChange={ ( v ) => set( { limit: { ...limit, entries: v } }, 'lim' ) } />
							<Area label={ __( 'Message when the form is closed', 'openforms' ) } value={ limit.message } onChange={ ( v ) => set( { limit: { ...limit, message: v } }, 'limmsg' ) } />
						</div>
					</Section>
				) ) }
				<LimitSettings doc={ doc } change={ change } formId={ formId } />
				{ box( 'drafts', <DraftSettings doc={ doc } change={ change } formId={ formId } /> ) }
				{ box( 'privacy', (
					<Section title={ __( 'Privacy', 'openforms' ) }>
						<div className="of-stack">
							<Num label={ __( 'Delete entries after this many days', 'openforms' ) } help={ __( '0 means the rule of the site, set under OpenForms, Settings.', 'openforms' ) } min="0" value={ privacy.retention_days } onChange={ ( v ) => set( { privacy: { ...privacy, retention_days: v } }, 'ret' ) } />
							{ formId && <RetentionWarning days={ privacy.retention_days } form={ formId } /> }
							<Switch label={ __( 'Keep the IP address with each entry', 'openforms' ) } help={ __( 'Off unless you need it. An IP address is personal data: say so in your privacy policy.', 'openforms' ) } checked={ privacy.store_ip } onChange={ ( v ) => set( { privacy: { ...privacy, store_ip: v } } ) } />
							<Switch label={ __( 'Count views, starts and sent forms', 'openforms' ) } help={ ( ( boot().modules || {} ).stats || {} ).enabled === false ? __( 'The statistics are off for the whole site: switch them on under OpenForms, Settings.', 'openforms' ) : __( 'Anonymous numbers for each day, without cookies.', 'openforms' ) } checked={ ( s.stats || {} ).enabled ?? true } onChange={ ( v ) => set( { stats: { ...s.stats, enabled: v } } ) } />
						</div>
					</Section>
				) ) }
				{ box( 'spam', (
					<Section title={ __( 'Spam', 'openforms' ) }>
						<Switch label={ __( 'Check entries for spam', 'openforms' ) } help={ __( 'Suspicious entries wait in quarantine. Nothing is thrown away.', 'openforms' ) } checked={ spam.enabled } onChange={ ( v ) => set( { spam: { ...spam, enabled: v } } ) } />
					</Section>
				) ) }
				{ box( 'data', (
					<div className="of-stack">
						{ formId && <History formId={ formId } /> }
					</div>
				) ) }
			</div>
		</div>
	);
}
