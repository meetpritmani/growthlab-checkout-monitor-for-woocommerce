<?php
/**
 * Message redaction, normalisation and fingerprinting.
 *
 * @package GrowthLab_Checkout_Monitor_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Turns raw error text into a safe, storable message and a grouping hash.
 *
 * @since 1.0.0
 */
final class GLCMWC_Fingerprint {

	/**
	 * Longest message stored, in characters.
	 */
	const MAX_MESSAGE = 1000;

	/**
	 * Clean a raw message: strip markup, collapse whitespace, mask personal data, cap length.
	 *
	 * @param string $raw Raw message, possibly HTML.
	 * @return string
	 */
	public static function clean( $raw ) {
		$text = html_entity_decode( wp_strip_all_tags( (string) $raw ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = self::redact( $text );
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );

		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $text, 0, self::MAX_MESSAGE );
		}

		return substr( $text, 0, self::MAX_MESSAGE );
	}

	/**
	 * Mask card numbers, emails and phone numbers.
	 *
	 * @param string $text Plain text.
	 * @return string
	 */
	public static function redact( $text ) {
		$text = (string) $text;

		// Emails.
		$text = (string) preg_replace( '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[redacted-email]', $text );

		// Card-like runs: 13 to 19 digits, optionally split by spaces or dashes.
		$text = (string) preg_replace( '/(?<![\d])(?:\d[ \-]?){12,18}\d(?![\d])/', '[redacted-card]', $text );

		// Phone-like runs: 9 to 15 digits with common separators.
		$text = (string) preg_replace_callback(
			'/(?<![\w])\+?\(?\d[\d\s().\-]{7,}\d(?![\w])/',
			static function ( $m ) {
				$digits = preg_replace( '/\D/', '', $m[0] );
				$count  = strlen( (string) $digits );

				return ( $count >= 9 && $count <= 15 ) ? '[redacted-phone]' : $m[0];
			},
			$text
		);

		return $text;
	}

	/**
	 * Normalise a cleaned message so variants of one error group together.
	 *
	 * @param string $message Cleaned message.
	 * @return string
	 */
	public static function normalize( $message ) {
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $message ) : strtolower( (string) $message );
		$text = (string) preg_replace( '/\d+([.,]\d+)*/', '#', $text );
		$text = (string) preg_replace( '/\s+/u', ' ', $text );

		return trim( $text );
	}

	/**
	 * Grouping hash for an error.
	 *
	 * The code is kept on each event but left out of the hash, so the same message from the
	 * classic and block checkout (which report different codes) groups as one issue.
	 *
	 * @param string $source  Event source.
	 * @param string $code    Error code (not hashed).
	 * @param string $message Cleaned message.
	 * @return string 32-character hash.
	 */
	public static function hash( $source, $code, $message ) {
		unset( $code );

		return md5( $source . '|' . self::normalize( $message ) );
	}
}
