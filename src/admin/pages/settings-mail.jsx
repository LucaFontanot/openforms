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
		<Section title={ __( 'How your e-mails look', 'liberonda-forms' ) } intro={ __( 'For the e-mails of every form. A form, or a single e-mail, can still look different.', 'liberonda-forms' ) }>
			<div className="lbf-a-brand">
				<div className="lbf-a-stack">
					<LookControls value={ brand } onChange={ ( next ) => set( 'mail.brand', next ) } />
					<Text optional label={ __( 'Text at the bottom', 'liberonda-forms' ) } value={ brand.footer } onChange={ one( 'footer' ) } />
					<Text optional label={ __( 'Address of your organisation', 'liberonda-forms' ) } help={ __( 'In many countries messages to customers must carry it.', 'liberonda-forms' ) } value={ brand.address } onChange={ one( 'address' ) } />
					<details className="lbf-a-more" open={ Object.keys( kit().social ).some( ( k ) => brand[ k ] ) || undefined }>
						<summary>{ __( 'Social links', 'liberonda-forms' ) }</summary>
						<div className="lbf-a-grid">
							{ Object.entries( kit().social ).map( ( [ key, name ] ) => <Text key={ key } label={ name } type="url" dir="ltr" placeholder="https://" value={ brand[ key ] } onChange={ one( key ) } /> ) }
						</div>
					</details>
				</div>
				<div className="lbf-a-brand__see">
					{ error && <Notice tone="fail">{ error }</Notice> }
					{ made ? <Frame html={ made.html } title={ __( 'Example of an e-mail', 'liberonda-forms' ) } /> : <div className="lbf-a-mailstage" /> }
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
		return error ? <Section title={ __( 'Mail server', 'liberonda-forms' ) }><Notice tone="fail">{ error }</Notice></Section> : null;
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
			toast( __( 'Mail server saved', 'liberonda-forms' ) );
		} catch ( err ) {
			setError( errorText( err ) );
		} finally {
			setBusy( false );
		}
	};
	const changed = !! password || JSON.stringify( draft ) !== JSON.stringify( data.server );
	return (
		<Section title={ __( 'Mail server', 'liberonda-forms' ) } intro={ __( 'Without it, your web server sends the e-mails, and they often end in the spam folder. Give the account of a mailbox or of a mail service (SMTP) to send through it.', 'liberonda-forms' ) }>
			<form className="lbf-a-stack" onSubmit={ save } autoComplete="off">
				{ data.replaced && <Notice tone="warn">{ __( 'Another plugin already takes over the e-mails of this site. What you write here may have no effect.', 'liberonda-forms' ) }</Notice> }
				<Switch label={ __( 'Send through my mail server', 'liberonda-forms' ) } help={ __( 'Leave it off if a plugin for sending mail is already set up.', 'liberonda-forms' ) } checked={ draft.enabled } onChange={ ( enabled ) => set( { enabled } ) } />
				{ draft.enabled && (
					<Fragment>
						<Select label={ __( 'Service', 'liberonda-forms' ) } value={ draft.preset } onChange={ pick } options={ [ { value: '', label: __( 'Another server', 'liberonda-forms' ) }, ...data.presets.map( ( p ) => ( { value: p.id, label: p.name } ) ) ] } />
						{ preset && preset.note && <Notice>{ preset.note }</Notice> }
						<div className="lbf-a-grid">
							<Text label={ __( 'Server', 'liberonda-forms' ) } dir="ltr" placeholder="smtp.example.com" value={ draft.host } onChange={ ( host ) => set( { host } ) } />
							<Num label={ __( 'Port', 'liberonda-forms' ) } value={ draft.port } onChange={ ( port ) => set( { port } ) } />
						</div>
						<Choice label={ __( 'Encryption', 'liberonda-forms' ) } value={ draft.encryption } onChange={ ( encryption ) => set( { encryption, port: { tls: 587, ssl: 465, none: 25 }[ encryption ] } ) } options={ [ { value: 'tls', label: 'STARTTLS' }, { value: 'ssl', label: 'SSL/TLS' }, { value: 'none', label: __( 'None', 'liberonda-forms' ) } ] } />
						{ draft.encryption === 'none' && <Notice tone="warn">{ __( 'Without encryption the password and the answers travel readable. Use this only for a server on the same machine.', 'liberonda-forms' ) }</Notice> }
						<div className="lbf-a-grid">
							<Text label={ __( 'User', 'liberonda-forms' ) } dir="ltr" autoComplete="off" value={ draft.user } onChange={ ( user ) => set( { user } ) } />
							<Text label={ __( 'Password', 'liberonda-forms' ) } type="password" autoComplete="new-password" placeholder={ draft.has_password && draft.host === data.server.host ? '••••••••' : '' } help={ draft.has_password && draft.host === data.server.host ? __( 'Saved and encrypted. Write only to change it.', 'liberonda-forms' ) : __( 'Stored encrypted and never shown again.', 'liberonda-forms' ) } value={ password } onChange={ setPassword } />
						</div>
						{ draft.broken && <Notice tone="warn">{ __( 'The saved password can no longer be read, perhaps because the site was moved. Write it again.', 'liberonda-forms' ) }</Notice> }
						<Choice label={ __( 'Used for', 'liberonda-forms' ) } value={ draft.scope } onChange={ ( scope ) => set( { scope } ) } options={ [ { value: 'liberonda_forms', label: __( 'E-mails of Liberonda Forms', 'liberonda-forms' ) }, { value: 'site', label: __( 'Every e-mail of the site', 'liberonda-forms' ) } ] } />
					</Fragment>
				) }
				{ error && <Notice tone="fail">{ error }</Notice> }
				<div><Button type="submit" kind={ changed ? 'primary' : 'secondary' } busy={ busy } disabled={ ! changed }>{ __( 'Save the mail server', 'liberonda-forms' ) }</Button></div>
			</form>
		</Section>
	);
}

