import { h, Fragment, __ } from '../wp';
import { Section, Choice, Select, Check, Notice, Text, Num } from '../ui';
import { fieldType, fieldLabel } from './model';

export function CopySettings( { doc, change } ) {
	const copy = { mode: 'off', delivery: 'text', email_field: '', fields: [], days: 7, ...doc.settings.copy };
	const set = ( patch, tag ) => change( { ...doc, settings: { ...doc.settings, copy: { ...copy, ...patch } } }, tag );
	const emails = doc.fields.filter( ( f ) => f.type === 'email' );
	const answers = doc.fields.filter( ( f ) => fieldType( f.type ).is_input && f.type !== 'password' && f.type !== 'hidden' );
	const chosen = copy.fields.length ? copy.fields : answers.map( ( f ) => f.key );

	return (
		<Section title={ __( 'Copy for the person who fills in the form', 'liberonda-forms' ) }>
			<div className="lbf-a-stack">
				<Choice label={ __( 'Send them a copy of their answers', 'liberonda-forms' ) } value={ copy.mode } onChange={ ( mode ) => set( { mode, email_field: copy.email_field || ( emails[ 0 ] && emails[ 0 ].key ) || '' } ) } options={ [
					{ value: 'off', label: __( 'Never', 'liberonda-forms' ) },
					{ value: 'ask', label: __( 'If they ask', 'liberonda-forms' ) },
					{ value: 'always', label: __( 'Always', 'liberonda-forms' ) },
				] } />
				{ copy.mode !== 'off' && (
					<Fragment>
						{ ! emails.length && <Notice tone="warn">{ __( 'Add an e-mail field to the form: the copy needs an address to go to.', 'liberonda-forms' ) }</Notice> }
						<Select label={ __( 'Send it to the address in', 'liberonda-forms' ) } value={ copy.email_field } onChange={ ( v ) => set( { email_field: v } ) } options={ [ { value: '', label: __( 'Choose an e-mail field', 'liberonda-forms' ) }, ...emails.map( ( f ) => ( { value: f.key, label: fieldLabel( f ) } ) ) ] } />
						<Choice label={ __( 'How the answers arrive', 'liberonda-forms' ) } value={ copy.delivery } onChange={ ( delivery ) => set( { delivery } ) } help={ __( 'A private link is better when the answers are delicate: nothing personal is written in the e-mail.', 'liberonda-forms' ) } options={ [
							{ value: 'text', label: __( 'In the e-mail', 'liberonda-forms' ) },
							{ value: 'link', label: __( 'Behind a private link', 'liberonda-forms' ) },
						] } />
						{ copy.delivery === 'link' && <Num label={ __( 'Days the link works', 'liberonda-forms' ) } error={ String( copy.days ) === '0' ? __( 'At least 1 day.', 'liberonda-forms' ) : '' } value={ copy.days } onChange={ ( v ) => set( { days: v }, 'days' ) } /> }
						<details className="lbf-a-more">
							<summary>{ __( 'Choose which answers go in the copy', 'liberonda-forms' ) }</summary>
							<div className="lbf-a-stack">
								{ answers.map( ( f ) => <Check key={ f.id } label={ fieldLabel( f ) } checked={ chosen.includes( f.key ) } onChange={ ( on ) => {
									const next = on ? [ ...chosen, f.key ] : chosen.filter( ( k ) => k !== f.key );
									set( { fields: next.length === answers.length ? [] : next } );
								} } /> ) }
							</div>
						</details>
					</Fragment>
				) }
			</div>
		</Section>
	);
}
