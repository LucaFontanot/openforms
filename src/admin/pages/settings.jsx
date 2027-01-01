import { h, Fragment, useState, useEffect, __ } from '../wp';
import { MailSettings } from './settings-mail';
import { Roles } from './settings-roles';
import { Assistants } from './settings-services';
import { get, put } from '../api';
import { useLoad, useDraft, setIn, errorText, changes, applyChanges } from '../hooks';
import { Page, Section, Button, Tabs, useTab, Loaded, SaveBar, Num, Switch, Choice, Notice, toast } from '../ui';
import { SiteDesign } from '../design';
import { RetentionWarning } from '../retention';
import { isWhole } from '../editor/number';

const asObject = ( v ) => ( ! v || Array.isArray( v ) ? {} : v );
const normalize = ( data ) => {
	const s = data.settings || data;
	return { ...s, design: asObject( s.design ), mail: asObject( s.mail ), spam: asObject( s.spam ), privacy: asObject( s.privacy ), stats: asObject( s.stats ) };
};

const LEVELS = () => [
	{ value: 'relaxed', label: __( 'Relaxed', 'openforms' ), numbers: { challenge: 45, quarantine: 80, min_seconds: 2 }, help: __( 'Lets more through. For forms that rarely get spam.', 'openforms' ) },
	{ value: 'normal', label: __( 'Normal', 'openforms' ), numbers: { challenge: 30, quarantine: 60, min_seconds: 3 }, help: __( 'Good for most sites.', 'openforms' ) },
	{ value: 'strict', label: __( 'Strict', 'openforms' ), numbers: { challenge: 20, quarantine: 40, min_seconds: 4 }, help: __( 'Holds back more. Look into the quarantine now and then.', 'openforms' ) },
];

const spamErrors = ( spam ) => {
	const out = {};
	const within = ( v, min, max ) => isWhole( v ) && v >= min && v <= max;
	if ( ! within( spam.quarantine, 20, 100 ) ) {
		out.quarantine = __( 'From 20 to 100.', 'openforms' );
	}
	if ( ! within( spam.challenge, 10, 100 ) ) {
		out.challenge = __( 'From 10 to 100.', 'openforms' );
	} else if ( Number( spam.challenge ) > Number( spam.quarantine ) ) {
		out.challenge = __( 'Not above the quarantine number.', 'openforms' );
	}
	if ( ! within( spam.min_seconds, 0, 60 ) ) {
		out.min_seconds = __( 'From 0 to 60.', 'openforms' );
	}
	return out;
};

