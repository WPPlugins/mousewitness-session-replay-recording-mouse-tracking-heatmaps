<?php
/**
 * The error codes MouseWitness's WordPress API answers with.
 *
 * @package MouseWitness
 */

namespace MouseWitness\Api;

defined( 'ABSPATH' ) || exit;

/**
 * The contract's table (section 3). Only TOKEN_REVOKED stops the recorder at
 * once; TOKEN_INVALID must be seen again at least six hours later (one bad
 * deploy must not switch off every site); a payload with reason `site_deleted`
 * stops it too. Everything else changes nothing.
 */
final class Errors {
	const TOKEN_REVOKED   = 'SITE_TOKEN_REVOKED';
	const TOKEN_INVALID   = 'SITE_TOKEN_INVALID';
	const SITE_DELETED    = 'SITE_DELETED';
	const RATE_LIMITED    = 'RATE_LIMITED';
	const GRANT_INVALID   = 'SITE_GRANT_INVALID';
	const REQUEST_INVALID = 'SITE_REQUEST_INVALID';
	const SERVER_ERROR    = 'SERVER_ERROR';
}
