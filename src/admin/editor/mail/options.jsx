// Who gets an e-mail, when it leaves, what goes with it.
import { h, Fragment, useState, __, sprintf } from '../../wp';
import { Button, Check, Choice, Notice, Num, Select, Switch, Text } from '../../ui';
import { fieldLabel } from '../model';
import { When } from '../conditions';
import { Rich } from './rich';
import { emailFields, addressName, canPick, pickMedia, kit } from './helpers';
import { useMedia } from './media';

const split = ( text ) => text.split( /[,;\s]+/ ).map( ( v ) => v.trim() ).filter( Boolean );
const whole = ( address ) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( address ) || /^\{(site:email|field:[a-z0-9_]+)\}$/.test( address );

// Addresses as chips: one of the form by its name, the others as written.
export function Recipients( { label, help, value, fields, onChange, optional } ) {
	const [ typed, setTyped ] = useState( '' );
	const list = value || [];
	const add = ( more ) => onChange( [ ...list, ...more.filter( ( a, i ) => ! list.includes( a ) && more.indexOf( a ) === i ) ] );
	const take = () => {
		const parts = split( typed );
		if ( parts.length && parts.every( whole ) ) {
			add( parts );
			setTyped( '' );
		}
	};
	const offers = [ '{site:email}', ...emailFields( fields ).map( ( f ) => `{field:${ f.key }}` ) ].filter( ( a ) => ! list.includes( a ) );
	const wrong = typed.trim() && ! split( typed ).every( whole );
	return (
		<div className="of-recipients">
			{ list.length > 0 && (
				<ul aria-label={ label }>
					{ list.map( ( a ) => (
						<li key={ a } className={ whole( a ) ? '' : 'is-wrong' }>
							<span dir="auto">{ addressName( a, fields ) }</span>
							<button type="button" aria-label={ sprintf( __( 'Remove %s', 'openforms' ), addressName( a, fields ) ) } onClick={ () => onChange( list.filter( ( x ) => x !== a ) ) }>×</button>
						</li>
					) ) }
				</ul>
			) }
			<Text label={ label } help={ wrong ? __( 'Not an e-mail address yet.', 'openforms' ) : help } optional={ optional } inputMode="email" placeholder="name@example.com" value={ typed } onChange={ setTyped } onBlur={ take } onKeyDown={ ( e ) => {
				if ( e.key === 'Enter' || e.key === ',' || e.key === ';' ) {
					e.preventDefault();
					take();
				} else if ( e.key === 'Backspace' && ! typed && list.length ) {
					onChange( list.slice( 0, -1 ) );
				}
			} } />
			{ offers.length > 0 && <div className="of-row of-chips">{ offers.map( ( a ) => <button key={ a } type="button" onClick={ () => add( [ a ] ) }>{ sprintf( __( 'Add: %s', 'openforms' ), addressName( a, fields ) ) }</button> ) }</div> }
		</div>
	);
}