function Form( { saved } ) {
	const [ tab, setTab ] = useTab( 'design' );
	// An error may open "More options"; only the person closes it.
	const [ opened, setOpened ] = useState( false );
	const { draft, setDraft, dirty, saving, save, discard } = useDraft( saved, async ( value, base ) => {
		if ( Object.keys( spamErrors( value.spam ) ).length ) {
			window.location.hash = 'spam';
			setOpened( true );
			throw new Error( __( 'Fix the spam numbers first.', 'openforms' ) );
		}
		if ( ! isWhole( value.privacy.retention_days ?? 0 ) ) {
			window.location.hash = 'privacy';
			throw new Error( __( 'Write the number of days as a whole number.', 'openforms' ) );
		}
		if ( ! isWhole( value.stats.keep_days ?? 0 ) ) {
			window.location.hash = 'privacy';
			throw new Error( __( 'Write the number of days as a whole number.', 'openforms' ) );
		}
		// Only the keys the person changed: another tab may have changed the others.
		const mine = changes( base, value );
		if ( mine.design ) {
			// The server takes the design whole, so theirs is read first and mine laid on it.
			mine.design = applyChanges( normalize( await get( '/settings' ) ).design, mine.design );
		}
		return normalize( await put( '/settings', mine ) );
	} );
	const set = ( path, value ) => setDraft( ( d ) => setIn( d, path, value ) );
	const { mail, spam, privacy, stats, ai } = draft;
	const errors = spamErrors( spam );
	const wrong = Object.keys( errors ).length > 0;
	useEffect( () => {
		if ( wrong ) {
			setOpened( true );
		}
	}, [ wrong ] );
	const level = LEVELS().find( ( l ) => Object.entries( l.numbers ).every( ( [ k, v ] ) => Number( spam[ k ] ) === v ) );

	return (
		<Page title={ __( 'Settings', 'openforms' ) } wide={ tab === 'design' }>
			<Tabs label={ __( 'Settings', 'openforms' ) } value={ tab } onChange={ setTab } tabs={ [
				{ id: 'design', label: __( 'Design', 'openforms' ), icon: 'palette' },
				{ id: 'email', label: __( 'E-mail', 'openforms' ), icon: 'mail' },
				{ id: 'spam', label: __( 'Spam', 'openforms' ), icon: 'shield' },
				{ id: 'privacy', label: __( 'Privacy and data', 'openforms' ), icon: 'privacy' },
				{ id: 'roles', label: __( 'Who can do what', 'openforms' ), icon: 'shield' },
				...( ai ? [ { id: 'assistants', label: __( 'AI assistants', 'openforms' ), icon: 'logic' } ] : [] ),
			] } />
			{ tab === 'assistants' && ai && <Assistants ai={ ai } set={ set } /> }
			{ tab === 'roles' && <Roles /> }
			{ tab === 'design' && <SiteDesign draft={ draft } set={ set } /> }
			{ tab === 'email' && (
				<MailSettings mail={ mail } set={ set } dirty={ dirty } />
			) }
			{ tab === 'spam' && (
				<Section title={ __( 'How strict the spam filter is', 'openforms' ) } intro={ __( 'Every entry gets points for suspicious signs: a form filled in faster than a person can, many links, a filled hidden field. Suspicious ones wait in quarantine; nothing is thrown away.', 'openforms' ) }>
					<div className="of-stack">
						{ draft.proxy_suspected && <Notice tone="warn">{ __( 'All visitors seem to come from the same address, probably because your site is behind a proxy. Ask your host to pass on the visitor’s address.', 'openforms' ) }</Notice> }
						{ ( draft.issues || [] ).filter( ( i ) => String( i.setting ).startsWith( 'spam.' ) ).map( ( i ) => <Notice key={ i.setting } tone="warn">{ i.message }</Notice> ) }
						<div className="of-spam-levels"><Choice tiles label={ __( 'Level', 'openforms' ) } value={ level ? level.value : '' } onChange={ ( v ) => setDraft( ( d ) => ( { ...d, spam: { ...d.spam, ...LEVELS().find( ( l ) => l.value === v ).numbers } } ) ) } options={ LEVELS().map( ( l ) => ( { value: l.value, label: l.label, help: l.help } ) ) } /></div>
						{ ! level && <p className="of-muted" role="status">{ __( 'You are using your own numbers, under More options.', 'openforms' ) }</p> }
						<Switch label={ __( 'Learn from my decisions', 'openforms' ) } help={ __( 'When you mark an entry as spam or not spam, the filter remembers the words. It starts to use them after 10 examples of each.', 'openforms' ) } checked={ spam.learn } onChange={ ( v ) => set( 'spam.learn', v ) } />
						<Choice label={ __( 'E-mail me when something new is in quarantine', 'openforms' ) } value={ spam.digest } onChange={ ( v ) => set( 'spam.digest', v ) } options={ [ { value: 'daily', label: __( 'Once a day', 'openforms' ) }, { value: 'off', label: __( 'Never', 'openforms' ) } ] } />
						<details className="of-more" open={ opened } onToggle={ ( e ) => setOpened( e.target.open ) }>
							<summary>{ __( 'More options', 'openforms' ) }</summary>
							<div className="of-stack">
								<Num label={ __( 'Ask the browser for a silent check from this many points', 'openforms' ) } help={ __( 'The visitor does nothing: their browser does a short calculation. Without JavaScript the entry goes to quarantine.', 'openforms' ) } error={ errors.challenge } min="10" max="100" value={ spam.challenge } onChange={ ( v ) => set( 'spam.challenge', v ) } />
								<Num label={ __( 'Put in quarantine from this many points', 'openforms' ) } help={ __( 'Lower is stricter.', 'openforms' ) } error={ errors.quarantine } min="20" max="100" value={ spam.quarantine } onChange={ ( v ) => set( 'spam.quarantine', v ) } />
								<Num label={ __( 'Fewest seconds a person needs to fill in a form', 'openforms' ) } error={ errors.min_seconds } min="0" max="60" value={ spam.min_seconds } onChange={ ( v ) => set( 'spam.min_seconds', v ) } />
								{ draft.proxy_suspected && <p className="of-muted">{ __( 'For developers: the filter openforms_client_ip receives REMOTE_ADDR and returns the visitor’s address.', 'openforms' ) }</p> }
							</div>
						</details>
					</div>
				</Section>
			) }
			{ tab === 'privacy' && (
				<Fragment>
					<Section title={ __( 'Privacy', 'openforms' ) } intro={ __( 'These apply to every form that does not say otherwise.', 'openforms' ) }>
						<div className="of-stack">
							<Num label={ __( 'Delete entries after this many days', 'openforms' ) } help={ __( '0 keeps them until you delete them.', 'openforms' ) } min="0" value={ privacy.retention_days } onChange={ ( v ) => set( 'privacy.retention_days', v ) } />
							<RetentionWarning days={ privacy.retention_days } />
							<Switch label={ __( 'Keep the IP address with each entry', 'openforms' ) } help={ __( 'An IP address is personal data. Keep it only if you have a reason, and say so in your privacy policy.', 'openforms' ) } checked={ privacy.store_ip } onChange={ ( v ) => set( 'privacy.store_ip', v ) } />
						</div>
					</Section>
					<Section title={ __( 'Statistics', 'openforms' ) } intro={ __( 'How many people see, start and send your forms. No cookies, no addresses, nothing about a single person: only numbers for each day.', 'openforms' ) }>
						<div className="of-stack">
							<Switch label={ __( 'Count views, starts and sent forms', 'openforms' ) } help={ __( 'Each form can be left out in its own settings.', 'openforms' ) } checked={ stats.enabled ?? true } onChange={ ( v ) => set( 'stats.enabled', v ) } />
							<Num label={ __( 'Delete the numbers after this many days', 'openforms' ) } help={ __( '0 keeps them as long as the form.', 'openforms' ) } min="0" value={ stats.keep_days } onChange={ ( v ) => set( 'stats.keep_days', v ) } />
						</div>
					</Section>
					<Section title={ __( 'When the plugin is removed', 'openforms' ) }>
						<Switch label={ __( 'Delete all forms and entries', 'openforms' ) } help={ __( 'Off: your data stays in the database, ready if you install the plugin again.', 'openforms' ) } checked={ draft.delete_data } onChange={ ( v ) => set( 'delete_data', v ) } />
					</Section>
				</Fragment>
			) }
			<SaveBar dirty={ dirty } saving={ saving } onSave={ save } onDiscard={ discard } />
		</Page>
	);
}

export function SiteSettings() {
	const state = useLoad( '/settings' );
	return <Loaded state={ state }>{ ( data ) => <Form saved={ normalize( data ) } /> }</Loaded>;
}
