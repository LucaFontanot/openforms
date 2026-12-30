// The captcha of the whole site.
import { h, __ } from '../wp';
import { Section, Select, Switch, Choice, Notice, Button } from '../ui';

export const loads = () => [
	{ value: 'page', label: __( 'With the page', 'openforms' ), help: __( 'Ready at once.', 'openforms' ) },
	{ value: 'interaction', label: __( 'When someone starts the form', 'openforms' ), help: __( 'Pages stay light, and readers are left alone.', 'openforms' ) },
	{ value: 'consent', label: __( 'After consent', 'openforms' ), help: __( 'A button asks first. Works with consent plugins too.', 'openforms' ) },
];

export function Protection( { data, save, open } ) {
	const { site, providers, akismet } = data;
	const ready = providers.filter( ( p ) => p.configured );
	return (
		<Section className="of-protection" title={ __( 'Protection of all forms', 'openforms' ) } intro={ __( 'OpenForms already stops programs on its own, without asking anyone and without puzzles. Add a captcha only if spam still gets through, or if you have to.', 'openforms' ) }>
			<div className="of-stack">
				<Select label={ __( 'Captcha', 'openforms' ) } value={ site.provider } onChange={ ( v ) => save( { provider: v } ) } options={ [ { value: '', label: __( 'None, the built-in protection is enough', 'openforms' ) }, ...ready.map( ( p ) => ( { value: p.id, label: p.name } ) ), ...( site.provider && ! ready.some( ( p ) => p.id === site.provider ) ? [ { value: site.provider, label: ( providers.find( ( p ) => p.id === site.provider ) || {} ).name || site.provider } ] : [] ) ] } help={ ready.length ? __( 'Those with keys are listed. Each form can choose otherwise.', 'openforms' ) : __( 'Connect one of the services below first: Cloudflare Turnstile is free and asks visitors the least.', 'openforms' ) } />
				{ site.provider && ! ready.some( ( p ) => p.id === site.provider ) && <Notice tone="warn" action={ <Button small onClick={ () => open( site.provider ) }>{ __( 'Enter the keys', 'openforms' ) }</Button> }>{ __( 'It has no keys, so it is not used.', 'openforms' ) }</Notice> }
				{ ready.length > 0 && <Choice tiles label={ __( 'When its script is loaded', 'openforms' ) } value={ site.load } onChange={ ( v ) => save( { load: v } ) } options={ loads() } /> }
				{ ready.length > 0 && <Choice label={ __( 'If the service cannot be reached', 'openforms' ) } value={ site.on_down } onChange={ ( v ) => save( { on_down: v } ) } options={ [ { value: 'challenge', label: __( 'Use the built-in check', 'openforms' ) }, { value: 'quarantine', label: __( 'Put the entry in quarantine', 'openforms' ) } ] } help={ __( 'No entry is ever lost.', 'openforms' ) } /> }
				<Switch label={ __( 'Have Akismet read the entries', 'openforms' ) } help={ akismet ? __( 'It sees the text, the name, the e-mail address and the IP address. What it takes for spam waits in quarantine.', 'openforms' ) : __( 'Connect Akismet below first.', 'openforms' ) } checked={ site.akismet } disabled={ ! akismet && ! site.akismet } onChange={ ( v ) => save( { akismet: v } ) } />
			</div>
		</Section>
	);
}
