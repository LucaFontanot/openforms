// The design of one form beside the form itself.
import { h, useState, useEffect, __ } from '../wp';
import { DesignEditor } from '../look/editor';
import { Live } from '../look/live';
import { previewUrl } from './preview';

export function Look( { doc, change, formId, focus } ) {
	const [ jump, setJump ] = useState( focus );
	useEffect( () => {
		if ( focus ) {
			setJump( focus );
		}
	}, [ focus ] );
	const css = ( doc.settings.css || {} ).code || '';
	return (
		<div className="lbf-a-look">
			<DesignEditor
				formId={ formId }
				value={ doc.design }
				onChange={ ( design, tag ) => change( ( now ) => ( { ...now, design } ), tag ) }
				css={ css }
				onCss={ ( code ) => change( ( now ) => ( { ...now, settings: { ...now.settings, css: { code } } } ), 'css' ) }
				jump={ jump }
			/>
			<Live address={ ( alone ) => previewUrl( formId, alone ) } doc={ doc } design={ doc.design || {} } title={ __( 'Your form with this look', 'liberonda-forms' ) } onPick={ ( group ) => setJump( ( j ) => ( { id: 'look-' + group, n: ( ( j && j.n ) || 0 ) + 1 } ) ) } />
		</div>
	);
}
