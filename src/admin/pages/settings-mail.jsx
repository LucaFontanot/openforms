// The e-mail part of the site settings: sender, look, mail server, checks.
import { h, Fragment, useState, useEffect, useRef, __, sprintf } from '../wp';
import { boot, get, post, put } from '../api';
import { errorText } from '../hooks';
import { Badge, Button, Choice, Notice, Num, Section, Select, Switch, Text, toast } from '../ui';
import { LookControls } from '../editor/mail/look';
import { Frame } from '../editor/mail/preview';
import { kit } from '../editor/mail/helpers';

function Brand( { brand, set } ) {
	const [ made, setMade ] = useState( null );
	const [ error, setError ] = useState( '' );
	const latest = useRef( 0 );
	useEffect( () => {
		const mine = ++latest.current;
		const wait = window.setTimeout( () => post( '/mail/brand', { brand } ).then( ( out ) => {
			if ( mine === latest.current ) {
				setMade( out );
				setError( '' );
			}
		}, ( e ) => mine === latest.current && setError( errorText( e ) ) ), made ? 400 : 0 );
		return () => window.clearTimeout( wait );
	}, [ JSON.stringify( brand ) ] );
	const one = ( key ) => ( v ) => set( 'mail.brand', { ...brand, [ key ]: v } );
	return (
		<Section title={ __( 'How your e-mails look', 'openforms' ) } intro={ __( 'For the e-mails of every form. A form, or a single e-mail, can still look different.', 'openforms' ) }>
			<div className="of-brand">
				<div className="of-stack">
					<LookControls value={ brand } onChange={ ( next ) => set( 'mail.brand', next ) } />
					<Text optional label={ __( 'Text at the bottom', 'openforms' ) } value={ brand.footer } onChange={ one( 'footer' ) } />
					<Text optional label={ __( 'Address of your organisation', 'openforms' ) } help={ __( 'In many countries messages to customers must carry it.', 'openforms' ) } value={ brand.address } onChange={ one( 'address' ) } />
					<details className="of-more" open={ Object.keys( kit().social ).some( ( k ) => brand[ k ] ) || undefined }>
						<summary>{ __( 'Social links', 'openforms' ) }</summary>
						<div className="of-grid">
							{ Object.entries( kit().social ).map( ( [ key, name ] ) => <Text key={ key } label={ name } type="url" dir="ltr" placeholder="https://" value={ brand[ key ] } onChange={ one( key ) } /> ) }
						</div>
					</details>
				</div>
				<div className="of-brand__see">
					{ error && <Notice tone="fail">{ error }</Notice> }
					{ made ? <Frame html={ made.html } title={ __( 'Example of an e-mail', 'openforms' ) } /> : <div className="of-mailstage" /> }
				</div>
			</div>
		</Section>
	);
}

