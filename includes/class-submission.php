<?php
/**
 * Receives submitted forms.
 *
 * @package LeadTray
 */

namespace LeadTray;

defined( 'ABSPATH' ) || exit;

/**
 * Checks a submission, saves the lead and sends the notification.
 */
final class Submission {

	const ACTION = 'leadtray_submit';

	/** Name of the hidden field that people never see but simple bots fill in. */
	const TRAP = 'leadtray_confirm';

	/** Seconds a person needs at least to fill in a form. */
	const MIN_SECONDS = 3;

	/**
	 * Hooks. With JavaScript a form posts to admin-ajax.php, without it to
	 * admin-post.php; both run the same checks.
	 *
	 * @return void
	 */
	public static function register() {
		foreach ( array( '', 'nopriv_' ) as $prefix ) {
			add_action( 'wp_ajax_' . $prefix . self::ACTION, array( self::class, 'handle_ajax' ) );
			add_action( 'admin_post_' . $prefix . self::ACTION, array( self::class, 'handle_post' ) );
			add_action( 'wp_ajax_' . $prefix . 'leadtray_token', array( self::class, 'handle_token' ) );
		}
	}

	/**
	 * What a visitor reads for each outcome.
	 *
	 * @param string $code Outcome.
	 * @return string
	 */
	public static function message( $code ) {
		$messages = array(
			'invalid'  => __( 'Please check the marked fields and try again.', 'leadtray' ),
			'expired'  => __( 'This page was open for too long. Please send the form again.', 'leadtray' ),
			'too_fast' => __( 'That was very quick. Please wait a few seconds and send the form again.', 'leadtray' ),
			'spam'     => __( 'Your message could not be sent. Please reload the page and try again.', 'leadtray' ),
			'limited'  => __( 'Too many attempts. Please try again in a few minutes.', 'leadtray' ),
			'failed'   => __( 'Something went wrong and your message was not saved. Please try again.', 'leadtray' ),
		);
		return $messages[ $code ] ?? $messages['failed'];
	}

	/**
	 * Values a form needs to be accepted.
	 *
	 * @param int $form_id Form ID.
	 * @return array Hidden input name => value.
	 */
	public static function credentials( $form_id ) {
		$time = time();
		return array(
			'leadtray_nonce' => wp_create_nonce( self::ACTION . '_' . $form_id ),
			'leadtray_time'  => $time . '.' . self::sign( $form_id, $time ),
		);
	}

	/**
	 * Hands out fresh credentials, for pages served from a cache.
	 *
	 * @return void
	 */
	public static function handle_token() {
		nocache_headers();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- This request asks for the nonce and changes nothing.
		$form = Forms::find( absint( $_POST['leadtray_form'] ?? 0 ) );
		if ( ! $form ) {
			wp_send_json_error( null, 404 );
		}
		wp_send_json_success(
			array(
				'fields' => self::credentials( $form['id'] ),
				'wait'   => self::MIN_SECONDS + 1,
			)
		);
	}

	/**
	 * Answers a submission sent by JavaScript.
	 *
	 * @return void
	 */
	public static function handle_ajax() {
		nocache_headers();
		$result = self::process();
		if ( is_wp_error( $result ) ) {
			$code     = $result->get_error_code();
			$statuses = array(
				'invalid' => 422,
				'limited' => 429,
				'failed'  => 500,
			);
			wp_send_json_error(
				array(
					'code'    => $code,
					'message' => self::message( $code ),
					'errors'  => (object) $result->get_error_data(),
				),
				$statuses[ $code ] ?? 403
			);
		}
		wp_send_json_success(
			array(
				'message'  => $result['settings']['success_message'],
				'redirect' => $result['redirect'],
			)
		);
	}

