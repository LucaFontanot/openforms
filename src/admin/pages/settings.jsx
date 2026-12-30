import { h, Fragment, useState, useEffect, __, sprintf } from '../wp';
import { Roles } from './settings-roles';
import { Assistants, Services } from './settings-services';
import { boot, get, put, post } from '../api';
import { useLoad, useDraft, setIn, errorText, changes, applyChanges } from '../hooks';
import { Page, Section, Button, Tabs, useTab, Loaded, SaveBar, Text, Num, Switch, Choice, Notice, toast } from '../ui';
import { DesignControls, DesignSample } from '../design';
import { RetentionWarning } from '../retention';
import { isWhole } from '../editor/number';

const asObject = ( v ) => ( ! v || Array.isArray( v ) ? {} : v );
const normalize = ( data ) => {
	const s = data.settings || data;
	return { ...s, design: asObject( s.design ), mail: asObject( s.mail ), spam: asObject( s.spam ), privacy: asObject( s.privacy ) };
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
	const [ test, setTest ] = useState( boot().user.email );
	const [ sending, setSending ] = useState( false );
	const [ result, setResult ] = useState( null );
	// An error may open "More options"; only the person closes it.
	const [ opened, setOpened ] = useState( false );
	const [ services, setServices ] = useState( [] );
	useEffect( () => {
		get( '/integrations' ).then( setServices, () => {} );
	}, [] );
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
		// Only the keys the person changed: another tab may have changed the others.
		const mine = changes( base, value );
		if ( mine.design ) {
			// The server takes the design whole, so theirs is read first and mine laid on it.
			mine.design = applyChanges( normalize( await get( '/settings' ) ).design, mine.design );
		}
		return normalize( await put( '/settings', mine ) );
	} );
	const set = ( path, value ) => setDraft( ( d ) => setIn( d, path, value ) );
	const { mail, spam, privacy, ai } = draft;
	const errors = spamErrors( spam );
	const wrong = Object.keys( errors ).length > 0;
	useEffect( () => {
		if ( wrong ) {
			setOpened( true );
		}
	}, [ wrong ] );
	const level = LEVELS().find( ( l ) => Object.entries( l.numbers ).every( ( [ k, v ] ) => Number( spam[ k ] ) === v ) );

	const sendTest = async () => {
		setSending( true );
		setResult( null );
		try {
			const out = await post( '/mail/test', { to: test } );
			const failed = out && ( out.status === 'failed' || out.sent === false || out.ok === false );
			setResult( failed ? { tone: 'fail', text: out.error || out.message || __( 'The site could not send the message.', 'openforms' ) } : { tone: 'ok', text: sprintf( __( 'The site accepted the message for %s. Check that it arrived, spam folder included.', 'openforms' ), test ) } );
		} catch ( e ) {
			setResult( { tone: 'fail', text: errorText( e ) } );
		} finally {
			setSending( false );
		}
	};

	return (
		<Page title={ __( 'Settings', 'openforms' ) } wide={ tab === 'design' }>
			<Tabs label={ __( 'Settings', 'openforms' ) } value={ tab } onChange={ setTab } tabs={ [
				{ id: 'design', label: __( 'Design', 'openforms' ), icon: 'palette' },
				{ id: 'email', label: __( 'E-mail', 'openforms' ), icon: 'mail' },
				{ id: 'spam', label: __( 'Spam', 'openforms' ), icon: 'shield' },
				{ id: 'privacy', label: __( 'Privacy and data', 'openforms' ), icon: 'privacy' },
				{ id: 'roles', label: __( 'Who can do what', 'openforms' ), icon: 'shield' },
				...( ai ? [ { id: 'assistants', label: __( 'AI assistants', 'openforms' ), icon: 'logic' } ] : [] ),
				...( services.length ? [ { id: 'integrations', label: __( 'Integrations', 'openforms' ), icon: 'plus' } ] : [] ),
			] } />
			{ tab === 'assistants' && ai && <Assistants ai={ ai } set={ set } /> }
			{ tab === 'roles' && <Roles /> }
			{ tab === 'integrations' && <Services list={ services } /> }
			{ tab === 'design' && (
				<div className="of-look">
					<div>
						<Section title={ __( 'Design of all forms', 'openforms' ) } intro={ __( 'Each form and each block can change this. Leave everything on “Theme” to look like the rest of your site.', 'openforms' ) }>
							<DesignControls value={ draft.design } onChange={ ( design ) => set( 'design', design ) } />
						</Section>
						<Section title={ __( 'Styles', 'openforms' ) }>
							<Switch label={ __( 'Load the OpenForms style sheet', 'openforms' ) } help={ __( 'Turn off only if your theme styles forms by itself.', 'openforms' ) } checked={ draft.css } onChange={ ( v ) => set( 'css', v ) } />
						</Section>
					</div>
					<DesignSample design={ draft.design } />
				</div>
			) }
			{ tab === 'email' && (
				<Fragment>
					<Section title={ __( 'Who the e-mails come from', 'openforms' ) } intro={ __( 'Leave empty to use what WordPress uses. The address should belong to your domain, or messages may be treated as spam.', 'openforms' ) }>
						<div className="of-grid">
							<Text label={ __( 'Sender name', 'openforms' ) } value={ mail.from_name } onChange={ ( v ) => set( 'mail.from_name', v ) } />
							<Text label={ __( 'Sender address', 'openforms' ) } type="email" value={ mail.from_email } onChange={ ( v ) => set( 'mail.from_email', v ) } />
						</div>
					</Section>
					<Section title={ __( 'Send a test', 'openforms' ) } intro={ dirty ? __( 'Save your changes first: the test uses the saved sender.', 'openforms' ) : __( 'Check that this site can send e-mail.', 'openforms' ) }>
						<div className="of-row of-row--end">
							<Text label={ __( 'Send it to', 'openforms' ) } type="email" value={ test } onChange={ setTest } />
							<Button icon="mail" busy={ sending } onClick={ sendTest }>{ __( 'Send test e-mail', 'openforms' ) }</Button>
						</div>
						<div role="status">{ result && <Notice tone={ result.tone }>{ result.text }</Notice> }</div>
					</Section>
				</Fragment>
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
