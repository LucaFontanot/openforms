// Services that receive the entries of this form, and its captcha.
import { h, useState, useEffect, __, sprintf, speak } from '../wp';
import { get } from '../api';
import { errorText } from '../hooks';
import { Section, Button, Modal, Notice, Loading, Empty } from '../ui';
import { Connections } from './connections';
import { Feed, detail } from './feed';
import { startValues } from './feed-values';
import { FormCaptcha } from './form-captcha';
import { uid } from './model';
import { Mark, Health, healthOf, matches } from '../integrations/kit';

function Picker( { list, onPick, onClose } ) {
	const [ words, setWords ] = useState( '' );
	const found = list.filter( ( s ) => ! words.trim() || matches( s, words.trim() ) );
	const groups = [
		[ __( 'Connected to this site', 'openforms' ), found.filter( ( s ) => healthOf( s ) !== 'off' ) ],
		[ __( 'To connect', 'openforms' ), found.filter( ( s ) => healthOf( s ) === 'off' ) ],
	];
	return (
		<Modal title={ __( 'Add an integration', 'openforms' ) } size="large" onClose={ onClose }>
			<input type="search" className="of-input" autoFocus value={ words } onChange={ ( e ) => setWords( e.target.value ) } placeholder={ __( 'Search a service', 'openforms' ) } aria-label={ __( 'Search a service', 'openforms' ) } />
			{ groups.map( ( [ label, items ] ) => items.length > 0 && (
				<section key={ label } className="of-picker" aria-label={ label }>
					<h3>{ label }</h3>
					<ul>{ items.map( ( s ) => (
						<li key={ s.id }><button type="button" data-of-service={ s.id } onClick={ () => onPick( s ) }>
							<Mark id={ s.id } size={ 32 } />
							<span>{ s.name }</span>
							{ healthOf( s ) === 'attention' && <Health service={ s } /> }
						</button></li>
					) ) }</ul>
				</section>
			) ) }
			{ ! found.length && <Empty icon="search" title={ __( 'No service with this name', 'openforms' ) }>{ __( 'A webhook, Zapier, Make or n8n can reach almost any other service.', 'openforms' ) }</Empty> }
		</Modal>
	);
}

export function FormIntegrations( { doc, change, formId } ) {
	const [ list, setList ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ adding, setAdding ] = useState( false );
	const [ open, setOpen ] = useState( '' );
	useEffect( () => {
		get( '/integrations' ).then( setList, ( e ) => setError( errorText( e ) ) );
	}, [] );
	const all = doc.integrations || {};
	const services = ( list || [] ).filter( ( s ) => s.kind && s.kind !== 'captcha' && s.kind !== 'spam' );
	const put = ( id, feeds, tag ) => {
		const next = { ...all };
		if ( feeds.length ) {
			next[ id ] = { settings: {}, ...all[ id ], enabled: true, feeds };
		} else {
			delete next[ id ];
		}
		change( { ...doc, integrations: next }, tag );
	};
	const feedsOf = ( id ) => ( all[ id ] || {} ).feeds || [];
	const rows = Object.keys( all ).flatMap( ( id ) => feedsOf( id ).map( ( feed ) => ( { id, feed, service: services.find( ( s ) => s.id === id ) } ) ) )
		.sort( ( a, b ) => a.feed.order - b.feed.order );
	const add = async ( service ) => {
		try {
			const full = await detail( service.id );
			const action = full.actions[ 0 ];
			const feed = { id: uid( 's' ), name: '', enabled: true, action: action.id, when: null, consent: '', sensitive: false, order: 10, values: startValues( action, doc.fields ), custom: [] };
			put( service.id, [ ...feedsOf( service.id ), feed ] );
			setOpen( feed.id );
			speak( sprintf( __( '%s added', 'openforms' ), service.name ) );
		} catch ( e ) {
			setError( errorText( e ) );
		}
		setAdding( false );
	};
	const button = <Button kind="primary" icon="plus" disabled={ ! list } onClick={ () => setAdding( true ) }>{ __( 'Add integration', 'openforms' ) }</Button>;
	return (
		<div className="of-page of-stack of-formintegrations">
			<Section title={ __( 'Where entries go', 'openforms' ) } intro={ __( 'Each entry is saved on this site first, then sent. The visitor never waits, and a failed sending is tried again.', 'openforms' ) } actions={ rows.length > 0 && button }>
				{ error && <Notice tone="fail">{ error }</Notice> }
				{ ! list && ! error && <Loading /> }
				{ list && ! rows.length && <Empty icon="split" title={ __( 'Entries stay on this site', 'openforms' ) } action={ button }>{ __( 'Add a newsletter, a CRM, a chat, a sheet, a calendar or any address of yours.', 'openforms' ) }</Empty> }
				{ list && rows.length > 0 && (
					<ul className="of-feeds">
						{ rows.map( ( { id, feed, service } ) => (
							<Feed
								key={ id + feed.id }
								service={ service || { id, name: id, description: '', health: 'off' } }
								feed={ feed }
								doc={ doc }
								formId={ formId }
								open={ open === feed.id }
								onOpen={ () => setOpen( open === feed.id ? '' : feed.id ) }
								onChange={ ( patch, tag ) => put( id, feedsOf( id ).map( ( f ) => ( f.id === feed.id ? { ...f, ...patch } : f ) ), tag && 'feed' + feed.id + tag ) }
								onRemove={ () => put( id, feedsOf( id ).filter( ( f ) => f.id !== feed.id ) ) }
								onCopy={ () => {
									const copy = { ...feed, id: uid( 's' ), name: sprintf( __( '%s (copy)', 'openforms' ), feed.name || ( service || {} ).name || id ) };
									put( id, [ ...feedsOf( id ), copy ] );
									setOpen( copy.id );
								} }
								onService={ ( s ) => setList( ( now ) => now.map( ( one ) => ( one.id === s.id ? { ...one, configured: s.configured, health: s.health } : one ) ) ) }
							/>
						) ) }
					</ul>
				) }
			</Section>
			<Connections doc={ doc } change={ change } />
			<FormCaptcha doc={ doc } change={ change } />
			{ adding && <Picker list={ services } onPick={ add } onClose={ () => setAdding( false ) } /> }
		</div>
	);
}