function Server() {
	const [ data, setData ] = useState( null );
	const [ draft, setDraft ] = useState( null );
	const [ password, setPassword ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const take = ( out ) => {
		setData( out );
		setDraft( out.server );
		setPassword( '' );
	};
	useEffect( () => {
		get( '/mail/server' ).then( take, ( e ) => setError( errorText( e ) ) );
	}, [] );
	if ( ! draft ) {
		return error ? <Section title={ __( 'Mail server', 'openforms' ) }><Notice tone="fail">{ error }</Notice></Section> : null;
	}
	const set = ( patch ) => setDraft( { ...draft, ...patch } );
	const preset = data.presets.find( ( p ) => p.id === draft.preset );
	const pick = ( id ) => {
		const p = data.presets.find( ( x ) => x.id === id );
		set( p ? { preset: id, host: p.host, port: p.port, encryption: p.encryption, user: p.user || draft.user } : { preset: '' } );
	};
	const save = async ( e ) => {
		e.preventDefault();
		setBusy( true );
		setError( '' );
		const { has_password: has, broken, ...rest } = draft;
		try {
			take( await put( '/mail/server', password ? { ...rest, password } : rest ) );
			toast( __( 'Mail server saved', 'openforms' ) );
		} catch ( err ) {
			setError( errorText( err ) );
		} finally {
			setBusy( false );
		}
	};
	const changed = !! password || JSON.stringify( draft ) !== JSON.stringify( data.server );
	return (
		<Section title={ __( 'Mail server', 'openforms' ) } intro={ __( 'Without it, your web server sends the e-mails, and they often end in the spam folder. Give the account of a mailbox or of a mail service (SMTP) to send through it.', 'openforms' ) }>
			<form className="of-stack" onSubmit={ save } autoComplete="off">
				{ data.replaced && <Notice tone="warn">{ __( 'Another plugin already takes over the e-mails of this site. What you write here may have no effect.', 'openforms' ) }</Notice> }
				<Switch label={ __( 'Send through my mail server', 'openforms' ) } help={ __( 'Leave it off if a plugin for sending mail is already set up.', 'openforms' ) } checked={ draft.enabled } onChange={ ( enabled ) => set( { enabled } ) } />
				{ draft.enabled && (
					<Fragment>
						<Select label={ __( 'Service', 'openforms' ) } value={ draft.preset } onChange={ pick } options={ [ { value: '', label: __( 'Another server', 'openforms' ) }, ...data.presets.map( ( p ) => ( { value: p.id, label: p.name } ) ) ] } />
						{ preset && preset.note && <Notice>{ preset.note }</Notice> }
						<div className="of-grid">
							<Text label={ __( 'Server', 'openforms' ) } dir="ltr" placeholder="smtp.example.com" value={ draft.host } onChange={ ( host ) => set( { host } ) } />
							<Num label={ __( 'Port', 'openforms' ) } value={ draft.port } onChange={ ( port ) => set( { port } ) } />
						</div>
						<Choice label={ __( 'Encryption', 'openforms' ) } value={ draft.encryption } onChange={ ( encryption ) => set( { encryption, port: { tls: 587, ssl: 465, none: 25 }[ encryption ] } ) } options={ [ { value: 'tls', label: 'STARTTLS' }, { value: 'ssl', label: 'SSL/TLS' }, { value: 'none', label: __( 'None', 'openforms' ) } ] } />
						{ draft.encryption === 'none' && <Notice tone="warn">{ __( 'Without encryption the password and the answers travel readable. Use this only for a server on the same machine.', 'openforms' ) }</Notice> }
						<div className="of-grid">
							<Text label={ __( 'User', 'openforms' ) } dir="ltr" autoComplete="off" value={ draft.user } onChange={ ( user ) => set( { user } ) } />
							<Text label={ __( 'Password', 'openforms' ) } type="password" autoComplete="new-password" placeholder={ draft.has_password && draft.host === data.server.host ? '••••••••' : '' } help={ draft.has_password && draft.host === data.server.host ? __( 'Saved and encrypted. Write only to change it.', 'openforms' ) : __( 'Stored encrypted and never shown again.', 'openforms' ) } value={ password } onChange={ setPassword } />
						</div>
						{ draft.broken && <Notice tone="warn">{ __( 'The saved password can no longer be read, perhaps because the site was moved. Write it again.', 'openforms' ) }</Notice> }
						<Choice label={ __( 'Used for', 'openforms' ) } value={ draft.scope } onChange={ ( scope ) => set( { scope } ) } options={ [ { value: 'openforms', label: __( 'E-mails of OpenForms', 'openforms' ) }, { value: 'site', label: __( 'Every e-mail of the site', 'openforms' ) } ] } />
					</Fragment>
				) }
				{ error && <Notice tone="fail">{ error }</Notice> }
				<div><Button type="submit" kind={ changed ? 'primary' : 'secondary' } busy={ busy } disabled={ ! changed }>{ __( 'Save the mail server', 'openforms' ) }</Button></div>
			</form>
		</Section>
	);
}

const LEVELS = () => ( { good: [ 'ok', __( 'Good', 'openforms' ) ], warn: [ 'warn', __( 'Look at it', 'openforms' ) ], bad: [ 'fail', __( 'Fix it', 'openforms' ) ], unknown: [ 'neutral', __( 'Not known', 'openforms' ) ] } );

function Checks( { dirty } ) {
	const [ to, setTo ] = useState( boot().user.email );
	const [ busy, setBusy ] = useState( '' );
	const [ result, setResult ] = useState( null );
	const [ found, setFound ] = useState( null );
	const send = async () => {
		setBusy( 'send' );
		setResult( null );
		try {
			const out = await post( '/mail/test', { to } );
			const failed = out && ( out.status === 'failed' || out.sent === false || out.ok === false );
			setResult( failed ? { tone: 'fail', text: out.explain || __( 'The site could not send the message.', 'openforms' ), error: out.error || out.message } : { tone: 'ok', text: sprintf( __( 'The site accepted the message for %s. Check that it arrived, spam folder included.', 'openforms' ), to ) } );
		} catch ( e ) {
			setResult( { tone: 'fail', text: errorText( e ) } );
		} finally {
			setBusy( '' );
		}
	};
	const check = async () => {
		setBusy( 'check' );
		try {
			setFound( await post( '/mail/check' ) );
		} catch ( e ) {
			toast( errorText( e ), 'error' );
		} finally {
			setBusy( '' );
		}
	};
	return (
		<Section title={ __( 'Do they arrive?', 'openforms' ) } intro={ dirty ? __( 'Save your changes first: the test uses the saved sender.', 'openforms' ) : __( 'Send yourself a message, and see whether other mail providers can trust your address.', 'openforms' ) }>
			<div className="of-stack">
				<div className="of-row of-row--end">
					<Text label={ __( 'Send it to', 'openforms' ) } type="email" value={ to } onChange={ setTo } />
					<Button icon="mail" busy={ busy === 'send' } onClick={ send }>{ __( 'Send test e-mail', 'openforms' ) }</Button>
				</div>
				<div role="status">{ result && <Notice tone={ result.tone }>{ result.text }{ result.error && <small className="of-block" dir="auto">{ result.error }</small> }</Notice> }</div>
				<div className="of-row">
					<Button icon="shield" busy={ busy === 'check' } onClick={ check }>{ __( 'Check the sender', 'openforms' ) }</Button>
					<span className="of-muted">{ __( 'Asks the public records of your domain, only when you press.', 'openforms' ) }</span>
				</div>
				{ found && (
					<ul className="of-checks" aria-label={ sprintf( __( 'Checks of %s', 'openforms' ), found.from ) }>
						{ found.checks.map( ( c ) => {
							const [ tone, label ] = LEVELS()[ c.level ] || LEVELS().unknown;
							return (
								<li key={ c.id }>
									<Badge tone={ tone }>{ label }</Badge>
									<div>
										<strong>{ c.title }</strong>
										<p>{ c.text }</p>
										{ c.record && <code dir="ltr">{ c.record }</code> }
									</div>
								</li>
							);
						} ) }
					</ul>
				) }
			</div>
		</Section>
	);
}

export function MailSettings( { mail, set, dirty } ) {
	return (
		<Fragment>
			<Section title={ __( 'Who the e-mails come from', 'openforms' ) } intro={ __( 'Leave empty to use what WordPress uses. The address should belong to your domain, or messages may be treated as spam.', 'openforms' ) }>
				<div className="of-grid">
					<Text label={ __( 'Sender name', 'openforms' ) } value={ mail.from_name } onChange={ ( v ) => set( 'mail.from_name', v ) } />
					<Text label={ __( 'Sender address', 'openforms' ) } type="email" value={ mail.from_email } onChange={ ( v ) => set( 'mail.from_email', v ) } />
				</div>
			</Section>
			<Brand brand={ { ...kit().brand, ...mail.brand } } set={ set } />
			<Server />
			<Checks dirty={ dirty } />
		</Fragment>
	);
}
