const { __, sprintf } = window.wp.i18n;
const { useSelect, useDispatch } = window.wp.data;
const { createBlock } = window.wp.blocks;

import { formById } from './data';
import { placed, shownFields, fieldBlock } from './layout';
import { Problem } from './shared';

// Required fields left out, fields placed twice and a missing button, each with its fix.
export function Warnings( { formId, containerId } ) {
	const blocks = useSelect( ( select ) => select( 'core/block-editor' ).getBlocks(), [] );
	const { insertBlocks, removeBlock } = useDispatch( 'core/block-editor' );
	const form = formById( formId );
	const parts = form ? placed( blocks, formId ) : [];
	if ( ! form || ! parts.length ) {
		return null;
	}
	const shown = shownFields( form, parts );
	const missing = form.fields.filter( ( field ) => field.input && field.required && ! shown.some( ( item ) => item.id === field.id ) );
	const doubles = shown.filter( ( item, i ) => shown.findIndex( ( other ) => other.id === item.id ) !== i );
	const buttons = parts.filter( ( part ) => 'submit' === part.name );
	const hidden = shownFields( form, conditions( blocks ).flatMap( ( block ) => placed( block.innerBlocks, formId, block.attributes.formId ) ) );
	const tucked = form.fields.filter( ( field ) => field.input && field.required && hidden.some( ( item ) => item.id === field.id ) );

	// New blocks go at the end of the form's box, above its button.
	const add = ( list ) => {
		if ( containerId ) {
			const inside = blocksById( blocks, containerId ).innerBlocks;
			const at = inside.findIndex( ( block ) => 'liberonda-forms/submit' === block.name );
			insertBlocks( list, at < 0 ? inside.length : at, containerId );
		} else {
			insertBlocks( list );
		}
	};

	return (
		<div className="lbf-warnings">
			{ missing.length > 0 && (
				<Problem action={ __( 'Add them', 'liberonda-forms' ) } onClick={ () => add( missing.map( ( field ) => fieldBlock( formId, field ) ) ) }>
					{ sprintf( /* translators: %s: field names. */ __( 'Required fields that are not on the page: %s. The form cannot be sent without them.', 'liberonda-forms' ), missing.map( ( field ) => field.label ).join( ', ' ) ) }
				</Problem>
			) }
			{ doubles.length > 0 && (
				<Problem action={ __( 'Remove the copies', 'liberonda-forms' ) } onClick={ () => doubles.forEach( ( item ) => removeBlock( item.clientId, false ) ) }>
					{ sprintf( /* translators: %s: field names. */ __( 'Placed more than once: %s. Only the first one shows.', 'liberonda-forms' ), [ ...new Set( doubles.map( ( item ) => form.fields.find( ( field ) => field.id === item.id )?.label ) ) ].join( ', ' ) ) }
				</Problem>
			) }
			{ tucked.length > 0 && (
				<Problem>
					{ sprintf( /* translators: %s: field names. */ __( 'Required fields inside conditional content: %s. They stay required while hidden: whoever does not fill them in is shown the content and cannot send without it. To ask for a field only sometimes, set the rule on the field itself.', 'liberonda-forms' ), tucked.map( ( field ) => field.label ).join( ', ' ) ) }
				</Problem>
			) }
			{ ! buttons.length && (
				<Problem action={ __( 'Add the button', 'liberonda-forms' ) } onClick={ () => add( [ createBlock( 'liberonda-forms/submit', { formId } ) ] ) }>
					{ __( 'There is no button to send this form.', 'liberonda-forms' ) }
				</Problem>
			) }
		</div>
	);
}

const conditions = ( blocks ) => blocks.flatMap( ( block ) => ( 'liberonda-forms/condition' === block.name ? [ block ] : conditions( block.innerBlocks ) ) );

function blocksById( blocks, id ) {
	for ( const block of blocks ) {
		const found = block.clientId === id ? block : blocksById( block.innerBlocks, id );
		if ( found ) {
			return found;
		}
	}
	return null;
}
