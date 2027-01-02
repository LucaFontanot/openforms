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
		<Section title={ __( 'Captcha', 'liberonda-forms' ) } intro={ __( 'The built-in protection asks nothing of visitors. A captcha comes on top of it.', 'liberonda-forms' ) }>
			<div className="lbf-a-stack">
				<Select label={ __( 'Captcha of this form', 'liberonda-forms' ) } value={ own.provider } onChange={ ( v ) => set( { provider: v } ) } options={ [
					{ value: 'site', label: sprintf( __( 'As the site: %s', 'liberonda-forms' ), site ? site.name : __( 'none', 'liberonda-forms' ) ) },
					{ value: 'none', label: __( 'None', 'liberonda-forms' ) },
					...data.providers.map( ( p ) => ( { value: p.id, label: p.configured ? p.name : sprintf( __( '%s (no keys yet)', 'liberonda-forms' ), p.name ) } ) ),
				] } />
				{ used && ! used.configured && <Notice tone="warn" action={ boot().can.manage_settings ? <Button small kind="primary" onClick={ () => setConnecting( true ) }>{ __( 'Enter the keys', 'liberonda-forms' ) }</Button> : null }>{ __( 'Without its keys it is not used.', 'liberonda-forms' ) }</Notice> }
				{ used && used.configured && (
					<div className="lbf-a-stack">
						{ looks.includes( 'theme' ) && <Choice label={ __( 'Colours', 'liberonda-forms' ) } value={ own.theme } onChange={ ( v ) => set( { theme: v } ) } options={ [ { value: 'auto', label: __( 'As the form', 'liberonda-forms' ) }, { value: 'light', label: __( 'Light', 'liberonda-forms' ) }, { value: 'dark', label: __( 'Dark', 'liberonda-forms' ) } ] } /> }
						{ looks.includes( 'size' ) && <Choice label={ __( 'Size', 'liberonda-forms' ) } value={ own.size } onChange={ ( v ) => set( { size: v } ) } options={ [ { value: 'normal', label: __( 'Normal', 'liberonda-forms' ) }, { value: 'compact', label: __( 'Small', 'liberonda-forms' ) }, ...( used.id === 'turnstile' ? [ { value: 'wide', label: __( 'Full width', 'liberonda-forms' ) } ] : [] ), ...( used.id === 'recaptcha' ? [] : [ { value: 'invisible', label: __( 'Invisible', 'liberonda-forms' ) } ] ) ] } /> }
						{ looks.includes( 'position' ) && <Choice label={ __( 'Position of the badge', 'liberonda-forms' ) } value={ own.position } onChange={ ( v ) => set( { position: v } ) } options={ [ { value: 'right', label: __( 'Bottom right of the page', 'liberonda-forms' ) }, { value: 'left', label: __( 'Bottom left', 'liberonda-forms' ) }, { value: 'inline', label: __( 'In the form', 'liberonda-forms' ) } ] } /> }
						{ ! looks.includes( 'position' ) && own.size !== 'invisible' && <Choice label={ __( 'Position', 'liberonda-forms' ) } value={ own.align } onChange={ ( v ) => set( { align: v } ) } options={ [ { value: 'start', label: __( 'Start', 'liberonda-forms' ) }, { value: 'center', label: __( 'Centre', 'liberonda-forms' ) }, { value: 'end', label: __( 'End', 'liberonda-forms' ) } ] } /> }
						{ looks.includes( 'score' ) && (
							<div className="lbf-a-field">
								<label htmlFor="lbf-a-captcha-score">{ sprintf( __( 'Least score: %s', 'liberonda-forms' ), own.score ) }</label>
								<input id="lbf-a-captcha-score" type="range" min="0.1" max="0.9" step="0.1" value={ own.score } onChange={ ( e ) => set( { score: Number( e.target.value ) }, 'capscore' ) } aria-describedby="lbf-a-captcha-score-d" />
								<p id="lbf-a-captcha-score-d" className="lbf-a-field__help">{ __( 'Google gives 1 to people and 0 to programs, and suggests 0.5. Entries below wait in quarantine.', 'liberonda-forms' ) }</p>
							</div>
						) }
						<Text label={ __( 'Language', 'liberonda-forms' ) } help={ __( 'A code such as en or pt-BR. Empty: the language of the form.', 'liberonda-forms' ) } value={ own.language } onChange={ ( v ) => set( { language: v }, 'caplang' ) } />
						<Select label={ __( 'When its script is loaded', 'liberonda-forms' ) } value={ own.load } onChange={ ( v ) => set( { load: v } ) } options={ [ { value: 'site', label: sprintf( __( 'As the site: %s', 'liberonda-forms' ), loads().find( ( l ) => l.value === data.site.load ).label ) }, ...loads() ] } />
						{ loading === 'consent' && <Area label={ __( 'Text that asks for consent', 'liberonda-forms' ) } help={ __( 'Empty: a text that names the service and says what it receives.', 'liberonda-forms' ) } value={ own.consent } onChange={ ( v ) => set( { consent: v }, 'capask' ) } /> }
					</div>
				) }
				{ ( data.akismet || own.akismet !== 'site' ) && <Choice label={ __( 'Akismet reads the entries', 'liberonda-forms' ) } value={ own.akismet } onChange={ ( v ) => set( { akismet: v } ) } options={ [ { value: 'site', label: data.site.akismet ? __( 'As the site: yes', 'liberonda-forms' ) : __( 'As the site: no', 'liberonda-forms' ) }, { value: 'on', label: __( 'Yes', 'liberonda-forms' ) }, { value: 'off', label: __( 'No', 'liberonda-forms' ) } ] } /> }
			</div>
			{ connecting && <ServiceDrawer id={ used.id } name={ used.name } onClose={ () => setConnecting( false ) } onChange={ load } /> }
		</Section>
	);
}
