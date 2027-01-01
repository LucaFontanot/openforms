// One payment: the bill, where the money is, and what the owner can do about it.
// In the page Payments and next to an entry.
import { h, Fragment, useState, __, sprintf } from '../wp';
import { post, screen } from '../api';
import { useLoad, errorText } from '../hooks';
import { Badge, Button, Check, Choice, Confirm, Loaded, Modal, Notice, Text, formatDate, toast } from '../ui';

const TONE = { paid: 'ok', processing: 'info', waiting: 'warn', failed: 'warn', review: 'warn', partly: 'info' };

export const PAY_STATES = () => [
	{ value: 'arrived', label: __( 'All that arrived', 'openforms' ) },
	{ value: 'open', label: __( 'All still to arrive', 'openforms' ) },
	{ value: 'waiting', label: __( 'To be paid', 'openforms' ) },
	{ value: 'processing', label: __( 'On its way', 'openforms' ) },
	{ value: 'paid', label: __( 'Paid', 'openforms' ) },
	{ value: 'partly', label: __( 'Partly given back', 'openforms' ) },
	{ value: 'refunded', label: __( 'Given back', 'openforms' ) },
	{ value: 'failed', label: __( 'Did not succeed', 'openforms' ) },
	{ value: 'expired', label: __( 'Not paid in time', 'openforms' ) },
	{ value: 'review', label: __( 'To be checked', 'openforms' ) },
];
const nameOf = ( state ) => ( PAY_STATES().find( ( s ) => s.value === state ) || { label: state } ).label;

export const PayState = ( { payment } ) => (
	<Fragment>
		<Badge tone={ TONE[ payment.state ] || 'neutral' }>{ payment.state_name || nameOf( payment.state ) }</Badge>
		{ payment.mode === 'test' && <Badge>{ __( 'Test', 'openforms' ) }</Badge> }
	</Fragment>
);

