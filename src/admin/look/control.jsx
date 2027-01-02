// One control for one row of the table.
import { h, useState, useEffect, useId, __, sprintf } from '../wp';
import { Icon, cx } from '../ui';
import { ColorButton } from '../ui/color-picker';
import { ImagePick } from '../ui/media';
import { IconPicker } from '../ui/icon-picker';
import { FontPicker } from './font';
import { ShadowPicker } from './shadow';

const LENGTH = /^(-?\d+(?:\.\d+)?)(px|em|rem|%)?$/;

// A slider for pixels, a box for exact values and other units.
function Measure( { row, value, fallback, onChange, id } ) {
	const [ typed, setTyped ] = useState( null );
	useEffect( () => setTyped( null ), [ value ] );
	const length = row.type === 'length';
	const parse = ( v ) => LENGTH.exec( String( v ?? '' ).trim() );
	const now = parse( value );
	const base = parse( fallback );
	const other = now && now[ 2 ] && length && now[ 2 ] !== 'px';
	const shown = now ? Number( now[ 1 ] ) : base && ( ! base[ 2 ] || base[ 2 ] === 'px' ) ? Number( base[ 1 ] ) : row.min;
	const write = ( n ) => onChange( length && Number( n ) !== 0 ? n + 'px' : String( n ) );
	const wrong = typed !== null && typed.trim() !== '' && ! parse( typed );
	const commit = () => {
		const m = typed !== null && parse( typed );
		if ( m ) {
			const unit = length ? m[ 2 ] || 'px' : '';
			const n = unit === 'px' || ! length ? Math.min( Math.max( Number( m[ 1 ] ), row.min ), length ? Math.max( row.max, 2000 ) : row.max ) : Number( m[ 1 ] );
			onChange( n === 0 ? '0' : n + unit );
		} else if ( typed !== null && ! typed.trim() ) {
			onChange( '' );
		}
		setTyped( null );
	};
	const unit = length ? 'px' : row.unit === 'deg' ? '°' : row.unit;
	const text = typed !== null ? typed : now ? ( other ? now[ 0 ] : now[ 1 ] ) : '';
	return (
		<span className="lbf-a-measure">
			<input type="range" min={ row.min } max={ row.max } step={ row.step } value={ Math.min( row.max, Math.max( row.min, shown ) ) } disabled={ !! other } aria-label={ sprintf( __( '%s, slider', 'liberonda-forms' ), row.label ) } aria-valuetext={ shown + unit } style={ { '--p': ( ( Math.min( row.max, Math.max( row.min, shown ) ) - row.min ) / ( row.max - row.min ) ) * 100 + '%' } } onChange={ ( e ) => write( Number( e.target.value ) ) } />
			<span className={ cx( 'lbf-a-measure__box', wrong && 'is-wrong' ) }>
				<input
					id={ id }
					className="lbf-a-input"
					dir="ltr"
					inputMode="decimal"
					value={ text }
					placeholder={ base ? base[ 1 ] : '' }
					aria-invalid={ wrong || undefined }
					onChange={ ( e ) => setTyped( e.target.value ) }
					onBlur={ commit }
					onKeyDown={ ( e ) => {
						const step = { ArrowUp: 1, ArrowDown: -1 }[ e.key ];
						if ( e.key === 'Enter' ) {
							commit();
						} else if ( step && ! other ) {
							e.preventDefault();
							const n = ( typed !== null && parse( typed ) ? Number( parse( typed )[ 1 ] ) : shown ) + step * row.step * ( e.shiftKey ? 10 : 1 );
							write( Number( Math.min( row.max, Math.max( row.min, n ) ).toFixed( 2 ) ) );
						}
					} }
				/>
				{ ! other && unit && <i aria-hidden="true">{ unit }</i> }
			</span>
		</span>
	);
}

function Choices( { row, value, fallback, onChange, id } ) {
	const list = Object.entries( row.choices );
	const usual = row.choices[ fallback ];
	return (
		<select id={ id } className={ cx( 'lbf-a-input lbf-a-select', ! value && 'is-unset' ) } value={ value || '' } onChange={ ( e ) => onChange( e.target.value ) }>
			<option value="">{ usual ? sprintf( __( 'Auto (%s)', 'liberonda-forms' ), usual ) : __( 'Auto', 'liberonda-forms' ) }</option>
			{ list.map( ( [ v, l ] ) => <option key={ v } value={ v }>{ l }</option> ) }
		</select>
	);
}

export function TokenControl( { row, value, fallback, warning, onChange } ) {
	const id = useId();
	const p = { row, value, fallback, onChange, id };
	const kinds = {
		color: () => <ColorButton value={ value } fallback={ fallback } label={ row.label } onChange={ onChange } onReset={ () => onChange( '' ) } />,
		length: () => <Measure { ...p } />,
		number: () => <Measure { ...p } />,
		choice: () => <Choices { ...p } />,
		font: () => <FontPicker { ...p } label={ row.label } />,
		shadow: () => <ShadowPicker { ...p } label={ row.label } />,
		image: () => <ImagePick value={ value } label={ row.label } onChange={ ( v ) => onChange( v ? String( v ) : '' ) } />,
		icon: () => <IconPicker value={ value } label={ row.label } onChange={ onChange } />,
	};
	const named = [ 'length', 'number', 'choice', 'text' ].includes( row.type ) || ! kinds[ row.type ];
	const set = value !== undefined && value !== '';
	const Name = named ? 'label' : 'span';
	return (
		<div className={ cx( 'lbf-a-token', `lbf-a-token--${ row.type }`, set && 'is-set' ) } data-lbf-a-token={ row.key }>
			<Name className="lbf-a-token__name" { ...( named ? { htmlFor: id } : {} ) }>{ row.label }</Name>
			<span className="lbf-a-token__control">
				{ kinds[ row.type ] ? kinds[ row.type ]() : <input id={ id } className="lbf-a-input" value={ value || '' } placeholder={ fallback } onChange={ ( e ) => onChange( e.target.value ) } /> }
			</span>
			<button type="button" className="lbf-a-icobtn lbf-a-token__reset" disabled={ ! set } onClick={ () => onChange( '' ) } aria-label={ sprintf( __( 'Back to automatic: %s', 'liberonda-forms' ), row.label ) } title={ __( 'Back to automatic', 'liberonda-forms' ) }><Icon name="reset" size={ 14 } /></button>
			{ warning && <p className="lbf-a-token__warning"><Icon name="warning" size={ 14 } />{ warning }</p> }
		</div>
	);
}
