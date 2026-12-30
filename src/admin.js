/**
 * The MouseWitness admin screen (WordPress → MouseWitness).
 *
 * Rendered into #mousewitness-app by includes/Admin/Admin.php, which hands
 * over the first status in `window.mousewitnessAdmin` so the screen draws
 * without waiting for a request.
 */
import { createRoot } from '@wordpress/element';
import App from './admin/App';
import './admin/admin.scss';

const mount = document.getElementById( 'mousewitness-app' );
if ( mount && window.mousewitnessAdmin ) {
	createRoot( mount ).render( <App boot={ window.mousewitnessAdmin } /> );
}
