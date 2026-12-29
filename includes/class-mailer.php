<?php
/**
 * Notification emails.
 *
 * @package LeadTray
 */

namespace LeadTray;

defined( 'ABSPATH' ) || exit;

/**
 * Emails new leads to the address in the settings, and tests that this works.
 */
final class Mailer {

	/**
	 * Sends the notification.
	 *
	 * @param array $lead Lead.
	 * @return string sent, failed or off.
	 */
	public static function notify( array $lead ) {
		$to = Settings::get( 'notify_email' );
		if ( ! is_email( $to ) ) {
			return 'off';
		}

		/* translators: 1: site name, 2: form title. */
		$subject = sprintf( __( '[%1$s] New lead: %2$s', 'leadtray' ), self::site_name(), $lead['form_title'] );

		$lines = array();
		foreach ( $lead['answers'] as $answer ) {
			$lines[] = $answer['label'] . ': ' . ( '' !== $answer['display'] ? $answer['display'] : '-' );
		}
		$lines[] = '';
		if ( '' !== $lead['page_url'] ) {
			/* translators: %s: page address. */
			$lines[] = sprintf( __( 'Sent from: %s', 'leadtray' ), $lead['page_url'] );
		}
		// With "Google Sheet only" the lead soon leaves the website.
		$link = 'sheet' === Sheets::mode() ? Sheets::link() : admin_url( 'admin.php?page=leadtray&lead=' . $lead['id'] );
		/* translators: %s: link to the lead. */
		$lines[] = sprintf( __( 'View this lead: %s', 'leadtray' ), $link );

		$headers = is_email( $lead['email'] ) ? array( 'Reply-To: ' . $lead['email'] ) : array();

		return self::send( $to, $subject, $lines, $headers ) ? 'sent' : 'failed';
	}

	/**
	 * Sends a test email.
	 *
	 * @param string $to Valid email address.
	 * @return bool Whether the website handed it over for delivery.
	 */
	public static function test( $to ) {
		$site = self::site_name();
		return self::send(
			$to,
			/* translators: %s: site name. */
			sprintf( __( '[%s] LeadTray test email', 'leadtray' ), $site ),
			array(
				/* translators: %s: site name. */
				sprintf( __( 'This is a test from %s. New leads can reach you at this address.', 'leadtray' ), $site ),
				'',
				home_url( '/' ),
			)
		);
	}

	/**
	 * Sends an email. A broken mail setup must not show an error, least of all
	 * to a visitor whose lead is already saved.
	 *
	 * @param string   $to      Address.
	 * @param string   $subject Subject.
	 * @param string[] $lines   Lines of text.
	 * @param string[] $headers Headers.
	 * @return bool
	 */
	private static function send( $to, $subject, array $lines, array $headers = array() ) {
		try {
			return (bool) wp_mail( $to, $subject, implode( "\n", $lines ), $headers );
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Name of the website as plain text.
	 *
	 * @return string
	 */
	private static function site_name() {
		return wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );
	}
}
