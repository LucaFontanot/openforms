// The keys of the editor, on one sheet.
import { h, __ } from '../wp';
import { Modal } from '../ui';

export function Shortcuts( { onClose } ) {
	const mod = /Mac|iP(ad|hone)/.test( window.navigator.platform ) ? '⌘' : 'Ctrl';
	const keys = [
		[ [ mod, 'S' ], __( 'Save', 'liberonda-forms' ) ],
		[ [ mod, 'Z' ], __( 'Undo (outside a text box)', 'liberonda-forms' ) ],
		[ [ mod, 'Shift', 'Z' ], __( 'Redo', 'liberonda-forms' ) ],
		[ [ mod, '/' ], __( 'Find a field, a setting or an action', 'liberonda-forms' ) ],
		[ [ '/' ], __( 'Add a field after the selected one', 'liberonda-forms' ) ],
		[ [ 'F2' ], __( 'Rewrite the label of the selected field', 'liberonda-forms' ) ],
		[ [ mod, 'D' ], __( 'Duplicate what is selected', 'liberonda-forms' ) ],
		[ [ 'Del' ], __( 'Remove what is selected', 'liberonda-forms' ) ],
		[ [ 'Shift', __( 'Click', 'liberonda-forms' ) ], __( 'Select more fields', 'liberonda-forms' ) ],
		[ [ 'Alt', '↑ ↓' ], __( 'Move the selected field', 'liberonda-forms' ) ],
		[ [ 'Esc' ], __( 'Close a dialog', 'liberonda-forms' ) ],
	];
	return (
		<Modal title={ __( 'Keyboard shortcuts', 'liberonda-forms' ) } size="small" onClose={ onClose }>
			<dl className="lbf-a-keys">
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
