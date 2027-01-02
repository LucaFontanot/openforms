// What is on the page for a form, and the blocks that lay one out.
const { createBlock } = window.wp.blocks;

import { PARTS, pages, sectionFields } from './data';

// Every part of one form in the editor, however deep, container or not.
export function placed( blocks, formId, inside = 0, out = [] ) {
	for ( const block of blocks ) {
		const [ space, name ] = block.name.split( '/' );
		let own = inside;
		if ( 'liberonda-forms' === space ) {
			own = inside || block.attributes.formId;
			if ( own === formId && PARTS.includes( name ) ) {
				out.push( { name, clientId: block.clientId, fieldId: block.attributes.fieldId || '' } );
			}
		}
		placed( block.innerBlocks, formId, 'liberonda-forms' === space && 'form' === name ? block.attributes.formId : inside, out );
	}
	return out;
}

// Field ids that the placed blocks show, each as often as it shows.
export function shownFields( form, parts ) {
	const ids = [];
	for ( const part of parts ) {
		if ( 'field' === part.name && part.fieldId ) {
			ids.push( { id: part.fieldId, clientId: part.clientId } );
		} else if ( 'section' === part.name ) {
			sectionFields( form, part.fieldId ).forEach( ( field ) => ids.push( { id: field.id, clientId: part.clientId } ) );
		} else if ( 'step' === part.name ) {
			const page = pages( form ).find( ( item ) => item.id === part.fieldId ) || pages( form )[ 0 ];
			page.fields.forEach( ( field ) => ids.push( { id: field.id, clientId: part.clientId } ) );
		}
	}
	return ids;
}

export const fieldBlock = ( formId, field ) => createBlock( 'liberonda-forms/field', { formId, fieldId: field.id } );

const WIDTHS = { half: 6, third: 4, 'two-thirds': 8, quarter: 3, 'three-quarters': 9, sixth: 2, 'five-sixths': 10 };

// Fields that share a line in the form share it here too, in the editor's own columns.
function rows( formId, fields ) {
	const out = [];
	let row = [];
	let used = 0;
	const close = () => {
		if ( row.length ) {
			out.push( createBlock( 'core/columns', {}, row.map( ( field ) => createBlock( 'core/column', { width: Math.floor( ( WIDTHS[ field.width ] / 12 ) * 10000 ) / 100 + '%' }, [ fieldBlock( formId, field ) ] ) ) ) );
		}
		row = [];
		used = 0;
	};
	for ( const field of fields ) {
		const width = 'hidden' === field.type ? 0 : WIDTHS[ field.width ];
		if ( ! width || used + width > 12 ) {
			close();
		}
		if ( width ) {
			row.push( field );
			used += width;
		} else {
			out.push( fieldBlock( formId, field ) );
		}
	}
	close();
	return out;
}

// The whole form as blocks that can be moved about.
export function split( form ) {
	const formId = form.id;
	const part = ( name, more = {} ) => createBlock( 'liberonda-forms/' + name, { formId, ...more } );
	const list = pages( form );
	const blocks = [ part( 'messages' ) ];
	if ( list.length > 1 ) {
		if ( 'none' !== form.progress ) {
			blocks.push( part( 'progress' ) );
		}
		list.forEach( ( page ) => blocks.push( part( 'step', { fieldId: page.id } ) ) );
	} else {
		let section = false;
		const loose = [];
		for ( const field of list[ 0 ].fields ) {
			if ( 'section' === field.type ) {
				section = true;
				blocks.push( ...rows( formId, loose.splice( 0 ) ), part( 'section', { fieldId: field.id } ) );
			} else if ( ! section && 'hidden' !== field.type ) {
				loose.push( field );
			}
		}
		blocks.push( ...rows( formId, loose ) );
		// Hidden values keep travelling with the form.
		list[ 0 ].fields.filter( ( field ) => 'hidden' === field.type ).forEach( ( field ) => blocks.push( fieldBlock( formId, field ) ) );
	}
	blocks.push( part( 'submit' ) );
	return blocks;
}
