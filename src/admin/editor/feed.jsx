// One feed: what a form sends to a service, when, and a test of it.
import { h, useState, useEffect, __, sprintf, speak } from '../wp';
import { get, post, boot } from '../api';
import { errorText } from '../hooks';
import { Text, Select, Switch, Button, Notice, Badge, Loading, Num } from '../ui';
import { When } from './conditions';
import { fieldLabel } from './model';
import { FeedValues, startValues } from './feed-values';
import { Mark, Said, healthOf } from '../integrations/kit';
import { ServiceDrawer } from '../integrations/drawer';

const known = {};
export const detail = ( id, fresh ) => ( known[ id ] = ( ! fresh && known[ id ] ) || get( `/integrations/${ id }` ).catch( ( e ) => {
	delete known[ id ];
	throw e;
} ) );

export const missing = ( service, feed ) => {
	const action = ( service?.actions || [] ).find( ( a ) => a.id === feed.action ) || service?.actions?.[ 0 ];
	return action ? action.fields.filter( ( f ) => {
		const v = ( feed.values || {} )[ f.name ];
		return f.required && ( v === undefined || v === '' || ( Array.isArray( v ) && ! v.length ) );
	} ).map( ( f ) => f.label ) : [];
};

function Try( { formId, doc, service, feed } ) {
	const [ busy, setBusy ] = useState( false );
	const [ out, setOut ] = useState( null );
	const run = async () => {
		setBusy( true );
		try {
			const answer = await post( `/forms/${ formId || 0 }/integrations/test`, { doc, service, feed } );
			setOut( answer );
			speak( answer.message );
		} catch ( e ) {
			setOut( { ok: false, message: errorText( e ), requests: [] } );
		} finally {
			setBusy( false );
		}
	};
	return (
		<div className="lbf-a-try">
			<div className="lbf-a-try__row">
				<Button busy={ busy } onClick={ run }>{ __( 'Send a test with sample data', 'liberonda-forms' ) }</Button>
				<p className="lbf-a-muted">{ __( 'It is really sent: the service will show an invented person.', 'liberonda-forms' ) }</p>
			</div>
			{ out && (
				<div role="status">
					<Notice tone={ out.ok ? 'ok' : 'fail' }><Said text={ out.message } /></Notice>
					{ out.refused && <p className="lbf-a-muted">{ __( 'With the sample data the condition or the consent was not met; the test was sent all the same.', 'liberonda-forms' ) }</p> }
					{ out.requests.map( ( r, i ) => (
						<details key={ i } className="lbf-a-try__request">
							<summary>{ sprintf( __( 'Request %1$d, answer %2$s', 'liberonda-forms' ), i + 1, r.status || __( 'none', 'liberonda-forms' ) ) }</summary>
							<pre dir="ltr" tabIndex={ 0 }>{ `${ r.method } ${ r.url }\n\n${ r.body }` }</pre>
							<pre dir="ltr" tabIndex={ 0 }>{ r.answer || __( 'Empty answer', 'liberonda-forms' ) }</pre>
						</details>
					) ) }
				</div>
			) }
		</div>
	);
}

