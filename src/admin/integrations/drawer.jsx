// One service: how to connect it, its keys, what it did lately. Opens over the page and over the editor.
import { h, Fragment, useState, useEffect, __, _n, sprintf, speak } from '../wp';
import { boot, get, post, put, del, screen } from '../api';
import { errorText } from '../hooks';
import { Modal, Confirm, Button, Notice, Badge, Loading, Text, Switch, formatDate, toast } from '../ui';
import { IntegrationSetting } from '../editor/integration-setting';
import { Mark, Health, RUN, Said } from './kit';

function CopyLine( { label, text } ) {
	const [ done, setDone ] = useState( false );
	return (
		<div className="lbf-a-copyline">
			<Text label={ label } value={ text } readOnly onChange={ () => {} } onFocus={ ( e ) => e.target.select() } />
			<Button icon="copy" onClick={ async ( e ) => {
				const box = e.currentTarget.parentElement.querySelector( 'input' );
				try {
					await navigator.clipboard.writeText( text );
				} catch ( x ) {
					// Plain http sites have no clipboard API.
					box.select();
					document.execCommand( 'copy' );
				}
				setDone( true );
				speak( __( 'Copied', 'liberonda-forms' ) );
			} }>{ done ? __( 'Copied', 'liberonda-forms' ) : __( 'Copy', 'liberonda-forms' ) }</Button>
		</div>
	);
}

