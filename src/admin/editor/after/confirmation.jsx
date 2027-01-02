// What the visitor sees after sending: one screen, or a different one for some answers.
import { h, Fragment, __, sprintf } from '../../wp';
import { boot } from '../../api';
import { Button, Text, Select, Choice, Num, Switch } from '../../ui';
import { uid } from '../model';
import { When } from '../conditions';
import { Rich } from '../mail/rich';
import { sentence } from '../rules';
import { FieldTicks, inputs } from './kit';

const EXTRA = { summary: false, buttons: [], keep: false, still: false, confetti: false, delay: 0, pass: [] };

function Buttons( { buttons, set } ) {
	const put = ( i, patch, tag ) => set( buttons.map( ( b, j ) => ( j === i ? { ...b, ...patch } : b ) ), tag );
	const words = { again: __( 'Send another answer', 'liberonda-forms' ), print: __( 'Print', 'liberonda-forms' ), link: __( 'Continue', 'liberonda-forms' ) };
	const add = ( type ) => set( [ ...buttons, { id: uid( 'b' ), type, label: '', url: '' } ] );
	const has = ( type ) => buttons.some( ( b ) => b.type === type );
	return (
		<fieldset className="lbf-a-pairs">
			<legend>{ __( 'Buttons under the message', 'liberonda-forms' ) }</legend>
			{ buttons.map( ( b, i ) => (
				<div className="lbf-a-pairs__row" key={ b.id }>
					<Text label={ __( 'Words on the button', 'liberonda-forms' ) } placeholder={ words[ b.type ] } value={ b.label } onChange={ ( label ) => put( i, { label }, b.id + 'l' ) } />
					{ b.type === 'link' && <Text label={ __( 'Address', 'liberonda-forms' ) } type="url" dir="ltr" placeholder="https://" value={ b.url } onChange={ ( url ) => put( i, { url }, b.id + 'u' ) } /> }
					<Button small kind="ghost" icon="trash" aria-label={ sprintf( __( 'Remove the button %s', 'liberonda-forms' ), b.label || words[ b.type ] ) } onClick={ () => set( buttons.filter( ( x, j ) => j !== i ) ) } />
				</div>
			) ) }
			{ buttons.length < 6 && (
				<div className="lbf-a-row">
					{ ! has( 'again' ) && <Button small icon="plus" onClick={ () => add( 'again' ) }>{ __( 'Send another', 'liberonda-forms' ) }</Button> }
					{ ! has( 'print' ) && <Button small icon="plus" onClick={ () => add( 'print' ) }>{ __( 'Print', 'liberonda-forms' ) }</Button> }
					<Button small icon="plus" onClick={ () => add( 'link' ) }>{ __( 'Link', 'liberonda-forms' ) }</Button>
				</div>
			) }
		</fieldset>
	);
}

