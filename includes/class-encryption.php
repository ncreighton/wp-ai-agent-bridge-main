<?php
/**
 * Symmetric encryption for credentials at rest.
 *
 * API keys are never stored in plaintext in wp_options. They are encrypted
 * with AES-256-CBC using a key derived from the site's salts, or from the
 * `WPAIAB_ENCRYPTION_KEY` constant when one is defined in wp-config.php.
 *
 * Defining the constant is strongly recommended: rotating WordPress salts
 * otherwise invalidates every stored key.
 *
 * @package WPAIAB
 */

namespace WPAIAB;

defined( 'ABSPATH' ) || exit;

/**
 * Encrypt and decrypt secrets.
 */
class Encryption {

	/**
	 * Cipher used for all values.
	 */
	const CIPHER = 'aes-256-cbc';

	/**
	 * Marker prefixed to ciphertext so we can tell encrypted values from
	 * legacy plaintext ones.
	 */
	const PREFIX = 'wpaiab:v1:';

	/**
	 * Whether the environment can encrypt at all.
	 *
	 * @return bool
	 */
	public static function is_available() {
		return function_exists( 'openssl_encrypt' ) && in_array( self::CIPHER, openssl_get_cipher_methods(), true );
	}

	/**
	 * Encrypt a value.
	 *
	 * @param string $value Plaintext.
	 * @return string Ciphertext, or the original value when OpenSSL is absent.
	 */
	public static function encrypt( $value ) {
		if ( '' === $value || null === $value ) {
			return '';
		}

		if ( ! self::is_available() ) {
			return (string) $value;
		}

		$iv         = openssl_random_pseudo_bytes( openssl_cipher_iv_length( self::CIPHER ) );
		$ciphertext = openssl_encrypt( (string) $value, self::CIPHER, self::key(), OPENSSL_RAW_DATA, $iv );

		if ( false === $ciphertext ) {
			return '';
		}

		// Authenticate the payload so tampering is detectable.
		$mac = hash_hmac( 'sha256', $iv . $ciphertext, self::key(), true );

		return self::PREFIX . base64_encode( $iv . $mac . $ciphertext ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Decrypt a value.
	 *
	 * @param string $value Ciphertext produced by encrypt().
	 * @return string Plaintext, or an empty string when the value cannot be trusted.
	 */
	public static function decrypt( $value ) {
		if ( empty( $value ) ) {
			return '';
		}

		// Values stored before encryption was available pass straight through.
		if ( 0 !== strpos( $value, self::PREFIX ) ) {
			return (string) $value;
		}

		if ( ! self::is_available() ) {
			return '';
		}

		$raw = base64_decode( substr( $value, strlen( self::PREFIX ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode

		if ( false === $raw ) {
			return '';
		}

		$iv_length = openssl_cipher_iv_length( self::CIPHER );

		if ( strlen( $raw ) <= $iv_length + 32 ) {
			return '';
		}

		$iv         = substr( $raw, 0, $iv_length );
		$mac        = substr( $raw, $iv_length, 32 );
		$ciphertext = substr( $raw, $iv_length + 32 );

		$expected = hash_hmac( 'sha256', $iv . $ciphertext, self::key(), true );

		if ( ! hash_equals( $expected, $mac ) ) {
			return '';
		}

		$plaintext = openssl_decrypt( $ciphertext, self::CIPHER, self::key(), OPENSSL_RAW_DATA, $iv );

		return false === $plaintext ? '' : $plaintext;
	}

	/**
	 * Mask a secret for display, e.g. `sk-a…7f2c`.
	 *
	 * @param string $value Plaintext secret.
	 * @return string
	 */
	public static function mask( $value ) {
		$value = (string) $value;

		if ( strlen( $value ) < 12 ) {
			return '' === $value ? '' : str_repeat( '•', strlen( $value ) );
		}

		return substr( $value, 0, 4 ) . str_repeat( '•', 8 ) . substr( $value, -4 );
	}

	/**
	 * Derive the 256-bit encryption key.
	 *
	 * @return string Raw 32-byte key.
	 */
	private static function key() {
		if ( defined( 'WPAIAB_ENCRYPTION_KEY' ) && WPAIAB_ENCRYPTION_KEY ) {
			$material = WPAIAB_ENCRYPTION_KEY;
		} else {
			$material = wp_salt( 'secure_auth' );
		}

		return hash( 'sha256', 'wpaiab|' . $material, true );
	}
}
