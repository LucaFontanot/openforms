// The answers of one entry, made to be scanned: short ones side by side, long ones on a line of their own.
import { h, Fragment, useState, __ } from '../wp';
import { Button, Icon } from '../ui';
import { asText, isTick } from './entry-bits';
import { EntryFiles } from './entry-files';
import { RowTable } from './entry-rows';

const WIDE = [ 'textarea', 'richtext', 'matrix', 'ranking', 'address', 'file', 'signature', 'html', 'repeater' ];

const isWide = ( field, text ) => WIDE.includes( field.type ) || isTick( field ) || text.length > 60 || text.includes( '\n' );

// What a click can do with it: write, call, open.
const target = ( field, text ) => {
	if ( field.type === 'email' ) {
		return 'mailto:' + encodeURIComponent( text ).replace( '%40', '@' );
	}
	if ( field.type === 'phone' ) {
		return 'tel:' + text.replace( /[^+\d]/g, '' );
	}
	return field.type === 'url' && /^https?:\/\//i.test( text ) ? text : '';
};

function Value( { field } ) {
	const [ shown, setShown ] = useState( false );
	const text = field.text || asText( field.value );
	if ( ! text ) {
		return <span className="lbf-a-muted">{ __( 'No answer', 'liberonda-forms' ) }</span>;
	}
	// A password is stored as bullets: there is nothing to show.
	if ( field.type === 'password' ) {
		return <span aria-label={ __( 'Hidden', 'liberonda-forms' ) }>••••••</span>;
	}
	if ( field.sensitive && ! shown ) {
		return (
			<span className="lbf-a-row">
				<span aria-label={ __( 'Hidden', 'liberonda-forms' ) }>••••••</span>
				<Button small onClick={ () => setShown( true ) }>{ __( 'Show', 'liberonda-forms' ) }<span className="screen-reader-text"> { field.label }</span></Button>
			</span>
		);
	}
	if ( field.table && field.table.rows.length ) {
		return (
			<Fragment>
				<RowTable table={ field.table } label={ field.label || field.key } />
				{ field.sensitive && <Button small kind="ghost" onClick={ () => setShown( false ) }>{ __( 'Hide', 'liberonda-forms' ) }<span className="screen-reader-text"> { field.label }</span></Button> }
			</Fragment>
		);
	}
	const href = target( field, text );
	const web = field.type === 'url';
	return (
		<span className="lbf-a-answer" dir="auto">
			{ field.files ? <EntryFiles files={ field.files } signature={ field.type === 'signature' } /> : href ? <a href={ href } target={ web ? '_blank' : undefined } rel={ web ? 'noreferrer' : undefined }>{ text }</a> : (
				<Fragment>
					{ field.type === 'color' && <i className="lbf-a-swatch" style={ { background: text } } aria-hidden="true" /> }
					{ text }
				</Fragment>
			) }
			{ field.sensitive && <Button small kind="ghost" onClick={ () => setShown( false ) }>{ __( 'Hide', 'liberonda-forms' ) }<span className="screen-reader-text"> { field.label }</span></Button> }
		</span>
	);
}

export const Answers = ( { fields } ) => (
	<dl className="lbf-a-answers">
		{ fields.map( ( f ) => {
			const tick = isTick( f ) && ! f.sensitive;
			const yes = tick && !! f.value && f.value !== '0';
			return (
				<div key={ f.key } className={ [ isWide( f, f.text || asText( f.value ) ) && 'is-wide', tick && 'is-tick' ].filter( Boolean ).join( ' ' ) || undefined }>
					<dt>{ f.label || f.key }</dt>
					<dd className={ tick ? ( yes ? 'is-yes' : 'is-no' ) : undefined }>
						{ tick && <Icon name={ yes ? 'check' : 'close' } size={ 16 } /> }
						<Value field={ f } />
					</dd>
				</div>
			);
		} ) }
	</dl>
);
