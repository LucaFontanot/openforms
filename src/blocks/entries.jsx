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
		return <div { ...props }><Picker label={ __( 'Form entries', 'openforms' ) } value={ formId } onChange={ ( id ) => setAttributes( { formId: id } ) } /></div>;
	}
	return (
		<div { ...props }>
			<InspectorControls>
				<PanelBody title={ __( 'Entries', 'openforms' ) }>
					<FormSelect value={ formId } onChange={ ( id ) => setAttributes( { formId: id } ) } />
					<SelectControl __nextHasNoMarginBottom __next40pxDefaultSize label={ __( 'Who sees what', 'openforms' ) } value={ view } onChange={ ( value ) => setAttributes( { view: value } ) } options={ [ { value: 'own', label: __( 'Each person their own', 'openforms' ) }, { value: 'public', label: __( 'Everybody the approved ones', 'openforms' ) } ] } />
					<SelectControl __nextHasNoMarginBottom __next40pxDefaultSize label={ __( 'Look', 'openforms' ) } value={ layout } onChange={ ( value ) => setAttributes( { layout: value } ) } options={ [ { value: '', label: __( 'As the form says', 'openforms' ) }, { value: 'table', label: __( 'Table', 'openforms' ) }, { value: 'cards', label: __( 'Cards', 'openforms' ) } ] } />
					<RangeControl __nextHasNoMarginBottom __next40pxDefaultSize label={ __( 'Entries on a page', 'openforms' ) } help={ __( '0 for the number of the form.', 'openforms' ) } min={ 0 } max={ 100 } value={ perPage } onChange={ ( value ) => setAttributes( { perPage: value || 0 } ) } />
					<ToggleControl __nextHasNoMarginBottom label={ __( 'Search', 'openforms' ) } checked={ search } onChange={ ( value ) => setAttributes( { search: value } ) } />
					{ manageUrl && <ExternalLink href={ manageUrl }>{ __( 'Choose the answers in the form, under “After sending”', 'openforms' ) }</ExternalLink> }
				</PanelBody>
			</InspectorControls>
			<Disabled>
				<ServerSideRender block="openforms/entries" attributes={ attributes } skipBlockSupportAttributes
					EmptyResponsePlaceholder={ () => <p>{ __( 'Nothing to show here. Turn on “Show the entries on a page” in the form, under “After sending”, and publish it.', 'openforms' ) }</p> } />
			</Disabled>
		</div>
	);
}
