const apiFetch = window.wp.apiFetch;
const base = '/liberonda-forms/v1/admin';

const withQuery = ( path, params ) => {
	const clean = Object.entries( params || {} ).filter( ( [ , v ] ) => v !== '' && v !== undefined && v !== null );
	const query = new URLSearchParams( clean ).toString();
	return base + path + ( query ? ( path.includes( '?' ) ? '&' : '?' ) + query : '' );
};

const call = ( method ) => ( path, data ) => apiFetch( { path: base + path, method, data } );

export const get = ( path, params ) => apiFetch( { path: withQuery( path, params ) } );

// The routes of translations are not under "admin": a translator uses them too.
export const translations = ( path, method = 'GET', data ) => apiFetch( { path: '/liberonda-forms/v1' + path, method, data } );
export const post = call( 'POST' );
export const put = call( 'PUT' );
export const patch = call( 'PATCH' );
export const del = call( 'DELETE' );

export const boot = () => window.liberondaFormsAdmin;

// Address of another screen of the plugin.
export const screen = ( page, args = {}, hash = '' ) => {
	const url = new URL( 'admin.php', window.location.href );
	url.searchParams.set( 'page', page );
	Object.entries( args ).forEach( ( [ k, v ] ) => v !== '' && v !== undefined && url.searchParams.set( k, v ) );
	url.hash = hash;
	return url.toString();
};