export function WhoGetsIt( { item, fields, update } ) {
	const routes = item.routes;
	const emails = emailFields( fields );
	const setRoute = ( i, patch ) => update( { routes: routes.map( ( r, n ) => ( n === i ? { ...r, ...patch } : r ) ) }, 'route' + i );
	return (
		<div className="of-stack">
			<Recipients label={ __( 'Send to', 'openforms' ) } help={ __( 'Write an address and press Enter.', 'openforms' ) } value={ item.to } fields={ fields } onChange={ ( to ) => update( { to } ) } />
			<fieldset className="of-routes">
				<legend>{ __( 'Also send to, depending on the answers', 'openforms' ) }</legend>
				{ routes.map( ( r, i ) => (
					<div key={ i } className="of-routes__one">
						<div className="of-row">
							<Text label={ __( 'Address', 'openforms' ) } type="email" value={ r.to } onChange={ ( v ) => setRoute( i, { to: v } ) } />
							<Button small kind="ghost" icon="trash" onClick={ () => update( { routes: routes.filter( ( x, n ) => n !== i ) } ) } aria-label={ sprintf( __( 'Remove extra address %d', 'openforms' ), i + 1 ) } />
						</div>
						<When value={ r.when } fields={ fields } label={ __( 'Also send here when', 'openforms' ) } always={ __( 'Always sent to this address too.', 'openforms' ) } onChange={ ( when ) => setRoute( i, { when } ) } />
					</div>
				) ) }
				<Button small icon="plus" onClick={ () => update( { routes: [ ...routes, { to: '', when: null } ] } ) }>{ __( 'Add an address', 'openforms' ) }</Button>
			</fieldset>
			<Select label={ __( 'Replies go to', 'openforms' ) } help={ __( 'When you press Reply, the message goes to this address.', 'openforms' ) } value={ item.reply_to } onChange={ ( v ) => update( { reply_to: v } ) } options={ [ { value: '', label: __( 'The site', 'openforms' ) }, ...emails.map( ( f ) => ( { value: f.key, label: sprintf( __( 'The person who fills in “%s”', 'openforms' ), fieldLabel( f ) ) } ) ) ] } />
			<details className="of-more" open={ item.cc.length > 0 || item.bcc.length > 0 || undefined }>
				<summary>{ __( 'Copies', 'openforms' ) }</summary>
				<div className="of-stack">
					<Recipients optional label={ __( 'Copy to (CC)', 'openforms' ) } value={ item.cc } fields={ fields } onChange={ ( cc ) => update( { cc } ) } />
					<Recipients optional label={ __( 'Hidden copy to (BCC)', 'openforms' ) } value={ item.bcc } fields={ fields } onChange={ ( bcc ) => update( { bcc } ) } />
				</div>
			</details>
			<details className="of-more" open={ !! ( item.from_name || item.from_email ) || undefined }>
				<summary>{ __( 'Another sender for this e-mail', 'openforms' ) }</summary>
				<div className="of-stack">
					<Rich line optional label={ __( 'Sender name', 'openforms' ) } value={ item.from_name } fields={ fields } placeholder={ kit().from.name || kit().site } onChange={ ( v ) => update( { from_name: v }, 'from_name' ) } />
					<Text optional label={ __( 'Sender address', 'openforms' ) } type="email" value={ item.from_email } placeholder={ kit().from.email } onChange={ ( v ) => update( { from_email: v }, 'from_email' ) } help={ __( 'An address of your own domain. To answer the person, use “Replies go to” instead: messages sent in the name of others end in the spam folder.', 'openforms' ) } />
				</div>
			</details>
		</div>
	);
}

const MOST = { minutes: 1440, hours: 720, days: 365 };