	/**
	 * Answers a submission sent without JavaScript: back to the page.
	 *
	 * @return void
	 */
	public static function handle_post() {
		nocache_headers();
		$result = self::process();
		if ( ! is_wp_error( $result ) && '' !== $result['redirect'] ) {
			// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- An administrator set this address.
			wp_redirect( $result['redirect'], 303 );
			exit;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in process().
		$form = Forms::find( absint( $_POST['leadtray_form'] ?? 0 ) );
		$back = wp_validate_redirect( (string) wp_get_raw_referer(), home_url( '/' ) );
		$back = add_query_arg(
			array(
				'leadtray_form'   => $form ? $form['id'] : 0,
				'leadtray_status' => is_wp_error( $result ) ? $result->get_error_code() : 'sent',
			),
			$back
		);
		wp_safe_redirect( $back . ( $form ? '#' . Renderer::html_id( $form ) : '' ), 303 );
		exit;
	}

	/**
	 * Runs every check, then saves.
	 *
	 * @return array|\WP_Error The form with its "redirect" address, or the reason the lead was not saved.
	 */
	private static function process() {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			return new \WP_Error( 'failed', '', array() );
		}

		$form = Forms::find( absint( $_POST['leadtray_form'] ?? 0 ) );
		if ( ! $form ) {
			return new \WP_Error( 'failed', '', array() );
		}

		$nonce = isset( $_POST['leadtray_nonce'] ) && is_string( $_POST['leadtray_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['leadtray_nonce'] ) ) : '';
		$time  = isset( $_POST['leadtray_time'] ) && is_string( $_POST['leadtray_time'] ) ? sanitize_text_field( wp_unslash( $_POST['leadtray_time'] ) ) : '';
		$sent  = self::signed_time( $form['id'], $time );
		if ( ! wp_verify_nonce( $nonce, self::ACTION . '_' . $form['id'] ) || ! $sent ) {
			return new \WP_Error( 'expired', '', array() );
		}

		if ( ! Rate_Limiter::allow() ) {
			return new \WP_Error( 'limited', '', array() );
		}

		// An error, not a fake "thank you": if a browser's autofill ever fills
		// the trap, a real person must know the message was not sent.
		if ( ! isset( $_POST[ self::TRAP ] ) || '' !== $_POST[ self::TRAP ] ) {
			return new \WP_Error( 'spam', '', array() );
		}
		if ( time() - $sent < self::MIN_SECONDS ) {
			return new \WP_Error( 'too_fast', '', array() );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each answer is checked by its field type below.
		$raw     = isset( $_POST['lt'] ) && is_array( $_POST['lt'] ) ? wp_unslash( $_POST['lt'] ) : array();
		$answers = array();
		$errors  = array();
		foreach ( Forms::fields( $form ) as $field ) {
			$value = Fields::clean( $field, $raw[ $field['key'] ] ?? null );
			if ( is_wp_error( $value ) ) {
				$errors[ $field['key'] ] = $value->get_error_message();
				continue;
			}
			$answers[] = array(
				'key'     => $field['key'],
				'label'   => $field['label'],
				'type'    => $field['type'],
				'value'   => $value,
				'display' => Fields::display_value( $field, $value ),
			);
		}
		if ( $errors ) {
			return new \WP_Error( 'invalid', '', $errors );
		}

		$lead_id = Leads::insert( $form, $answers, self::page_url() );
		if ( ! $lead_id ) {
			return new \WP_Error( 'failed', '', array() );
		}

		// Saved first, emailed second: a mail problem never loses a lead.
		Leads::set_email_status( $lead_id, Mailer::notify( Leads::find( $lead_id ) ) );

		/**
		 * Fires after a lead is saved, for example to copy it elsewhere.
		 *
		 * @param int   $lead_id Lead ID.
		 * @param array $form    Form.
		 */
		do_action( 'leadtray_lead_saved', $lead_id, $form );

		$form['redirect'] = Forms::redirect_url( $form, $answers );
		return $form;
	}

	/**
	 * The page the form was sent from, if it belongs to this site.
	 *
	 * @return string
	 */
	private static function page_url() {
		$url = esc_url_raw( (string) wp_get_raw_referer(), array( 'http', 'https' ) );
		$url = wp_validate_redirect( $url, '' );
		return mb_strlen( $url ) <= 500 ? $url : (string) strtok( mb_substr( $url, 0, 500 ), '?' );
	}

	/**
	 * Signature that ties a time to a form.
	 *
	 * @param int $form_id Form ID.
	 * @param int $time    Unix time.
	 * @return string
	 */
	private static function sign( $form_id, $time ) {
		return hash_hmac( 'sha256', $form_id . '|' . $time, wp_salt( 'nonce' ) );
	}

	/**
	 * Reads a signed time.
	 *
	 * @param int    $form_id Form ID.
	 * @param string $token   Submitted "time.signature".
	 * @return int Unix time, or 0 when it was altered.
	 */
	private static function signed_time( $form_id, $token ) {
		$parts = explode( '.', $token, 2 );
		if ( 2 !== count( $parts ) || ! ctype_digit( $parts[0] ) ) {
			return 0;
		}
		return hash_equals( self::sign( $form_id, (int) $parts[0] ), $parts[1] ) ? (int) $parts[0] : 0;
	}
}
