import { h, useState, __ } from '../wp';
import { boot } from '../api';
import { Modal, Choice, Button } from '../ui';

export function previewUrl( formId ) {
	const url = new URL( boot().preview, window.location.href );
	url.searchParams.set( 'opf_preview', formId );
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
		{ value: 'phone', label: __( 'Phone', 'openforms' ), icon: 'phone-size' },
		{ value: 'tablet', label: __( 'Tablet', 'openforms' ), icon: 'tablet-size' },
		{ value: 'desktop', label: __( 'Computer', 'openforms' ), icon: 'desktop-size' },
	];
	return (
		<Modal title={ __( 'Preview', 'openforms' ) } size="full" onClose={ onClose }>
			<div className="of-preview">
				<div className="of-preview__bar">
					<Choice label={ __( 'Screen size', 'openforms' ) } value={ size } onChange={ setSize } options={ sizes } />
					<p>{ __( 'This is a test. Nothing you send from here is saved.', 'openforms' ) }</p>
					<Button small href={ url } target="_blank" rel="noopener">{ __( 'Open in a new tab', 'openforms' ) }</Button>
				</div>
				<div className={ `of-preview__stage of-preview__stage--${ size }` }>
					<iframe src={ url } title={ title || __( 'Preview', 'openforms' ) } />
				</div>
			</div>
		</Modal>
	);
}
