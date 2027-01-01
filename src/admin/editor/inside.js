// The fields of repeating groups. A group holds its own list in "fields"; everything else of the
// editor reaches those fields through here.

// Kinds that have no place in a row, as Repeater\Rows::OUTSIDE.
const OUTSIDE = [ 'file', 'signature', 'password', 'serial', 'repeater', 'page', 'section', 'payment' ];
export const MOST_INSIDE = 30;

export const allowed = ( type ) => ! OUTSIDE.includes( type );
export const isGroup = ( field ) => !! field && field.type === 'repeater';
export const inside = ( field ) => ( isGroup( field ) && Array.isArray( field.fields ) ? field.fields : [] );

// Every field of a form, those of a group right after it.
export const flat = ( fields ) => fields.flatMap( ( f ) => [ f, ...inside( f ) ] );

// The group a field is in, if it is in one.
export const groupOf = ( fields, id ) => fields.find( ( f ) => inside( f ).some( ( x ) => x.id === id ) ) || null;

// The list a field stands in: that of its group, or the form.
export const listOf = ( fields, id ) => {
	const group = groupOf( fields, id );
	return group ? group.fields : fields;
};

// The fields with another list for a group; without a group, the list itself.
export const withList = ( fields, groupId, list ) => ( groupId ? fields.map( ( f ) => ( f.id === groupId ? { ...f, fields: list } : f ) ) : list );

// Each field passed through edit( field ), wherever it is.
export const mapFields = ( fields, edit ) => fields.map( ( f ) => {
	const next = edit( f );
	const list = inside( next );
	const inner = list.map( edit );
	return inner.some( ( x, i ) => x !== list[ i ] ) ? { ...next, fields: inner } : next;
} );

export const editField = ( fields, id, edit ) => mapFields( fields, ( f ) => ( f.id === id ? edit( f ) : f ) );

export const without = ( fields, ids ) => fields.filter( ( f ) => ! ids.includes( f.id ) ).map( ( f ) => ( inside( f ).some( ( x ) => ids.includes( x.id ) ) ? { ...f, fields: f.fields.filter( ( x ) => ! ids.includes( x.id ) ) } : f ) );

// What a field can look at: in a group, the fields of its own row and those of the form outside.
export function scope( fields, field ) {
	const group = field && groupOf( fields, field.id );
	return group ? fields.flatMap( ( f ) => ( f === group ? group.fields : [ f ] ) ) : fields;
}

// The fields of groups beside the others, for trying one row of them.
export const level = ( fields ) => fields.flatMap( ( f ) => ( isGroup( f ) ? [ { ...f, fields: [] }, ...inside( f ) ] : [ f ] ) );
