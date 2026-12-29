<?php
/**
 * Leads storage.
 *
 * @package LeadTray
 */

namespace LeadTray;

defined( 'ABSPATH' ) || exit;

/**
 * Saves and reads leads. Nothing here is reachable by visitors: only the
 * admin pages read leads.
 */
final class Leads {

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'leadtray_leads';
	}

	/**
	 * Saves a lead.
	 *
	 * @param array  $form     Form.
	 * @param array  $answers  Clean answers: key, label, type, value, display.
	 * @param string $page_url Page the form was sent from.
	 * @return int Lead ID, or 0 on failure.
	 */
	public static function insert( array $form, array $answers, $page_url ) {
		global $wpdb;

		$email = '';
		foreach ( $answers as $answer ) {
			if ( 'email' === $answer['type'] && '' !== $answer['value'] ) {
				$email = $answer['value'];
				break;
			}
		}

		$saved = $wpdb->insert(
			self::table(),
			array(
				'form_id'      => $form['id'],
				'form_title'   => $form['title'],
				'email'        => $email,
				'data'         => wp_json_encode( $answers, JSON_UNESCAPED_UNICODE ),
				'page_url'     => $page_url,
				'email_status' => 'pending',
				'created_at'   => gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		return $saved ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Records what happened to the notification email.
	 *
	 * @param int    $id     Lead ID.
	 * @param string $status sent, failed or off.
	 * @return void
	 */
	public static function set_email_status( $id, $status ) {
		global $wpdb;
		$wpdb->update( self::table(), array( 'email_status' => $status ), array( 'id' => $id ), '%s', '%d' );
	}

	/**
	 * Records whether leads wait for the Google Sheet or are in it.
	 *
	 * @param int[]  $ids    Lead IDs.
	 * @param string $status Status, see Sheets.
	 * @return void
	 */
	public static function set_sheet_status( array $ids, $status ) {
		global $wpdb;
		foreach ( $ids as $id ) {
			$wpdb->update( self::table(), array( 'sheet_status' => $status ), array( 'id' => $id ), '%s', '%d' );
		}
	}

	/**
	 * Counts a try to send leads to the Google Sheet.
	 *
	 * @param int[] $ids Lead IDs.
	 * @return void
	 */
	public static function add_sheet_try( array $ids ) {
		global $wpdb;
		foreach ( $ids as $id ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET sheet_tries = sheet_tries + 1 WHERE id = %d', self::table(), $id ) );
		}
	}

	/**
	 * Leads that wait for the Google Sheet: fewest tries first, so a form with
	 * a problem does not hold up the others, then oldest first.
	 *
	 * @param int $limit Number of leads.
	 * @return array[]
	 */
	public static function waiting( $limit ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE sheet_status IN (%s, %s) ORDER BY sheet_tries, id LIMIT %d', self::table(), Sheets::COPY, Sheets::MOVE, $limit ), ARRAY_A );
		return array_map( array( self::class, 'hydrate' ), $rows ? $rows : array() );
	}

	/**
	 * Number of leads that wait for the Google Sheet.
	 *
	 * @return int
	 */
	public static function count_waiting() {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE sheet_status IN (%s, %s)', self::table(), Sheets::COPY, Sheets::MOVE ) );
	}

	/**
	 * One lead.
	 *
	 * @param int $id Lead ID.
	 * @return array|null
	 */
	public static function find( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), $id ), ARRAY_A );
		return $row ? self::hydrate( $row ) : null;
	}

	/**
	 * A page of leads, newest first.
	 *
	 * @param int $form_id  Only this form, or 0 for all.
	 * @param int $per_page Leads per page.
	 * @param int $page     Page number, from 1.
	 * @return array[]
	 */
	public static function page( $form_id, $per_page, $page ) {
		global $wpdb;
		$offset = ( max( 1, $page ) - 1 ) * $per_page;
		if ( $form_id ) {
			$sql = $wpdb->prepare( 'SELECT * FROM %i WHERE form_id = %d ORDER BY id DESC LIMIT %d OFFSET %d', self::table(), $form_id, $per_page, $offset );
		} else {
			$sql = $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d OFFSET %d', self::table(), $per_page, $offset );
		}
		$rows = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared above.
		return array_map( array( self::class, 'hydrate' ), $rows ? $rows : array() );
	}

	/**
	 * Number of leads per form, including forms that were deleted.
	 *
	 * @return array[] Form ID => title and total.
	 */
	public static function counts() {
		global $wpdb;
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT form_id, MAX(form_title) AS title, COUNT(*) AS total FROM %i GROUP BY form_id ORDER BY title', self::table() ), ARRAY_A );
		$counts = array();
		foreach ( $rows ? $rows : array() as $row ) {
			$counts[ (int) $row['form_id'] ] = array(
				'title' => $row['title'],
				'total' => (int) $row['total'],
			);
		}
		return $counts;
	}

	/**
	 * Deletes leads for good.
	 *
	 * @param int[] $ids Lead IDs.
	 * @return int Number deleted.
	 */
	public static function delete( array $ids ) {
		global $wpdb;
		$deleted = 0;
		foreach ( array_unique( array_filter( array_map( 'absint', $ids ) ) ) as $id ) {
			$deleted += (int) $wpdb->delete( self::table(), array( 'id' => $id ), '%d' );
		}
		return $deleted;
	}

	/**
	 * Turns a table row into a lead.
	 *
	 * @param array $row Table row.
	 * @return array
	 */
	private static function hydrate( array $row ) {
		$answers            = json_decode( $row['data'], true );
		$row['id']          = (int) $row['id'];
		$row['form_id']     = (int) $row['form_id'];
		$row['sheet_tries'] = (int) $row['sheet_tries'];
		$row['answers']     = is_array( $answers ) ? $answers : array();
		unset( $row['data'] );
		return $row;
	}
}
