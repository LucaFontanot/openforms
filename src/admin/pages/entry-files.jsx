// The files of an answer: a picture to look at, and a link to download. The links work for an hour.
import { h, __, sprintf } from '../wp';
import { Icon } from '../ui';

const size = ( n ) => {
	const large = n >= 1048576;
	return ( n / ( large ? 1048576 : 1024 ) ).toLocaleString( undefined, { maximumFractionDigits: 1 } ) + ' ' + ( large ? __( 'MB', 'liberonda-forms' ) : __( 'KB', 'liberonda-forms' ) );
};

// PDF, DOCX: what a file without a picture is recognised by.
const kind = ( name ) => ( /\.([a-z0-9]{2,4})$/i.exec( name || '' ) || [ '', '' ] )[ 1 ].toUpperCase();

export const EntryFiles = ( { files, signature } ) => (
	<ul className={ 'lbf-a-files' + ( signature ? ' lbf-a-files--sign' : '' ) }>
		{ files.map( ( file, i ) => (
			<li key={ i }>
				{ file.image ? <a className="lbf-a-files__face" href={ file.image } target="_blank" rel="noreferrer"><img src={ file.image } alt={ signature ? __( 'Signature', 'liberonda-forms' ) : sprintf( __( 'Picture: %s', 'liberonda-forms' ), file.name ) } loading="lazy" /></a> : <span className="lbf-a-files__face" aria-hidden="true">{ kind( file.name ) || <Icon name="forms" /> }</span> }
				<span className="lbf-a-files__name">
					{ file.url ? <a href={ file.url }>{ file.name }</a> : <span>{ file.name }</span> }
					<small>{ file.url ? size( file.size ) : __( 'This file is no longer there.', 'liberonda-forms' ) }</small>
				</span>
			</li>
		) ) }
	</ul>
);
