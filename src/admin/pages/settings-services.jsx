// What AI assistants may do. The services have a page of their own: integrations.jsx.
import { h, __ } from '../wp';
import { Section, Switch, Notice } from '../ui';

export function Assistants( { ai, set } ) {
	return (
		<Section title={ __( 'AI assistants', 'liberonda-forms' ) } intro={ __( 'An assistant that you connect, through WordPress 6.9 or later and the MCP Adapter plugin, works with the rights of the user you give it. These switches say what it may ask of Liberonda Forms.', 'liberonda-forms' ) }>
			<div className="lbf-a-stack">
				<Switch label={ __( 'Assistants can work on forms', 'liberonda-forms' ) } help={ __( 'It can read, create, change, translate, check, duplicate and publish forms, and close them. Only you, here, can choose who receives e-mails and when, add redirects or integrations, change spam, limit or privacy settings, published consents or what is sensitive, and put a closed or hidden form back. It cannot delete, export everything or change the settings of the site. Each change is written in the history of the form.', 'liberonda-forms' ) } checked={ !! ai.enabled } onChange={ ( v ) => set( 'ai.enabled', v ) } />
				<Switch label={ __( 'Assistants may read the answers of people', 'liberonda-forms' ) } help={ __( 'It can list and read entries, change their status and add notes. Answers marked as sensitive are masked; passwords and IP addresses are never given.', 'liberonda-forms' ) } checked={ !! ai.entries } onChange={ ( v ) => set( 'ai.entries', v ) } />
				{ ai.entries && <Notice tone="warn">{ __( 'The answers people send then reach the company that runs the assistant you connect. Name it in your privacy policy, among those who receive the data.', 'liberonda-forms' ) }</Notice> }
				<p role="status">
					{ ! ai.enabled
						? __( 'With these choices, assistants can do nothing with Liberonda Forms, whatever the second switch says.', 'liberonda-forms' )
						: ai.entries
							? __( 'With these choices, an assistant can work on forms and read answers.', 'liberonda-forms' )
							: __( 'With these choices, an assistant can work on forms and cannot read any answer.', 'liberonda-forms' ) }
				</p>
			</div>
		</Section>
	);
}
