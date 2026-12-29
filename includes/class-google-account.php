<?php
/**
 * Google service account.
 *
 * @package LeadTray
 */

namespace LeadTray;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps the account's key and sends signed requests to Google Sheets.
 */
final class Google_Account {

	const OPTION = 'leadtray_google';
	const TOKEN  = 'leadtray_google_token';
	const CIPHER = 'aes-256-gcm';

	/**
	 * Email address of the connected account.
	 *
	 * @return string Empty when no account is connected.
	 */
	public static function email() {
		$saved = get_option( self::OPTION );
		return is_array( $saved ) && ! empty( $saved['key'] ) ? (string) ( $saved['email'] ?? '' ) : '';
	}

	/**
	 * Turns a pasted key file into what is stored. Anything unusable keeps the
	 * account that is already connected.
	 *
	 * @param mixed $input Contents of the key file, or an already stored value.
	 * @return array
	 */
	public static function sanitize( $input ) {
		// WordPress runs this a second time when it saves the option first.
		if ( is_array( $input ) && isset( $input['email'], $input['key'] ) && is_string( $input['email'] ) && is_string( $input['key'] ) ) {
			return array(
				'email' => sanitize_email( $input['email'] ),
				'key'   => $input['key'],
			);
		}

		$saved = get_option( self::OPTION );
		$saved = is_array( $saved ) ? $saved : array();
		if ( ! is_string( $input ) || '' === trim( $input ) ) {
			return $saved;
		}

		$file  = json_decode( trim( $input ), true );
		$email = is_array( $file ) && is_string( $file['client_email'] ?? null ) ? sanitize_email( $file['client_email'] ) : '';
		$key   = is_array( $file ) && is_string( $file['private_key'] ?? null ) ? $file['private_key'] : '';
		$error = '';
		if ( ! function_exists( 'openssl_sign' ) ) {
			$error = __( 'This server lacks the PHP OpenSSL extension that Google needs. Ask your hosting company to turn it on.', 'leadtray' );
		} elseif ( ! is_email( $email ) || 'service_account' !== ( $file['type'] ?? '' ) || ! openssl_pkey_get_private( $key ) ) {
			$error = __( 'That is not a Google service account key file, so it was not saved. Use the JSON file you downloaded from Google.', 'leadtray' );
		}
		if ( $error ) {
			if ( function_exists( 'add_settings_error' ) ) {
				add_settings_error( self::OPTION, 'google_key', $error );
			}
			return $saved;
		}

		delete_transient( self::TOKEN );
		return array(
			'email' => $email,
			'key' => self::encrypt( $key ),
		);
	}

	/**
	 * Forgets the account.
	 *
	 * @return void
	 */
	public static function disconnect() {
		delete_option( self::OPTION );
		delete_transient( self::TOKEN );
	}

	/**
	 * Sends a request to the Google Sheets API.
	 *
	 * @param string     $method HTTP method.
	 * @param string     $path   Path after /v4/spreadsheets/.
	 * @param array|null $body   Data to send.
	 * @param bool       $again  Whether to try once more with a new token.
	 * @return array|\WP_Error Google's answer.
	 */
	public static function request( $method, $path, $body = null, $again = true ) {
		$token = self::token();
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		$args = array(
			'method'      => $method,
			'timeout'     => 20,
			'redirection' => 0,
			'headers'     => array( 'Authorization' => 'Bearer ' . $token ),
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json; charset=utf-8';
			$args['body']                    = wp_json_encode( $body, JSON_UNESCAPED_UNICODE );
		}
		$response = wp_remote_request( 'https://sheets.googleapis.com/v4/spreadsheets/' . $path, $args );
		if ( is_wp_error( $response ) ) {
			return new \WP_Error( 'unreachable' );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 === $code && is_array( $data ) ) {
			return $data;
		}
		if ( 401 === $code ) {
			delete_transient( self::TOKEN );
			return $again ? self::request( $method, $path, $body, false ) : new \WP_Error( 'key' );
		}
		if ( 403 === $code ) {
			$reason = wp_json_encode( $data['error']['details'] ?? array() );
			return new \WP_Error( false !== strpos( (string) $reason, 'SERVICE_DISABLED' ) ? 'api_off' : 'no_access' );
		}
		if ( 404 === $code ) {
			return new \WP_Error( 'not_found' );
		}
		return new \WP_Error( 400 === $code ? 'refused' : 'busy' );
	}

