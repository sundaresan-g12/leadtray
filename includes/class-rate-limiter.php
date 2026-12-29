<?php
/**
 * Rate limiting.
 *
 * @package LeadTray
 */

namespace LeadTray;

defined( 'ABSPATH' ) || exit;

/**
 * Counts attempts per visitor. Visitors are stored as keyed hashes only.
 */
final class Rate_Limiter {

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'leadtray_rate_limits';
	}

	/**
	 * Counts one attempt.
	 *
	 * @return bool Whether the visitor is still within the limit.
	 */
	public static function allow() {
		global $wpdb;
		$now     = time();
		$expires = $now + Settings::get( 'rate_minutes' ) * MINUTE_IN_SECONDS;
		$bucket  = hash_hmac( 'sha256', self::client_ip(), wp_salt( 'nonce' ) );

		// One atomic statement. LAST_INSERT_ID() hands this request its own count,
		// so requests that arrive together are neither missed nor counted twice.
		$counted = $wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (bucket, hits, expires_at) VALUES (%s, LAST_INSERT_ID(1), %d)
				ON DUPLICATE KEY UPDATE hits = LAST_INSERT_ID(IF(expires_at <= %d, 1, hits + 1)), expires_at = IF(expires_at <= %d, %d, expires_at)',
				self::table(),
				$bucket,
				$expires,
				$now,
				$now,
				$expires
			)
		);
		// If counting fails, a real lead matters more than the limit.
		$hits = false === $counted ? 0 : (int) $wpdb->insert_id;

		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE expires_at <= %d LIMIT 100', self::table(), $now ) );

		return $hits <= Settings::get( 'rate_max' );
	}

	/**
	 * The visitor's IP address. Forwarded headers are not trusted, because a
	 * visitor can fake them. A site behind a proxy that hides the address can
	 * supply it with the "leadtray_client_ip" filter.
	 *
	 * @return string
	 */
	private static function client_ip() {
		$ip     = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip     = (string) apply_filters( 'leadtray_client_ip', $ip );
		$packed = filter_var( $ip, FILTER_VALIDATE_IP ) ? inet_pton( $ip ) : false;
		if ( false === $packed ) {
			return 'unknown';
		}
		if ( 4 === strlen( $packed ) ) {
			return $ip;
		}
		// An IPv4 address written as IPv6 (::ffff:192.0.2.1).
		if ( 0 === strpos( $packed, str_repeat( "\0", 10 ) . "\xff\xff" ) ) {
			return inet_ntop( substr( $packed, 12 ) );
		}
		// One IPv6 visitor usually holds a whole /64 block of addresses.
		return bin2hex( substr( $packed, 0, 8 ) );
	}
}