function Delay( { item, fields, update } ) {
	const delay = item.delay;
	const set = ( patch, tag ) => update( { delay: { ...delay, ...patch } }, tag );
	const dates = fields.filter( ( f ) => f.type === 'date' || f.type === 'daterange' );
	const units = [ { value: 'minutes', label: __( 'minutes', 'openforms' ) }, { value: 'hours', label: __( 'hours', 'openforms' ) }, { value: 'days', label: __( 'days', 'openforms' ) } ];
	const amount = <Num label={ __( 'How many', 'openforms' ) } min="0" max={ MOST[ delay.unit ] } error={ Number( delay.amount ) > MOST[ delay.unit ] ? sprintf( __( 'At most %d.', 'openforms' ), MOST[ delay.unit ] ) : '' } value={ delay.amount } onChange={ ( v ) => set( { amount: v }, 'delay' ) } />;
	return (
		<div className="of-stack">
			<Choice label={ __( 'When it leaves', 'openforms' ) } value={ delay.mode } onChange={ ( mode ) => set( { mode, ...( mode === 'date' ? { unit: 'days', field: delay.field || ( dates[ 0 ] || {} ).key || '' } : {} ) } ) } options={ [
				{ value: 'now', label: __( 'At once', 'openforms' ) },
				{ value: 'after', label: __( 'Later', 'openforms' ) },
				...( dates.length || delay.mode === 'date' ? [ { value: 'date', label: __( 'Around a date in the form', 'openforms' ) } ] : [] ),
			] } />
			{ delay.mode === 'after' && <div className="of-row of-row--end of-maildelay">{ amount }<Select label={ __( 'Unit', 'openforms' ) } value={ delay.unit } onChange={ ( unit ) => set( { unit } ) } options={ units } /></div> }
			{ delay.mode === 'date' && (
				<Fragment>
					{ ! dates.some( ( f ) => f.key === delay.field ) && <Notice tone="warn">{ __( 'Choose the date field. Until then this e-mail is not sent.', 'openforms' ) }</Notice> }
					<div className="of-row of-row--end of-maildelay">
						{ amount }
						<Select label={ __( 'Before or after', 'openforms' ) } value={ delay.side } onChange={ ( side ) => set( { side } ) } options={ [ { value: 'before', label: __( 'days before', 'openforms' ) }, { value: 'after', label: __( 'days after', 'openforms' ) } ] } />
						<Select label={ __( 'Date', 'openforms' ) } value={ delay.field } onChange={ ( field ) => set( { field } ) } options={ [ { value: '', label: __( 'Choose a field', 'openforms' ) }, ...dates.map( ( f ) => ( { value: f.key, label: fieldLabel( f ) } ) ) ] } />
						<Text label={ __( 'At', 'openforms' ) } type="time" value={ delay.time } onChange={ ( time ) => set( { time }, 'time' ) } />
					</div>
					<p className="of-muted">{ __( 'If that moment has passed when the form arrives, the e-mail is not sent. If the entry is marked as spam or deleted first, it is not sent either.', 'openforms' ) }</p>
				</Fragment>
			) }
		</div>
	);
}

function Files( { item, update } ) {
	const attach = item.attach;
	const set = ( patch ) => update( { attach: { ...attach, ...patch } } );
	const media = useMedia( attach.files );
	const add = () => pickMedia( { title: __( 'Choose files to attach', 'openforms' ), multiple: true } ).then( ( all ) => set( { files: [ ...new Set( [ ...attach.files, ...all.map( ( f ) => f.id ) ] ) ].slice( 0, 10 ) } ) );
	return (
		<fieldset className="of-routes">
			<legend>{ __( 'Attachments', 'openforms' ) }</legend>
			<Check label={ __( 'Every file the person uploaded', 'openforms' ) } checked={ attach.uploads } onChange={ ( uploads ) => set( { uploads } ) } />
			<Check label={ __( 'The answers as a CSV file', 'openforms' ) } checked={ attach.csv } onChange={ ( csv ) => set( { csv } ) } />
			{ attach.files.length > 0 && (
				<ul className="of-mailfiles">
					{ attach.files.map( ( id ) => {
						const file = media[ id ];
						const name = file ? file.name : file === null ? __( 'A file that is no longer in the library', 'openforms' ) : '…';
						return <li key={ id } className={ file === null ? 'is-wrong' : '' }><span dir="auto">{ name }</span><Button small kind="ghost" icon="trash" onClick={ () => set( { files: attach.files.filter( ( x ) => x !== id ) } ) } aria-label={ sprintf( __( 'Remove %s', 'openforms' ), name ) } /></li>;
					} ) }
				</ul>
			) }
			<Button small icon="plus" disabled={ ! canPick() || attach.files.length >= 10 } onClick={ add }>{ __( 'Add a file from the library', 'openforms' ) }</Button>
			<p className="of-field__help">{ __( 'Files of fields marked as sensitive never leave. Together at most 15 MB. A file that is too large or gone is left out, and the mail log says so.', 'openforms' ) }</p>
		</fieldset>
	);
}

// Moments of a payment: only in a form that takes one, or where an e-mail already waits for it.
const PAID = [ 'unpaid', 'paid', 'failed', 'refunded' ];

