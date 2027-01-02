// Small habits of one person, kept in their browser: colours used, favourite fields, open groups.
const name = ( key ) => 'liberonda_forms_' + key;

export const recall = ( key, fallback = [] ) => {
	try {
		return JSON.parse( window.localStorage.getItem( name( key ) ) ) ?? fallback;
	} catch ( e ) {
		return fallback;
	}
};

export const keep = ( key, value ) => {
	try {
		window.localStorage.setItem( name( key ), JSON.stringify( value ) );
	} catch ( e ) {
		// Private windows may refuse: nothing is lost but the habit.
	}
};

// Newest first, without repeats.
export const remember = ( key, value, most = 8 ) => keep( key, [ value, ...recall( key ).filter( ( v ) => v !== value ) ].slice( 0, most ) );
