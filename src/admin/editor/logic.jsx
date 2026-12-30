import { h, useState, __, sprintf } from '../wp';
import { Button, Select, Empty } from '../ui';
import { fieldType, fieldLabel } from './model';
import { RuleList, newRule } from './rule-list';
import { Tester } from './tester';

export function Logic( { doc, change, selected, setSelected, setTab } ) {
	const fields = doc.fields;
	const ruled = fields.filter( ( f ) => ( f.logic || [] ).length );
	const free = fields.filter( ( f ) => ! ( f.logic || [] ).length && f.type !== 'hidden' );
	const [ choice, setChoice ] = useState( '' );
	const set = ( id, logic, tag ) => change( { ...doc, fields: fields.map( ( f ) => ( f.id === id ? { ...f, logic } : f ) ) }, tag );

	if ( ! fields.some( ( f ) => fieldType( f.type ).is_input ) ) {
		return <Empty icon="logic" title={ __( 'No rules yet', 'openforms' ) } action={ <Button kind="primary" onClick={ () => setTab( 'build' ) }>{ __( 'Add fields first', 'openforms' ) }</Button> }>{ __( 'Rules depend on answers, so the form needs at least one field that asks something.', 'openforms' ) }</Empty>;
	}

	// The field picked in the form comes first.
	const ordered = [ ...ruled ].sort( ( a, b ) => ( b.id === selected ) - ( a.id === selected ) );
	const picked = fields.find( ( f ) => f.id === selected );

	return (
		<div className="of-logic">
			<div className="of-logic__rules">
				<div className="of-logic__add">
					<Select
						label={ __( 'Add a rule for', 'openforms' ) }
						value={ choice }
						onChange={ setChoice }
						options={ [ { value: '', label: __( 'Choose a field, page or section…', 'openforms' ) }, ...fields.filter( ( f ) => f.type !== 'hidden' ).map( ( f ) => ( { value: f.id, label: fieldLabel( f ) } ) ) ] }
					/>
					<Button disabled={ ! choice } onClick={ () => {
						const f = fields.find( ( x ) => x.id === choice );
						if ( f ) {
							set( f.id, [ ...( f.logic || [] ), newRule( fields, f.key ) ] );
							setSelected( f.id );
							setChoice( '' );
						}
					} }>{ __( 'Add', 'openforms' ) }</Button>
					{ picked && free.includes( picked ) && <Button icon="plus" onClick={ () => set( picked.id, [ newRule( fields, picked.key ) ] ) }>{ sprintf( __( 'Add a rule for “%s”', 'openforms' ), fieldLabel( picked ) ) }</Button> }
				</div>
				{ ! ruled.length && <Empty icon="logic" title={ __( 'No rules yet', 'openforms' ) }>{ __( 'A rule shows, hides or requires a field depending on the other answers. For example: show “Company name” only when “I am a company” is yes.', 'openforms' ) }</Empty> }
				{ ordered.map( ( f ) => (
					<section key={ f.id } className={ 'of-section of-logic__field' + ( f.id === selected ? ' is-on' : '' ) }>
						<h2>{ fieldLabel( f ) }</h2>
						<RuleList field={ f } fields={ fields } onChange={ ( logic, tag ) => set( f.id, logic, tag ) } />
					</section>
				) ) }
			</div>
			<Tester doc={ doc } />
		</div>
	);
}
