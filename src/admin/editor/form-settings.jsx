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
		{ id: 'words', icon: 'forms', label: __( 'Buttons and pages', 'liberonda-forms' ) },
		{ id: 'labels', icon: 'text', label: __( 'Labels', 'liberonda-forms' ) },
		{ id: 'limits', icon: 'time', label: __( 'Opening and limits', 'liberonda-forms' ), on: limited || limitsOn( s ) },
		{ id: 'drafts', icon: 'save', label: __( 'Save and continue later', 'liberonda-forms' ), on: draftsOn( s ) },
		{ id: 'privacy', icon: 'privacy', label: __( 'Privacy', 'liberonda-forms' ), on: privacy.store_ip || Number( privacy.retention_days ) > 0 },
		{ id: 'spam', icon: 'shield', label: __( 'Spam', 'liberonda-forms' ) },
		{ id: 'data', icon: 'split', label: __( 'History', 'liberonda-forms' ) },
	];
	const go = ( id ) => {
		setAt( id );
		const el = document.getElementById( 'lbf-a-set-' + id );
		el.scrollIntoView( { block: 'start', behavior: window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ? 'auto' : 'smooth' } );
		el.focus( { preventScroll: true } );
	};
	const box = ( id, children ) => <div id={ 'lbf-a-set-' + id } tabIndex={ -1 } className="lbf-a-formsettings__part">{ children }</div>;
	return (
		<div className="lbf-a-page lbf-a-formsettings">
			<nav aria-label={ __( 'Form settings', 'liberonda-forms' ) }>
				<ul>{ parts.map( ( p ) => <li key={ p.id }><button type="button" className={ cx( at === p.id && 'is-on' ) } aria-current={ at === p.id || undefined } onClick={ () => go( p.id ) }><Icon name={ p.icon } size={ 18 } /><span>{ p.label }</span>{ p.on && <i title={ __( 'In use', 'liberonda-forms' ) } /> }</button></li> ) }</ul>
			</nav>
			<div className="lbf-a-formsettings__main">
				{ box( 'words', (
					<Section title={ __( 'Buttons and pages', 'liberonda-forms' ) } intro={ __( 'You can also click a button on the form and rewrite it there.', 'liberonda-forms' ) }>
						<div className="lbf-a-grid">
							<Text label={ __( 'Send button', 'liberonda-forms' ) } value={ s.submit } onChange={ ( v ) => set( { submit: v }, 'submit' ) } />
							<Text label={ __( 'Next button', 'liberonda-forms' ) } help={ pages ? undefined : __( 'Used when the form has more pages.', 'liberonda-forms' ) } value={ s.next } onChange={ ( v ) => set( { next: v }, 'next' ) } />
							<Text label={ __( 'Back button', 'liberonda-forms' ) } value={ s.back } onChange={ ( v ) => set( { back: v }, 'back' ) } />
						</div>
						<div className="lbf-a-stack lbf-a-mt">
							<Choice tiles label={ __( 'Progress between pages', 'liberonda-forms' ) } value={ s.progress } onChange={ ( v ) => set( { progress: v } ) } options={ [
								[ 'none', __( 'None', 'liberonda-forms' ) ],
								[ 'bar', __( 'Bar', 'liberonda-forms' ) ],
								[ 'percent', __( 'Percent', 'liberonda-forms' ) ],
								[ 'steps', __( 'Numbered steps', 'liberonda-forms' ) ],
								[ 'dots', __( 'Dots', 'liberonda-forms' ) ],
								[ 'tabs', __( 'Tabs', 'liberonda-forms' ) ],
							].map( ( [ value, label ] ) => ( { value, label, art: <ProgressSketch name={ value } /> } ) ) } />
						</div>
					</Section>
				) ) }
				{ box( 'labels', (
					<Section title={ __( 'Labels', 'liberonda-forms' ) } intro={ __( 'Each field can do otherwise, under Style.', 'liberonda-forms' ) }>
						<div className="lbf-a-stack">
							<Choice label={ __( 'Label position', 'liberonda-forms' ) } value={ s.label_position } onChange={ ( v ) => set( { label_position: v } ) } options={ [ { value: 'top', label: __( 'Above', 'liberonda-forms' ) }, { value: 'side', label: __( 'Beside', 'liberonda-forms' ) }, { value: 'inside', label: __( 'Inside the box', 'liberonda-forms' ) }, { value: 'hidden', label: __( 'Hidden', 'liberonda-forms' ) } ] } />
							<Switch label={ __( 'Mark required fields with an asterisk', 'liberonda-forms' ) } checked={ s.required_mark } onChange={ ( v ) => set( { required_mark: v } ) } />
						</div>
					</Section>
				) ) }
				{ box( 'limits', (
					<Section title={ __( 'Opening and limits', 'liberonda-forms' ) } actions={ limited ? <Badge tone="warn">{ __( 'In use', 'liberonda-forms' ) }</Badge> : null } intro={ __( 'Close the form by itself after a date or a number of entries.', 'liberonda-forms' ) }>
						<div className="lbf-a-stack">
							<div className="lbf-a-grid">
								<Moment label={ __( 'Open from', 'liberonda-forms' ) } timeLabel={ __( 'Opening time', 'liberonda-forms' ) } value={ limit.from } onChange={ ( v ) => set( { limit: { ...limit, from: v } } ) } />
								<Moment label={ __( 'Open until', 'liberonda-forms' ) } timeLabel={ __( 'Closing time', 'liberonda-forms' ) } value={ limit.until } onChange={ ( v ) => set( { limit: { ...limit, until: v } } ) } />
							</div>
							<Num label={ __( 'Stop after this many entries', 'liberonda-forms' ) } help={ __( '0 means no limit.', 'liberonda-forms' ) } min="0" value={ limit.entries } onChange={ ( v ) => set( { limit: { ...limit, entries: v } }, 'lim' ) } />
							<Area label={ __( 'Message when the form is closed', 'liberonda-forms' ) } value={ limit.message } onChange={ ( v ) => set( { limit: { ...limit, message: v } }, 'limmsg' ) } />
						</div>
					</Section>
				) ) }
				<LimitSettings doc={ doc } change={ change } formId={ formId } />
				{ box( 'drafts', <DraftSettings doc={ doc } change={ change } formId={ formId } /> ) }
				{ box( 'privacy', (
					<Section title={ __( 'Privacy', 'liberonda-forms' ) }>
						<div className="lbf-a-stack">
							<Num label={ __( 'Delete entries after this many days', 'liberonda-forms' ) } help={ __( '0 means the rule of the site, set under Liberonda Forms, Settings.', 'liberonda-forms' ) } min="0" value={ privacy.retention_days } onChange={ ( v ) => set( { privacy: { ...privacy, retention_days: v } }, 'ret' ) } />
							{ formId && <RetentionWarning days={ privacy.retention_days } form={ formId } /> }
							<Switch label={ __( 'Keep the IP address with each entry', 'liberonda-forms' ) } help={ __( 'Off unless you need it. An IP address is personal data: say so in your privacy policy.', 'liberonda-forms' ) } checked={ privacy.store_ip } onChange={ ( v ) => set( { privacy: { ...privacy, store_ip: v } } ) } />
							<Switch label={ __( 'Count views, starts and sent forms', 'liberonda-forms' ) } help={ ( ( boot().modules || {} ).stats || {} ).enabled === false ? __( 'The statistics are off for the whole site: switch them on under Liberonda Forms, Settings.', 'liberonda-forms' ) : __( 'Anonymous numbers for each day, without cookies.', 'liberonda-forms' ) } checked={ ( s.stats || {} ).enabled ?? true } onChange={ ( v ) => set( { stats: { ...s.stats, enabled: v } } ) } />
						</div>
					</Section>
				) ) }
				{ box( 'spam', (
					<Section title={ __( 'Spam', 'liberonda-forms' ) }>
						<Switch label={ __( 'Check entries for spam', 'liberonda-forms' ) } help={ __( 'Suspicious entries wait in quarantine. Nothing is thrown away.', 'liberonda-forms' ) } checked={ spam.enabled } onChange={ ( v ) => set( { spam: { ...spam, enabled: v } } ) } />
					</Section>
				) ) }
				{ box( 'data', (
					<div className="lbf-a-stack">
						{ formId && <History formId={ formId } /> }
					</div>
				) ) }
			</div>
		</div>
	);
}
