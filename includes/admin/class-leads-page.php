<?php
/**
 * Leads page.
 *
 * @package LeadTray
 */

namespace LeadTray\Admin;

use LeadTray\Leads;

defined( 'ABSPATH' ) || exit;

/**
 * Lists leads, shows one, deletes.
 */
final class Leads_Page {

	/**
	 * Deletes leads, then returns to the list.
	 *
	 * @return void
	 */
	public static function handle() {
		Admin::require_access();
		require_once __DIR__ . '/class-leads-table.php';

		$ids = array();
		if ( isset( $_GET['action'], $_GET['lead'] ) && 'delete' === $_GET['action'] ) {
			$ids = array( absint( $_GET['lead'] ) );
			check_admin_referer( 'leadtray_delete_lead_' . $ids[0] );
		} elseif ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && in_array( 'delete', array( $_POST['action'] ?? '', $_POST['action2'] ?? '' ), true ) ) {
			check_admin_referer( 'bulk-leads' );
			$ids = isset( $_POST['leads'] ) && is_array( $_POST['leads'] ) ? array_map( 'absint', $_POST['leads'] ) : array();
		} else {
			return;
		}

		$args = array( 'deleted' => Leads::delete( $ids ) );
		if ( ! empty( $_GET['form_id'] ) ) {
			$args['form_id'] = absint( $_GET['form_id'] );
		}
		wp_safe_redirect( Admin::url( 'leadtray', $args ) );
		exit;
	}

	/**
	 * Prints the page.
	 *
	 * @return void
	 */
	public static function render() {
		Admin::require_access();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only chooses what to show.
		if ( isset( $_GET['lead'] ) ) {
			self::render_lead( absint( $_GET['lead'] ) );
			return;
		}

		$table = new Leads_Table();
		$table->prepare_items();

		echo '<div class="wrap"><h1>' . esc_html__( 'Leads', 'leadtray' ) . '</h1>';
		if ( isset( $_GET['deleted'] ) ) {
			$deleted = absint( $_GET['deleted'] );
			/* translators: %s: number of leads. */
			Admin::notice( 'success', sprintf( _n( '%s lead deleted.', '%s leads deleted.', $deleted, 'leadtray' ), number_format_i18n( $deleted ) ) );
		}
		// phpcs:enable
		$table->views();
		echo '<form method="post">';
		$table->display();
		echo '</form></div>';
	}

	/**
	 * Prints one lead.
	 *
	 * @param int $id Lead ID.
	 * @return void
	 */
	private static function render_lead( $id ) {
		$lead = Leads::find( $id );

		echo '<div class="wrap"><h1>' . esc_html__( 'Lead', 'leadtray' ) . '</h1>';
		printf( '<p><a href="%s">&larr; %s</a></p>', esc_url( Admin::url( 'leadtray' ) ), esc_html__( 'All leads', 'leadtray' ) );
		if ( ! $lead ) {
			echo '<p>' . esc_html__( 'This lead does not exist. It may have been deleted.', 'leadtray' ) . '</p></div>';
			return;
		}

		echo '<table class="widefat striped leadtray-lead"><tbody>';
		foreach ( $lead['answers'] as $answer ) {
			self::row( $answer['label'], self::answer_html( $answer ) );
		}
		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Details', 'leadtray' ) . '</h2><table class="widefat striped leadtray-lead"><tbody>';
		self::row( __( 'Form', 'leadtray' ), esc_html( $lead['form_title'] ) );
		self::row( __( 'Received', 'leadtray' ), esc_html( Admin::date( $lead['created_at'] ) ) );
		self::row( __( 'Page', 'leadtray' ), '' !== $lead['page_url'] ? sprintf( '<a href="%1$s">%2$s</a>', esc_url( $lead['page_url'] ), esc_html( $lead['page_url'] ) ) : '&mdash;' );
		self::row( __( 'Notification email', 'leadtray' ), esc_html( self::email_status( $lead['email_status'] ) ) );
		echo '</tbody></table>';

		printf(
			'<p><a class="button button-link-delete" href="%s" onclick="return confirm(%s)">%s</a></p></div>',
			esc_url( self::delete_url( $lead['id'] ) ),
			esc_attr( wp_json_encode( __( 'Delete this lead for good?', 'leadtray' ) ) ),
			esc_html__( 'Delete lead', 'leadtray' )
		);
	}

	/**
	 * Prints a table row.
	 *
	 * @param string $label Plain text label.
	 * @param string $html  Escaped HTML.
	 * @return void
	 */
	private static function row( $label, $html ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Callers pass escaped HTML.
		printf( '<tr><th scope="row">%s</th><td>%s</td></tr>', esc_html( $label ), $html );
	}

	/**
	 * One answer as escaped HTML.
	 *
	 * @param array $answer Saved answer.
	 * @return string
	 */
	private static function answer_html( array $answer ) {
		$text = esc_html( $answer['display'] );
		if ( '' === $text ) {
			return '&mdash;';
		}
		switch ( $answer['type'] ) {
			case 'email':
				return sprintf( '<a href="%s">%s</a>', esc_url( 'mailto:' . $answer['value'] ), $text );
			case 'url':
				return sprintf( '<a href="%s" target="_blank" rel="noopener noreferrer nofollow">%s</a>', esc_url( $answer['value'], array( 'http', 'https' ) ), $text );
			case 'textarea':
				return nl2br( $text );
			default:
				return $text;
		}
	}

	/**
	 * Link that deletes a lead.
	 *
	 * @param int $id Lead ID.
	 * @return string
	 */
	public static function delete_url( $id ) {
		return wp_nonce_url(
			Admin::url(
				'leadtray',
				array(
					'action' => 'delete',
					'lead'   => $id,
				)
			),
			'leadtray_delete_lead_' . $id
		);
	}

	/**
	 * Readable email status.
	 *
	 * @param string $status Stored status.
	 * @return string
	 */
	public static function email_status( $status ) {
		$labels = array(
			'sent'   => __( 'Sent', 'leadtray' ),
			'failed' => __( 'Not sent', 'leadtray' ),
			'off'    => __( 'Off', 'leadtray' ),
		);
		return $labels[ $status ] ?? __( 'Not confirmed', 'leadtray' );
	}
}
