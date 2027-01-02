// The payment of an entry, next to its answers.
import { h, __ } from '../wp';
import { Section } from '../ui';
import { PaymentDetail } from './payment-detail';

export const EntryPayment = ( { entry, reload } ) => ( entry.payment ? (
	<Section title={ __( 'Payment', 'liberonda-forms' ) }>
		<PaymentDetail key={ entry.payment.id } id={ entry.payment.id } onChange={ reload } inEntry />
	</Section>
) : null );
