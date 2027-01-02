// Global setup: the browser tests take their turn on the test site. Returns the teardown.
const { acquire } = require( '../env/lock' );

module.exports = async () => {
	const site = process.env.COMPOSE_PROJECT_NAME || 'liberonda-forms-test';
	return process.env.LIBERONDA_FORMS_LOCKED === site ? undefined : acquire( 'the browser tests' );
};