export function Feed( { service, feed, doc, formId, open, onOpen, onChange, onRemove, onCopy, onService } ) {
	const [ full, setFull ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ connecting, setConnecting ] = useState( false );
	const load = ( fresh ) => detail( service.id, fresh ).then( setFull, ( e ) => setError( errorText( e ) ) );
	useEffect( () => {
		load();
	}, [ service.id ] );
	const fields = doc.fields;
	const action = full && ( full.actions.find( ( a ) => a.id === feed.action ) || full.actions[ 0 ] );
	const lack = full ? missing( full, feed ) : [];
	const off = healthOf( service ) === 'off';
	const title = feed.name || service.name;
	const boxes = fields.filter( ( f ) => [ 'privacy', 'terms', 'yesno', 'toggle', 'checkboxes' ].includes( f.type ) );
	return (
		<li className="lbf-a-feed" data-lbf-a-feed={ service.id }>
			<div className="lbf-a-feed__head">
				<Switch label={ <span className="screen-reader-text">{ sprintf( __( 'Send to %s', 'liberonda-forms' ), title ) }</span> } checked={ feed.enabled } onChange={ ( v ) => onChange( { enabled: v } ) } />
				<button type="button" className="lbf-a-feed__title" aria-expanded={ open } onClick={ onOpen }>
					<Mark id={ service.id } size={ 34 } />
					<span><strong>{ title }</strong><small>{ feed.name ? service.name + ( action ? ': ' + action.label : '' ) : action && action.label }</small></span>
				</button>
				{ off ? <Badge tone="warn">{ __( 'Not connected', 'liberonda-forms' ) }</Badge> : lack.length > 0 && <Badge tone="warn">{ __( 'Not complete', 'liberonda-forms' ) }</Badge> }
				<Button small kind="ghost" icon="copy" aria-label={ sprintf( __( 'Duplicate %s', 'liberonda-forms' ), title ) } onClick={ onCopy } />
				<Button small kind="ghost" icon="trash" aria-label={ sprintf( __( 'Remove %s', 'liberonda-forms' ), title ) } onClick={ onRemove } />
			</div>
			{ open && (
				<div className="lbf-a-feed__body">
					{ error && <Notice tone="fail">{ error }</Notice> }
					{ ! full && ! error && <Loading /> }
					{ off && <Notice tone="warn" action={ boot().can.manage_settings ? <Button small kind="primary" onClick={ () => setConnecting( true ) }>{ sprintf( __( 'Connect %s', 'liberonda-forms' ), service.name ) }</Button> : null }>{ boot().can.manage_settings ? __( 'Enter its key once: it is kept for the whole site, not in the form.', 'liberonda-forms' ) : __( 'Ask an administrator of the site to connect it.', 'liberonda-forms' ) }</Notice> }
					{ full && action && ! off && (
						<div className="lbf-a-stack">
							<div className="lbf-a-grid">
								<Text label={ __( 'Name of this connection', 'liberonda-forms' ) } help={ __( 'Only for you, to tell several apart.', 'liberonda-forms' ) } value={ feed.name } onChange={ ( v ) => onChange( { name: v }, 'name' ) } />
								{ full.actions.length > 1 && <Select label={ __( 'What it does', 'liberonda-forms' ) } value={ action.id } options={ full.actions.map( ( a ) => ( { value: a.id, label: a.label } ) ) } onChange={ ( v ) => {
									const next = full.actions.find( ( a ) => a.id === v );
									// What both need stays as it was.
									onChange( { action: v, custom: [], values: { ...startValues( next, fields ), ...Object.fromEntries( Object.entries( feed.values || {} ).filter( ( [ k, x ] ) => x !== '' && next.fields.some( ( f ) => f.name === k && f.type === action.fields.find( ( a ) => a.name === k )?.type && ! f.choices && ! f.source ) ) ) } } );
								} } /> }
							</div>
							<FeedValues service={ service.id } action={ action } feed={ feed } fields={ fields } onChange={ onChange } />
							<div className="lbf-a-feed__when">
								<h3>{ __( 'When it is sent', 'liberonda-forms' ) }</h3>
								<Select label={ __( 'Only with the consent of the person', 'liberonda-forms' ) } value={ feed.consent } onChange={ ( v ) => onChange( { consent: v } ) } help={ boxes.length ? __( 'Newsletters need it by law in many countries.', 'liberonda-forms' ) : __( 'Add a box to tick, such as Privacy, to ask for it.', 'liberonda-forms' ) } options={ [ { value: '', label: __( 'No, every entry is sent', 'liberonda-forms' ) }, ...boxes.map( ( f ) => ( { value: f.key, label: sprintf( __( 'When this is ticked: %s', 'liberonda-forms' ), fieldLabel( f ) ) } ) ), ...( feed.consent && ! boxes.some( ( f ) => f.key === feed.consent ) ? [ { value: feed.consent, label: sprintf( __( 'A field that is gone (%s): nothing is sent', 'liberonda-forms' ), feed.consent ) } ] : [] ) ] } />
								<When value={ feed.when } fields={ fields } onChange={ ( when ) => onChange( { when }, 'when' ) } label={ __( 'Send it only when', 'liberonda-forms' ) } always={ feed.consent ? __( 'Every entry with this consent is sent.', 'liberonda-forms' ) : __( 'Every entry is sent.', 'liberonda-forms' ) } />
								<Num inline label={ __( 'Order, lower goes first', 'liberonda-forms' ) } min="0" max="99" value={ feed.order } onChange={ ( v ) => onChange( { order: v }, 'order' ) } />
								{ fields.some( ( f ) => f.sensitive ) && <Switch label={ __( 'Also send answers marked as sensitive', 'liberonda-forms' ) } help={ __( 'Off, they are left out. Switch it on only if the service may keep such data.', 'liberonda-forms' ) } checked={ feed.sensitive } onChange={ ( v ) => onChange( { sensitive: v } ) } /> }
							</div>
							{ lack.length > 0 && <Notice tone="warn">{ sprintf( __( 'Still to fill in: %s.', 'liberonda-forms' ), lack.join( ', ' ) ) }</Notice> }
							<Try formId={ formId } doc={ doc } service={ service.id } feed={ feed } />
						</div>
					) }
				</div>
			) }
			{ connecting && <ServiceDrawer id={ service.id } name={ service.name } onClose={ () => setConnecting( false ) } onChange={ ( s ) => {
				onService( s );
				if ( s.configured ) {
					load( true );
				}
			} } /> }
		</li>
	);
}
