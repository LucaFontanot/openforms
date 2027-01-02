// The entries of a form on a page.
const { InspectorControls, useBlockProps } = window.wp.blockEditor;
const { PanelBody, RangeControl, SelectControl, ToggleControl, Disabled, ExternalLink } = window.wp.components;
const { __ } = window.wp.i18n;
const ServerSideRender = window.wp.serverSideRender;

import { formById, manageUrl } from './data';
import { FormSelect, Picker } from './shared';

export function EntriesEdit( { attributes, setAttributes } ) {
	const { formId, view, layout, perPage, search } = attributes;
	const props = useBlockProps();
	if ( ! formById( formId ) ) {
		return <div { ...props }><Picker label={ __( 'Form entries', 'liberonda-forms' ) } value={ formId } onChange={ ( id ) => setAttributes( { formId: id } ) } /></div>;
	}
	return (
		<div { ...props }>
			<InspectorControls>
				<PanelBody title={ __( 'Entries', 'liberonda-forms' ) }>
					<FormSelect value={ formId } onChange={ ( id ) => setAttributes( { formId: id } ) } />
					<SelectControl __nextHasNoMarginBottom __next40pxDefaultSize label={ __( 'Who sees what', 'liberonda-forms' ) } value={ view } onChange={ ( value ) => setAttributes( { view: value } ) } options={ [ { value: 'own', label: __( 'Each person their own', 'liberonda-forms' ) }, { value: 'public', label: __( 'Everybody the approved ones', 'liberonda-forms' ) } ] } />
					<SelectControl __nextHasNoMarginBottom __next40pxDefaultSize label={ __( 'Look', 'liberonda-forms' ) } value={ layout } onChange={ ( value ) => setAttributes( { layout: value } ) } options={ [ { value: '', label: __( 'As the form says', 'liberonda-forms' ) }, { value: 'table', label: __( 'Table', 'liberonda-forms' ) }, { value: 'cards', label: __( 'Cards', 'liberonda-forms' ) } ] } />
					<RangeControl __nextHasNoMarginBottom __next40pxDefaultSize label={ __( 'Entries on a page', 'liberonda-forms' ) } help={ __( '0 for the number of the form.', 'liberonda-forms' ) } min={ 0 } max={ 100 } value={ perPage } onChange={ ( value ) => setAttributes( { perPage: value || 0 } ) } />
					<ToggleControl __nextHasNoMarginBottom label={ __( 'Search', 'liberonda-forms' ) } checked={ search } onChange={ ( value ) => setAttributes( { search: value } ) } />
					{ manageUrl && <ExternalLink href={ manageUrl }>{ __( 'Choose the answers in the form, under “After sending”', 'liberonda-forms' ) }</ExternalLink> }
				</PanelBody>
			</InspectorControls>
			<Disabled>
				<ServerSideRender block="liberonda-forms/entries" attributes={ attributes } skipBlockSupportAttributes
					EmptyResponsePlaceholder={ () => <p>{ __( 'Nothing to show here. Turn on “Show the entries on a page” in the form, under “After sending”, and publish it.', 'liberonda-forms' ) }</p> } />
			</Disabled>
		</div>
	);
}
