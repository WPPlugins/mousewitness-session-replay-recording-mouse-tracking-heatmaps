<?php
/**
 * PSR-4 autoloading for the MouseWitness\ namespace, without Composer at runtime.
 *
 * @package MouseWitness
 */

namespace MouseWitness;

defined( 'ABSPATH' ) || exit;

/**
 * Maps `MouseWitness\Foo\Bar` to `includes/Foo/Bar.php`.
 */
final class Autoloader {

	/** Registers the autoloader. */
	public static function register(): void {
		spl_autoload_register( array( self::class, 'load' ) );
	}

	/**
	 * Loads one class of this plugin. Anything outside the namespace is ignored.
	 *
	 * @param string $class_name Fully qualified class name.
	 */
	public static function load( string $class_name ): void {
		$prefix = __NAMESPACE__ . '\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}
		$relative = substr( $class_name, strlen( $prefix ) );
		// Letters, digits and namespace separators only: never a path from input.
		if ( ! preg_match( '/^[A-Za-z0-9\\\\]+$/', $relative ) ) {
			return;
		}
		$file = __DIR__ . '/' . str_replace( '\\', '/', $relative ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}
