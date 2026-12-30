// Global setup: the browser tests take their turn on the test site. Returns the teardown.
const { acquire } = require( '../env/lock' );

module.exports = async () => {
	const site = process.env.COMPOSE_PROJECT_NAME || 'openforms-test';
	return process.env.OPF_LOCKED === site ? undefined : acquire( 'the browser tests' );
};
