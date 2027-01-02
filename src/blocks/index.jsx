const { registerBlockType } = window.wp.blocks;
const { InspectorControls, useBlockProps, InnerBlocks, BlockControls } = window.wp.blockEditor;
const { PanelBody, ToggleControl, SelectControl, TextControl, Button, ToolbarGroup, ToolbarButton, Disabled, ExternalLink } = window.wp.components;
const { useDispatch, useSelect } = window.wp.data;
const { useEffect } = window.wp.element;
const { createBlock } = window.wp.blocks;
const { __, sprintf } = window.wp.i18n;
const ServerSideRender = window.wp.serverSideRender;

import { formById, manageUrl, pages, hasExtras } from './data';
import { split } from './layout';
import { insertFromPanel } from './insert';
import { FormSelect, Picker, Problem, DesignPanel } from './shared';
import { Warnings } from './warnings';
import { Rules } from './rules';
import { EntriesEdit } from './entries';

// The server draws the preview, exactly as the page will.
function Preview( { name, attributes } ) {
	return (
		<Disabled>
			<div className="lbf-editor-preview">
				<ServerSideRender block={ name } attributes={ attributes } skipBlockSupportAttributes
					EmptyResponsePlaceholder={ () => <p>{ __( 'Nothing to show here yet.', 'liberonda-forms' ) }</p> } />
			</div>
		</Disabled>
	);
}

function Source( { formId, onChange, children } ) {
	return (
		<PanelBody title={ __( 'Form', 'liberonda-forms' ) }>
			<FormSelect value={ formId } onChange={ onChange } />
			{ manageUrl && <ExternalLink href={ manageUrl }>{ __( 'Edit fields and rules', 'liberonda-forms' ) }</ExternalLink> }
			{ children }
		</PanelBody>
	);
}

function FormEdit( { attributes, setAttributes, clientId } ) {
	const { formId, parts, design, display, button } = attributes;
	const form = formById( formId );
	const props = useBlockProps();
	const { replaceBlock } = useDispatch( 'core/block-editor' );
	// One step, so that one Undo takes it back: the attribute and the parts change together.
	const doSplit = () => replaceBlock( clientId, createBlock( 'liberonda-forms/form', { ...attributes, parts: true }, split( form ) ) );

	if ( ! form ) {
		return <div { ...props }><Picker label={ __( 'Form', 'liberonda-forms' ) } value={ formId } onChange={ ( id ) => setAttributes( { formId: id } ) } /></div>;
	}
	return (
		<div { ...props }>
			<InspectorControls>
				<Source formId={ formId } onChange={ ( id ) => setAttributes( { formId: id } ) }>
					{ ! parts && (
						<SelectControl __nextHasNoMarginBottom label={ __( 'Show', 'liberonda-forms' ) } value={ display } onChange={ ( next ) => setAttributes( { display: next } ) } options={ [
							{ value: '', label: __( 'The form, here', 'liberonda-forms' ) },
							{ value: 'popup', label: __( 'A button that opens a pop-up', 'liberonda-forms' ) },
							{ value: 'slide', label: __( 'A button that opens a box in the corner', 'liberonda-forms' ) },
							{ value: 'panel', label: __( 'A button that opens a side panel', 'liberonda-forms' ) },
							{ value: 'screen', label: __( 'A button that opens the whole screen', 'liberonda-forms' ) },
							{ value: 'bar', label: __( 'A button that opens a bar', 'liberonda-forms' ) },
						] } />
					) }
					{ ! parts && display && (
						<div style={ { marginBlockStart: 12 } }>
							<TextControl __nextHasNoMarginBottom label={ __( 'Text of the button', 'liberonda-forms' ) } placeholder={ __( 'Open the form', 'liberonda-forms' ) } value={ button } onChange={ ( next ) => setAttributes( { button: next } ) } />
						</div>
					) }
					{ ! parts && ! display && (
						<p style={ { marginBlockStart: 12 } }>
							<Button variant="secondary" onClick={ doSplit }>{ __( 'Split into blocks', 'liberonda-forms' ) }</Button>
						</p>
					) }
				</Source>
				<DesignPanel design={ design } onChange={ ( next ) => setAttributes( { design: next } ) } />
			</InspectorControls>
			{ ! parts && ! display && (
				<BlockControls>
					<ToolbarGroup><ToolbarButton onClick={ doSplit }>{ __( 'Split into blocks', 'liberonda-forms' ) }</ToolbarButton></ToolbarGroup>
				</BlockControls>
			) }
			{ parts ? (
				<div>
					<Warnings formId={ formId } containerId={ clientId } />
					<InnerBlocks />
				</div>
			) : (
				<Preview name="liberonda-forms/form" attributes={ attributes } />
			) }
		</div>
	);
}