const LEVELS = () => ( { good: [ 'ok', __( 'Good', 'liberonda-forms' ) ], warn: [ 'warn', __( 'Look at it', 'liberonda-forms' ) ], bad: [ 'fail', __( 'Fix it', 'liberonda-forms' ) ], unknown: [ 'neutral', __( 'Not known', 'liberonda-forms' ) ] } );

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
			setResult( failed ? { tone: 'fail', text: out.explain || __( 'The site could not send the message.', 'liberonda-forms' ), error: out.error || out.message } : { tone: 'ok', text: sprintf( __( 'The site accepted the message for %s. Check that it arrived, spam folder included.', 'liberonda-forms' ), to ) } );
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
		<Section title={ __( 'Do they arrive?', 'liberonda-forms' ) } intro={ dirty ? __( 'Save your changes first: the test uses the saved sender.', 'liberonda-forms' ) : __( 'Send yourself a message, and see whether other mail providers can trust your address.', 'liberonda-forms' ) }>
			<div className="lbf-a-stack">
				<div className="lbf-a-row lbf-a-row--end">
					<Text label={ __( 'Send it to', 'liberonda-forms' ) } type="email" value={ to } onChange={ setTo } />
					<Button icon="mail" busy={ busy === 'send' } onClick={ send }>{ __( 'Send test e-mail', 'liberonda-forms' ) }</Button>
				</div>
				<div role="status">{ result && <Notice tone={ result.tone }>{ result.text }{ result.error && <small className="lbf-a-block" dir="auto">{ result.error }</small> }</Notice> }</div>
				<div className="lbf-a-row">
					<Button icon="shield" busy={ busy === 'check' } onClick={ check }>{ __( 'Check the sender', 'liberonda-forms' ) }</Button>
					<span className="lbf-a-muted">{ __( 'Asks the public records of your domain, only when you press.', 'liberonda-forms' ) }</span>
				</div>
				{ found && (
					<ul className="lbf-a-checks" aria-label={ sprintf( __( 'Checks of %s', 'liberonda-forms' ), found.from ) }>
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
			<Section title={ __( 'Who the e-mails come from', 'liberonda-forms' ) } intro={ __( 'Leave empty to use what WordPress uses. The address should belong to your domain, or messages may be treated as spam.', 'liberonda-forms' ) }>
				<div className="lbf-a-grid">
					<Text label={ __( 'Sender name', 'liberonda-forms' ) } value={ mail.from_name } onChange={ ( v ) => set( 'mail.from_name', v ) } />
					<Text label={ __( 'Sender address', 'liberonda-forms' ) } type="email" value={ mail.from_email } onChange={ ( v ) => set( 'mail.from_email', v ) } />
				</div>
			</Section>
			<Brand brand={ { ...kit().brand, ...mail.brand } } set={ set } />
			<Server />
			<Checks dirty={ dirty } />
		</Fragment>
	);
}