function Runs( { service } ) {
	const [ runs, setRuns ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const path = `/integrations/${ service.id }`;
	const load = () => get( `${ path }/runs` ).then( ( out ) => setRuns( out.runs ), () => setRuns( [] ) );
	useEffect( () => {
		load();
	}, [ service.id ] );
	if ( ! runs || ! runs.length ) {
		return null;
	}
	const failed = runs.filter( ( r ) => r.status === 'failed' ).length;
	return (
		<section className="lbf-a-drawer__part">
			<div className="lbf-a-drawer__row">
				<h3>{ __( 'Recent activity', 'liberonda-forms' ) }</h3>
				{ failed > 0 && <Button small busy={ busy } onClick={ async () => {
					setBusy( true );
					try {
						const out = await post( `${ path }/retry` );
						setRuns( out.runs );
						toast( sprintf( _n( '%d entry will be sent again', '%d entries will be sent again', out.started, 'liberonda-forms' ), out.started ) );
					} catch ( e ) {
						toast( errorText( e ), 'fail' );
					} finally {
						setBusy( false );
					}
				} }>{ __( 'Try all failed ones again', 'liberonda-forms' ) }</Button> }
			</div>
			<ul className="lbf-a-runs">
				{ runs.map( ( r, i ) => {
					const status = RUN()[ r.status ] || { tone: 'neutral', label: r.status };
					return (
						<li key={ i }>
							<a href={ screen( 'liberonda-forms-entries', { entry: r.entry_id } ) }>{ sprintf( __( 'Entry %1$d from %2$s', 'liberonda-forms' ), r.entry_id, r.form || __( 'a deleted form', 'liberonda-forms' ) ) }</a>
							<Badge tone={ status.tone }>{ status.label }</Badge>
							<small>{ formatDate( r.done_at || r.created_at, true ) }</small>
							{ r.last_error && r.status !== 'done' && <p dir="auto"><Said text={ r.last_error } /></p> }
						</li>
					);
				} ) }
			</ul>
		</section>
	);
}

export function ServiceDrawer( { id, name, onClose, onChange, captcha, onCaptcha } ) {
	const [ service, setService ] = useState( null );
	const [ stored, setStored ] = useState( null );
	const [ edits, setEdits ] = useState( {} );
	const [ busy, setBusy ] = useState( '' );
	const [ error, setError ] = useState( '' );
	const [ said, setSaid ] = useState( '' );
	const [ asking, setAsking ] = useState( false );
	const can = boot().can.manage_settings;
	const path = `/integrations/${ id }`;
	const took = ( s ) => {
		setService( s );
		onChange?.( s );
	};
	const load = () => Promise.all( [ get( path ), can ? get( `${ path }/settings` ) : null ] ).then( ( [ s, v ] ) => {
		took( s );
		setStored( v );
	} );
	useEffect( () => {
		load().catch( ( e ) => setError( errorText( e ) ) );
	}, [ id ] );
	const dirty = Object.keys( edits ).length > 0;
	const run = async ( what, action ) => {
		setBusy( what );
		setError( '' );
		setSaid( '' );
		try {
			await action();
		} catch ( e ) {
			setError( errorText( e ) );
			get( path ).then( took, () => {} );
		} finally {
			setBusy( '' );
		}
	};
	const test = async () => {
		const out = await post( `${ path }/test` );
		took( out );
		const text = out.account ? sprintf( __( 'It works: %s', 'liberonda-forms' ), out.account ) : __( 'It works.', 'liberonda-forms' );
		setSaid( text );
		speak( text );
	};
	const save = () => run( 'save', async () => {
		setStored( await put( `${ path }/settings`, { values: edits } ) );
		setEdits( {} );
		const now = await get( path );
		took( now );
		// An address for messages would post a greeting: only when asked.
		const posts = now.site_settings.some( ( s ) => s.type === 'channels' );
		if ( now.kind && now.configured && ! posts ) {
			await test();
		} else {
			setSaid( now.oauth && ! now.oauth.signed ? __( 'Saved. Now sign in.', 'liberonda-forms' ) : __( 'Saved.', 'liberonda-forms' ) );
		}
	} );
	const close = () => ( dirty && ! window.confirm( __( 'Close without saving what you entered?', 'liberonda-forms' ) ) ? null : onClose() );
	const isCaptcha = service && service.kind === 'captcha';
	return (
		<Modal title={ name } size="drawer" onClose={ close }>
			{ ! service && ! error && <Loading /> }
			{ service && (
				<div className="lbf-a-drawer" data-lbf-a-integration={ id }>
					<div className="lbf-a-drawer__top">
						<Mark id={ id } size={ 52 } />
						<div>
							<p>{ service.description }</p>
							<div className="lbf-a-drawer__state"><Health service={ service } />{ service.account && service.configured && <span dir="auto">{ service.account }</span> }</div>
						</div>
					</div>
					{ service.trouble && <Notice tone="warn"><Said text={ service.trouble } /></Notice> }
					{ ! can && <Notice>{ __( 'Only who manages the settings of Liberonda Forms can connect services.', 'liberonda-forms' ) }</Notice> }
					{ ( service.steps || [] ).length > 0 && (
						<section className="lbf-a-drawer__part">
							<h3>{ __( 'How to connect it', 'liberonda-forms' ) }</h3>
							<ol className="lbf-a-drawer__steps">{ service.steps.map( ( s ) => <li key={ s }>{ s }</li> ) }</ol>
							{ service.link && <Button href={ service.link } target="_blank" rel="noopener noreferrer">{ sprintf( __( 'Open %s', 'liberonda-forms' ), service.name ) }<span className="screen-reader-text"> { __( '(opens in a new tab)', 'liberonda-forms' ) }</span></Button> }
							{ service.oauth && <CopyLine label={ __( 'Redirect address to enter in the app', 'liberonda-forms' ) } text={ service.oauth.callback } /> }
							{ ( service.copies || [] ).map( ( c ) => <CopyLine key={ c.label } label={ c.label } text={ c.text } /> ) }
							{ service.robot && <CopyLine label={ __( 'Share your files with this address', 'liberonda-forms' ) } text={ service.robot } /> }
						</section>
					) }
					{ can && stored && (
						<form className="lbf-a-drawer__part lbf-a-stack" onSubmit={ ( e ) => {
							e.preventDefault();
							if ( dirty ) {
								save();
							}
						} }>
							{ service.site_settings.length > 0 ? <h3>{ __( 'Connection', 'liberonda-forms' ) }</h3> : <p className="lbf-a-muted">{ __( 'Nothing to set up here. Switch it on in the settings of each form.', 'liberonda-forms' ) }</p> }
							{ service.site_settings.filter( ( item ) => Object.entries( item.show_if || {} ).every( ( [ key, wanted ] ) => [].concat( wanted ).includes( edits[ key ] !== undefined ? edits[ key ] : stored.values[ key ] ?? ( service.site_settings.find( ( s ) => s.key === key ) || {} ).default ) ) ).map( ( item ) => (
								<IntegrationSetting key={ item.key } item={ item } value={ edits[ item.key ] !== undefined ? edits[ item.key ] : stored.values[ item.key ] } stored={ !! stored.secret_set[ item.key ] } onChange={ ( v ) => setEdits( ( now ) => ( { ...now, [ item.key ]: v } ) ) } onClear={ () => setEdits( ( now ) => ( { ...now, [ item.key ]: null } ) ) } />
							) ) }
							<div role="status">{ said && <Notice tone="ok">{ said }</Notice> }</div>
							{ error && <Notice tone="fail"><Said text={ error } /></Notice> }
							<div className="lbf-a-drawer__actions">
								{ service.site_settings.length > 0 && <Button type="submit" kind="primary" busy={ busy === 'save' } disabled={ ! dirty }>{ __( 'Save', 'liberonda-forms' ) }</Button> }
								{ service.oauth && <Button kind={ service.oauth.signed ? 'secondary' : 'primary' } busy={ busy === 'sign' } disabled={ ! service.oauth.has_app || dirty } onClick={ () => run( 'sign', async () => {
									window.location.href = ( await post( `${ path }/start` ) ).url;
								} ) }>{ service.oauth.signed ? __( 'Sign in again', 'liberonda-forms' ) : sprintf( __( 'Sign in to %s', 'liberonda-forms' ), service.name ) }</Button> }
								{ service.kind && <Button busy={ busy === 'test' } disabled={ ! service.configured || dirty } onClick={ () => run( 'test', test ) }>{ isCaptcha ? __( 'Test the keys', 'liberonda-forms' ) : __( 'Test the connection', 'liberonda-forms' ) }</Button> }
								{ service.kind && healthOff( service ) && <Button kind="ghost" onClick={ () => setAsking( true ) }>{ __( 'Disconnect', 'liberonda-forms' ) }</Button> }
							</div>
						</form>
					) }
					{ ! stored && error && <Notice tone="fail"><Said text={ error } /></Notice> }
					{ isCaptcha && captcha && service.configured && can && (
						<section className="lbf-a-drawer__part">
							<Switch label={ __( 'Use it on all forms', 'liberonda-forms' ) } help={ __( 'Each form can choose another one, or none, under Integrations.', 'liberonda-forms' ) } checked={ captcha.site.provider === id } onChange={ ( v ) => onCaptcha( { provider: v ? id : '' } ) } />
						</section>
					) }
					{ ( service.forms || [] ).length > 0 && (
						<section className="lbf-a-drawer__part">
							<h3>{ __( 'Forms that use it', 'liberonda-forms' ) }</h3>
							<ul className="lbf-a-drawer__forms">{ service.forms.map( ( f ) => <li key={ f.id }><a href={ screen( 'liberonda-forms', { form: f.id }, 'integrations' ) }>{ f.title || sprintf( __( 'Form %d', 'liberonda-forms' ), f.id ) }</a></li> ) }</ul>
						</section>
					) }
					{ boot().can.read_entries !== false && ! [ 'captcha', 'spam', 'payment' ].includes( service.kind ) && <Runs service={ service } /> }
				</div>
			) }
			{ ! service && error && <Notice tone="fail"><Said text={ error } /></Notice> }
			{ asking && (
				<Confirm title={ sprintf( __( 'Disconnect %s?', 'liberonda-forms' ), service.name ) } action={ __( 'Disconnect', 'liberonda-forms' ) } busy={ busy === 'off' } onClose={ () => setAsking( false ) } onConfirm={ async () => {
					await run( 'off', async () => {
						await del( `${ path }/settings` );
						setEdits( {} );
						await load();
					} );
					setAsking( false );
				} }><Fragment>{ __( 'The stored keys are deleted from this site. Forms keep what they were told to send, and start again when you connect it again. What the service already received stays there.', 'liberonda-forms' ) }</Fragment></Confirm>
			) }
		</Modal>
	);
}

const healthOff = ( s ) => s.configured || s.health === 'attention' || ( s.oauth && s.oauth.has_app );
