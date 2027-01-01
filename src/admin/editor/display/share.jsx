// What to copy to put the form on the site, or to send to somebody.
import { h, Fragment, __ } from '../../wp';
import { Switch, Icon } from '../../ui';
import { copyText } from '../../ui/copy';
import { given } from './kit';

const Code = ( { label, help, code } ) => (
	<div className="of-show__code">
		<strong>{ label }</strong>
		<button type="button" className="of-shortcode" onClick={ () => copyText( code ) }><code dir="ltr">{ code }</code><Icon name="copy" size={ 16 } /><span className="screen-reader-text">{ __( 'Copy', 'openforms' ) }</span></button>
		{ help && <p className="of-field__help">{ help }</p> }
	</div>
);

export function Share( { show, put, formId } ) {
	const way = show.layer.way;
	// Inside a shortcode a quote or a bracket would end it.
	const name = ( show.button_text || __( 'Open the form', 'openforms' ) ).replace( /["[\]]/g, '' );
	return (
		<div className="of-stack">
			{ way === 'none' ? (
				<Code label={ __( 'The form, in a page', 'openforms' ) } code={ `[openforms id="${ formId }"]` } help={ __( 'In the block editor add the block “Form”, or paste this shortcode anywhere.', 'openforms' ) } />
			) : (
				<Fragment>
					<Code label={ __( 'A button that opens the form', 'openforms' ) } code={ `[openforms id="${ formId }" display="${ way }" button="${ name }"]` } help={ __( 'The block “Form” can do the same: choose “A button” in its settings.', 'openforms' ) } />
					<Code label={ __( 'Address for a link or a menu', 'openforms' ) } code={ `#openforms-${ formId }` } help={ __( 'It works in the texts, the buttons and the menus of your site.', 'openforms' ) } />
				</Fragment>
			) }
			<Switch label={ __( 'A page of its own', 'openforms' ) } help={ __( 'An address that shows only the form, to send in a message or to put behind a QR code. Search engines are asked not to list it.', 'openforms' ) } checked={ show.page } onChange={ ( page ) => put( '', { page } ) } />
			{ show.page && <Code label={ __( 'Its address', 'openforms' ) } code={ given().page + formId } help={ __( 'It works once the form is published.', 'openforms' ) } /> }
		</div>
	);
}
