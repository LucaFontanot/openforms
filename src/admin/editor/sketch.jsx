// A drawing of a kind of field, only to recognise it at a glance.
import { h } from '../wp';
import { Icon, cx } from '../ui';

export function Sketch( { type } ) {
	const t = type.type;
	const box = ( extra ) => <i className={ cx( 'lbf-a-sketch', extra ) } />;
	if ( t === 'select' || t === 'multiselect' || t === 'country' || t === 'state' ) {
		return <i className="lbf-a-sketch lbf-a-sketch--menu"><b /><Icon name="chevron" size={ 14 } /></i>;
	}
	if ( type.has_options || t === 'yesno' ) {
		return <i className={ cx( 'lbf-a-sketch--list', t.startsWith( 'check' ) && 'is-square' ) }>{ [ 70, 50, 62 ].slice( 0, t === 'yesno' ? 2 : 3 ).map( ( w, i ) => <b key={ w } className={ cx( i === 0 && 'is-on' ) } style={ { '--w': w + '%' } } /> ) }</i>;
	}
	if ( type.group === 'consent' ) {
		return <i className="lbf-a-sketch--list is-square"><b className="is-on" style={ { '--w': '80%' } } /></i>;
	}
	if ( t === 'page' ) {
		return <i className="lbf-a-sketch--page"><b /><b /></i>;
	}
	if ( t === 'section' || t === 'html' ) {
		return <i className="lbf-a-sketch--words"><b /><b /><b /></i>;
	}
	if ( t === 'textarea' || t === 'richtext' ) {
		return box( 'lbf-a-sketch--tall' );
	}
	if ( Object.keys( type.parts || {} ).length > 1 ) {
		return <i className="lbf-a-sketch--two">{ box() }{ box() }</i>;
	}
	return box();
}