	/**
	 * What an error code means and what to do about it.
	 *
	 * @param string $code Error code.
	 * @return string
	 */
	public static function message( $code ) {
		$messages = array(
			'not_connected'  => __( 'Add the key file and the link to your Google Sheet, then save.', 'leadtray' ),
			'unreachable'    => __( 'This website could not reach Google. Try again in a few minutes.', 'leadtray' ),
			'key'            => __( 'Google did not accept the key. Add a new key file.', 'leadtray' ),
			'key_unreadable' => __( 'The saved key can no longer be read, because this website\'s security keys changed. Add the key file again.', 'leadtray' ),
			'api_off'        => __( 'The Google Sheets API is off. Turn it on in your Google Cloud project, wait a minute and try again.', 'leadtray' ),
			/* translators: %s: email address. */
			'no_access'      => sprintf( __( 'Google did not allow this. Share the sheet with %s as Editor.', 'leadtray' ), self::email() ),
			'not_found'      => __( 'Google cannot find this sheet. Check the link.', 'leadtray' ),
			'refused'        => __( 'Google could not write to this file. Use a real Google Sheet, not an uploaded Excel file.', 'leadtray' ),
			'busy'           => __( 'Google is not answering properly right now. Try again in a few minutes.', 'leadtray' ),
		);
		return $messages[ $code ] ?? $messages['busy'];
	}

	/**
	 * An access token, which Google hands out for an hour.
	 *
	 * @return string|\WP_Error
	 */
	private static function token() {
		$token = get_transient( self::TOKEN );
		if ( is_string( $token ) && '' !== $token ) {
			return $token;
		}
		$saved = get_option( self::OPTION );
		if ( '' === self::email() ) {
			return new \WP_Error( 'not_connected' );
		}
		$key = self::decrypt( $saved['key'] );
		if ( '' === $key ) {
			return new \WP_Error( 'key_unreadable' );
		}

		$claims = array(
			'iss'   => $saved['email'],
			'scope' => 'https://www.googleapis.com/auth/spreadsheets',
			'aud'   => 'https://oauth2.googleapis.com/token',
			'iat'   => time(),
			'exp'   => time() + HOUR_IN_SECONDS,
		);
		$header = array(
			'alg' => 'RS256',
			'typ' => 'JWT',
		);
		$signed = self::base64url( wp_json_encode( $header ) ) . '.' . self::base64url( wp_json_encode( $claims ) );
		if ( ! openssl_sign( $signed, $signature, $key, OPENSSL_ALGO_SHA256 ) ) {
			return new \WP_Error( 'key' );
		}
		$response = wp_remote_post(
			$claims['aud'],
			array(
				'timeout'     => 20,
				'redirection' => 0,
				'body'        => array(
					'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
					'assertion'  => $signed . '.' . self::base64url( $signature ),
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return new \WP_Error( 'unreachable' );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $code || empty( $data['access_token'] ) || ! is_string( $data['access_token'] ) ) {
			return new \WP_Error( $code >= 400 && $code < 429 ? 'key' : 'busy' );
		}
		set_transient( self::TOKEN, $data['access_token'], max( 60, (int) ( $data['expires_in'] ?? 3600 ) - 300 ) );
		return $data['access_token'];
	}

	/**
	 * Base64 as used in web addresses and tokens.
	 *
	 * @param string $data Data.
	 * @return string
	 */
	private static function base64url( $data ) {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Part of the token format.
	}

	/**
	 * Encrypts the key, so a copy of the database alone does not give access.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function encrypt( $text ) {
		$iv     = random_bytes( 12 );
		$tag    = '';
		$cipher = openssl_encrypt( $text, self::CIPHER, self::secret(), OPENSSL_RAW_DATA, $iv, $tag );
		return base64_encode( $iv . $tag . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary data in a text column.
	}

	/**
	 * Decrypts the key.
	 *
	 * @param string $stored Stored text.
	 * @return string Empty when it cannot be read.
	 */
	private static function decrypt( $stored ) {
		$data = base64_decode( $stored, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- See encrypt().
		if ( ! function_exists( 'openssl_decrypt' ) || ! is_string( $data ) || strlen( $data ) < 29 ) {
			return '';
		}
		return (string) openssl_decrypt( substr( $data, 28 ), self::CIPHER, self::secret(), OPENSSL_RAW_DATA, substr( $data, 0, 12 ), substr( $data, 12, 16 ) );
	}

	/**
	 * Encryption key made from the secrets in wp-config.php.
	 *
	 * @return string
	 */
	private static function secret() {
		return hash( 'sha256', 'leadtray|' . wp_salt( 'auth' ), true );
	}
}
