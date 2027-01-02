// What a form asks to pay, and how. What most people need is in sight, the rest is folded.
import { h, Fragment, useState, __, _n, sprintf } from '../../wp';
import { Button, Choice, Notice, Num, Section, Select, Switch, Text } from '../../ui';
import { Fold } from '../../ui/fold';
import { When } from '../conditions';
import { newField } from '../model';
import { Rich } from '../mail/rich';
import { FieldSelect, ofType } from '../after/kit';
import { shop, paymentOf, currencyOf, currencyName, money, isAmount, rhythm, wrong } from './kit';
import { Ways } from './ways';
import { Codes } from './codes';

const Price = ( { label, value, onChange, ...rest } ) => <Text label={ label } inputMode="decimal" dir="ltr" value={ value } error={ wrong( value ) } onChange={ ( v ) => onChange( v.trim() ) } { ...rest } />;

function Choices( { set, put, code } ) {
	const [ typed, setTyped ] = useState( '' );
	const add = () => {
		const value = typed.trim().replace( ',', '.' );
		if ( value && isAmount( value ) && ! set.choices.includes( value ) ) {
			put( { choices: [ ...set.choices, value ].slice( 0, 12 ) } );
			setTyped( '' );
		}
	};
	return (
		<div className="lbf-a-stack">
			{ set.choices.length > 0 && (
				<ul className="lbf-a-chips" aria-label={ __( 'Amounts to choose from', 'liberonda-forms' ) }>
					{ set.choices.map( ( c ) => <li key={ c }>{ money( c, code ) }<Button small kind="ghost" icon="close" onClick={ () => put( { choices: set.choices.filter( ( x ) => x !== c ) } ) } aria-label={ sprintf( __( 'Remove %s', 'liberonda-forms' ), money( c, code ) ) } /></li> ) }
				</ul>
			) }
			<div className="lbf-a-row lbf-a-row--end">
				<Price label={ __( 'Add an amount', 'liberonda-forms' ) } placeholder="25" value={ typed } onChange={ setTyped } onKeyDown={ ( e ) => {
					if ( e.key === 'Enter' ) {
						e.preventDefault();
						add();
					}
				} } />
				<Button icon="plus" disabled={ ! typed.trim() || ! isAmount( typed.trim() ) || set.choices.length >= 12 } onClick={ add }>{ __( 'Add', 'liberonda-forms' ) }</Button>
			</div>
			<Switch label={ __( 'Let people write another amount', 'liberonda-forms' ) } checked={ set.other } onChange={ ( other ) => put( { other } ) } />
			{ ( set.other || ! set.choices.length ) && (
				<div className="lbf-a-grid">
					<Price label={ __( 'Smallest', 'liberonda-forms' ) } optional value={ set.min } onChange={ ( min ) => put( { min }, 'min' ) } />
					<Price label={ __( 'Largest', 'liberonda-forms' ) } optional value={ set.max } onChange={ ( max ) => put( { max }, 'max' ) } />
				</div>
			) }
		</div>
	);
}

