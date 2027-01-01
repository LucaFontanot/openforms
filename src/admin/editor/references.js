// Every place of a form that names a field, a choice of a field, or both. Nothing else in the
// editor knows where these places are: a new name, a removal and a warning all come through here.
// It goes by the names of the settings, so most new ones are found without a change here;
// tests/vectors/references.json holds a document with all of them.

const NOT_HERE = [ 'schema', 'language', 'languages', 'design', 'translations', 'translation_sources' ];
const ONE = /^(field|.+_field)$/;
const MANY = [ 'fields', 'edit_fields', 'keys', 'pass' ];
// Names that mean a field in one part of the document only.
const ONLY = { notifications: [ 'reply_to' ], integrations: [ 'consent' ] };
// What goes to a service carries the names the service gave: only the tags in it are ours.
const FOREIGN = [ 'values', 'custom', 'settings' ];

const isMap = ( v ) => !! v && typeof v === 'object' && ! Array.isArray( v );
const mapOf = ( object, edit ) => Object.fromEntries( Object.entries( object ).map( ( [ k, v ] ) => [ k, edit( v, k ) ] ) );

/*
 * visit( kind, value, at ) gets each place and returns what stands there from now on.
 *   key      the key of a field
 *   keys     a list of them
 *   rule     { field, part, op, value } of a condition
 *   formula  a formula
 *   text     any text, which may hold tags such as {field:email}
 * at: { part: a section of the document, id: a service or a group of settings, item: the field,
 * e-mail, message, feed or group, path: the names from there to the value }.
 * picks( field ) names further settings of a field that hold the key of another one.
 */
export function walk( doc, visit, picks = () => [] ) {
	const group = ( value, at ) => ( { ...value, rules: value.rules.map( ( r ) => ( r && r.rules ? group( r, at ) : visit( 'rule', r, at ) ) ) } );
	const node = ( value, name, at, foreign, named ) => {
		if ( typeof value === 'string' ) {
			if ( ! foreign && ( ONE.test( name ) || named.includes( name ) ) ) {
				return visit( 'key', value, at );
			}
			return visit( at.part === 'fields' && name === 'formula' ? 'formula' : 'text', value, at );
		}
		if ( Array.isArray( value ) ) {
			return ! foreign && at.part !== 'fields' && MANY.includes( name ) ? visit( 'keys', value, at ) : value.map( ( v ) => ( typeof v === 'string' ? visit( 'text', v, at ) : node( v, name, at, foreign, named ) ) );
		}
		if ( ! isMap( value ) ) {
			return value;
		}
		if ( ! foreign && Array.isArray( value.rules ) ) {
			return group( value, at );
		}
		return mapOf( value, ( v, k ) => node( v, k, { ...at, path: [ ...at.path, k ] }, foreign || ( at.part === 'integrations' && FOREIGN.includes( k ) ), named ) );
	};
	const item = ( part, id, value, named = ONLY[ part ] || [] ) => node( value, '', { part, id, item: value, path: [] }, false, named );
	return mapOf( doc, ( value, part ) => {
		if ( NOT_HERE.includes( part ) || ! value ) {
			return value;
		}
		if ( part === 'fields' ) {
			// The fields of a repeating group are fields like the others.
			const field = ( { fields, ...own } ) => {
				const next = item( part, own.id, own, picks( own ) );
				return fields === undefined ? next : { ...next, fields: own.type === 'repeater' && Array.isArray( fields ) ? fields.map( field ) : fields };
			};
			return value.map( field );
		}
		if ( part === 'integrations' ) {
			return mapOf( value, ( service, id ) => ( {
				...service,
				...( service.settings ? { settings: node( service.settings, 'settings', { part, id, item: service, path: [ 'settings' ] }, true, [] ) } : {} ),
				...( service.feeds ? { feeds: service.feeds.map( ( feed ) => item( part, id, feed ) ) } : {} ),
			} ) );
		}
		if ( Array.isArray( value ) ) {
			return value.map( ( v ) => ( isMap( v ) ? item( part, v.id, v ) : v ) );
		}
		if ( part === 'settings' ) {
			return mapOf( value, ( v, id ) => ( isMap( v ) ? item( part, id, v ) : node( v, id, { part, id, item: value, path: [] }, false, [] ) ) );
		}
		return node( value, part, { part, id: part, item: value, path: [] }, false, [] );
	} );
}

// In a repeating group, {field:people.name} and {field:people.2.name} name a field too.
const tagOf = ( key, more = '', group = '' ) => new RegExp( `(\\{field:${ group ? `(?:${ group }\\.(?:\\d+\\.)?)?` : '' })${ key }(?=[.}])`, more );
const refOf = ( key, more = '', group = '' ) => new RegExp( `(\\{\\s*${ group ? `(?:${ group }\\s*\\.\\s*)?` : '' })${ key }(?=\\s*[.}])`, more );

// The document with another key for a field, in every place that names it. group: the key of the
// repeating group the field is in.
export const withKey = ( doc, from, to, picks, group ) => walk( doc, ( kind, value ) => {
	switch ( kind ) {
		case 'key': return value === from ? to : value;
		case 'keys': return value.map( ( k ) => ( k === from ? to : k ) );
		case 'rule': return value && value.field === from ? { ...value, field: to } : value;
		case 'formula': return value.replace( refOf( from, 'g', group ), '$1' + to );
		default: return inText( value, from, to, group );
	}
}, picks );
export const inText = ( text, from, to, group ) => String( text ).replace( tagOf( from, 'g', group ), '$1' + to );

const either = ( value, edit ) => ( Array.isArray( value ) ? value.map( edit ) : edit( value ) );

// The document with another stored value for a choice, in every condition that compares with it.
export const withChoice = ( doc, key, from, to ) => walk( doc, ( kind, value ) => ( kind === 'rule' && value && value.field === key ? { ...value, value: either( value.value, ( v ) => ( v === from ? to : v ) ) } : value ) );

// The places that name a field: [ { kind, ...at } ].
export function placesOf( doc, key, picks, group ) {
	const out = [];
	walk( doc, ( kind, value, at ) => {
		const found = { key: () => value === key, keys: () => value.includes( key ), rule: () => value && value.field === key, formula: () => refOf( key, '', group ).test( value ), text: () => tagOf( key, '', group ).test( value ) }[ kind ]();
		found && out.push( { kind, ...at } );
		return value;
	}, picks );
	return out;
}

// The conditions that compare a field with one of these values.
export function placesOfChoices( doc, key, values ) {
	const out = [];
	walk( doc, ( kind, value, at ) => {
		if ( kind === 'rule' && value && value.field === key && [].concat( value.value ).some( ( v ) => values.includes( v ) ) ) {
			out.push( { kind, ...at } );
		}
		return value;
	} );
	return out;
}
