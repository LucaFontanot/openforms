// What people read when they cannot send the form, and where a button takes them.
import { h, __, sprintf } from '../../wp';
import { useLoad } from '../../hooks';
import { Area, Select, Text } from '../../ui';
import { Fold } from '../../ui/fold';
import { limitsOf } from './kit';

const some = ( v ) => Number( v ) > 0;

// Only the reasons that this form can have: the others would be boxes without a use.
function reasons( settings ) {
	const l = limitsOf( settings );
	const limit = settings.limit || {};
	return [
		limit.from && [ 'early', __( 'Not open yet', 'liberonda-forms' ), true ],
		limit.until && [ 'late', __( 'The time has passed', 'liberonda-forms' ), true ],
		some( limit.entries ) && [ 'full', __( 'All entries have arrived', 'liberonda-forms' ), true ],
		l.hours.enabled && [ 'hours', __( 'Outside the opening hours', 'liberonda-forms' ), true ],
		Object.values( l.counts ).some( some ) && [ 'period', __( 'Enough for this day, week or month', 'liberonda-forms' ), true ],
		( [ 'in', 'roles' ].includes( l.access.who ) || l.person.by === 'account' ) && [ 'login', __( 'They have to log in', 'liberonda-forms' ), true ],
		[ 'out', 'roles' ].includes( l.access.who ) && [ 'role', __( 'Not for their account', 'liberonda-forms' ), true ],
		l.person.by !== 'none' && [ 'person', __( 'They have already sent it', 'liberonda-forms' ), l.person.by !== 'field' ],
		l.countries.mode !== 'none' && [ 'country', __( 'Not for their country', 'liberonda-forms' ), true ],
		l.password.enabled && [ 'password', __( 'Above the box for the password', 'liberonda-forms' ) ],
		( some( l.age.min ) || some( l.age.max ) ) && [ 'age', __( 'The age is not right', 'liberonda-forms' ) ],
		l.emails.mode !== 'none' && [ 'email', __( 'The e-mail address is not accepted', 'liberonda-forms' ) ],
		l.places.length > 0 && [ 'places', __( 'The choice is full', 'liberonda-forms' ) ],
		l.places.some( ( p ) => p.waiting !== 'off' ) && [ 'waiting', __( 'They are on the waiting list', 'liberonda-forms' ) ],
	].filter( Boolean );
}

function Link( { name, limits, set, formId, forms } ) {
	const link = { to: 'none', url: '', form: 0, ...limits.links[ name ] };
	const put = ( patch, tag ) => set( ( now ) => ( { links: { ...now.links, [ name ]: { ...link, ...now.links[ name ], ...patch } } } ), tag );
	return (
		<div className="lbf-a-stack">
			<Select label={ __( 'After the message', 'liberonda-forms' ) } value={ link.to } onChange={ ( to ) => put( { to } ) } options={ [
				{ value: 'none', label: name === 'login' ? __( 'A button to log in', 'liberonda-forms' ) : __( 'Nothing', 'liberonda-forms' ) },
				{ value: 'url', label: __( 'A button to another page', 'liberonda-forms' ) },
				{ value: 'form', label: __( 'Another form', 'liberonda-forms' ) },
			] } />
			{ link.to === 'url' && <Text label={ __( 'Address of the page', 'liberonda-forms' ) } dir="ltr" placeholder="https://" value={ link.url } onChange={ ( url ) => put( { url }, 'limurl' + name ) } /> }
			{ ( link.to === 'url' || ( link.to === 'none' && name === 'login' ) ) && <Text label={ __( 'Text of the button', 'liberonda-forms' ) } placeholder={ name === 'login' ? __( 'Log in', 'liberonda-forms' ) : __( 'Continue', 'liberonda-forms' ) } value={ limits[ name + '_button' ] || '' } onChange={ ( v ) => set( { [ name + '_button' ]: v }, 'limbutton' + name ) } /> }
			{ link.to === 'form' && <Select label={ __( 'Form to show', 'liberonda-forms' ) } value={ String( link.form || '' ) } onChange={ ( v ) => put( { form: Number( v ) } ) } options={ [ { value: '', label: __( 'Choose…', 'liberonda-forms' ) }, ...forms.filter( ( f ) => Number( f.id ) !== Number( formId ) ).map( ( f ) => ( { value: String( f.id ), label: f.title || sprintf( __( 'Form %d', 'liberonda-forms' ), f.id ) } ) ) ] } /> }
		</div>
	);
}

export function Messages( { doc, limits, set, formId } ) {
	const state = useLoad( '/forms' );
	const forms = Array.isArray( state.data ) ? state.data : [];
	const shown = reasons( doc.settings );
	if ( ! shown.length ) {
		return <p className="lbf-a-muted">{ __( 'Set a limit above and its message appears here.', 'liberonda-forms' ) }</p>;
	}
	return (
		<div className="lbf-a-stack">
			<p className="lbf-a-field__help">{ __( 'What you leave empty says it in our words.', 'liberonda-forms' ) }</p>
			{ shown.map( ( [ name, title, screen ] ) => (
				<Fold key={ name } id={ 'limits-say-' + name } title={ title } open={ false }>
					<div className="lbf-a-stack">
						<Area label={ __( 'Message', 'liberonda-forms' ) } value={ limits[ name + '_message' ] || '' } onChange={ ( v ) => set( { [ name + '_message' ]: v }, 'limsay' + name ) } />
						{ screen && <Link name={ name } limits={ limits } set={ set } formId={ formId } forms={ forms } /> }
					</div>
				</Fold>
			) ) }
		</div>
	);
}