export const KIND = () => ( { subscription: __( 'Subscription', 'openforms' ), renewal: __( 'Renewal', 'openforms' ), double: __( 'Paid twice', 'openforms' ) } );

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
			toast( manual ? __( 'Written down', 'openforms' ) : __( 'The money is on its way back', 'openforms' ) );
			onDone( out );
		} catch ( e ) {
			setError( errorText( e ) );
			setBusy( false );
		}
	};
	return (
		<Modal title={ __( 'Give money back', 'openforms' ) } size="small" onClose={ busy ? () => {} : onClose } error={ error } footer={ (
			<Fragment>
				<Button disabled={ busy } onClick={ onClose }>{ __( 'Cancel', 'openforms' ) }</Button>
				<Button kind="danger" busy={ busy } disabled={ busy || ( ! all && ! amount.trim() ) } onClick={ give }>{ manual ? __( 'Write it down', 'openforms' ) : __( 'Give it back', 'openforms' ) }</Button>
			</Fragment>
		) }>
			<div className="of-stack">
				<Choice label={ __( 'How much', 'openforms' ) } value={ all ? 'all' : 'part' } onChange={ ( v ) => setAll( v === 'all' ) } options={ [ { value: 'all', label: sprintf( __( 'All: %s', 'openforms' ), payment.left_shown ) }, { value: 'part', label: __( 'A part', 'openforms' ) } ] } />
				{ ! all && <Text label={ sprintf( __( 'Amount in %s', 'openforms' ), payment.currency ) } inputMode="decimal" dir="ltr" value={ amount } onChange={ setAmount } /> }
				{ can.refund
					? <Check label={ __( 'I have given it back in another way: only write it down', 'openforms' ) } checked={ manual } onChange={ setManual } />
					: <p>{ __( 'This way to pay cannot give money back from here. Send it back yourself, then write it down.', 'openforms' ) }</p> }
				{ ! manual && <p className="of-muted">{ sprintf( __( '%s sends it to the person. This cannot be undone.', 'openforms' ), payment.method ) }</p> }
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
				<div className="of-stack of-pay" data-of-payment={ p.id }>
					<div className="of-pay__head">
						<strong>{ p.shown }</strong>
						<span className="of-row"><PayState payment={ p } />{ KIND()[ p.kind ] && <Badge>{ KIND()[ p.kind ] }</Badge> }</span>
					</div>
					{ p.mode === 'test' && <p className="of-muted">{ __( 'A try: no money moved.', 'openforms' ) }</p> }
					{ p.state === 'review' && <Notice tone="warn">{ p.got ? sprintf( __( 'What arrived is not what was asked: %s. Nothing was delivered. Mark it as paid if it is fine, or give it back.', 'openforms' ), p.got ) : __( 'The answer of the provider does not match this payment. Look at it there before you go on.', 'openforms' ) }</Notice> }
					{ p.kind === 'double' && <Notice tone="warn">{ __( 'This person paid a second time for the same entry. Most likely it has to go back.', 'openforms' ) }</Notice> }
					{ p.error && <Notice tone="warn"><span dir="auto">{ p.error }</span></Notice> }
					{ p.bill.length > 0 && (
						<table className="of-pay__bill">
							<caption className="screen-reader-text">{ __( 'The bill', 'openforms' ) }</caption>
							<tbody>{ p.bill.map( ( b, i ) => <tr key={ i } className={ `is-${ b.kind }` }><th scope="row" dir="auto">{ b.label }</th><td>{ b.amount }</td></tr> ) }</tbody>
						</table>
					) }
					<dl className="of-details">
						<Row name={ __( 'Way', 'openforms' ) }>{ p.method }</Row>
						<Row name={ __( 'Repeats', 'openforms' ) }>{ p.rhythm && ( p.sub_state === 'ended' ? sprintf( __( '%s, ended', 'openforms' ), p.rhythm ) : p.sub_state === 'paused' ? sprintf( __( '%s, a payment is late', 'openforms' ), p.rhythm ) : p.rhythm ) }</Row>
						<Row name={ __( 'Given back', 'openforms' ) }>{ p.refunded }</Row>
						{ ! inEntry && <Row name={ __( 'Form', 'openforms' ) }>{ p.form_title }</Row> }
						{ ! inEntry && p.entry_id > 0 && <Row name={ __( 'Entry', 'openforms' ) }><a href={ screen( 'openforms-entries', { entry: p.entry_id } ) }>{ p.who || sprintf( __( 'Entry %d', 'openforms' ), p.entry_id ) }</a></Row> }
						<Row name={ __( 'Asked on', 'openforms' ) }>{ formatDate( p.created_at, true ) }</Row>
						<Row name={ __( 'Paid on', 'openforms' ) }>{ p.paid_at && ( p.by ? sprintf( __( '%1$s, marked by %2$s', 'openforms' ), formatDate( p.paid_at, true ), p.by ) : formatDate( p.paid_at, true ) ) }</Row>
						<Row name={ __( 'Time to pay until', 'openforms' ) }>{ p.expires_at && [ 'waiting', 'failed' ].includes( p.state ) && formatDate( p.expires_at, true ) }</Row>
						<Row name={ __( 'Code', 'openforms' ) }>{ p.code }</Row>
						<Row name={ __( 'Reference', 'openforms' ) }>{ p.reference }</Row>
						<Row name={ __( 'Number at the provider', 'openforms' ) }>{ p.charge || p.subscription }</Row>
					</dl>
					<div className="of-row">
						{ p.can.paid && <Button small kind="primary" icon="check" onClick={ () => setAsking( 'paid' ) }>{ __( 'Mark as paid', 'openforms' ) }</Button> }
						{ p.can.by_hand && <Button small onClick={ () => setAsking( 'refund' ) }>{ __( 'Give money back', 'openforms' ) }</Button> }
						{ p.can.cancel && <Button small onClick={ () => setAsking( 'cancel' ) }>{ __( 'End the subscription', 'openforms' ) }</Button> }
						{ p.can.check && <Button small kind="ghost" icon="reset" busy={ busy === 'check' } disabled={ !! busy } onClick={ () => run( 'check', __( 'Up to date', 'openforms' ) ) }>{ __( 'Ask the provider', 'openforms' ) }</Button> }
					</div>
					{ p.url && [ 'waiting', 'failed' ].includes( p.state ) && <Text label={ __( 'Link to pay, to send to the person', 'openforms' ) } value={ p.url } readOnly dir="ltr" onChange={ () => {} } onFocus={ ( e ) => e.target.select() } /> }
					{ ( p.refunds.length > 0 || p.children.length > 0 || p.attempts.length > 0 ) && (
						<details className="of-more">
							<summary>{ __( 'What happened', 'openforms' ) }</summary>
							<ul className="of-pay__log">
								{ p.children.map( ( c ) => <li key={ 'c' + c.id }><span>{ KIND()[ c.kind ] || __( 'Payment', 'openforms' ) }: { c.shown }</span> <PayState payment={ c } /> <small>{ formatDate( c.paid_at || c.created_at, true ) }</small> <a href={ screen( 'openforms-payments', { payment: c.id } ) }>{ __( 'Open', 'openforms' ) }<span className="screen-reader-text"> { c.reference }</span></a></li> ) }
								{ p.refunds.map( ( r, i ) => <li key={ 'r' + i }><span>{ r.how === 'hand' ? sprintf( __( 'Given back in another way: %s', 'openforms' ), r.amount ) : r.how === 'provider' ? sprintf( __( 'Given back at the provider: %s', 'openforms' ), r.amount ) : sprintf( __( 'Given back from here: %s', 'openforms' ), r.amount ) }</span> <small>{ [ formatDate( r.at, true ), r.by ].filter( Boolean ).join( ', ' ) }</small></li> ) }
								{ p.attempts.map( ( a, i ) => <li key={ 'a' + i }><span>{ sprintf( __( 'Went to pay with %s', 'openforms' ), a.method ) }</span> <small>{ formatDate( a.at, true ) }</small> <small dir="ltr">{ a.ref }</small></li> ) }
							</ul>
						</details>
					) }
					{ asking === 'refund' && <Refund payment={ p } onDone={ took } onClose={ () => setAsking( '' ) } /> }
					{ asking === 'paid' && (
						<Confirm title={ __( 'Has the money arrived?', 'openforms' ) } action={ __( 'Mark as paid', 'openforms' ) } busy={ busy === 'paid' } error={ error } onClose={ () => setAsking( '' ) } onConfirm={ () => run( 'paid', __( 'Marked as paid', 'openforms' ) ) }>
							<p>{ sprintf( __( '%s. The e-mails and services that wait for the money start now. This cannot be taken back.', 'openforms' ), p.shown ) }</p>
						</Confirm>
					) }
					{ asking === 'cancel' && (
						<Confirm title={ __( 'End the subscription?', 'openforms' ) } action={ __( 'End it', 'openforms' ) } busy={ busy === 'cancel' } error={ error } onClose={ () => setAsking( '' ) } onConfirm={ () => run( 'cancel', __( 'The subscription has ended', 'openforms' ) ) }>
							<p>{ __( 'Nothing more will be charged. What was paid stays paid. To start again, the person has to subscribe again.', 'openforms' ) }</p>
						</Confirm>
					) }
				</div>
			) }
		</Loaded>
	);
}
