const { __ } = window.wp.i18n;
const { SelectControl, TextControl, Button, PanelBody } = window.wp.components;

const operators = () => [
	[ 'is', __( 'is', 'openforms' ) ],
	[ 'not', __( 'is not', 'openforms' ) ],
	[ 'contains', __( 'contains', 'openforms' ) ],
	[ 'filled', __( 'is filled in', 'openforms' ) ],
	[ 'empty', __( 'is empty', 'openforms' ) ],
	[ 'gt', __( 'is more than', 'openforms' ) ],
	[ 'lt', __( 'is less than', 'openforms' ) ],
];

// The condition of a "Conditional content" block: one level of rules.
export function Rules( { form, when, onChange } ) {
	const rules = when?.rules || [];
	const match = when?.match || 'all';
	const inputs = form.fields.filter( ( field ) => field.input && 'password' !== field.type );
	const save = ( list, how = match ) => onChange( list.length ? { match: how, rules: list } : {} );
	const change = ( i, more ) => save( rules.map( ( rule, n ) => ( n === i ? { ...rule, ...more } : rule ) ) );

	return (
		<PanelBody title={ __( 'When to show', 'openforms' ) }>
			{ rules.length > 1 && (
				<SelectControl __nextHasNoMarginBottom label={ __( 'Show when', 'openforms' ) } value={ match } onChange={ ( value ) => save( rules, value ) }
					options={ [ { value: 'all', label: __( 'all rules are true', 'openforms' ) }, { value: 'any', label: __( 'any rule is true', 'openforms' ) } ] } />
			) }
			{ rules.map( ( rule, i ) => {
				// Kept by id, which renaming leaves alone; older content names the key.
				const field = inputs.find( ( item ) => item.id === rule.field || item.key === rule.field );
				return (
					<fieldset key={ i } style={ { borderBlockEnd: '1px solid #ddd', marginBlockEnd: 12, paddingBlockEnd: 12 } }>
						<SelectControl __nextHasNoMarginBottom label={ __( 'Field', 'openforms' ) } value={ field?.id || '' } onChange={ ( value ) => change( i, { field: value, value: '' } ) }
							options={ inputs.map( ( item ) => ( { value: item.id, label: item.label } ) ) } />
						<SelectControl __nextHasNoMarginBottom label={ __( 'Comparison', 'openforms' ) } value={ rule.op } onChange={ ( value ) => change( i, { op: value } ) }
							options={ operators().map( ( [ value, label ] ) => ( { value, label } ) ) } />
						{ ! [ 'filled', 'empty' ].includes( rule.op ) && ( field?.options.length ? (
							<SelectControl __nextHasNoMarginBottom label={ __( 'Value', 'openforms' ) } value={ rule.value } onChange={ ( value ) => change( i, { value } ) }
								options={ [ { value: '', label: '—' }, ...field.options.map( ( value ) => ( { value, label: value } ) ) ] } />
						) : (
							<TextControl __nextHasNoMarginBottom label={ __( 'Value', 'openforms' ) } value={ rule.value || '' } onChange={ ( value ) => change( i, { value } ) } />
						) ) }
						<Button variant="link" isDestructive onClick={ () => save( rules.filter( ( item, n ) => n !== i ) ) }>{ __( 'Remove rule', 'openforms' ) }</Button>
					</fieldset>
				);
			} ) }
			<Button variant="secondary" disabled={ ! inputs.length } onClick={ () => save( [ ...rules, { field: inputs[ 0 ].id, op: 'is', value: '' } ] ) }>
				{ __( 'Add a rule', 'openforms' ) }
			</Button>
		</PanelBody>
	);
}
