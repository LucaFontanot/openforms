// Shared by the list and the detail of entries.
import { __, _x } from '../wp';

export const ENTRY_STATUS = () => ( {
	new: { tone: 'info', label: __( 'New', 'openforms' ) },
	read: { tone: 'neutral', label: _x( 'Read', 'status of an entry', 'openforms' ) },
	archived: { tone: 'neutral', label: __( 'Archived', 'openforms' ) },
	quarantine: { tone: 'warn', label: __( 'In quarantine', 'openforms' ) },
	spam: { tone: 'fail', label: __( 'Spam', 'openforms' ) },
	trash: { tone: 'fail', label: __( 'In the bin', 'openforms' ) },
} );

export const asText = ( v ) => ( v === null || v === undefined ? '' : Array.isArray( v ) ? v.join( ', ' ) : typeof v === 'object' ? Object.values( v ).filter( Boolean ).join( ' ' ) : String( v ) );

export const reasonsOf = ( entry ) => ( entry.reasons || entry.spam_reasons || [] ).map( ( r ) => ( typeof r === 'string' ? r : r.text ) ).filter( Boolean );

// The first answers of an entry, to recognise it in a list. Sensitive ones stay hidden.
export function summary( entry ) {
	if ( entry.fields ) {
		return entry.fields.map( ( f ) => ( f.sensitive ? '••••' : f.text || asText( f.value ) ) ).filter( Boolean ).slice( 0, 3 ).join( ' · ' );
	}
	return Object.values( entry.data || {} ).map( asText ).filter( Boolean ).slice( 0, 3 ).join( ' · ' );
}
