// Text with merge tags: pick them from a list, never type them.
import { h, useRef, useState, __, sprintf } from '../wp';
import { Field, Button } from '../ui';
import { boot } from '../api';
import { fieldType, fieldLabel } from './model';
import { inside, isGroup } from './inside';

// The tags that are not answers, in their groups: those for a "message", or for the "start" of a field.
export function catalogue( place ) {
	const groups = new Map();
	( boot().modules?.start_values || [] ).filter( ( row ) => row[ place ] ).forEach( ( { group, tag, label } ) => groups.set( group, [ ...( groups.get( group ) || [] ), { tag, label } ] ) );
	return [ ...groups ].map( ( [ group, items ] ) => ( { group, items } ) );
}

export function tagList( fields ) {
	const answers = [];
	fields.filter( ( f ) => fieldType( f.type ).is_input && f.type !== 'password' ).forEach( ( f ) => {
		answers.push( { tag: `{field:${ f.key }}`, label: fieldLabel( f ) } );
		Object.entries( fieldType( f.type ).parts || {} ).forEach( ( [ part, name ] ) => answers.push( { tag: `{field:${ f.key }.${ part }}`, label: `${ fieldLabel( f ) }: ${ name }` } ) );
		if ( isGroup( f ) ) {
			answers.push( { tag: `{field:${ f.key }.count}`, label: sprintf( __( '%s: how many', 'liberonda-forms' ), fieldLabel( f ) ) } );
			inside( f ).filter( ( x ) => fieldType( x.type ).is_input ).forEach( ( x ) => answers.push( { tag: `{field:${ f.key }.${ x.key }}`, label: `${ fieldLabel( f ) }: ${ fieldLabel( x ) }` } ) );
		}
	} );
	return [
		{ group: __( 'Answers', 'liberonda-forms' ), items: [ { tag: '{all_fields}', label: __( 'All the answers', 'liberonda-forms' ) }, ...answers ] },
		...catalogue( 'message' ),
	];
}

export function TagText( { label, help, value = '', onChange, fields, multiline, rows = 6 } ) {
	const ref = useRef();
	const [ picked, setPicked ] = useState( '' );
	const insert = ( tag ) => {
		const el = ref.current;
		const s = el.selectionStart ?? value.length;
		const e = el.selectionEnd ?? value.length;
		onChange( value.slice( 0, s ) + tag + value.slice( e ) );
		window.requestAnimationFrame( () => {
			el.focus();
			el.setSelectionRange( s + tag.length, s + tag.length );
		} );
	};
	const Input = multiline ? 'textarea' : 'input';
	return (
		<div className="lbf-a-tagtext">
			<Field label={ label } help={ help }>{ ( p ) => <Input ref={ ref } className="lbf-a-input" rows={ multiline ? rows : undefined } value={ value } onChange={ ( e ) => onChange( e.target.value ) } { ...p } /> }</Field>
			<div className="lbf-a-tagtext__insert">
				<select className="lbf-a-input lbf-a-select lbf-a-tagtext__pick" value={ picked } aria-label={ sprintf( __( 'Answer or detail to insert into %s', 'liberonda-forms' ), label ) } onChange={ ( e ) => setPicked( e.target.value ) }>
					<option value="">{ __( 'Insert an answer or detail…', 'liberonda-forms' ) }</option>
					{ tagList( fields ).map( ( g ) => <optgroup key={ g.group } label={ g.group }>{ g.items.map( ( i ) => <option key={ i.tag } value={ i.tag }>{ i.label }</option> ) }</optgroup> ) }
				</select>
				<Button small disabled={ ! picked } onClick={ () => {
					insert( picked );
					setPicked( '' );
				} }>{ __( 'Insert', 'liberonda-forms' ) }<span className="screen-reader-text"> { sprintf( __( 'into %s', 'liberonda-forms' ), label ) }</span></Button>
			</div>
		</div>
	);
}
