// Text with merge tags: pick them from a list, never type them.
import { h, useRef, useState, __, sprintf } from '../wp';
import { Field, Button } from '../ui';
import { fieldType, fieldLabel } from './model';

export function tagList( fields ) {
	const answers = [];
	fields.filter( ( f ) => fieldType( f.type ).is_input && f.type !== 'password' ).forEach( ( f ) => {
		answers.push( { tag: `{field:${ f.key }}`, label: fieldLabel( f ) } );
		Object.entries( fieldType( f.type ).parts || {} ).forEach( ( [ part, name ] ) => answers.push( { tag: `{field:${ f.key }.${ part }}`, label: `${ fieldLabel( f ) }: ${ name }` } ) );
	} );
	return [
		{ group: __( 'Answers', 'openforms' ), items: [ { tag: '{all_fields}', label: __( 'All the answers', 'openforms' ) }, ...answers ] },
		{ group: __( 'Form and site', 'openforms' ), items: [
			{ tag: '{form:title}', label: __( 'Form name', 'openforms' ) },
			{ tag: '{entry:id}', label: __( 'Entry number', 'openforms' ) },
			{ tag: '{entry:date}', label: __( 'Date sent', 'openforms' ) },
			{ tag: '{entry:link}', label: __( 'Link to the entry (needs login)', 'openforms' ) },
			{ tag: '{site:name}', label: __( 'Site name', 'openforms' ) },
			{ tag: '{site:url}', label: __( 'Site address', 'openforms' ) },
			{ tag: '{site:email}', label: __( 'Site e-mail address', 'openforms' ) },
			{ tag: '{page:url}', label: __( 'Page of the form', 'openforms' ) },
		] },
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
		<div className="of-tagtext">
			<Field label={ label } help={ help }>{ ( p ) => <Input ref={ ref } className="of-input" rows={ multiline ? rows : undefined } value={ value } onChange={ ( e ) => onChange( e.target.value ) } { ...p } /> }</Field>
			<div className="of-tagtext__insert">
				<select className="of-input of-select of-tagtext__pick" value={ picked } aria-label={ sprintf( __( 'Answer or detail to insert into %s', 'openforms' ), label ) } onChange={ ( e ) => setPicked( e.target.value ) }>
					<option value="">{ __( 'Insert an answer or detail…', 'openforms' ) }</option>
					{ tagList( fields ).map( ( g ) => <optgroup key={ g.group } label={ g.group }>{ g.items.map( ( i ) => <option key={ i.tag } value={ i.tag }>{ i.label }</option> ) }</optgroup> ) }
				</select>
				<Button small disabled={ ! picked } onClick={ () => {
					insert( picked );
					setPicked( '' );
				} }>{ __( 'Insert', 'openforms' ) }<span className="screen-reader-text"> { sprintf( __( 'into %s', 'openforms' ), label ) }</span></Button>
			</div>
		</div>
	);
}

const escape = ( text ) => String( text ).replace( /[&<>"']/g, ( c ) => `&#${ c.charCodeAt( 0 ) };` );

// An example of the message, as a page for a sandboxed frame.
export function messagePage( subject, message, fields, title ) {
	const sample = ( f ) => ( [ 'yesno', 'privacy', 'terms' ].includes( f.type ) ? __( 'Yes', 'openforms' ) : f.options && f.options[ 0 ] ? f.options[ 0 ].label : { email: 'maria@example.com', phone: '+39 333 123 4567', date: '2026-03-14', number: '42', name: 'Maria Rossi', url: 'https://example.com' }[ f.type ] || __( 'Sample answer', 'openforms' ) );
	const inputs = fields.filter( ( f ) => fieldType( f.type ).is_input && f.type !== 'password' && f.type !== 'hidden' );
	const table = '<table>' + inputs.map( ( f ) => `<tr><th>${ escape( fieldLabel( f ) ) }</th><td>${ f.sensitive ? '••••' : escape( sample( f ) ) }</td></tr>` ).join( '' ) + '</table>';
	// A message with tags is HTML; the answers put into it never are.
	const fill = ( text, html, markup ) => ( markup ? String( text ) : escape( text || '' ) ).replace( /\{(all_fields|field:[a-z0-9_]+(?:\.[a-z0-9_]+)?|form:title|entry:(?:id|date|link)|site:(?:name|url|email)|page:url)\}/g, ( all, tag ) => {
		if ( tag === 'all_fields' ) {
			return html ? table : __( 'All the answers', 'openforms' );
		}
		if ( tag.startsWith( 'field:' ) ) {
			const f = fields.find( ( x ) => x.key === tag.slice( 6 ).split( '.' )[ 0 ] );
			return f ? ( f.sensitive ? '••••' : escape( sample( f ) ) ) : '';
		}
		return escape( { 'form:title': title, 'entry:id': '128', 'entry:date': new Date().toLocaleDateString(), 'entry:link': window.location.origin + '/wp-admin/…', 'site:name': document.title.split( '‹' ).pop().split( '—' )[ 0 ].trim(), 'site:url': window.location.origin, 'site:email': 'site@example.com', 'page:url': window.location.origin + '/contact/' }[ tag ] );
	} );
	const markup = String( message || '' ).includes( '<' );
	// The frame is sandboxed; the policy also keeps the example from loading anything.
	return `<!doctype html><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src 'none'; style-src 'unsafe-inline'"><html dir="${ document.documentElement.dir || 'ltr' }"><style>body{margin:0;padding:20px;font:14px/1.6 system-ui,sans-serif;color:#122b23;background:#fff}h1{font-size:16px;margin:0 0 14px;padding-bottom:12px;border-bottom:1px solid #e8ddc2}table{border-collapse:collapse;width:100%;margin:8px 0}th,td{text-align:start;vertical-align:top;padding:6px 10px 6px 0;border-bottom:1px solid #eee}p{white-space:pre-wrap;margin:0}</style><body><h1>${ fill( subject, false ) }</h1><div style="${ markup ? '' : 'white-space:pre-wrap' }">${ fill( message, true, markup ) }</div></body></html>`;
}
