import { __ } from '../wp';
import { toast } from './toast';

export const copyText = async ( text ) => {
	try {
		await navigator.clipboard.writeText( text );
	} catch ( e ) {
		// Plain http sites have no clipboard API.
		const area = document.createElement( 'textarea' );
		area.value = text;
		( document.querySelector( 'dialog[open]' ) || document.body ).appendChild( area );
		area.select();
		document.execCommand( 'copy' );
		area.remove();
	}
	toast( __( 'Copied. Paste it into a page or post.', 'liberonda-forms' ) );
};
