// The keys of the editor, on one sheet.
import { h, __ } from '../wp';
import { Modal } from '../ui';

export function Shortcuts( { onClose } ) {
	const mod = /Mac|iP(ad|hone)/.test( window.navigator.platform ) ? '⌘' : 'Ctrl';
	const keys = [
		[ [ mod, 'S' ], __( 'Save', 'openforms' ) ],
		[ [ mod, 'Z' ], __( 'Undo (outside a text box)', 'openforms' ) ],
		[ [ mod, 'Shift', 'Z' ], __( 'Redo', 'openforms' ) ],
		[ [ 'Alt', '↑ ↓' ], __( 'Move the selected field', 'openforms' ) ],
		[ [ 'Esc' ], __( 'Close a dialog', 'openforms' ) ],
	];
	return (
		<Modal title={ __( 'Keyboard shortcuts', 'openforms' ) } size="small" onClose={ onClose }>
			<dl className="of-keys">
				{ keys.map( ( [ combo, what ] ) => (
					<div key={ what }>
						<dt dir="ltr">{ combo.map( ( k ) => <kbd key={ k }>{ k }</kbd> ) }</dt>
						<dd>{ what }</dd>
					</div>
				) ) }
			</dl>
		</Modal>
	);
}
