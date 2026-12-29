<?php
/**
 * Notification emails.
 *
 * @package LeadTray
 */

namespace LeadTray;

defined( 'ABSPATH' ) || exit;

/**
 * Emails a new lead to the address in the settings.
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

		$site = wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );
		/* translators: 1: site name, 2: form title. */
		$subject = sprintf( __( '[%1$s] New lead: %2$s', 'leadtray' ), $site, $lead['form_title'] );

		$lines = array();
		foreach ( $lead['answers'] as $answer ) {
			$lines[] = $answer['label'] . ': ' . ( '' !== $answer['display'] ? $answer['display'] : '-' );
		}
		$lines[] = '';
		if ( '' !== $lead['page_url'] ) {
			/* translators: %s: page address. */
			$lines[] = sprintf( __( 'Sent from: %s', 'leadtray' ), $lead['page_url'] );
		}
		/* translators: %s: link to the lead in wp-admin. */
		$lines[] = sprintf( __( 'View this lead: %s', 'leadtray' ), admin_url( 'admin.php?page=leadtray&lead=' . $lead['id'] ) );

		$headers = is_email( $lead['email'] ) ? array( 'Reply-To: ' . $lead['email'] ) : array();

		// The lead is already saved: a broken mail setup must not show the
		// visitor an error.
		try {
			return wp_mail( $to, $subject, implode( "\n", $lines ), $headers ) ? 'sent' : 'failed';
		} catch ( \Throwable $e ) {
			return 'failed';
		}
	}
}
