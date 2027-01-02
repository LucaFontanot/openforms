// Answers that are not sent yet: in the browser, on the site with a link, for the owner to read.
import { h, Fragment, __ } from '../../wp';
import { boot, screen } from '../../api';
import { Section, Text, Switch, Num, Notice, Badge } from '../../ui';
import { Fold } from '../../ui/fold';
import { FieldSelect, ofType } from '../after/kit';
import { Rich } from '../mail/rich';
import { draftsOf, draftsOn } from './keys';
import { flat } from '../inside';

const NEVER = [ 'password', 'signature', 'payment' ];

export { draftsOn };

const plain = ( html ) => new window.DOMParser().parseFromString( String( html || '' ), 'text/html' ).body.textContent.trim();

export function DraftSettings( { doc, change, formId } ) {
	const set = draftsOf( doc.settings );
	const words = ( ( boot().modules || {} ).drafts || {} ).words || {};
	const put = ( patch, tag ) => change( { ...doc, settings: { ...doc.settings, drafts: { ...set, ...patch } } }, tag && 'drafts-' + tag );
	const boxes = ofType( doc, 'privacy', 'terms', 'toggle', 'yesno' );
	const emails = ofType( doc, 'email' );
	const kept = set.later || set.unfinished;
	const on = draftsOn( doc.settings );
	const left = flat( doc.fields ).some( ( f ) => f.sensitive || NEVER.includes( f.type ) );
	const rich = ( key, label, line ) => <Rich line={ line } label={ label } placeholder={ line ? words[ key ] : plain( words[ key ] ) } value={ set[ key ] } fields={ [] } onChange={ ( v ) => put( { [ key ]: v }, key ) } />;
	return (
		<Section
			title={ __( 'Save and continue later', 'liberonda-forms' ) }
			actions={ on ? <Badge tone="ok">{ __( 'In use', 'liberonda-forms' ) }</Badge> : null }
			intro={ __( 'For forms that take time. Everything here is off until you switch it on.', 'liberonda-forms' ) }
		>
			<div className="lbf-a-stack lbf-a-drafts">
				<div className="lbf-a-drafts__part">
					<Switch label={ __( 'Keep the answers in the browser of the visitor', 'liberonda-forms' ) } help={ __( 'Who closes the page by mistake finds the answers again. Nothing reaches the site, and files are not kept.', 'liberonda-forms' ) } checked={ set.browser } onChange={ ( browser ) => put( { browser } ) } />
					{ set.browser && <Num label={ __( 'For how many days', 'liberonda-forms' ) } min="1" max="90" value={ set.browser_days } onChange={ ( browser_days ) => put( { browser_days }, 'days1' ) } /> }
				</div>

				<div className="lbf-a-drafts__part">
					<Switch label={ __( 'Let visitors save and continue later', 'liberonda-forms' ) } help={ __( 'A button under the form saves the answers on your site and gives a private link that works on any device.', 'liberonda-forms' ) } checked={ set.later } onChange={ ( later ) => put( { later } ) } />
					{ set.later && (
						<Fragment>
							<div className="lbf-a-grid">
								<Num label={ __( 'Days the link works', 'liberonda-forms' ) } min="1" max="365" value={ set.later_days } onChange={ ( later_days ) => put( { later_days }, 'days2' ) } />
								<Text label={ __( 'Words on the button', 'liberonda-forms' ) } placeholder={ words.button } value={ set.button } onChange={ ( button ) => put( { button }, 'button' ) } />
							</div>
							<Switch label={ __( 'They can have the link sent by e-mail', 'liberonda-forms' ) } checked={ set.later_mail } onChange={ ( later_mail ) => put( { later_mail } ) } />
							{ set.later_mail && (
								<Fold id="drafts-later" title={ __( 'E-mail with the link', 'liberonda-forms' ) } icon="mail" open={ false }>
									<div className="lbf-a-stack">
										{ rich( 'later_subject', __( 'Subject', 'liberonda-forms' ), true ) }
										{ rich( 'later_message', __( 'Message', 'liberonda-forms' ) ) }
										<p className="lbf-a-muted">{ __( 'A button with the link and its last day are added by themselves. Answers are never written in this e-mail, because anybody could type an address here.', 'liberonda-forms' ) }</p>
									</div>
								</Fold>
							) }
						</Fragment>
					) }
				</div>

				<div className="lbf-a-drafts__part">
					<Switch label={ __( 'Show me entries that were not finished', 'liberonda-forms' ) } help={ __( 'Answers are saved as they are written, and you read them in Entries, under Unfinished.', 'liberonda-forms' ) } checked={ set.unfinished } onChange={ ( unfinished ) => put( { unfinished } ) } />
					{ set.unfinished && (
						<Fragment>
							<FieldSelect label={ __( 'Only after this box is ticked', 'liberonda-forms' ) } help={ __( 'The safest choice for privacy: nothing is saved for you before the visitor agrees.', 'liberonda-forms' ) } none={ __( 'No box: say it under the form', 'liberonda-forms' ) } value={ set.consent_field } fields={ boxes } onChange={ ( consent_field ) => put( { consent_field } ) } />
							{ ! set.consent_field && (
								<Fragment>
									<Text label={ __( 'What the visitor reads under the form', 'liberonda-forms' ) } placeholder={ words.note } value={ set.note } onChange={ ( note ) => put( { note }, 'note' ) } />
									<Notice tone="warn">{ __( 'Saving answers before they are sent needs a good reason under privacy law. Say it in your privacy policy too, or use a box to tick.', 'liberonda-forms' ) }</Notice>
								</Fragment>
							) }
							<Num label={ __( 'Delete them after this many days', 'liberonda-forms' ) } min="1" max="180" value={ set.unfinished_days } onChange={ ( unfinished_days ) => put( { unfinished_days }, 'days3' ) } />
							{ formId > 0 && <p><a href={ screen( 'liberonda-forms-entries', { view: 'unfinished', form_id: formId } ) }>{ __( 'Open the unfinished entries', 'liberonda-forms' ) }</a></p> }
						</Fragment>
					) }
				</div>

				{ kept && (
					<div className="lbf-a-drafts__part">
						<Switch label={ __( 'Remind people once', 'liberonda-forms' ) } help={ set.unfinished && set.consent_field ? __( 'One e-mail to people who asked for the link by e-mail, or who ticked the box and wrote their address.', 'liberonda-forms' ) : __( 'One e-mail to people who asked for the link by e-mail.', 'liberonda-forms' ) } checked={ set.remind } onChange={ ( remind ) => put( { remind } ) } />
						{ set.remind && (
							<Fragment>
								<Num label={ __( 'Hours after the last change', 'liberonda-forms' ) } min="1" max="720" value={ set.remind_hours } onChange={ ( remind_hours ) => put( { remind_hours }, 'hours' ) } />
								{ set.unfinished && set.consent_field && emails.length > 1 && <FieldSelect label={ __( 'Address', 'liberonda-forms' ) } none={ __( 'The first one filled in', 'liberonda-forms' ) } value={ set.email_field } fields={ emails } onChange={ ( email_field ) => put( { email_field } ) } /> }
								<Fold id="drafts-remind" title={ __( 'Reminder', 'liberonda-forms' ) } icon="mail" open={ false }>
									<div className="lbf-a-stack">
										{ rich( 'remind_subject', __( 'Subject', 'liberonda-forms' ), true ) }
										{ rich( 'remind_message', __( 'Message', 'liberonda-forms' ) ) }
									</div>
								</Fold>
							</Fragment>
						) }
					</div>
				) }

				{ on && <p className="lbf-a-muted">{ left ? __( 'Passwords, signatures, payments and sensitive fields of this form are never kept: visitors are told to fill them in again.', 'liberonda-forms' ) : __( 'Passwords, signatures, payments and fields marked as sensitive are never kept.', 'liberonda-forms' ) }</p> }
			</div>
		</Section>
	);
}
