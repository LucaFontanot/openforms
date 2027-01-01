// Names, starting values and the words of errors: what is needed now and then.
import { h, Fragment, useState, useEffect, __ } from '../wp';
import { Text, Switch } from '../ui';
import { Fold, Item } from '../ui/fold';
import { useLeaveWarning } from '../hooks';
import { StartFromAddress, ErrorTexts } from './field-extras';
import { DefaultValue } from './default-value';
import { fieldType, validKey } from './model';
import { renameKey } from './rename';
import { applies } from './setting';
import { Settings } from './field-content';
import { traits } from './field-traits';
import { groupOf } from './inside';

function KeyInput( { doc, field, change } ) {
	const [ typed, setTyped ] = useState( field.key );
	useEffect( () => setTyped( field.key ), [ field.key, field.id ] );
	const bad = typed !== field.key && ! validKey( doc.fields, typed, field.id );
	useLeaveWarning( typed !== field.key );
	const commit = () => {
		// A refused name stays in the box, with the reason under it.
		if ( ! bad && typed !== field.key ) {
			change( renameKey( doc, field.id, typed ) );
		}
	};
	return (
		<Text
			label={ __( 'Field name in exports and e-mails', 'openforms' ) }
			help={ __( 'Lowercase letters, numbers and _. It starts with a letter.', 'openforms' ) }
			error={ bad ? __( 'This name is not valid or another field already uses it.', 'openforms' ) : '' }
			value={ typed }
			onChange={ ( v ) => setTyped( v.toLowerCase() ) }
			onBlur={ commit }
			onKeyDown={ ( e ) => e.key === 'Enter' && commit() }
		/>
	);
}

export function Advanced( { doc, change, field, issues, set } ) {
	const t = traits( field );
	// An address fills in one answer, not one in every row.
	const prefill = t.prefill && ! groupOf( doc.fields, field.id );
	const type = fieldType( field.type );
	const reserved = issues.find( ( i ) => i.code === 'reserved_parameter' && i.field === field.key );
	const more = t.settings.filter( ( s ) => s.group === 'advanced' && applies( s, field, t.all ) );
	return (
		<Fragment>
			{ ( t.starts || prefill ) && (
				<Fold id="field-start" title={ __( 'Starting value', 'openforms' ) } icon="reset">
					{ t.starts && <Item words={ __( 'Starting value default', 'openforms' ) }><DefaultValue field={ field } label={ __( 'Starting value', 'openforms' ) } onChange={ ( v ) => set( { default: v }, 'def' ) } /></Item> }
					{ prefill && <Item words={ __( 'Start value from the address prefill', 'openforms' ) }><StartFromAddress problem={ reserved && reserved.message } field={ field } onChange={ ( v ) => set( { prefill: v }, 'prefill' ) } /></Item> }
				</Fold>
			) }
			{ t.asks && (
				<Fold id="field-errors" title={ __( 'Error messages', 'openforms' ) } icon="warning">
					<Item words={ __( 'Error messages when left empty', 'openforms' ) }>
						<Text label={ __( 'Message when left empty', 'openforms' ) } placeholder={ __( 'The standard message', 'openforms' ) } value={ ( field.errors || {} ).required || '' } onChange={ ( v ) => set( { errors: { ...( field.errors || {} ), required: v } }, 'err' ) } />
						<ErrorTexts field={ field } codes={ type.errors } onChange={ ( errors, tag ) => set( { errors }, tag ) } />
					</Item>
				</Fold>
			) }
			<Fold id="field-names" title={ __( 'Names and data', 'openforms' ) } icon="settings">
				<Item words={ __( 'Field name key in exports and e-mails', 'openforms' ) }><KeyInput doc={ doc } field={ field } change={ change } /></Item>
				<Item words={ __( 'CSS class', 'openforms' ) }><Text label={ __( 'CSS class', 'openforms' ) } value={ field.class } onChange={ ( v ) => set( { class: v }, 'class' ) } /></Item>
				{ t.input && <Item words={ __( 'Sensitive answer private', 'openforms' ) }><Switch label={ __( 'Sensitive answer', 'openforms' ) } help={ __( 'Hidden in lists until clicked, and shown as dots in e-mails.', 'openforms' ) } checked={ field.sensitive } onChange={ ( v ) => set( { sensitive: v } ) } /></Item> }
				<Settings list={ more } field={ field } doc={ doc } set={ set } issues={ issues } />
			</Fold>
		</Fragment>
	);
}
