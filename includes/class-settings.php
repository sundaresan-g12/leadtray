<?php
/**
 * Plugin settings.
 *
 * @package LeadTray
 */

namespace LeadTray;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and sanitises the settings option.
 */
final class Settings {

	const OPTION = 'leadtray_settings';

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'notify_email' => (string) get_option( 'admin_email' ),
			'rate_max'     => 5,
			'rate_minutes' => 10,
			'delete_data'  => false,
		);
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting name.
	 * @return mixed
	 */
	public static function get( $key ) {
		$settings = wp_parse_args( (array) get_option( self::OPTION, array() ), self::defaults() );
		return $settings[ $key ] ?? null;
	}

	/**
	 * Sanitises submitted settings.
	 *
	 * @param mixed $input Raw settings.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$raw   = isset( $input['notify_email'] ) && is_string( $input['notify_email'] ) ? trim( $input['notify_email'] ) : '';
		$email = sanitize_email( $raw );

		if ( '' !== $raw && ( $email !== $raw || ! is_email( $email ) ) ) {
			$email = self::get( 'notify_email' );
			if ( function_exists( 'add_settings_error' ) ) {
				add_settings_error( self::OPTION, 'notify_email', __( 'That email address is not valid, so the previous one was kept.', 'leadtray' ) );
			}
		}

		return array(
			'notify_email' => $email,
			'rate_max'     => min( 1000, max( 1, absint( $input['rate_max'] ?? 5 ) ) ),
			'rate_minutes' => min( 1440, max( 1, absint( $input['rate_minutes'] ?? 10 ) ) ),
			'delete_data'  => ! empty( $input['delete_data'] ),
		);
	}
}
