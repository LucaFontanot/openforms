// The captcha of one form.
import { h, useState, useEffect, __, sprintf } from '../wp';
import { boot, get } from '../api';
import { Section, Select, Choice, Area, Notice, Button, Text } from '../ui';
import { loads } from '../integrations/protection';
import { ServiceDrawer } from '../integrations/drawer';

const START = { provider: 'site', theme: 'auto', size: 'normal', position: 'right', align: 'start', language: '', load: 'site', score: 0.5, consent: '', akismet: 'site' };

export function FormCaptcha( { doc, change } ) {
	const [ data, setData ] = useState( null );
	const [ connecting, setConnecting ] = useState( false );
	const load = () => get( '/captcha' ).then( setData, () => {} );
	useEffect( () => {
		load();
	}, [] );
	if ( ! data ) {
		return null;
	}
	const own = { ...START, ...doc.settings.captcha };
	const set = ( patch, tag ) => change( { ...doc, settings: { ...doc.settings, captcha: { ...own, ...patch } } }, tag );
	const by = ( id ) => data.providers.find( ( p ) => p.id === id );
	const site = by( data.site.provider );
	const used = own.provider === 'site' ? site : by( own.provider );
	const looks = used ? used.looks : [];
	const loading = own.load === 'site' ? data.site.load : own.load;
	return (
		<Section title={ __( 'Captcha', 'openforms' ) } intro={ __( 'The built-in protection asks nothing of visitors. A captcha comes on top of it.', 'openforms' ) }>
			<div className="of-stack">
				<Select label={ __( 'Captcha of this form', 'openforms' ) } value={ own.provider } onChange={ ( v ) => set( { provider: v } ) } options={ [
					{ value: 'site', label: sprintf( __( 'As the site: %s', 'openforms' ), site ? site.name : __( 'none', 'openforms' ) ) },
					{ value: 'none', label: __( 'None', 'openforms' ) },
					...data.providers.map( ( p ) => ( { value: p.id, label: p.configured ? p.name : sprintf( __( '%s (no keys yet)', 'openforms' ), p.name ) } ) ),
				] } />
				{ used && ! used.configured && <Notice tone="warn" action={ boot().can.manage_settings ? <Button small kind="primary" onClick={ () => setConnecting( true ) }>{ __( 'Enter the keys', 'openforms' ) }</Button> : null }>{ __( 'Without its keys it is not used.', 'openforms' ) }</Notice> }
				{ used && used.configured && (
					<div className="of-stack">
						{ looks.includes( 'theme' ) && <Choice label={ __( 'Colours', 'openforms' ) } value={ own.theme } onChange={ ( v ) => set( { theme: v } ) } options={ [ { value: 'auto', label: __( 'As the form', 'openforms' ) }, { value: 'light', label: __( 'Light', 'openforms' ) }, { value: 'dark', label: __( 'Dark', 'openforms' ) } ] } /> }
						{ looks.includes( 'size' ) && <Choice label={ __( 'Size', 'openforms' ) } value={ own.size } onChange={ ( v ) => set( { size: v } ) } options={ [ { value: 'normal', label: __( 'Normal', 'openforms' ) }, { value: 'compact', label: __( 'Small', 'openforms' ) }, ...( used.id === 'turnstile' ? [ { value: 'wide', label: __( 'Full width', 'openforms' ) } ] : [] ), ...( used.id === 'recaptcha' ? [] : [ { value: 'invisible', label: __( 'Invisible', 'openforms' ) } ] ) ] } /> }
						{ looks.includes( 'position' ) && <Choice label={ __( 'Position of the badge', 'openforms' ) } value={ own.position } onChange={ ( v ) => set( { position: v } ) } options={ [ { value: 'right', label: __( 'Bottom right of the page', 'openforms' ) }, { value: 'left', label: __( 'Bottom left', 'openforms' ) }, { value: 'inline', label: __( 'In the form', 'openforms' ) } ] } /> }
						{ ! looks.includes( 'position' ) && own.size !== 'invisible' && <Choice label={ __( 'Position', 'openforms' ) } value={ own.align } onChange={ ( v ) => set( { align: v } ) } options={ [ { value: 'start', label: __( 'Start', 'openforms' ) }, { value: 'center', label: __( 'Centre', 'openforms' ) }, { value: 'end', label: __( 'End', 'openforms' ) } ] } /> }
						{ looks.includes( 'score' ) && (
							<div className="of-field">
								<label htmlFor="of-captcha-score">{ sprintf( __( 'Least score: %s', 'openforms' ), own.score ) }</label>
								<input id="of-captcha-score" type="range" min="0.1" max="0.9" step="0.1" value={ own.score } onChange={ ( e ) => set( { score: Number( e.target.value ) }, 'capscore' ) } aria-describedby="of-captcha-score-d" />
								<p id="of-captcha-score-d" className="of-field__help">{ __( 'Google gives 1 to people and 0 to programs, and suggests 0.5. Entries below wait in quarantine.', 'openforms' ) }</p>
							</div>
						) }
						<Text label={ __( 'Language', 'openforms' ) } help={ __( 'A code such as en or pt-BR. Empty: the language of the form.', 'openforms' ) } value={ own.language } onChange={ ( v ) => set( { language: v }, 'caplang' ) } />
						<Select label={ __( 'When its script is loaded', 'openforms' ) } value={ own.load } onChange={ ( v ) => set( { load: v } ) } options={ [ { value: 'site', label: sprintf( __( 'As the site: %s', 'openforms' ), loads().find( ( l ) => l.value === data.site.load ).label ) }, ...loads() ] } />
						{ loading === 'consent' && <Area label={ __( 'Text that asks for consent', 'openforms' ) } help={ __( 'Empty: a text that names the service and says what it receives.', 'openforms' ) } value={ own.consent } onChange={ ( v ) => set( { consent: v }, 'capask' ) } /> }
					</div>
				) }
				{ ( data.akismet || own.akismet !== 'site' ) && <Choice label={ __( 'Akismet reads the entries', 'openforms' ) } value={ own.akismet } onChange={ ( v ) => set( { akismet: v } ) } options={ [ { value: 'site', label: data.site.akismet ? __( 'As the site: yes', 'openforms' ) : __( 'As the site: no', 'openforms' ) }, { value: 'on', label: __( 'Yes', 'openforms' ) }, { value: 'off', label: __( 'No', 'openforms' ) } ] } /> }
			</div>
			{ connecting && <ServiceDrawer id={ used.id } name={ used.name } onClose={ () => setConnecting( false ) } onChange={ load } /> }
		</Section>
	);
}
