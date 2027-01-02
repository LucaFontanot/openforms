import { h, useState, __ } from '../wp';
import { boot } from '../api';
import { Modal, Choice, Button } from '../ui';

export function previewUrl( formId, alone ) {
	const url = new URL( boot().preview, window.location.href );
	url.searchParams.set( 'liberonda_forms_preview', formId );
	alone && url.searchParams.set( 'liberonda_forms_alone', 1 );
	// The nonce of the API is kept fresh, also after logging in again.
	const nonce = window.wp.apiFetch.nonceMiddleware && window.wp.apiFetch.nonceMiddleware.nonce;
	if ( nonce ) {
		url.searchParams.set( '_wpnonce', nonce );
	}
	return url.toString();
}

export function Preview( { formId, title, onClose } ) {
	const [ size, setSize ] = useState( window.innerWidth < 800 ? 'phone' : 'desktop' );
	const url = previewUrl( formId );
	const sizes = [
		{ value: 'desktop', label: __( 'Computer', 'liberonda-forms' ), icon: 'desktop-size' },
		{ value: 'tablet', label: __( 'Tablet', 'liberonda-forms' ), icon: 'tablet-size' },
		{ value: 'phone', label: __( 'Phone', 'liberonda-forms' ), icon: 'phone-size' },
	];
	return (
		<Modal title={ __( 'Preview', 'liberonda-forms' ) } size="full" onClose={ onClose }>
			<div className="lbf-a-preview">
				<div className="lbf-a-preview__bar">
					<Choice label={ __( 'Screen size', 'liberonda-forms' ) } value={ size } onChange={ setSize } options={ sizes } />
					<Button small href={ url } target="_blank" rel="noopener">{ __( 'Open in a new tab', 'liberonda-forms' ) }</Button>
				</div>
				<div className={ `lbf-a-preview__stage lbf-a-preview__stage--${ size }` }>
					<iframe src={ url } title={ title || __( 'Preview', 'liberonda-forms' ) } />
				</div>
			</div>
		</Modal>
	);
}
