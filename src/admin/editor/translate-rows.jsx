// Original and translation side by side, for the owner of a form and for a translator.
import { h, Fragment, __, sprintf } from '../wp';
import { Button, Badge, Notice } from '../ui';
import { stop } from './propose';

const RTL = [ 'ar', 'ary', 'he', 'fa', 'ur' ];
export const direction = ( locale ) => ( RTL.includes( String( locale ).split( '_' )[ 0 ] ) ? 'rtl' : 'ltr' );

// The button that asks for proposals, and what is happening with them.
export function Proposer( { store, state, count, onAsk } ) {
	return (
		<div className="lbf-a-propose">
			<div className="lbf-a-row">
				<Button icon="languages" disabled={ ! count && ! state.busy } busy={ !! state.busy } onClick={ state.busy ? undefined : onAsk }>{ __( 'Translate', 'liberonda-forms' ) }</Button>
				{ state.busy && <Button kind="ghost" onClick={ () => stop( store ) }>{ __( 'Stop waiting', 'liberonda-forms' ) }</Button> }
				<span className="lbf-a-muted">{ state.busy ? __( 'Translating. This can take a while; you can go on working.', 'liberonda-forms' ) : __( 'Proposes a translation for what is missing or to check. What is written stays.', 'liberonda-forms' ) }</span>
			</div>
			<div role="status">{ state.notice && state.notice.text && <Notice tone={ state.notice.tone }>{ state.notice.text }</Notice> }</div>
		</div>
	);
}

// rows: { path, source, group, what, text, stale, proposed, suggestion, standard }.
// standard: the plugin's own words in the other language, used while text is empty.
export function TranslateRows( { rows, lang, from, onText, onLook, onConfirm, onUse } ) {
	const groups = [ ...new Set( rows.map( ( r ) => r.group ) ) ];
	return groups.map( ( g ) => (
		<fieldset key={ g } className="lbf-a-translate">
			<legend>{ g }</legend>
			{ rows.filter( ( r ) => r.group === g ).map( ( r ) => {
				const long = r.source.length > 60 || r.source.includes( '\n' );
				const Input = long ? 'textarea' : 'input';
				const id = 'lbf-a-tr-' + r.path.replace( /[^a-z0-9]/gi, '-' );
				return (
					<div key={ r.path } data-lbf-a-row={ r.path } className={ 'lbf-a-translate__row' + ( r.text || r.standard ? '' : ' is-missing' ) + ( r.stale ? ' is-stale' : '' ) + ( r.error ? ' is-refused' : '' ) }>
						<div>
							<small>{ r.what }</small>
							<p dir={ direction( from ) } id={ id + '-s' }>{ r.source }</p>
						</div>
						<div>
							<Input className="lbf-a-input" id={ id } data-lbf-a-path={ r.path } rows={ long ? 3 : undefined } dir={ direction( lang ) } lang={ lang.replace( '_', '-' ) } aria-label={ sprintf( __( 'Translation of “%1$s” (%2$s)', 'liberonda-forms' ), r.source.slice( 0, 60 ), r.what ) } aria-invalid={ r.error ? true : undefined } aria-describedby={ [ ( r.stale || r.proposed ) && id + '-n', r.standard && id + '-d', r.error && id + '-e' ].filter( Boolean ).join( ' ' ) || undefined } placeholder={ r.standard || __( 'Not translated', 'liberonda-forms' ) } value={ r.text } onChange={ ( e ) => onText( r, e.target.value ) } onFocus={ () => r.proposed && onLook( r ) } />
							{ r.standard && <small id={ id + '-d' }>{ r.text ? sprintf( __( 'Instead of the standard text: %s', 'liberonda-forms' ), r.standard ) : __( 'Standard text, already translated. Write here to change it.', 'liberonda-forms' ) }</small> }
							{ ( r.stale || r.proposed ) && (
								<div className="lbf-a-translate__state" id={ id + '-n' }>
									{ r.proposed && <Badge tone="info">{ __( 'Proposed, not checked yet', 'liberonda-forms' ) }</Badge> }
									{ r.stale && (
										<Fragment>
											<Badge tone="warn">{ __( 'To check: the original changed', 'liberonda-forms' ) }</Badge>
											<Button small kind="ghost" onClick={ () => onConfirm( r ) }>{ __( 'It is still right', 'liberonda-forms' ) }</Button>
										</Fragment>
									) }
								</div>
							) }
							{ r.error && <p className="lbf-a-mailerror" id={ id + '-e' } role="alert">{ r.error }</p> }
							{ r.suggestion && r.stale && (
								<div className="lbf-a-translate__state">
									<span>{ __( 'Proposal:', 'liberonda-forms' ) } <q dir={ direction( lang ) }>{ r.suggestion }</q></span>
									<Button small onClick={ () => onUse( r ) }>{ __( 'Use it', 'liberonda-forms' ) }</Button>
								</div>
							) }
						</div>
					</div>
				);
			} ) }
		</fieldset>
	) );
}
