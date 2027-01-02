// Ready forms with a contract, a consent, a waiver or health texts: the owner is told that the
// texts are examples, in the gallery and once in the editor. Visitors never see it.
import { h, useState, __ } from './wp';
import { Button, Notice } from './ui';
import { keep, recall, remember } from './ui/memory';

export const examplesText = () => __( 'The legal and health texts of this form are examples. Have a lawyer check them before you publish it.', 'liberonda-forms' );

const KEY = 'example-texts';
export const rememberExamples = ( id ) => remember( KEY, Number( id ), 50 );

export function ExamplesNote( { formId } ) {
	const [ open, setOpen ] = useState( () => recall( KEY ).includes( Number( formId ) ) );
	const close = () => {
		keep( KEY, recall( KEY ).filter( ( id ) => id !== Number( formId ) ) );
		setOpen( false );
	};
	return open ? <Notice tone="warn" action={ <Button small onClick={ close }>{ __( 'Got it', 'liberonda-forms' ) }</Button> }>{ examplesText() }</Notice> : null;
}
