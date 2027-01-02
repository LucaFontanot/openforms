// At once, after the address is confirmed, or after a yes.
import { h, Fragment, __ } from '../../wp';
import { Button, Choice, Notice } from '../../ui';

export function Waits( { label, value, onChange, doc, openOptin } ) {
	const asks = ( ( doc.settings || {} ).optin || {} ).enabled;
	return (
		<Fragment>
			<Choice label={ label } value={ value } onChange={ onChange } options={ [
				{ value: 'none', label: __( 'At once', 'liberonda-forms' ) },
				{ value: 'confirmed', label: __( 'After confirming the address', 'liberonda-forms' ) },
				{ value: 'approved', label: __( 'After my approval', 'liberonda-forms' ) },
			] } />
			{ value === 'confirmed' && ! asks && <Notice tone="warn" action={ <Button small onClick={ openOptin }>{ __( 'Set it up', 'liberonda-forms' ) }</Button> }>{ __( 'The form does not ask for the confirmation yet: turn it on in the tab E-mails.', 'liberonda-forms' ) }</Notice> }
			{ value === 'approved' && <p className="lbf-a-muted">{ __( 'Each entry gets the buttons “Approve” and “Refuse”.', 'liberonda-forms' ) }</p> }
		</Fragment>
	);
}
