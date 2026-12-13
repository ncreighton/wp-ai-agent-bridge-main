<?php
/**
 * Maps `WPAIAB\Sub\Namespace\Class_Name` onto
 * `includes/sub/namespace/class-class-name.php`.
 *
 * @package WPAIAB
 */

namespace WPAIAB;

defined( 'ABSPATH' ) || exit;

/**
 * WordPress-convention PSR-4 style autoloader.
 */
class Autoloader {

	/**
	 * Register the autoloader with SPL.
	 *
	 * @return void
	 */
	public static function register() {
		spl_autoload_register( array( __CLASS__, 'load' ) );
	}

	/**
	 * Resolve and require a class file.
	 *
	 * @param string $class_name Fully qualified class name.
	 * @return void
	 */
	public static function load( $class_name ) {
		if ( 0 !== strpos( $class_name, __NAMESPACE__ . '\\' ) ) {
			return;
		}

		$relative = substr( $class_name, strlen( __NAMESPACE__ . '\\' ) );
		$parts    = explode( '\\', $relative );
		$short    = array_pop( $parts );

		$directory = '';
		foreach ( $parts as $part ) {
			$directory .= strtolower( str_replace( '_', '-', $part ) ) . '/';
		}

		$filename = strtolower( str_replace( '_', '-', $short ) );

		// Interfaces use an `interface-` prefix, everything else `class-`.
		$candidates = array(
			WPAIAB_DIR . 'includes/' . $directory . 'class-' . $filename . '.php',
			WPAIAB_DIR . 'includes/' . $directory . 'interface-' . $filename . '.php',
			WPAIAB_DIR . 'includes/' . $directory . 'abstract-' . $filename . '.php',
		);

		foreach ( $candidates as $candidate ) {
			if ( file_exists( $candidate ) ) {
				require_once $candidate;
				return;
			}
		}
	}
}
