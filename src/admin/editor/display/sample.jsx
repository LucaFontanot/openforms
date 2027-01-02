// The form as visitors will meet it, drawn again while it is being set.
import { h, useState, useEffect, useRef, __ } from '../../wp';
import { Choice, Button } from '../../ui';
import { DEVICES } from '../canvas';
import { previewUrl } from '../preview';

export function Sample( { doc, formId, over, title } ) {
	const sender = useRef();
	const latest = useRef();
	latest.current = doc;
	const [ device, setDevice ] = useState( 'desktop' );
	const [ again, setAgain ] = useState( 0 );
	const first = useRef( true );
	// Translations and e-mails change nothing here.
	const wanted = JSON.stringify( { ...doc, translations: {}, notifications: [] } );
	useEffect( () => {
		const timer = window.setTimeout( () => {
			first.current = false;
			sender.current.elements.liberonda_forms_doc.value = JSON.stringify( latest.current );
			sender.current.submit();
		}, first.current ? 0 : 800 );
		return () => window.clearTimeout( timer );
	}, [ wanted, over, again ] );
	const url = new URL( previewUrl( formId ) );
	over && url.searchParams.set( 'liberonda_forms_layer', 1 );
	return (
		<section className={ `lbf-a-live lbf-a-live--${ device } lbf-a-show__sample` } aria-label={ __( 'Sample', 'liberonda-forms' ) }>
			<div className="lbf-a-live__bar">
				<Button small icon="reset" onClick={ () => setAgain( again + 1 ) }>{ __( 'Show again', 'liberonda-forms' ) }</Button>
				<Choice label={ __( 'Screen size', 'liberonda-forms' ) } value={ device } onChange={ setDevice } options={ DEVICES().map( ( d ) => ( { ...d, label: <span className="screen-reader-text">{ d.title }</span> } ) ) } />
			</div>
			<form ref={ sender } method="post" action={ url.toString() } target="lbf-a-show" hidden><input type="hidden" name="liberonda_forms_doc" /></form>
			<div className="lbf-a-live__stage"><iframe name="lbf-a-show" title={ title } /></div>
		</section>
	);
}
