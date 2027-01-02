// Asking the person to confirm the address (double opt-in).
import { h, Fragment, __, sprintf } from '../../wp';
import { Button, Num, Notice, Select, Switch } from '../../ui';
import { fieldLabel } from '../model';
import { Rich } from './rich';
import { audience, emailFields, kit } from './helpers';

export const optinOf = ( doc ) => ( { enabled: false, field: '', days: 7, hold: true, subject: '', message: '', button: '', done_message: '', ...( doc.settings || {} ).optin } );

export function OptIn( { doc, change } ) {
	const optin = optinOf( doc );
	const words = kit().optin;
	const emails = emailFields( doc.fields );
	const set = ( patch, tag ) => change( { ...doc, settings: { ...doc.settings, optin: { ...optin, ...patch } } }, tag );
	// Nobody writes to an address before it is confirmed, unless the owner says so afterwards.
	const turn = ( enabled ) => change( {
		...doc,
		settings: { ...doc.settings, optin: { ...optin, enabled, ...( enabled ? Object.fromEntries( Object.keys( words ).map( ( k ) => [ k, optin[ k ] || words[ k ] ] ) ) : {} ) } },
		notifications: enabled ? doc.notifications.map( ( n ) => ( audience( n ) === 'person' ? { ...n, confirmed: true } : n ) ) : doc.notifications,
	} );
	const waiting = doc.notifications.filter( ( n ) => n.confirmed );
	const letAllWait = () => change( { ...doc, notifications: doc.notifications.map( ( n ) => ( { ...n, confirmed: true } ) ) } );
	return (
		<div className="lbf-a-stack">
			<p className="lbf-a-muted">{ __( 'The person gets an e-mail with a button. Only when they press it is the entry marked as confirmed: this proves that the address is theirs, as newsletters in the EU need.', 'liberonda-forms' ) }</p>
			<Switch label={ __( 'Ask the person to confirm the address', 'liberonda-forms' ) } checked={ optin.enabled } disabled={ ! emails.length && ! optin.enabled } onChange={ turn } />
			{ ! emails.length && <Notice tone="warn">{ __( 'Add an e-mail field to the form first.', 'liberonda-forms' ) }</Notice> }
			{ optin.enabled && (
				<Fragment>
					<div className="lbf-a-grid">
						<Select label={ __( 'Address to confirm', 'liberonda-forms' ) } value={ optin.field } onChange={ ( field ) => set( { field } ) } options={ [ { value: '', label: __( 'The first one filled in', 'liberonda-forms' ) }, ...emails.map( ( f ) => ( { value: f.key, label: fieldLabel( f ) } ) ) ] } />
						<Num label={ __( 'Days the link works', 'liberonda-forms' ) } min="1" max="90" value={ optin.days } onChange={ ( days ) => set( { days }, 'optindays' ) } />
					</div>
					<Rich line label={ __( 'Subject', 'liberonda-forms' ) } value={ optin.subject } fields={ doc.fields } onChange={ ( subject ) => set( { subject }, 'optins' ) } />
					<Rich label={ __( 'Message', 'liberonda-forms' ) } value={ optin.message } fields={ doc.fields } onChange={ ( message ) => set( { message }, 'optinm' ) } />
					<Rich line label={ __( 'Words on the button', 'liberonda-forms' ) } value={ optin.button } fields={ doc.fields } onChange={ ( button ) => set( { button }, 'optinb' ) } />
					<Rich label={ __( 'What the person reads after confirming', 'liberonda-forms' ) } value={ optin.done_message } fields={ doc.fields } onChange={ ( done_message ) => set( { done_message }, 'optind' ) } />
					<Switch label={ __( 'Integrations wait too', 'liberonda-forms' ) } help={ __( 'Newsletters and other services get the entry only after the address is confirmed.', 'liberonda-forms' ) } checked={ optin.hold } onChange={ ( hold ) => set( { hold } ) } />
					<div className="lbf-a-row">
						<p>{ waiting.length ? sprintf( __( 'E-mails that wait for it: %s', 'liberonda-forms' ), waiting.map( ( n ) => n.name ).join( ', ' ) ) : __( 'No other e-mail waits for the confirmation.', 'liberonda-forms' ) }</p>
						{ doc.notifications.length > waiting.length && <Button small onClick={ letAllWait }>{ __( 'Let all e-mails wait', 'liberonda-forms' ) }</Button> }
					</div>
				</Fragment>
			) }
		</div>
	);
}