export function PaymentTab( { doc, change, setTab, setSelected, issues } ) {
	const set = paymentOf( doc );
	const put = ( patch, tag ) => change( ( now ) => ( { ...now, settings: { ...now.settings, payment: { ...paymentOf( now ), ...patch } } } ), tag && 'payment' + tag );
	const field = doc.fields.find( ( f ) => f.type === 'payment' );
	const code = currencyOf( doc, set );
	const withField = ( now ) => ( now.fields.some( ( f ) => f.type === 'payment' ) ? now.fields : [ ...now.fields, newField( now.fields, 'payment' ) ] );
	const addField = () => change( ( now ) => ( { ...now, fields: withField( now ) } ) );
	const turn = ( enabled ) => change( ( now ) => {
		const was = paymentOf( now );
		const ready = Object.values( shop().providers ).filter( ( w ) => w.ready && ! w.offline ).map( ( w ) => w.id );
		return {
			...now,
			fields: enabled ? withField( now ) : now.fields,
			settings: { ...now.settings, payment: { ...was, enabled, providers: enabled && ! was.providers.length ? ready.slice( 0, 2 ) : was.providers } },
		};
	} );
	const problems = ( issues || [] ).filter( ( i ) => /^payment_/.test( i.code ) && i.level !== 'advice' );
	const mails = doc.notifications.filter( ( n ) => [ 'unpaid', 'paid', 'failed', 'refunded' ].includes( n.event ) ).length;
	const offline = set.providers.some( ( id ) => ( shop().providers[ id ] || {} ).offline );
	return (
		<div className="lbf-a-page lbf-a-payment">
			<Section title={ __( 'Payments', 'liberonda-forms' ) } intro={ __( 'The entry is saved first. Then the person pays on the page of the service you choose: no card number ever passes through your site.', 'liberonda-forms' ) }>
				<Switch label={ __( 'This form takes payments', 'liberonda-forms' ) } checked={ set.enabled } onChange={ turn } />
			</Section>
			{ set.enabled && (
				<Fragment>
					{ problems.length > 0 && <Notice tone={ problems.some( ( p ) => p.level === 'error' ) ? 'fail' : 'warn' }>{ problems.map( ( p, i ) => <p key={ i }>{ p.message }</p> ) }</Notice> }
					<Section title={ __( 'What people pay', 'liberonda-forms' ) }>
						<div className="lbf-a-stack">
							<Choice label={ __( 'The amount is', 'liberonda-forms' ) } value={ set.source } onChange={ ( source ) => put( { source } ) } options={ [
								{ value: 'fixed', label: __( 'Always the same', 'liberonda-forms' ) },
								{ value: 'total', label: __( 'The total of the form', 'liberonda-forms' ) },
								{ value: 'choice', label: __( 'Chosen by the person', 'liberonda-forms' ) },
							] } help={ {
								fixed: __( 'For a course, a ticket, a membership fee.', 'liberonda-forms' ),
								total: __( 'Products, priced choices and calculations in the form are added up.', 'liberonda-forms' ),
								choice: __( 'For donations: amounts to choose from, or one of their own.', 'liberonda-forms' ),
							}[ set.source ] } />
							{ set.source !== 'total' && (
								<div className="lbf-a-grid">
									{ set.source === 'fixed' && <Price label={ __( 'Amount', 'liberonda-forms' ) } placeholder="49.00" value={ set.amount } onChange={ ( amount ) => put( { amount }, 'amount' ) } /> }
									<Select label={ __( 'Currency', 'liberonda-forms' ) } value={ code } onChange={ ( currency ) => put( { currency } ) } options={ shop().currencies.map( ( c ) => ( { value: c, label: currencyName( c ) } ) ) } />
								</div>
							) }
							{ set.source === 'choice' && <Choices set={ set } put={ put } code={ code } /> }
							<Text label={ __( 'What it is for', 'liberonda-forms' ) } help={ __( 'People read it on the bill. Empty: the name of the form.', 'liberonda-forms' ) } optional value={ set.label } maxLength={ 190 } onChange={ ( label ) => put( { label }, 'label' ) } />
						</div>
						{ field
							? <p className="lbf-a-muted">{ __( 'The bill is where you put the field “Payment”.', 'liberonda-forms' ) } <button type="button" className="lbf-a-link" onClick={ () => {
								setSelected( field.id );
								setTab( 'build' );
							} }>{ __( 'Show it', 'liberonda-forms' ) }</button></p>
							: <Notice tone="warn" action={ <Button small onClick={ addField }>{ __( 'Add it', 'liberonda-forms' ) }</Button> }>{ __( 'The form has no field “Payment”: people do not see the bill before they send it.', 'liberonda-forms' ) }</Notice> }
					</Section>
					<Section title={ __( 'How they pay', 'liberonda-forms' ) } intro={ __( 'With more than one, the person chooses.', 'liberonda-forms' ) }>
						<Ways doc={ doc } set={ set } put={ put } />
					</Section>
					<Section title={ __( 'More', 'liberonda-forms' ) } intro={ __( 'Open only what you need.', 'liberonda-forms' ) }>
						<div className="lbf-a-limits">
							<Fold id="pay-repeat" icon="reset" open={ false } title={ __( 'Subscription', 'liberonda-forms' ) } note={ set.repeat === 'off' ? __( 'Off', 'liberonda-forms' ) : rhythm( set ) }>
								<div className="lbf-a-stack">
									<Choice label={ __( 'Repeat the payment', 'liberonda-forms' ) } value={ set.repeat } onChange={ ( repeat ) => put( { repeat } ) } options={ [ { value: 'off', label: __( 'No', 'liberonda-forms' ) }, { value: 'always', label: __( 'Yes', 'liberonda-forms' ) }, { value: 'choice', label: __( 'The person decides', 'liberonda-forms' ) } ] } />
									{ set.repeat !== 'off' && (
										<div className="lbf-a-grid">
											<Num label={ __( 'Every', 'liberonda-forms' ) } value={ set.every } onChange={ ( every ) => put( { every }, 'every' ) } />
											<Select label={ __( 'Unit', 'liberonda-forms' ) } value={ set.unit } onChange={ ( unit ) => put( { unit } ) } options={ [ { value: 'day', label: __( 'Days', 'liberonda-forms' ) }, { value: 'week', label: __( 'Weeks', 'liberonda-forms' ) }, { value: 'month', label: __( 'Months', 'liberonda-forms' ) }, { value: 'year', label: __( 'Years', 'liberonda-forms' ) } ] } />
											<Num label={ __( 'Number of payments', 'liberonda-forms' ) } help={ __( '0: it goes on until you or the person end it.', 'liberonda-forms' ) } value={ set.times } onChange={ ( times ) => put( { times }, 'times' ) } />
										</div>
									) }
								</div>
							</Fold>
							<Fold id="pay-codes" icon="paste" open={ false } title={ __( 'Discount codes', 'liberonda-forms' ) } note={ set.codes.length ? sprintf( _n( '%d code', '%d codes', set.codes.length, 'liberonda-forms' ), set.codes.length ) : __( 'None', 'liberonda-forms' ) }>
								<Codes set={ set } put={ put } code={ code } />
							</Fold>
							<Fold id="pay-tax" icon="text" open={ false } title={ __( 'Tax', 'liberonda-forms' ) } note={ set.tax ? set.tax_rate + '%' : __( 'Off', 'liberonda-forms' ) }>
								<div className="lbf-a-stack">
									<Switch label={ __( 'Show the tax on the bill', 'liberonda-forms' ) } checked={ set.tax } onChange={ ( tax ) => put( { tax } ) } />
									{ set.tax && (
										<Fragment>
											<div className="lbf-a-grid">
												<Price label={ __( 'Rate, %', 'liberonda-forms' ) } placeholder="22" value={ set.tax_rate } onChange={ ( tax_rate ) => put( { tax_rate }, 'rate' ) } />
												<Text label={ __( 'Name', 'liberonda-forms' ) } placeholder={ __( 'VAT', 'liberonda-forms' ) } value={ set.tax_label } onChange={ ( tax_label ) => put( { tax_label }, 'taxname' ) } />
											</div>
											<Choice label={ __( 'The prices', 'liberonda-forms' ) } value={ set.tax_included ? 'in' : 'out' } onChange={ ( v ) => put( { tax_included: v === 'in' } ) } options={ [ { value: 'in', label: __( 'Include the tax', 'liberonda-forms' ) }, { value: 'out', label: __( 'Are without it: add it', 'liberonda-forms' ) } ] } />
										</Fragment>
									) }
									<p className="lbf-a-muted">{ __( 'It is the same for everybody. It is not an invoice.', 'liberonda-forms' ) }</p>
								</div>
							</Fold>
							<Fold id="pay-late" icon="time" open={ false } title={ __( 'Who does not pay', 'liberonda-forms' ) } note={ sprintf( _n( 'Waits %d day', 'Waits %d days', Number( set.days ) || 0, 'liberonda-forms' ), Number( set.days ) || 0 ) }>
								<div className="lbf-a-stack">
									<div className="lbf-a-grid">
										<Num label={ __( 'Days to pay', 'liberonda-forms' ) } value={ set.days } onChange={ ( days ) => put( { days }, 'days' ) } />
										{ offline && <Num label={ __( 'Days to pay by bank transfer or in cash', 'liberonda-forms' ) } value={ set.bank_days } onChange={ ( bank_days ) => put( { bank_days }, 'bank' ) } /> }
										<Num label={ __( 'Remind by e-mail after this many hours', 'liberonda-forms' ) } help={ __( '0 for no reminder. It has the link to pay.', 'liberonda-forms' ) } value={ set.remind } onChange={ ( remind ) => put( { remind }, 'remind' ) } />
									</div>
									{ ofType( doc, 'email' ).length > 1 && <FieldSelect label={ __( 'Address of who pays', 'liberonda-forms' ) } value={ set.email_field } fields={ ofType( doc, 'email' ) } none={ __( 'The first address filled in', 'liberonda-forms' ) } onChange={ ( email_field ) => put( { email_field } ) } /> }
									<Choice label={ __( 'When the time is over, the entry', 'liberonda-forms' ) } value={ set.unpaid } onChange={ ( unpaid ) => put( { unpaid } ) } options={ [ { value: 'keep', label: __( 'Stays', 'liberonda-forms' ) }, { value: 'trash', label: __( 'Goes to the bin', 'liberonda-forms' ) } ] } help={ __( 'If the money arrives later, the entry comes back.', 'liberonda-forms' ) } />
								</div>
							</Fold>
							<Fold id="pay-after" icon="mail" open={ false } title={ __( 'E-mails and what follows', 'liberonda-forms' ) } note={ set.hold ? __( 'After the money', 'liberonda-forms' ) : __( 'At once', 'liberonda-forms' ) }>
								<div className="lbf-a-stack">
									<Switch label={ __( 'Wait for the money', 'liberonda-forms' ) } help={ __( 'E-mails, services, files and accounts of this form start only when the payment has arrived.', 'liberonda-forms' ) } checked={ set.hold } onChange={ ( hold ) => put( { hold } ) } />
									<div className="lbf-a-decide">
										<p>{ mails ? sprintf( _n( '%d e-mail leaves for a payment.', '%d e-mails leave for a payment.', mails, 'liberonda-forms' ), mails ) : __( 'You can write e-mails of their own for a payment that is awaited, paid, failed or given back: choose it in “What makes it leave”.', 'liberonda-forms' ) }</p>
										<div><Button small icon="mail" onClick={ () => setTab( 'messages' ) }>{ __( 'Go to the e-mails', 'liberonda-forms' ) }</Button></div>
									</div>
								</div>
							</Fold>
							<Fold id="pay-when" icon="logic" open={ false } title={ __( 'Only in some cases', 'liberonda-forms' ) } note={ set.when ? __( 'With a condition', 'liberonda-forms' ) : __( 'Always', 'liberonda-forms' ) }>
								<When value={ set.when } fields={ doc.fields.filter( ( f ) => f.type !== 'payment' ) } label={ __( 'Ask for the payment only when', 'liberonda-forms' ) } always={ __( 'Everybody who sends the form pays.', 'liberonda-forms' ) } onChange={ ( when ) => put( { when } ) } />
							</Fold>
							<Fold id="pay-note" icon="info" open={ false } title={ __( 'A note under the bill', 'liberonda-forms' ) } note={ set.note_message ? __( 'Written', 'liberonda-forms' ) : __( 'None', 'liberonda-forms' ) }>
								<Rich label={ __( 'Note', 'liberonda-forms' ) } help={ __( 'For example how to withdraw, or when the money goes back.', 'liberonda-forms' ) } value={ set.note_message } fields={ [] } onChange={ ( note_message ) => put( { note_message }, 'note' ) } />
							</Fold>
						</div>
					</Section>
				</Fragment>
			) }
		</div>
	);
}
