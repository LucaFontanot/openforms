// The e-mails of a form: the list, the one being written, and how it arrives.
import { h, Fragment, useState, useEffect, __, _n, sprintf, speak } from '../wp';
import { useLoad } from '../hooks';
import { Button, Choice, Empty, Icon, Notice, Switch, cx, formatDate } from '../ui';
import { uid } from './model';
import { sentence } from './rules';
import { CopySettings } from './copy';
import { MailEditor, FormLook } from './mail/editor';
import { OptIn, optinOf } from './mail/optin';
import { Preview } from './mail/preview';
import { Starters } from './mail/starters';
import { audience, hasLook, copyBlock, emailFields, fromStarter, kit, opening, whole } from './mail/helpers';

const STATES = () => ( {
	sent: __( 'Sent %s', 'liberonda-forms' ),
	failed: __( 'Failed %s', 'liberonda-forms' ),
	queued: __( 'Leaves %s', 'liberonda-forms' ),
	sending: __( 'Being sent', 'liberonda-forms' ),
	held: __( 'Held since %s', 'liberonda-forms' ),
} );

// "Sent 3 May": what the mail log knows of the last one.
function Last( { last } ) {
	if ( ! last ) {
		return null;
	}
	const text = STATES()[ last.status ];
	return <span className={ cx( 'lbf-a-mailitem__last', last.status === 'failed' && 'is-failed' ) }>{ text ? sprintf( text, formatDate( last.at ) ) : last.status }</span>;
}

function Item( { id, name, about, last, off, on, warn, onOpen, toggle } ) {
	return (
		<li className={ cx( 'lbf-a-mailitem', on && 'is-on', off && 'is-off' ) }>
			<button type="button" className="lbf-a-mailitem__open" aria-current={ on ? 'true' : undefined } onClick={ () => onOpen( id ) }>
				<strong dir="auto">{ name }</strong>
				<span className={ warn ? 'is-warn' : '' }>{ about }</span>
				<Last last={ last } />
			</button>
			{ toggle && <Switch label={ <span className="screen-reader-text">{ sprintf( __( 'Send “%s”', 'liberonda-forms' ), name ) }</span> } checked={ ! off } onChange={ toggle } /> }
		</li>
	);
}

const about = ( n, fields, optin ) => {
	if ( ! n.enabled ) {
		return __( 'Off', 'liberonda-forms' );
	}
	if ( ! n.to.length && ! n.routes.some( ( r ) => r.to ) ) {
		return __( 'No recipient yet', 'liberonda-forms' );
	}
	const every = { sent: __( 'For every entry', 'liberonda-forms' ), approved: __( 'When you accept', 'liberonda-forms' ), rejected: __( 'When you refuse', 'liberonda-forms' ), waiting: __( 'When somebody goes on the waiting list', 'liberonda-forms' ), placed: __( 'When somebody gets a place', 'liberonda-forms' ), unpaid: __( 'When a payment is awaited', 'liberonda-forms' ), paid: __( 'When the money arrives', 'liberonda-forms' ), failed: __( 'When a payment does not succeed', 'liberonda-forms' ), refunded: __( 'When money is given back', 'liberonda-forms' ) }[ n.event ];
	const only = n.when ? sprintf( __( 'Only when %s', 'liberonda-forms' ), sentence( n.when, fields ) ) : '';
	const when = only && n.event !== 'sent' ? sprintf( __( '%1$s, %2$s', 'liberonda-forms' ), every, only ) : only || ( n.event === 'sent' && n.confirmed && optin ? '' : every );
	const confirmed = n.confirmed && optin ? __( 'Once the address is confirmed', 'liberonda-forms' ) : '';
	const units = { minutes: _n( '%d minute later', '%d minutes later', n.delay.amount, 'liberonda-forms' ), hours: _n( '%d hour later', '%d hours later', n.delay.amount, 'liberonda-forms' ), days: _n( '%d day later', '%d days later', n.delay.amount, 'liberonda-forms' ) };
	const later = n.delay.mode === 'after' ? sprintf( units[ n.delay.unit ], n.delay.amount ) : n.delay.mode === 'date' ? __( 'around a date', 'liberonda-forms' ) : '';
	return [ when, confirmed, later ].filter( Boolean ).reduce( ( a, b ) => sprintf( __( '%1$s, %2$s', 'liberonda-forms' ), a, b.charAt( 0 ).toLowerCase() + b.slice( 1 ) ) );
};

