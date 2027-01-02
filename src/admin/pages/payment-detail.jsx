// One payment: the bill, where the money is, and what the owner can do about it.
// In the page Payments and next to an entry.
import { h, Fragment, useState, __, sprintf } from '../wp';
import { post, screen } from '../api';
import { useLoad, errorText } from '../hooks';
import { Badge, Button, Check, Choice, Confirm, Loaded, Modal, Notice, Text, formatDate, toast } from '../ui';

const TONE = { paid: 'ok', processing: 'info', waiting: 'warn', failed: 'warn', review: 'warn', partly: 'info' };

export const PAY_STATES = () => [
	{ value: 'arrived', label: __( 'All that arrived', 'liberonda-forms' ) },
	{ value: 'open', label: __( 'All still to arrive', 'liberonda-forms' ) },
	{ value: 'waiting', label: __( 'To be paid', 'liberonda-forms' ) },
	{ value: 'processing', label: __( 'On its way', 'liberonda-forms' ) },
	{ value: 'paid', label: __( 'Paid', 'liberonda-forms' ) },
	{ value: 'partly', label: __( 'Partly given back', 'liberonda-forms' ) },
	{ value: 'refunded', label: __( 'Given back', 'liberonda-forms' ) },
	{ value: 'failed', label: __( 'Did not succeed', 'liberonda-forms' ) },
	{ value: 'expired', label: __( 'Not paid in time', 'liberonda-forms' ) },
	{ value: 'review', label: __( 'To be checked', 'liberonda-forms' ) },
];
const nameOf = ( state ) => ( PAY_STATES().find( ( s ) => s.value === state ) || { label: state } ).label;

export const PayState = ( { payment } ) => (
	<Fragment>
		<Badge tone={ TONE[ payment.state ] || 'neutral' }>{ payment.state_name || nameOf( payment.state ) }</Badge>
		{ payment.mode === 'test' && <Badge>{ __( 'Test', 'liberonda-forms' ) }</Badge> }
	</Fragment>
);

export const KIND = () => ( { subscription: __( 'Subscription', 'liberonda-forms' ), renewal: __( 'Renewal', 'liberonda-forms' ), double: __( 'Paid twice', 'liberonda-forms' ) } );

function Refund( { payment, onDone, onClose } ) {
	const { can } = payment;
	const [ all, setAll ] = useState( true );
	const [ amount, setAmount ] = useState( '' );
	const [ manual, setManual ] = useState( ! can.refund );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const give = async () => {
		setBusy( true );
		setError( '' );
		try {
			const out = await post( `/payments/${ payment.id }/refund`, { amount: all ? payment.left : amount.trim(), before: payment.units, manual } );
			toast( manual ? __( 'Written down', 'liberonda-forms' ) : __( 'The money is on its way back', 'liberonda-forms' ) );
			onDone( out );
		} catch ( e ) {
			setError( errorText( e ) );
			setBusy( false );
		}
	};
	return (
		<Modal title={ __( 'Give money back', 'liberonda-forms' ) } size="small" onClose={ busy ? () => {} : onClose } error={ error } footer={ (
			<Fragment>
				<Button disabled={ busy } onClick={ onClose }>{ __( 'Cancel', 'liberonda-forms' ) }</Button>
				<Button kind="danger" busy={ busy } disabled={ busy || ( ! all && ! amount.trim() ) } onClick={ give }>{ manual ? __( 'Write it down', 'liberonda-forms' ) : __( 'Give it back', 'liberonda-forms' ) }</Button>
			</Fragment>
		) }>
			<div className="lbf-a-stack">
				<Choice label={ __( 'How much', 'liberonda-forms' ) } value={ all ? 'all' : 'part' } onChange={ ( v ) => setAll( v === 'all' ) } options={ [ { value: 'all', label: sprintf( __( 'All: %s', 'liberonda-forms' ), payment.left_shown ) }, { value: 'part', label: __( 'A part', 'liberonda-forms' ) } ] } />
				{ ! all && <Text label={ sprintf( __( 'Amount in %s', 'liberonda-forms' ), payment.currency ) } inputMode="decimal" dir="ltr" value={ amount } onChange={ setAmount } /> }
				{ can.refund
					? <Check label={ __( 'I have given it back in another way: only write it down', 'liberonda-forms' ) } checked={ manual } onChange={ setManual } />
					: <p>{ __( 'This way to pay cannot give money back from here. Send it back yourself, then write it down.', 'liberonda-forms' ) }</p> }
				{ ! manual && <p className="lbf-a-muted">{ sprintf( __( '%s sends it to the person. This cannot be undone.', 'liberonda-forms' ), payment.method ) }</p> }
			</div>
		</Modal>
	);
}

