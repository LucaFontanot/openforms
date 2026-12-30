import { h, useState, Fragment, __ } from '../wp';
import { Connections, History } from './connections';
import { Section, Text, Area, Switch, Choice, Select, Num } from '../ui';
import { RetentionWarning } from '../retention';

export function FormSettings( { doc, change, formId } ) {
	const s = doc.settings;
	const set = ( patch, tag ) => change( { ...doc, settings: { ...s, ...patch } }, tag );
	const limit = { entries: 0, from: '', until: '', message: '', ...s.limit };
	const privacy = { retention_days: 0, store_ip: false, ...s.privacy };
	const spam = { enabled: true, ...s.spam };
	const limited = ( limit.entries && limit.entries !== '0' ) || limit.from || limit.until;
	const [ opened, setOpened ] = useState( !! limited );
	return (
		<div className="of-page of-formsettings">
			<Section title={ __( 'Buttons and layout', 'openforms' ) }>
				<div className="of-grid">
					<Text label={ __( 'Send button', 'openforms' ) } value={ s.submit } onChange={ ( v ) => set( { submit: v }, 'submit' ) } />
					<Text label={ __( 'Next button', 'openforms' ) } help={ __( 'Used when the form has more pages.', 'openforms' ) } value={ s.next } onChange={ ( v ) => set( { next: v }, 'next' ) } />
					<Text label={ __( 'Back button', 'openforms' ) } value={ s.back } onChange={ ( v ) => set( { back: v }, 'back' ) } />
				</div>
				<div className="of-stack of-mt">
					<Choice label={ __( 'Progress between pages', 'openforms' ) } value={ s.progress } onChange={ ( v ) => set( { progress: v } ) } options={ [ { value: 'none', label: __( 'None', 'openforms' ) }, { value: 'bar', label: __( 'Bar', 'openforms' ) }, { value: 'steps', label: __( 'Numbered steps', 'openforms' ) } ] } />
					<Choice label={ __( 'Label position', 'openforms' ) } value={ s.label_position } onChange={ ( v ) => set( { label_position: v } ) } options={ [ { value: 'top', label: __( 'Above', 'openforms' ) }, { value: 'side', label: __( 'Beside', 'openforms' ) }, { value: 'inside', label: __( 'Inside the box', 'openforms' ) } ] } />
					<Switch label={ __( 'Mark required fields with an asterisk', 'openforms' ) } checked={ s.required_mark } onChange={ ( v ) => set( { required_mark: v } ) } />
				</div>
			</Section>
			<Section title={ __( 'Privacy', 'openforms' ) }>
				<div className="of-stack">
					<Num label={ __( 'Delete entries after this many days', 'openforms' ) } help={ __( '0 means the rule of the site, set under OpenForms, Settings.', 'openforms' ) } min="0" value={ privacy.retention_days } onChange={ ( v ) => set( { privacy: { ...privacy, retention_days: v } }, 'ret' ) } />
					{ formId && <RetentionWarning days={ privacy.retention_days } form={ formId } /> }
					<Switch label={ __( 'Keep the IP address with each entry', 'openforms' ) } help={ __( 'Off unless you need it. An IP address is personal data: say so in your privacy policy.', 'openforms' ) } checked={ privacy.store_ip } onChange={ ( v ) => set( { privacy: { ...privacy, store_ip: v } } ) } />
				</div>
			</Section>
			<Section title={ __( 'Spam', 'openforms' ) }>
				<Switch label={ __( 'Check entries for spam', 'openforms' ) } help={ __( 'Suspicious entries wait in quarantine. Nothing is thrown away.', 'openforms' ) } checked={ spam.enabled } onChange={ ( v ) => set( { spam: { ...spam, enabled: v } } ) } />
			</Section>
			<details className="of-section of-more" open={ opened } onToggle={ ( e ) => setOpened( e.target.open ) }>
				<summary>{ __( 'Limit when and how often the form can be sent', 'openforms' ) }</summary>
				<div className="of-stack">
					<Num label={ __( 'Stop after this many entries', 'openforms' ) } help={ __( '0 means no limit.', 'openforms' ) } min="0" value={ limit.entries } onChange={ ( v ) => set( { limit: { ...limit, entries: v } }, 'lim' ) } />
					<div className="of-grid">
						<Text label={ __( 'Open from', 'openforms' ) } type="date" value={ limit.from.slice( 0, 10 ) } onChange={ ( v ) => set( { limit: { ...limit, from: v } } ) } />
						<Text label={ __( 'Open until', 'openforms' ) } type="date" value={ limit.until.slice( 0, 10 ) } onChange={ ( v ) => set( { limit: { ...limit, until: v } } ) } />
					</div>
					<Area label={ __( 'Message when the form is closed', 'openforms' ) } value={ limit.message } onChange={ ( v ) => set( { limit: { ...limit, message: v } }, 'limmsg' ) } />
				</div>
			</details>
			<Connections doc={ doc } change={ change } />
			{ formId && <History formId={ formId } /> }
		</div>
	);
}
