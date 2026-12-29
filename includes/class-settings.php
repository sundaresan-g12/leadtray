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
			'save_to'      => 'site',
			'sheet_id'     => '',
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

		$save_to  = $input['save_to'] ?? 'site';
		$save_to  = in_array( $save_to, array( 'site', 'both', 'sheet' ), true ) ? $save_to : 'site';
		$link     = isset( $input['sheet_link'] ) && is_string( $input['sheet_link'] ) ? trim( $input['sheet_link'] ) : '';
		$sheet_id = Sheets::id_from_link( $link );
		// WordPress runs this a second time when it saves the option first.
		if ( ! isset( $input['sheet_link'] ) && isset( $input['sheet_id'] ) && is_string( $input['sheet_id'] ) ) {
			$sheet_id = preg_match( '/^[A-Za-z0-9_-]{20,100}$/', $input['sheet_id'] ) ? $input['sheet_id'] : '';
		}
		if ( '' !== $link && '' === $sheet_id ) {
			$sheet_id = self::get( 'sheet_id' );
			if ( function_exists( 'add_settings_error' ) ) {
				add_settings_error( self::OPTION, 'sheet_link', __( 'That is not a link to a Google Sheet, so it was not saved.', 'leadtray' ) );
			}
		}
		if ( 'site' !== $save_to && ( '' === $sheet_id || '' === Google_Account::email() ) ) {
			$save_to = 'site';
			if ( function_exists( 'add_settings_error' ) ) {
				if ( '' === Google_Account::email() ) {
					$next = __( 'Leads are still saved in LeadTray only. To use Google Sheets, choose it again and add your key file.', 'leadtray' );
				} else {
					/* translators: %s: email address. */
					$next = sprintf( __( 'The Google account is saved. Next: share your sheet with %s as Editor, paste its link and choose Google Sheets again. Until then leads are saved in LeadTray only.', 'leadtray' ), Google_Account::email() );
				}
				add_settings_error( self::OPTION, 'save_to', $next, 'warning' );
			}
		}

		return array(
			'notify_email' => $email,
			'rate_max'     => min( 1000, max( 1, absint( $input['rate_max'] ?? 5 ) ) ),
			'rate_minutes' => min( 1440, max( 1, absint( $input['rate_minutes'] ?? 10 ) ) ),
			'delete_data'  => ! empty( $input['delete_data'] ),
			'save_to'      => $save_to,
			'sheet_id'     => $sheet_id,
		);
	}
}
