// What to copy to put the form on the site, or to send to somebody.
import { h, Fragment, __ } from '../../wp';
import { Switch, Icon } from '../../ui';
import { copyText } from '../../ui/copy';
import { given } from './kit';

const Code = ( { label, help, code } ) => (
	<div className="lbf-a-show__code">
		<strong>{ label }</strong>
		<button type="button" className="lbf-a-shortcode" onClick={ () => copyText( code ) }><code dir="ltr">{ code }</code><Icon name="copy" size={ 16 } /><span className="screen-reader-text">{ __( 'Copy', 'liberonda-forms' ) }</span></button>
		{ help && <p className="lbf-a-field__help">{ help }</p> }
	</div>
);

export function Share( { show, put, formId } ) {
	const way = show.layer.way;
	// Inside a shortcode a quote or a bracket would end it.
	const name = ( show.button_text || __( 'Open the form', 'liberonda-forms' ) ).replace( /["[\]]/g, '' );
	return (
		<div className="lbf-a-stack">
			{ way === 'none' ? (
				<Code label={ __( 'The form, in a page', 'liberonda-forms' ) } code={ `[liberonda_forms id="${ formId }"]` } help={ __( 'In the block editor add the block “Form”, or paste this shortcode anywhere.', 'liberonda-forms' ) } />
			) : (
				<Fragment>
					<Code label={ __( 'A button that opens the form', 'liberonda-forms' ) } code={ `[liberonda_forms id="${ formId }" display="${ way }" button="${ name }"]` } help={ __( 'The block “Form” can do the same: choose “A button” in its settings.', 'liberonda-forms' ) } />
					<Code label={ __( 'Address for a link or a menu', 'liberonda-forms' ) } code={ `#lbf-open-${ formId }` } help={ __( 'It works in the texts, the buttons and the menus of your site.', 'liberonda-forms' ) } />
				</Fragment>
			) }
			<Switch label={ __( 'A page of its own', 'liberonda-forms' ) } help={ __( 'An address that shows only the form, to send in a message or to put behind a QR code. Search engines are asked not to list it.', 'liberonda-forms' ) } checked={ show.page } onChange={ ( page ) => put( '', { page } ) } />
			{ show.page && <Code label={ __( 'Its address', 'liberonda-forms' ) } code={ given().page + formId } help={ __( 'It works once the form is published.', 'liberonda-forms' ) } /> }
		</div>
	);
}