const Row = ( { name, children } ) => ( children ? <Fragment><dt>{ name }</dt><dd dir="auto">{ children }</dd></Fragment> : null );

export function PaymentDetail( { id, onChange, inEntry } ) {
	const state = useLoad( `/payments/${ id }` );
	const [ asking, setAsking ] = useState( '' );
	const [ busy, setBusy ] = useState( '' );
	const [ error, setError ] = useState( '' );
	const took = ( out ) => {
		state.setData( out );
		setAsking( '' );
		onChange?.( out );
	};
	const run = async ( what, said ) => {
		setBusy( what );
		setError( '' );
		try {
			took( await post( `/payments/${ id }/${ what }` ) );
			toast( said );
		} catch ( e ) {
			setError( errorText( e ) );
			if ( ! asking ) {
				toast( errorText( e ), 'error' );
			}
		} finally {
			setBusy( '' );
		}
	};
	return (
		<Loaded state={ state }>
			{ ( p ) => (
				<div className="lbf-a-stack lbf-a-pay" data-lbf-a-payment={ p.id }>
					<div className="lbf-a-pay__head">
						<strong>{ p.shown }</strong>
						<span className="lbf-a-row"><PayState payment={ p } />{ KIND()[ p.kind ] && <Badge>{ KIND()[ p.kind ] }</Badge> }</span>
					</div>
					{ p.mode === 'test' && <p className="lbf-a-muted">{ __( 'A try: no money moved.', 'liberonda-forms' ) }</p> }
					{ p.state === 'review' && <Notice tone="warn">{ p.got ? sprintf( __( 'What arrived is not what was asked: %s. Nothing was delivered. Mark it as paid if it is fine, or give it back.', 'liberonda-forms' ), p.got ) : __( 'The answer of the provider does not match this payment. Look at it there before you go on.', 'liberonda-forms' ) }</Notice> }
					{ p.kind === 'double' && <Notice tone="warn">{ __( 'This person paid a second time for the same entry. Most likely it has to go back.', 'liberonda-forms' ) }</Notice> }
					{ p.error && <Notice tone="warn"><span dir="auto">{ p.error }</span></Notice> }
					{ p.bill.length > 0 && (
						<table className="lbf-a-pay__bill">
							<caption className="screen-reader-text">{ __( 'The bill', 'liberonda-forms' ) }</caption>
							<tbody>{ p.bill.map( ( b, i ) => <tr key={ i } className={ `is-${ b.kind }` }><th scope="row" dir="auto">{ b.label }</th><td>{ b.amount }</td></tr> ) }</tbody>
						</table>
					) }
					<dl className="lbf-a-details">
						<Row name={ __( 'Way', 'liberonda-forms' ) }>{ p.method }</Row>
						<Row name={ __( 'Repeats', 'liberonda-forms' ) }>{ p.rhythm && ( p.sub_state === 'ended' ? sprintf( __( '%s, ended', 'liberonda-forms' ), p.rhythm ) : p.sub_state === 'paused' ? sprintf( __( '%s, a payment is late', 'liberonda-forms' ), p.rhythm ) : p.rhythm ) }</Row>
						<Row name={ __( 'Given back', 'liberonda-forms' ) }>{ p.refunded }</Row>
						{ ! inEntry && <Row name={ __( 'Form', 'liberonda-forms' ) }>{ p.form_title }</Row> }
						{ ! inEntry && p.entry_id > 0 && <Row name={ __( 'Entry', 'liberonda-forms' ) }><a href={ screen( 'liberonda-forms-entries', { entry: p.entry_id } ) }>{ p.who || sprintf( __( 'Entry %d', 'liberonda-forms' ), p.entry_id ) }</a></Row> }
						<Row name={ __( 'Asked on', 'liberonda-forms' ) }>{ formatDate( p.created_at, true ) }</Row>
						<Row name={ __( 'Paid on', 'liberonda-forms' ) }>{ p.paid_at && ( p.by ? sprintf( __( '%1$s, marked by %2$s', 'liberonda-forms' ), formatDate( p.paid_at, true ), p.by ) : formatDate( p.paid_at, true ) ) }</Row>
						<Row name={ __( 'Time to pay until', 'liberonda-forms' ) }>{ p.expires_at && [ 'waiting', 'failed' ].includes( p.state ) && formatDate( p.expires_at, true ) }</Row>
						<Row name={ __( 'Code', 'liberonda-forms' ) }>{ p.code }</Row>
						<Row name={ __( 'Reference', 'liberonda-forms' ) }>{ p.reference }</Row>
						<Row name={ __( 'Number at the provider', 'liberonda-forms' ) }>{ p.charge || p.subscription }</Row>
					</dl>
					<div className="lbf-a-row">
						{ p.can.paid && <Button small kind="primary" icon="check" onClick={ () => setAsking( 'paid' ) }>{ __( 'Mark as paid', 'liberonda-forms' ) }</Button> }
						{ p.can.by_hand && <Button small onClick={ () => setAsking( 'refund' ) }>{ __( 'Give money back', 'liberonda-forms' ) }</Button> }
						{ p.can.cancel && <Button small onClick={ () => setAsking( 'cancel' ) }>{ __( 'End the subscription', 'liberonda-forms' ) }</Button> }
						{ p.can.check && <Button small kind="ghost" icon="reset" busy={ busy === 'check' } disabled={ !! busy } onClick={ () => run( 'check', __( 'Up to date', 'liberonda-forms' ) ) }>{ __( 'Ask the provider', 'liberonda-forms' ) }</Button> }
					</div>
					{ p.url && [ 'waiting', 'failed' ].includes( p.state ) && <Text label={ __( 'Link to pay, to send to the person', 'liberonda-forms' ) } value={ p.url } readOnly dir="ltr" onChange={ () => {} } onFocus={ ( e ) => e.target.select() } /> }
					{ ( p.refunds.length > 0 || p.children.length > 0 || p.attempts.length > 0 ) && (
						<details className="lbf-a-more">
							<summary>{ __( 'What happened', 'liberonda-forms' ) }</summary>
							<ul className="lbf-a-pay__log">
								{ p.children.map( ( c ) => <li key={ 'c' + c.id }><span>{ KIND()[ c.kind ] || __( 'Payment', 'liberonda-forms' ) }: { c.shown }</span> <PayState payment={ c } /> <small>{ formatDate( c.paid_at || c.created_at, true ) }</small> <a href={ screen( 'liberonda-forms-payments', { payment: c.id } ) }>{ __( 'Open', 'liberonda-forms' ) }<span className="screen-reader-text"> { c.reference }</span></a></li> ) }
								{ p.refunds.map( ( r, i ) => <li key={ 'r' + i }><span>{ r.how === 'hand' ? sprintf( __( 'Given back in another way: %s', 'liberonda-forms' ), r.amount ) : r.how === 'provider' ? sprintf( __( 'Given back at the provider: %s', 'liberonda-forms' ), r.amount ) : sprintf( __( 'Given back from here: %s', 'liberonda-forms' ), r.amount ) }</span> <small>{ [ formatDate( r.at, true ), r.by ].filter( Boolean ).join( ', ' ) }</small></li> ) }
								{ p.attempts.map( ( a, i ) => <li key={ 'a' + i }><span>{ sprintf( __( 'Went to pay with %s', 'liberonda-forms' ), a.method ) }</span> <small>{ formatDate( a.at, true ) }</small> <small dir="ltr">{ a.ref }</small></li> ) }
							</ul>
						</details>
					) }
					{ asking === 'refund' && <Refund payment={ p } onDone={ took } onClose={ () => setAsking( '' ) } /> }
					{ asking === 'paid' && (
						<Confirm title={ __( 'Has the money arrived?', 'liberonda-forms' ) } action={ __( 'Mark as paid', 'liberonda-forms' ) } busy={ busy === 'paid' } error={ error } onClose={ () => setAsking( '' ) } onConfirm={ () => run( 'paid', __( 'Marked as paid', 'liberonda-forms' ) ) }>
							<p>{ sprintf( __( '%s. The e-mails and services that wait for the money start now. This cannot be taken back.', 'liberonda-forms' ), p.shown ) }</p>
						</Confirm>
					) }
					{ asking === 'cancel' && (
						<Confirm title={ __( 'End the subscription?', 'liberonda-forms' ) } action={ __( 'End it', 'liberonda-forms' ) } busy={ busy === 'cancel' } error={ error } onClose={ () => setAsking( '' ) } onConfirm={ () => run( 'cancel', __( 'The subscription has ended', 'liberonda-forms' ) ) }>
							<p>{ __( 'Nothing more will be charged. What was paid stays paid. To start again, the person has to subscribe again.', 'liberonda-forms' ) }</p>
						</Confirm>
					) }
				</div>
			) }
		</Loaded>
	);
}
