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
			sender.current.elements.opf_doc.value = JSON.stringify( latest.current );
			sender.current.submit();
		}, first.current ? 0 : 800 );
		return () => window.clearTimeout( timer );
	}, [ wanted, over, again ] );
	const url = new URL( previewUrl( formId ) );
	over && url.searchParams.set( 'opf_layer', 1 );
	return (
		<section className={ `of-live of-live--${ device } of-show__sample` } aria-label={ __( 'Sample', 'openforms' ) }>
			<div className="of-live__bar">
				<Button small icon="reset" onClick={ () => setAgain( again + 1 ) }>{ __( 'Show again', 'openforms' ) }</Button>
				<Choice label={ __( 'Screen size', 'openforms' ) } value={ device } onChange={ setDevice } options={ DEVICES().map( ( d ) => ( { ...d, label: <span className="screen-reader-text">{ d.title }</span> } ) ) } />
			</div>
			<form ref={ sender } method="post" action={ url.toString() } target="of-show" hidden><input type="hidden" name="opf_doc" /></form>
			<div className="of-live__stage"><iframe name="of-show" title={ title } /></div>
		</section>
	);
}