// Shared by all the parts: which form, which field or page.
function partEdit( name, title, choose ) {
	return function PartEdit( { attributes, setAttributes, context, clientId } ) {
		const inside = context[ 'liberonda-forms/formId' ];
		const formId = inside || attributes.formId;
		const form = formById( formId );
		const props = useBlockProps();
		const { removeBlock } = useDispatch( 'core/block-editor' );

		// Kept on the block too, so that it still works if moved out of the form's box.
		useEffect( () => {
			if ( inside && inside !== attributes.formId ) {
				setAttributes( { formId: inside } );
			}
		}, [ inside, attributes.formId ] );

		if ( ! form ) {
			return <div { ...props }><Picker label={ title() } value={ formId } onChange={ ( id ) => setAttributes( { formId: id } ) } /></div>;
		}
		const list = choose ? choose( form ) : null;
		const gone = list && attributes.fieldId && ! list.some( ( item ) => item.value === attributes.fieldId );
		const needs = list && ! attributes.fieldId && 'liberonda-forms/step' !== name;
		const picker = list && (
			<SelectControl __nextHasNoMarginBottom label={ title() } value={ attributes.fieldId }
				options={ [ ...( 'liberonda-forms/step' === name ? [] : [ { value: '', label: __( 'Choose…', 'liberonda-forms' ) } ] ), ...list ] }
				onChange={ ( fieldId ) => setAttributes( { fieldId } ) } />
		);
		let body;
		if ( gone ) {
			body = (
				<Problem action={ __( 'Remove this block', 'liberonda-forms' ) } onClick={ () => removeBlock( clientId ) }>
					{ __( 'This was deleted from the form. Visitors see nothing here.', 'liberonda-forms' ) }
				</Problem>
			);
		} else if ( needs ) {
			body = picker;
		} else if ( [ 'liberonda-forms/progress', 'liberonda-forms/summary', 'liberonda-forms/messages', 'liberonda-forms/extras' ].includes( name ) ) {
			// These are filled while the visitor types, so the editor shows what they are.
			body = <p style={ { border: '1px dashed currentColor', padding: 8, opacity: 0.7 } }>{ sprintf( /* translators: 1: block name, 2: form title. */ __( '%1$s of “%2$s”', 'liberonda-forms' ), title(), form.title ) }</p>;
		} else {
			body = <Preview name={ name } attributes={ { ...attributes, formId, design: { ...context[ 'liberonda-forms/design' ], ...attributes.design } } } />;
		}
		return (
			<div { ...props }>
				<InspectorControls>
					<PanelBody title={ __( 'Form', 'liberonda-forms' ) }>
						{ ! inside && <FormSelect value={ formId } onChange={ ( id ) => setAttributes( { formId: id, fieldId: '' } ) } /> }
						{ picker }
						{ 'liberonda-forms/field' === name && (
							<ToggleControl __nextHasNoMarginBottom label={ __( 'Show the label', 'liberonda-forms' ) } checked={ attributes.showLabel } onChange={ ( showLabel ) => setAttributes( { showLabel } ) } />
						) }
						{ manageUrl && <ExternalLink href={ manageUrl }>{ __( 'Edit fields and rules', 'liberonda-forms' ) }</ExternalLink> }
						<Warnings formId={ formId } />
					</PanelBody>
					<DesignPanel design={ attributes.design } onChange={ ( design ) => setAttributes( { design } ) } />
				</InspectorControls>
				{ body }
			</div>
		);
	};
}

function ConditionEdit( { attributes, setAttributes, context } ) {
	const inside = context[ 'liberonda-forms/formId' ];
	const formId = inside || attributes.formId;
	const form = formById( formId );
	const props = useBlockProps();
	const count = attributes.when?.rules?.length || 0;

	useEffect( () => {
		if ( inside && inside !== attributes.formId ) {
			setAttributes( { formId: inside } );
		}
	}, [ inside, attributes.formId ] );

	return (
		<div { ...props }>
			<InspectorControls>
				{ ! inside && <Source formId={ formId } onChange={ ( id ) => setAttributes( { formId: id, when: {} } ) } /> }
				{ form && <Rules form={ form } when={ attributes.when } onChange={ ( when ) => setAttributes( { when } ) } /> }
			</InspectorControls>
			{ ! form && <Picker label={ __( 'Conditional content', 'liberonda-forms' ) } value={ formId } onChange={ ( id ) => setAttributes( { formId: id } ) } /> }
			{ form && ! count && <Problem>{ __( 'Add a rule in the block settings, or this content always shows.', 'liberonda-forms' ) }</Problem> }
			<InnerBlocks />
		</div>
	);
}

registerBlockType( 'liberonda-forms/form', { edit: FormEdit, save: () => <InnerBlocks.Content /> } );
registerBlockType( 'liberonda-forms/entries', { edit: EntriesEdit, save: () => null } );
registerBlockType( 'liberonda-forms/condition', { edit: ConditionEdit, save: () => <InnerBlocks.Content /> } );

const fieldsOf = ( form ) => form.fields.filter( ( field ) => ! [ 'page', 'section' ].includes( field.type ) ).map( ( field ) => ( { value: field.id, label: field.label } ) );
const sectionsOf = ( form ) => form.fields.filter( ( field ) => 'section' === field.type ).map( ( field ) => ( { value: field.id, label: field.label } ) );
const stepsOf = ( form ) => pages( form ).map( ( page, i ) => ( { value: page.id, label: page.label || sprintf( /* translators: %d: page number. */ __( 'Step %d', 'liberonda-forms' ), i + 1 ) } ) );

[
	[ 'field', () => __( 'Field', 'liberonda-forms' ), fieldsOf ],
	[ 'step', () => __( 'Step', 'liberonda-forms' ), stepsOf ],
	[ 'section', () => __( 'Section', 'liberonda-forms' ), sectionsOf ],
	[ 'summary', () => __( 'Answers', 'liberonda-forms' ) ],
	[ 'progress', () => __( 'Progress', 'liberonda-forms' ) ],
	[ 'messages', () => __( 'Messages', 'liberonda-forms' ) ],
	[ 'submit', () => __( 'Button', 'liberonda-forms' ) ],
	[ 'extras', () => __( 'Boxes of other plugins', 'liberonda-forms' ) ],
].forEach( ( [ name, title, choose ] ) => registerBlockType( 'liberonda-forms/' + name, {
	edit: partEdit( 'liberonda-forms/' + name, title, choose ),
	save: () => null,
	...( 'extras' === name && { supports: { html: false, inserter: hasExtras } } ),
} ) );

insertFromPanel();
