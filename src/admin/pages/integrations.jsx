// Every service Liberonda Forms can work with, and its keys.
import { h, useState, useEffect, useMemo, __, _n, sprintf } from '../wp';
import { boot, get, put } from '../api';
import { errorText, useLoad } from '../hooks';
import { Page, Loaded, Notice, Empty, Button, Icon, cx, toast } from '../ui';
import { Mark, Health, healthOf, matches } from '../integrations/kit';
import { ServiceDrawer } from '../integrations/drawer';
import { Protection } from '../integrations/protection';

const Card = ( { service, onOpen } ) => (
	<li>
		<button type="button" className={ cx( 'lbf-a-service', `is-${ healthOf( service ) }` ) } data-lbf-a-service={ service.id } onClick={ () => onOpen( service ) }>
			<Mark id={ service.id } />
			<span className="lbf-a-service__text">
				<strong>{ service.name }</strong>
				<span>{ service.description }</span>
				{ ( healthOf( service ) !== 'off' || service.failed > 0 ) && (
					<span className="lbf-a-service__state">
						<Health service={ service } />
						{ service.failed > 0 && <em>{ sprintf( _n( '%d entry not sent this week', '%d entries not sent this week', service.failed, 'liberonda-forms' ), service.failed ) }</em> }
					</span>
				) }
			</span>
		</button>
	</li>
);

function Body( { list, setList } ) {
	const categories = Object.entries( ( ( boot().modules || {} ).library || {} ).categories || {} );
	const params = new URLSearchParams( window.location.search );
	const [ words, setWords ] = useState( '' );
	const [ at, setAt ] = useState( 'all' );
	const [ open, setOpen ] = useState( params.get( 'service' ) || '' );
	const [ captcha, setCaptcha ] = useState( null );
	const [ signed ] = useState( params.get( 'signed' ) || '' );
	useEffect( () => {
		get( '/captcha' ).then( setCaptcha, () => {} );
	}, [] );
	const saveCaptcha = ( patch ) => put( '/captcha', patch ).then( ( out ) => {
		setCaptcha( out );
		toast( __( 'Saved', 'liberonda-forms' ) );
	}, ( e ) => toast( errorText( e ), 'fail' ) );
	const of = ( s ) => s.category || 'other';
	const found = useMemo( () => list.filter( ( s ) => ! words.trim() || matches( s, words.trim() ) ), [ list, words ] );
	const mine = found.filter( ( s ) => healthOf( s ) !== 'off' );
	const shown = at === 'all' ? found : at === 'mine' ? mine : found.filter( ( s ) => of( s ) === at );
	const show = ( s ) => setOpen( s.id );
	const tab = ( id, label, n ) => (
		<li key={ id }><button type="button" className={ cx( at === id && 'is-on' ) } aria-current={ at === id || undefined } onClick={ () => setAt( id ) }><span>{ label }</span><small>{ n }</small></button></li>
	);
	const changed = ( s ) => {
		setList( ( now ) => now.map( ( one ) => ( one.id === s.id ? { ...one, configured: s.configured, health: s.health, trouble: s.trouble, account: s.account } : one ) ) );
		if ( s.kind === 'captcha' || s.kind === 'spam' ) {
			get( '/captcha' ).then( setCaptcha, () => {} );
		}
	};
	const current = open && list.find( ( s ) => s.id === open );
	const group = ( id, label, items ) => items.length > 0 && (
		<section key={ id } className="lbf-a-services" aria-label={ label }>
			<h2>{ label }</h2>
			{ id === 'spam' && ! words && captcha && <Protection data={ captcha } save={ saveCaptcha } open={ setOpen } /> }
			<ul>{ items.map( ( s ) => <Card key={ s.id } service={ s } onOpen={ show } /> ) }</ul>
		</section>
	);
	return (
		<div className="lbf-a-integrations">
			<nav aria-label={ __( 'Kinds of services', 'liberonda-forms' ) }>
				<label className="lbf-a-integrations__find">
					<Icon name="search" size={ 18 } />
					<input type="search" className="lbf-a-input" value={ words } onChange={ ( e ) => setWords( e.target.value ) } placeholder={ __( 'Search a service', 'liberonda-forms' ) } aria-label={ __( 'Search a service', 'liberonda-forms' ) } />
				</label>
				<ul>
					{ tab( 'all', __( 'All', 'liberonda-forms' ), found.length ) }
					{ tab( 'mine', __( 'Connected services', 'liberonda-forms' ), mine.length ) }
					{ categories.map( ( [ id, label ] ) => {
						const n = found.filter( ( s ) => of( s ) === id ).length;
						return ( n > 0 || at === id ) && tab( id, label, n );
					} ) }
				</ul>
			</nav>
			<div className="lbf-a-integrations__main">
				{ signed && <Notice tone={ signed === 'connected' ? 'ok' : 'fail' }>{ {
					connected: __( 'Signed in. The service is connected.', 'liberonda-forms' ),
					kept: __( 'The new sign-in did not work. The connection from before is still used.', 'liberonda-forms' ),
				}[ signed ] || ( params.get( 'service' ) ? __( 'Signing in did not work. Open the service to see why, and try again.', 'liberonda-forms' ) : __( 'This sign-in took too long or was started by someone else. Open the service and sign in again.', 'liberonda-forms' ) ) }</Notice> }
				<p className="screen-reader-text" role="status">{ words && sprintf( _n( '%d service found', '%d services found', shown.length, 'liberonda-forms' ), shown.length ) }</p>
				{ at === 'all' && group( 'mine', __( 'Connected to this site', 'liberonda-forms' ), mine ) }
				{ at === 'mine'
					? group( 'mine', __( 'Connected to this site', 'liberonda-forms' ), mine )
					: categories.map( ( [ id, label ] ) => group( id, label, shown.filter( ( s ) => of( s ) === id ) ) ) }
				{ ! shown.length && (
					<Empty icon="search" title={ at === 'mine' && ! words ? __( 'Nothing is connected yet', 'liberonda-forms' ) : __( 'No service with this name', 'liberonda-forms' ) } action={ at === 'mine' && ! words ? <Button onClick={ () => setAt( 'all' ) }>{ __( 'See all services', 'liberonda-forms' ) }</Button> : <Button onClick={ () => {
						setWords( '' );
						setAt( 'automation' );
					} }>{ __( 'See automation services', 'liberonda-forms' ) }</Button> }>{ at === 'mine' && ! words ? __( 'Choose a service, enter its key, then add it to a form.', 'liberonda-forms' ) : __( 'A webhook, Zapier, Make or n8n can reach almost any other service.', 'liberonda-forms' ) }</Empty>
				) }
			</div>
			{ current && <ServiceDrawer key={ current.id } id={ current.id } name={ current.name } captcha={ captcha } onCaptcha={ saveCaptcha } onChange={ changed } onClose={ () => {
				setOpen( '' );
				window.history.replaceState( null, '', window.location.pathname + '?page=liberonda-forms-integrations' );
			} } /> }
		</div>
	);
}

export function IntegrationsPage() {
	const state = useLoad( '/integrations' );
	const setList = ( change ) => state.setData( typeof change === 'function' ? change( state.data ) : change );
	return (
		<Page wide title={ __( 'Integrations', 'liberonda-forms' ) } intro={ __( 'Send entries to the tools you already use. Nothing leaves this site until you connect a service and add it to a form.', 'liberonda-forms' ) }>
			<Loaded state={ state }>{ ( list ) => <Body list={ list } setList={ setList } /> }</Loaded>
		</Page>
	);
}
