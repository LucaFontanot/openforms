import { h, Fragment, useState, useEffect, __, sprintf } from '../wp';
import { StartFromAddress, ErrorTexts } from './field-extras';
import { Button, Text, Area, Switch, Choice, Select, Icon, Notice } from '../ui';
import { fieldType, validKey, isUnknown } from './model';
import { renameKey } from './rename';
import { useLeaveWarning } from '../hooks';
import { DefaultValue } from './default-value';
import { Setting } from './setting';
import { Options } from './options';

const WIDTH_LABELS = () => [
	{ value: 'full', label: __( 'Full', 'openforms' ) },
	{ value: 'two-thirds', label: '2/3' },
	{ value: 'half', label: '1/2' },
	{ value: 'third', label: '1/3' },
	{ value: 'quarter', label: '1/4' },
];

// Keys of a type's own settings that the panel already shows in its own way.
const OWN = [ 'label', 'help', 'required', 'width', 'placeholder', 'default', 'key', 'sensitive', 'class', 'label_position' ];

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

export function Inspector( { doc, change, field, published, issues = [], onRules, onBack } ) {
	if ( ! field ) {
		return (
			<aside className="of-inspector of-inspector--empty" aria-label={ __( 'Field settings', 'openforms' ) }>
				<Icon name="settings" size={ 32 } />
				<p>{ __( 'Select a field in the form to change it.', 'openforms' ) }</p>
			</aside>
		);
	}
	const t = fieldType( field.type );
	if ( isUnknown( field ) ) {
		return (
			<aside className="of-inspector" aria-label={ __( 'Field settings', 'openforms' ) }>
				<div className="of-inspector__head">
					<Button small kind="ghost" icon="back" className="of-inspector__back of-flip" onClick={ onBack } aria-label={ __( 'Back to the form', 'openforms' ) } />
					<h2>{ __( 'Field of another plugin', 'openforms' ) }</h2>
				</div>
				<Notice tone="warn">{ __( 'The plugin that gives this kind of field is not active. Visitors do not see the field. Switch the plugin on to change it, or remove the field.', 'openforms' ) }</Notice>
				<dl className="of-details">
					<dt>{ __( 'Label', 'openforms' ) }</dt><dd dir="auto">{ field.label }</dd>
					<dt>{ __( 'Field name', 'openforms' ) }</dt><dd dir="ltr">{ field.key }</dd>
					<dt>{ __( 'Kind', 'openforms' ) }</dt><dd dir="ltr">{ field.type }</dd>
				</dl>
			</aside>
		);
	}
	const set = ( patch, tag ) => change( { ...doc, fields: doc.fields.map( ( f ) => ( f.id === field.id ? { ...f, ...patch } : f ) ) }, tag && field.id + tag );
	const hidden = field.type === 'hidden';
	const source = field.source || 'default';
	// The parameter name matters only when the value comes from the address.
	const settings = ( t.settings || [] ).filter( ( s ) => ! OWN.includes( s.key ) && s.type !== 'options' && ! ( hidden && s.key === 'param' && source !== 'param' ) && ! ( s.key === 'other_label' && ! field.other ) );
	// Length limits are rarely wanted, whatever the type says.
	const folded = ( s ) => s.advanced || s.key === 'minlength' || s.key === 'maxlength';
	const basic = settings.filter( ( s ) => ! folded( s ) );
	const advanced = settings.filter( folded );
	const isPage = field.type === 'page';
	const isSection = field.type === 'section';
	const structure = isPage || isSection || field.type === 'html' || field.type === 'hidden';
	const consent = field.type === 'privacy' || field.type === 'terms';
	const has = ( key ) => ! settings.some( ( s ) => s.key === key );
	// A parameter of the address that the site reads itself.
	const reserved = issues.find( ( i ) => i.code === 'reserved_parameter' && i.field === field.key );
	const setting = ( s ) => <Setting key={ field.id + s.key } error={ s.key === 'param' && reserved ? reserved.message : '' } item={ s } value={ field[ s.key ] } field={ field } fields={ doc.fields } onChange={ ( v ) => set( { [ s.key ]: v }, s.key ) } />;

	return (
		<aside className="of-inspector" aria-label={ __( 'Field settings', 'openforms' ) }>
			<div className="of-inspector__head">
				<Button small kind="ghost" icon="back" className="of-inspector__back of-flip" onClick={ onBack } aria-label={ __( 'Back to the form', 'openforms' ) } />
				<Icon name={ t.icon } />
				<h2>{ t.name }</h2>
			</div>
			<div className="of-stack">
				{ field.type !== 'html' && (
					consent ? (
						<Area label={ __( 'Text next to the box', 'openforms' ) } help={ __( 'Write a link as [privacy policy](privacy), [terms](terms) or [read this](https://…).', 'openforms' ) } value={ field.label } onChange={ ( v ) => set( { label: v }, 'label' ) } />
					) : (
						<Text label={ isPage ? __( 'Page title', 'openforms' ) : isSection ? __( 'Section title', 'openforms' ) : __( 'Label', 'openforms' ) } value={ field.label } placeholder={ isPage ? __( 'New page', 'openforms' ) : isSection ? t.name : undefined } onChange={ ( v ) => set( { label: v }, 'label' ) } />
					)
				) }
				{ t.is_input && field.type !== 'hidden' && <Switch label={ __( 'Required', 'openforms' ) } checked={ field.required } onChange={ ( v ) => set( { required: v } ) } /> }
				{ t.has_options && <Options key={ field.id } doc={ doc } change={ change } field={ field } published={ published } /> }
				{ basic.map( setting ) }
				{ hidden && ( source === 'default' || source === 'param' ) && <DefaultValue field={ field } label={ source === 'param' ? __( 'Value when the address has none', 'openforms' ) : __( 'Value', 'openforms' ) } onChange={ ( v ) => set( { default: v }, 'def' ) } /> }
				{ ! structure && ! consent && <Text label={ __( 'Help text', 'openforms' ) } optional help={ __( 'Shown under the label.', 'openforms' ) } value={ field.help } onChange={ ( v ) => set( { help: v }, 'help' ) } /> }
				{ ! isPage && ! isSection && field.type !== 'hidden' && <Choice label={ __( 'Width', 'openforms' ) } value={ field.width || 'full' } onChange={ ( v ) => set( { width: v } ) } options={ WIDTH_LABELS() } /> }

				<div className="of-inspector__rules">
					<p>{ ( field.logic || [] ).length ? __( 'This field follows rules.', 'openforms' ) : isPage || isSection ? __( 'Rules here apply to everything inside.', 'openforms' ) : __( 'Show or require it only in some cases.', 'openforms' ) }</p>
					<Button small icon="logic" onClick={ onRules }>{ ( field.logic || [] ).length ? __( 'See the rules', 'openforms' ) : __( 'Add a rule', 'openforms' ) }</Button>
				</div>

				<details className="of-more">
					<summary>{ __( 'More options', 'openforms' ) }</summary>
					<div className="of-stack">
						{ t.is_input && has( 'placeholder' ) && ! consent && ! t.has_options && ! hidden && <Text label={ __( 'Placeholder', 'openforms' ) } help={ __( 'Grey example text inside the box.', 'openforms' ) } value={ field.placeholder } onChange={ ( v ) => set( { placeholder: v }, 'ph' ) } /> }
						{ ( t.is_input && t.group !== 'consent' && ! hidden && field.type !== 'password' && field.type !== 'address' && field.type !== 'name' && field.type !== 'daterange' ) && <DefaultValue field={ field } label={ __( 'Starting value', 'openforms' ) } onChange={ ( v ) => set( { default: v }, 'def' ) } /> }
						{ advanced.map( setting ) }
						{ t.prefill && t.group !== 'consent' && ! field.sensitive && ! hidden && <StartFromAddress problem={ reserved && reserved.message } field={ field } onChange={ ( v ) => set( { prefill: v }, 'prefill' ) } /> }
						{ t.is_input && <Text label={ __( 'Message when left empty', 'openforms' ) } placeholder={ __( 'The standard message', 'openforms' ) } value={ ( field.errors || {} ).required || '' } onChange={ ( v ) => set( { errors: { ...( field.errors || {} ), required: v } }, 'err' ) } /> }
						<ErrorTexts field={ field } codes={ t.errors } onChange={ ( errors, tag ) => set( { errors }, tag ) } />
						{ ! isPage && ! isSection && field.type !== 'html' && ! hidden && ! consent && (
							<Select label={ __( 'Label position', 'openforms' ) } value={ field.label_position } onChange={ ( v ) => set( { label_position: v } ) } options={ [
								{ value: '', label: __( 'Same as the form', 'openforms' ) },
								{ value: 'top', label: __( 'Above', 'openforms' ) },
								{ value: 'side', label: __( 'Beside', 'openforms' ) },
								{ value: 'inside', label: __( 'Inside the box', 'openforms' ) },
							] } />
						) }
						{ t.is_input && <Switch label={ __( 'Sensitive answer', 'openforms' ) } help={ __( 'Hidden in lists until clicked, and shown as dots in e-mails.', 'openforms' ) } checked={ field.sensitive } onChange={ ( v ) => set( { sensitive: v } ) } /> }
						<KeyInput doc={ doc } field={ field } change={ change } />
						<Text label={ __( 'CSS class', 'openforms' ) } value={ field.class } onChange={ ( v ) => set( { class: v }, 'class' ) } />
					</div>
				</details>
			</div>
		</aside>
	);
}