export function WhenItLeaves( { item, doc, update, openOptin } ) {
	const fields = doc.fields;
	const optin = ( doc.settings.optin || {} ).enabled;
	return (
		<div className="of-stack">
			<When value={ item.when } fields={ fields } label={ __( 'Send this e-mail only when', 'openforms' ) } always={ PAID.includes( item.event ) ? __( 'Sent for every payment that gets there.', 'openforms' ) : item.event === 'sent' ? ( item.confirmed && optin ? __( 'Sent for every entry, once the address is confirmed.', 'openforms' ) : __( 'Sent for every entry.', 'openforms' ) ) : [ 'waiting', 'placed' ].includes( item.event ) ? __( 'Sent to everybody on the waiting list.', 'openforms' ) : __( 'Sent for every entry that gets this answer.', 'openforms' ) } onChange={ ( when ) => update( { when } ) } />
			<Choice label={ __( 'What makes it leave', 'openforms' ) } value={ item.event } onChange={ ( event ) => update( { event } ) } help={ item.event === 'sent' ? '' : PAID.includes( item.event ) ? __( 'What is paid, and how, is under Payments. In the text you can use the amount and the link to pay.', 'openforms' ) : [ 'waiting', 'placed' ].includes( item.event ) ? __( 'The waiting list is under Settings, More limits, Places.', 'openforms' ) : __( 'The entries of this form then wait for your answer: accept or refuse each one on its own page.', 'openforms' ) } options={ [
				{ value: 'sent', label: __( 'The form is sent', 'openforms' ) },
				{ value: 'approved', label: __( 'You accept the entry', 'openforms' ) },
				{ value: 'rejected', label: __( 'You refuse the entry', 'openforms' ) },
				// Only where there is a list, or an e-mail already waits for one.
				...( ( ( doc.settings.limits || {} ).places || [] ).some( ( p ) => p.waiting !== 'off' ) || [ 'waiting', 'placed' ].includes( item.event ) ? [
					{ value: 'waiting', label: __( 'The person goes on the waiting list', 'openforms' ) },
					{ value: 'placed', label: __( 'The person gets a place from the list', 'openforms' ) },
				] : [] ),
				...( ( doc.settings.payment || {} ).enabled || PAID.includes( item.event ) ? [
					{ value: 'unpaid', label: __( 'A payment is awaited', 'openforms' ) },
					{ value: 'paid', label: __( 'The money arrives', 'openforms' ) },
					{ value: 'failed', label: __( 'A payment does not succeed', 'openforms' ) },
					{ value: 'refunded', label: __( 'Money is given back', 'openforms' ) },
				] : [] ),
			] } />
			<Delay item={ item } fields={ fields } update={ update } />
			<div>
				<Switch label={ __( 'Wait until the address is confirmed', 'openforms' ) } help={ __( 'Leaves only after the person has pressed the link in the confirmation e-mail.', 'openforms' ) } checked={ item.confirmed } onChange={ ( confirmed ) => update( { confirmed } ) } />
				{ item.confirmed && ! optin && <Notice tone="warn" action={ <Button small onClick={ openOptin }>{ __( 'Set it up', 'openforms' ) }</Button> }>{ __( 'Nobody is asked to confirm yet, so this e-mail does not wait.', 'openforms' ) }</Notice> }
			</div>
			<Files item={ item } update={ update } />
			<div className="of-grid">
				<Choice label={ __( 'Importance', 'openforms' ) } value={ item.priority } onChange={ ( priority ) => update( { priority } ) } options={ [ { value: 'low', label: __( 'Low', 'openforms' ) }, { value: 'normal', label: __( 'Normal', 'openforms' ) }, { value: 'high', label: __( 'High', 'openforms' ) } ] } />
				{ ( doc.languages || [] ).length > 1 && <Choice label={ __( 'Language', 'openforms' ) } value={ item.language } onChange={ ( language ) => update( { language } ) } options={ [ { value: 'form', label: __( 'Of the form', 'openforms' ) }, { value: 'visitor', label: __( 'Of the person', 'openforms' ) } ] } /> }
			</div>
		</div>
	);
}
