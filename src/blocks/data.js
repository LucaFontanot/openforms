// The forms of the site, printed by the server with the editor.
const data = window.liberondaFormsBlocks || { forms: [], manage: '' };

export const forms = data.forms;
// What can be styled in a block, and the ready looks: see Blocks::looks().
export const tokens = data.tokens || [];
export const presets = data.presets || [];
export const manageUrl = data.manage;
export const canManage = !! data.canManage;
export const formById = ( id ) => forms.find( ( form ) => form.id === id );

export const PARTS = [ 'field', 'step', 'section', 'condition', 'summary', 'progress', 'messages', 'submit', 'extras' ];
export const hasExtras = !! data.extras;

// The fields that start a page: the first one may have no page field of its own.
export function pages( form ) {
	const list = [ { id: '', label: '', fields: [] } ];
	for ( const field of form.fields ) {
		if ( 'page' === field.type ) {
			if ( 1 === list.length && ! list[ 0 ].fields.length && ! list[ 0 ].id ) {
				list.pop();
			}
			list.push( { id: field.id, label: field.label, fields: [] } );
		} else {
			list[ list.length - 1 ].fields.push( field );
		}
	}
	return list;
}

// The fields that belong to the section with this id.
export function sectionFields( form, id ) {
	const out = [];
	const at = form.fields.findIndex( ( field ) => field.id === id );
	for ( let i = at + 1; at >= 0 && i < form.fields.length && ! [ 'section', 'page' ].includes( form.fields[ i ].type ); i++ ) {
		out.push( form.fields[ i ] );
	}
	return out;
}