export function Messages( { doc, change, formId } ) {
	const notes = doc.notifications.map( whole );
	const optin = optinOf( doc );
	const copy = ( doc.settings.copy || {} ).mode || 'off';
	const [ at, setAt ] = useState( () => opening.at || ( notes[ 0 ] ? notes[ 0 ].id : '' ) );
	useEffect( () => {
		opening.at = '';
	}, [] );
	const [ adding, setAdding ] = useState( false );
	const [ side, setSide ] = useState( 'write' );
	const state = useLoad( `/mail/last/${ formId }` );
	const { last = {}, entries = [] } = state.data || {};
	const open = [ 'optin', 'copy', 'look' ].includes( at ) || notes.some( ( n ) => n.id === at ) ? at : ( notes[ 0 ] ? notes[ 0 ].id : '' );
	const item = notes.find( ( n ) => n.id === open );

	const setNotes = ( next, tag ) => change( { ...doc, notifications: next }, tag );
	const update = ( id ) => ( patch, tag ) => setNotes( doc.notifications.map( ( n ) => ( n.id === id ? { ...whole( n ), ...patch } : n ) ), tag && id + tag );
	const add = ( note, wantsOptin ) => {
		const settings = wantsOptin && ! optin.enabled ? { ...doc.settings, optin: { ...optin, ...Object.fromEntries( Object.entries( kit().optin ).map( ( [ k, v ] ) => [ k, optin[ k ] || v ] ) ), enabled: true } } : doc.settings;
		change( { ...doc, settings, notifications: [ ...doc.notifications, note ] } );
		setAdding( false );
		setAt( note.id );
		speak( __( 'E-mail added', 'liberonda-forms' ) );
	};
	const duplicate = ( n ) => {
		const twin = { ...n, id: uid( 'n' ), name: sprintf( __( '%s, copy', 'liberonda-forms' ), n.name ), enabled: false, blocks: n.blocks.map( copyBlock ) };
		add( twin );
	};
	const show = ( id ) => {
		setAt( id );
		setSide( 'write' );
	};

	const groups = [
		{ id: 'owner', title: __( 'To you', 'liberonda-forms' ) },
		{ id: 'person', title: __( 'To the person who fills in', 'liberonda-forms' ) },
		{ id: 'others', title: __( 'To others', 'liberonda-forms' ) },
	].map( ( g ) => ( { ...g, items: notes.filter( ( n ) => audience( n ) === g.id ) } ) );
	const thanks = kit().starters.find( ( s ) => s.id === 'thanks' );
	const canAnswer = thanks && emailFields( doc.fields ).length > 0 && ! groups[ 1 ].items.length;
	const seen = open === 'optin' ? ( optin.enabled ? 'optin' : '' ) : open === 'look' ? ( notes.find( ( n ) => ! hasLook( n ) ) || notes[ 0 ] || {} ).id : item && item.id;

	return (
		<div className={ cx( 'lbf-a-mails', 'is-' + side ) }>
			<nav className="lbf-a-mails__list" aria-label={ __( 'E-mails', 'liberonda-forms' ) }>
				<div className="lbf-a-mails__top">
					<h2>{ __( 'E-mails', 'liberonda-forms' ) }</h2>
					<Button small icon="plus" onClick={ () => setAdding( true ) } aria-label={ __( 'Add an e-mail', 'liberonda-forms' ) }>{ __( 'Add', 'liberonda-forms' ) }</Button>
				</div>
				{ groups.map( ( g ) => ( g.items.length || ( g.id === 'person' ) ) && (
					<section key={ g.id }>
						<h3>{ g.title }</h3>
						<ul>
							{ g.items.map( ( n ) => <Item key={ n.id } id={ n.id } name={ n.name || __( 'E-mail without a name', 'liberonda-forms' ) } about={ about( n, doc.fields, optin.enabled ) } warn={ n.enabled && ! n.to.length && ! n.routes.some( ( r ) => r.to ) } last={ last[ n.id ] } off={ ! n.enabled } on={ open === n.id } onOpen={ show } toggle={ ( enabled ) => update( n.id )( { enabled } ) } /> ) }
							{ g.id === 'person' && <Item id="optin" name={ __( 'Confirm the address', 'liberonda-forms' ) } about={ optin.enabled ? __( 'Asked before the rest', 'liberonda-forms' ) : __( 'Off', 'liberonda-forms' ) } last={ last.optin } off={ ! optin.enabled } on={ open === 'optin' } onOpen={ show } /> }
							{ g.id === 'person' && <Item id="copy" name={ __( 'Copy of the answers', 'liberonda-forms' ) } about={ { off: __( 'Off', 'liberonda-forms' ), ask: __( 'If they ask', 'liberonda-forms' ), always: __( 'Always', 'liberonda-forms' ) }[ copy ] } off={ copy === 'off' } on={ open === 'copy' } onOpen={ show } /> }
						</ul>
						{ g.id === 'person' && canAnswer && (
							<button type="button" className="lbf-a-mailoffer" onClick={ () => add( fromStarter( thanks, doc.fields ) ) }>
								<Icon name="plus" size={ 16 } />
								<span><strong>{ __( 'Answer them at once', 'liberonda-forms' ) }</strong>{ __( 'Adds a ready thank-you e-mail.', 'liberonda-forms' ) }</span>
							</button>
						) }
					</section>
				) ) }
				<section>
					<h3>{ __( 'All of them', 'liberonda-forms' ) }</h3>
					<ul><Item id="look" name={ __( 'Look of the e-mails', 'liberonda-forms' ) } about={ __( 'Design, colours, logo, footer', 'liberonda-forms' ) } on={ open === 'look' } onOpen={ show } /></ul>
				</section>
			</nav>
			<div className="lbf-a-mails__switch">
				<Choice label={ __( 'Show', 'liberonda-forms' ) } value={ side } onChange={ setSide } options={ [ { value: 'write', label: __( 'Write', 'liberonda-forms' ) }, { value: 'preview', label: __( 'Preview', 'liberonda-forms' ) } ] } />
			</div>
			<div className="lbf-a-mails__edit">
				{ ! notes.length && <Notice tone="warn">{ __( 'No e-mail is sent for this form. Entries are still saved in the list.', 'liberonda-forms' ) }</Notice> }
				{ item && <MailEditor key={ item.id } item={ item } doc={ doc } update={ update( item.id ) } remove={ () => setNotes( doc.notifications.filter( ( n ) => n.id !== item.id ) ) } duplicate={ () => duplicate( item ) } openOptin={ () => setAt( 'optin' ) } /> }
				{ open === 'optin' && <Fragment><h2>{ __( 'Confirm the address', 'liberonda-forms' ) }</h2><OptIn doc={ doc } change={ change } /></Fragment> }
				{ open === 'copy' && <CopySettings doc={ doc } change={ change } /> }
				{ open === 'look' && <Fragment><h2>{ __( 'Look of the e-mails', 'liberonda-forms' ) }</h2><FormLook doc={ doc } change={ change } /></Fragment> }
				{ ! open && <Empty icon="mail" title={ __( 'Write the first e-mail', 'liberonda-forms' ) } action={ <Button kind="primary" icon="plus" onClick={ () => setAdding( true ) }>{ __( 'Choose a ready one', 'liberonda-forms' ) }</Button> }>{ __( 'Tell yourself about new entries, or answer the person at once.', 'liberonda-forms' ) }</Empty> }
			</div>
			<div className="lbf-a-mails__see">
				{ seen ? <Preview doc={ doc } formId={ formId } mail={ seen } entries={ entries } /> : <p className="lbf-a-muted">{ open === 'copy' ? __( 'The copy lists the answers in the look of your e-mails.', 'liberonda-forms' ) : __( 'The preview appears here.', 'liberonda-forms' ) }</p> }
			</div>
			{ adding && <Starters doc={ doc } onPick={ add } onClose={ () => setAdding( false ) } /> }
		</div>
	);
}