function Confirmation( { item: stored, index, last, total, doc, update, remove, move } ) {
	const item = { ...EXTRA, ...stored };
	const goes = item.type !== 'message';
	const open = inputs( doc ).filter( ( f ) => ! f.sensitive && ! [ 'password', 'file', 'signature' ].includes( f.type ) );
	return (
		<div className="lbf-a-confirm" role="group" aria-label={ sprintf( __( 'Confirmation %d', 'liberonda-forms' ), index + 1 ) }>
			{ total > 1 && (
				<p className="lbf-a-confirm__title">
					<strong>{ last ? __( 'In every other case', 'liberonda-forms' ) : sprintf( __( 'Case %d', 'liberonda-forms' ), index + 1 ) }</strong>
					{ ! last && item.when && <span> { sentence( item.when, doc.fields ) }</span> }
				</p>
			) }
			<Choice label={ __( 'After sending', 'liberonda-forms' ) } value={ item.type } onChange={ ( v ) => update( { type: v } ) } options={ [
				{ value: 'message', label: __( 'Show a message', 'liberonda-forms' ) },
				{ value: 'page', label: __( 'Go to a page', 'liberonda-forms' ) },
				{ value: 'url', label: __( 'Go to an address', 'liberonda-forms' ) },
			] } />
			{ item.type === 'page' && <Select label={ __( 'Page', 'liberonda-forms' ) } value={ item.page_id } onChange={ ( v ) => update( { page_id: Number( v ) } ) } options={ [ { value: 0, label: __( 'Choose a page', 'liberonda-forms' ) }, ...( boot().pages || [] ).map( ( p ) => ( { value: p.id, label: p.title } ) ) ] } /> }
			{ item.type === 'url' && <Text label={ __( 'Address', 'liberonda-forms' ) } type="url" placeholder="https://" value={ item.url } onChange={ ( v ) => update( { url: v }, 'url' ) } /> }
			{ goes && <Num label={ __( 'Seconds with a message first', 'liberonda-forms' ) } help={ __( '0 goes there at once. With a wait, the person can stay on the message.', 'liberonda-forms' ) } min="0" max="120" value={ item.delay } onChange={ ( delay ) => update( { delay }, 'delay' ) } /> }
			{ ( ! goes || Number( item.delay ) > 0 ) && (
				<Fragment>
					<Rich label={ __( 'Thank-you message', 'liberonda-forms' ) } value={ item.message } fields={ doc.fields } onChange={ ( v ) => update( { message: v }, 'msg' ) } />
					<Buttons buttons={ item.buttons } set={ ( buttons, tag ) => update( { buttons }, tag ) } />
					<div className="lbf-a-after__pair">
						<Switch label={ __( 'Show the answers', 'liberonda-forms' ) } help={ __( 'A summary under the message. With the button “Print” it can be kept on paper.', 'liberonda-forms' ) } checked={ item.summary } onChange={ ( summary ) => update( { summary } ) } />
						{ ! goes && <Switch label={ __( 'Keep the form on the page', 'liberonda-forms' ) } help={ __( 'Empty again, under the message.', 'liberonda-forms' ) } checked={ item.keep } onChange={ ( keep ) => update( { keep } ) } /> }
						<Switch label={ __( 'Confetti', 'liberonda-forms' ) } help={ __( 'Not for people who asked their device for less movement.', 'liberonda-forms' ) } checked={ item.confetti } onChange={ ( confetti ) => update( { confetti } ) } />
						<Switch label={ __( 'Do not scroll to the message', 'liberonda-forms' ) } checked={ item.still } onChange={ ( still ) => update( { still } ) } />
					</div>
				</Fragment>
			) }
			{ goes && open.length > 0 && <FieldTicks label={ __( 'Answers to pass on in the address', 'liberonda-forms' ) } help={ __( 'Whoever sees the address reads them. Sensitive fields are never passed on.', 'liberonda-forms' ) } value={ item.pass } fields={ open } onChange={ ( pass ) => update( { pass } ) } /> }
			{ ! last && (
				<Fragment>
					<When value={ item.when } fields={ doc.fields } label={ __( 'Use this one when', 'liberonda-forms' ) } always={ __( 'Without a condition, this one always wins.', 'liberonda-forms' ) } onChange={ ( when ) => update( { when } ) } />
					<div className="lbf-a-row">
						<Button small kind="ghost" icon="up" aria-disabled={ index === 0 } onClick={ () => move( index - 1 ) } aria-label={ __( 'Move this case up', 'liberonda-forms' ) } />
						<Button small kind="ghost" icon="down" aria-disabled={ index >= total - 2 } onClick={ () => move( index + 1 ) } aria-label={ __( 'Move this case down', 'liberonda-forms' ) } />
						<Button small kind="ghost" icon="trash" onClick={ remove }>{ __( 'Remove', 'liberonda-forms' ) }</Button>
					</div>
				</Fragment>
			) }
		</div>
	);
}

export function Confirmations( { doc, change } ) {
	const confirms = doc.confirmations;
	const setList = ( next, tag ) => change( { ...doc, confirmations: next }, tag );
	const patch = ( id ) => ( data, tag ) => setList( confirms.map( ( x ) => ( x.id === id ? { ...x, ...data } : x ) ), tag && id + tag );
	return (
		<div className="lbf-a-stack">
			{ confirms.map( ( c, i ) => (
				<Confirmation
					key={ c.id }
					item={ c }
					index={ i }
					total={ confirms.length }
					last={ i === confirms.length - 1 }
					doc={ doc }
					update={ patch( c.id ) }
					remove={ () => setList( confirms.filter( ( x ) => x.id !== c.id ) ) }
					move={ ( to ) => {
						if ( to < 0 || to >= confirms.length - 1 ) {
							return;
						}
						const next = confirms.slice();
						next.splice( to, 0, next.splice( i, 1 )[ 0 ] );
						setList( next );
					} }
				/>
			) ) }
			<div><Button small icon="plus" onClick={ () => setList( [ { id: uid( 'c' ), type: 'message', message: __( 'Thank you.', 'liberonda-forms' ), page_id: 0, url: '', when: { match: 'all', rules: [ { field: '', part: '', op: 'is', value: '' } ] } }, ...confirms ] ) }>{ __( 'A different one for some answers', 'liberonda-forms' ) }</Button></div>
		</div>
	);
}

export const screenSays = ( doc ) => {
	const last = doc.confirmations[ doc.confirmations.length - 1 ];
	if ( doc.confirmations.length > 1 ) {
		return sprintf( __( '%d different results, chosen by the answers', 'liberonda-forms' ), doc.confirmations.length );
	}
	if ( ! last || last.type === 'message' ) {
		return last && last.keep ? __( 'A thank-you message, with the form ready for another answer', 'liberonda-forms' ) : __( 'A thank-you message', 'liberonda-forms' );
	}
	const page = last.type === 'page' && ( boot().pages || [] ).find( ( p ) => p.id === last.page_id );
	const where = last.type === 'page' ? ( page || {} ).title : last.url;
	return where ? sprintf( Number( last.delay ) ? __( 'A message, then %s', 'liberonda-forms' ) : __( 'Goes to %s', 'liberonda-forms' ), where ) : __( 'Choose where to go.', 'liberonda-forms' );
};
