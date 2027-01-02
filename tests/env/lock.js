// One run at a time on a test site, for the PHP suites and the browser tests alike: they share
// pages, counters, settings and small must-use plugins. The lock is a listening local port, so
// the system frees it when its holder ends, also after a crash or a kill. The holder tells whoever
// finds it taken who it is.
//
//   node lock.js <command> [arguments]    waits for the lock, runs the command, frees it
const net = require( 'node:net' );
const { spawn } = require( 'node:child_process' );

// The site is the compose project: the same variable chooses it for the tests.
const site = process.env.COMPOSE_PROJECT_NAME || 'liberonda-forms-test';
const port = 20000 + ( [ ...site ].reduce( ( sum, c ) => ( sum * 31 + c.charCodeAt( 0 ) ) >>> 0, 7 ) % 12000 );

const listen = ( holder ) =>
	new Promise( ( done, fail ) => {
		const server = net.createServer( ( socket ) => socket.on( 'error', () => {} ).end( holder ) );
		server.once( 'error', fail );
		server.listen( port, '127.0.0.1', () => done( server ) );
	} );

const ask = () =>
	new Promise( ( done ) => {
		let text = '';
		const socket = net.connect( port, '127.0.0.1' );
		socket.setTimeout( 2000, () => socket.destroy() );
		socket.on( 'data', ( data ) => ( text += data ) );
		socket.on( 'error', () => {} );
		socket.on( 'close', () => done( text ) );
	} );

// Waits for its turn; returns the function that frees the site.
async function acquire( what ) {
	const holder = `${ what } (process ${ process.pid }, since ${ new Date().toLocaleTimeString() }, in ${ process.cwd() })`;
	const until = Date.now() + 1000 * Number( process.env.LIBERONDA_FORMS_LOCK_WAIT || 3600 );
	let said = '';
	for ( ;; ) {
		try {
			const server = await listen( holder );
			server.unref();
			return () => new Promise( ( done ) => server.close( done ) );
		} catch ( error ) {
			if ( 'EADDRINUSE' !== error.code ) {
				throw error;
			}
		}
		const other = ( await ask() ) || `an unknown program on port ${ port }`;
		if ( Date.now() > until ) {
			throw new Error( `The test site "${ site }" is still held by ${ other }.` );
		}
		if ( other !== said ) {
			said = other;
			process.stderr.write( `Waiting for the test site "${ site }", held by ${ other }.\n` );
		}
		await new Promise( ( done ) => setTimeout( done, 1000 ) );
	}
}

module.exports = { acquire };

if ( require.main === module ) {
	const [ command, ...args ] = process.argv.slice( 2 );
	acquire( [ command, ...args ].join( ' ' ) ).then(
		( release ) => {
			const child = spawn( command, args, { stdio: 'inherit', env: { ...process.env, LIBERONDA_FORMS_LOCKED: site } } );
			for ( const signal of [ 'SIGINT', 'SIGTERM', 'SIGHUP' ] ) {
				process.on( signal, () => child.kill( signal ) );
			}
			child.on( 'close', ( code ) => release().then( () => process.exit( code ?? 1 ) ) );
		},
		( error ) => {
			console.error( error.message );
			process.exit( 1 );
		}
	);
}
