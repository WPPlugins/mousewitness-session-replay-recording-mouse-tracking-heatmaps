/**
 * The screen's calls to its own REST routes (includes/Admin/Rest.php). Every
 * route checks manage_options and the REST nonce; api-fetch sends the nonce
 * through the middleware WordPress sets up in wp-admin.
 */
import apiFetch from '@wordpress/api-fetch';

const path = ( route ) => `/mousewitness/v1/${ route }`;
const post = ( route, data ) =>
	apiFetch( { path: path( route ), method: 'POST', data: data || {} } );

export const getStatus = () => apiFetch( { path: path( 'status' ) } );
export const getOddSessions = ( limit = 20 ) =>
	apiFetch( { path: path( `odd-sessions?limit=${ limit }` ) } );
export const startConnect = () => post( 'connect' );
export const disconnect = () => post( 'disconnect' );
export const saveManual = ( key ) => post( 'manual', { key } );
export const selfCheck = () => post( 'self-check' );
export const saveSettings = ( settings ) => post( 'settings', settings );

/**
 * The message a failed call carries, or the fallback.
 *
 * @param {*}      error    What api-fetch threw.
 * @param {string} fallback Words for anything else.
 * @return {string} One sentence.
 */
export const errorMessage = ( error, fallback ) =>
	( error && typeof error.message === 'string' && error.message ) || fallback;
