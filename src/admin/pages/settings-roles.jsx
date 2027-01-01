// Which roles may manage forms, read entries and translate.
import { h, useState, useEffect, __, sprintf } from '../wp';
import { get, put } from '../api';
import { errorText } from '../hooks';
import { Section, Button, Notice, Loading, toast } from '../ui';

const RIGHTS = () => [
	{ key: 'manage', label: __( 'Manage forms', 'openforms' ) },
	{ key: 'read', label: __( 'Read entries', 'openforms' ) },
	{ key: 'translate', label: __( 'Translate forms', 'openforms' ) },
	{ key: 'refund', label: __( 'Give money back', 'openforms' ) },
];

export function Roles() {
	const [ roles, setRoles ] = useState( null );
	const [ may, setMay ] = useState( {} );
	const [ edits, setEdits ] = useState( {} );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	useEffect( () => {
		get( '/roles' ).then( ( out ) => {
			setMay( out.may );
			setRoles( out.roles );
		}, ( e ) => setError( errorText( e ) ) );
	}, [] );
	const save = async () => {
		setBusy( true );
		setError( '' );
		try {
			setRoles( ( await put( '/roles', { roles: edits } ) ).roles );
			setEdits( {} );
			toast( __( 'Settings saved', 'openforms' ) );
		} catch ( e ) {
			setError( errorText( e ) );
		} finally {
			setBusy( false );
		}
	};
	const toggle = ( role, key, value ) => setEdits( ( now ) => {
		const mine = { ...now[ role.slug ], [ key ]: value };
		if ( value === role[ key ] ) {
			delete mine[ key ];
		}
		const next = { ...now, [ role.slug ]: mine };
		if ( ! Object.keys( mine ).length ) {
			delete next[ role.slug ];
		}
		return next;
	} );
	return (
		<Section title={ __( 'Who can do what', 'openforms' ) } intro={ __( 'Administrators can always do everything. Only they, or whoever may change the settings, see this.', 'openforms' ) }>
			<div className="of-stack">
				{ error && <Notice tone="fail">{ error }</Notice> }
				<Notice tone="warn">{ __( 'Whoever manages forms chooses where their e-mails go, so can have the answers sent to any address.', 'openforms' ) }</Notice>
				{ roles && ! may.change && <Notice>{ __( 'You can read this, but changing it needs the right to change the roles of users.', 'openforms' ) }</Notice> }
				{ ! roles && ! error && <Loading /> }
				{ roles && (
					<div className="of-roles">
						{ roles.map( ( r ) => (
							<fieldset key={ r.slug } data-of-role={ r.slug }>
								<legend>{ r.name }</legend>
								{ RIGHTS().map( ( right ) => (
									<label key={ right.key } className="of-check">
										<input type="checkbox" disabled={ r.locked || ! may.change || ( ! may[ right.key ] && ! r[ right.key ] ) } checked={ r.locked || !! ( edits[ r.slug ]?.[ right.key ] ?? r[ right.key ] ) } onChange={ ( e ) => toggle( r, right.key, e.target.checked ) } />
										<span>{ right.label }</span>
									</label>
								) ) }
							</fieldset>
						) ) }
					</div>
				) }
				<div><Button kind="primary" busy={ busy } disabled={ ! Object.keys( edits ).length } onClick={ save }>{ __( 'Save who can do what', 'openforms' ) }</Button></div>
			</div>
		</Section>
	);
}
