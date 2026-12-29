<?php
/**
 * Copies leads to a Google Sheet.
 *
 * @package LeadTray
 */

namespace LeadTray;

defined( 'ABSPATH' ) || exit;

/**
 * Every lead is saved in the database first and sent to Google in the
 * background, so visitors never wait for Google and nothing is lost when it
 * cannot be reached. With "Google Sheet only" the lead is removed from the
 * database once Google has confirmed it.
 */
final class Sheets {

	const HOOK = 'leadtray_sync_sheet';

	/** Last problem: code, or empty. */
	const ERROR_OPTION = 'leadtray_sheet_error';

	/** Which tab belongs to which form. */
	const TABS_OPTION = 'leadtray_sheet_tabs';

	/** Leads sent to Google at once. */
	const BATCH = 50;

	/** Waiting leads that stay in the database, or are removed from it, once sent. */
	const COPY = 'copy';
	const MOVE = 'move';
	const SENT = 'sent';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'leadtray_lead_saved', array( self::class, 'queue' ) );
		add_action( self::HOOK, array( self::class, 'sync' ) );
	}

	/**
	 * Where leads go: site, both or sheet.
	 *
	 * @return string
	 */
	public static function mode() {
		return '' === Settings::get( 'sheet_id' ) || '' === Google_Account::email() ? 'site' : Settings::get( 'save_to' );
	}

	/**
	 * The ID in a Google Sheets link.
	 *
	 * @param string $link Link.
	 * @return string Empty when it is no such link.
	 */
	public static function id_from_link( $link ) {
		return preg_match( '~^https://docs\.google\.com/spreadsheets/(?:u/\d+/)?d/([A-Za-z0-9_-]{20,100})(?:[/?#]|$)~', trim( $link ), $found ) ? $found[1] : '';
	}

	/**
	 * Address of the sheet.
	 *
	 * @return string
	 */
	public static function link() {
		$id = Settings::get( 'sheet_id' );
		return '' === $id ? '' : "https://docs.google.com/spreadsheets/d/$id/edit";
	}

	/**
	 * Marks a new lead for Google and starts sending in the background.
	 *
	 * @param int $lead_id Lead ID.
	 * @return void
	 */
	public static function queue( $lead_id ) {
		$mode = self::mode();
		if ( 'site' === $mode ) {
			return;
		}
		Leads::set_sheet_status( array( $lead_id ), 'sheet' === $mode ? self::MOVE : self::COPY );
		self::start();
	}

	/**
	 * Sends waiting leads now, without making this request wait.
	 *
	 * @return void
	 */
	public static function start() {
		self::schedule( 0 );
		spawn_cron();
	}

	/**
	 * Plans the next run. An earlier plan is replaced.
	 *
	 * @param int $delay Seconds from now.
	 * @return void
	 */
	private static function schedule( $delay ) {
		wp_clear_scheduled_hook( self::HOOK );
		wp_schedule_single_event( time() + $delay, self::HOOK );
	}

	/**
	 * Sends the waiting leads. Runs in the background.
	 *
	 * @return void
	 */
	public static function sync() {
		global $wpdb;
		if ( 'site' === self::mode() ) {
			return;
		}
		// Two runs at once would add rows twice. Servers without locks answer null.
		$lock = 'leadtray_' . md5( DB_NAME . $wpdb->prefix );
		if ( '0' === $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) {
			self::schedule( MINUTE_IN_SECONDS );
			return;
		}
		try {
			$leads  = Leads::waiting( self::BATCH );
			$result = $leads ? self::send( $leads ) : true;
		} finally {
			$wpdb->query( $wpdb->prepare( 'DO RELEASE_LOCK(%s)', $lock ) );
		}

		if ( is_wp_error( $result ) ) {
			update_option( self::ERROR_OPTION, $result->get_error_code(), false );
			// Wait longer after each failure: 10 minutes at first, 6 hours at most.
			self::schedule( min( 6 * HOUR_IN_SECONDS, 10 * MINUTE_IN_SECONDS * ( 1 + min( array_column( $leads, 'sheet_tries' ) ) ) ) );
			return;
		}
		delete_option( self::ERROR_OPTION );
		if ( Leads::count_waiting() ) {
			self::schedule( 0 );
		}
	}

	/**
	 * Checks that the account may change the sheet, without changing anything.
	 *
	 * @param string $sheet_id Sheet ID.
	 * @return string|\WP_Error Name of the sheet.
	 */
	public static function check( $sheet_id ) {
		$file = Google_Account::request( 'GET', $sheet_id . '?fields=properties.title' );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		$title = (string) ( $file['properties']['title'] ?? '' );
		// Giving the file the name it already has needs the Editor role.
		$write = self::change(
			$sheet_id,
			array(
				array(
					'updateSpreadsheetProperties' => array(
						'properties' => array( 'title' => $title ),
						'fields'     => 'title',
					),
				),
			)
		);
		return is_wp_error( $write ) ? $write : $title;
	}

	/**
	 * Adds leads to the sheet, one tab per form.
	 *
	 * @param array[] $leads Leads.
	 * @return true|\WP_Error
	 */
	private static function send( array $leads ) {
		$sheet_id = Settings::get( 'sheet_id' );
		$file     = Google_Account::request( 'GET', $sheet_id . '?fields=sheets.properties(sheetId,title,gridProperties.columnCount)' );
		if ( is_wp_error( $file ) ) {
			Leads::add_sheet_try( array_column( $leads, 'id' ) );
			return $file;
		}
		$tabs = array();
		foreach ( $file['sheets'] ?? array() as $tab ) {
			// Charts have a tab without cells.
			if ( isset( $tab['properties']['gridProperties'] ) ) {
				$tabs[ (int) ( $tab['properties']['sheetId'] ?? 0 ) ] = array(
					'title'   => (string) $tab['properties']['title'],
					'columns' => (int) ( $tab['properties']['gridProperties']['columnCount'] ?? 0 ),
				);
			}
		}

		$forms = array();
		foreach ( $leads as $lead ) {
			$forms[ $lead['form_id'] ][] = $lead;
		}
		$problem = true;
		foreach ( $forms as $form_id => $group ) {
			// Recorded before sending: after a crash the next run checks first.
			Leads::add_sheet_try( array_column( $group, 'id' ) );
			$result = self::send_form( $sheet_id, $form_id, $group, $tabs );
			if ( is_wp_error( $result ) ) {
				$problem = $result;
				continue;
			}
			$move = array();
			$keep = array();
			foreach ( $group as $lead ) {
				if ( self::MOVE === $lead['sheet_status'] && 'sheet' === self::mode() ) {
					$move[] = $lead['id'];
				} else {
					$keep[] = $lead['id'];
				}
			}
			Leads::set_sheet_status( $keep, self::SENT );
			Leads::delete( $move );
		}
		return $problem;
	}

	/**
	 * Adds the leads of one form to its tab.
	 *
	 * @param string  $sheet_id Sheet ID.
	 * @param int     $form_id  Form ID.
	 * @param array[] $leads    Leads of this form.
	 * @param array[] $tabs     Tabs of the sheet: ID => title and columns. New ones are added.
	 * @return true|\WP_Error
	 */
	private static function send_form( $sheet_id, $form_id, array $leads, array &$tabs ) {
		$tab = self::tab( $sheet_id, $form_id, end( $leads )['form_title'], $tabs );
		if ( is_wp_error( $tab ) ) {
			return $tab;
		}
		$name = "'" . str_replace( "'", "''", $tabs[ $tab ]['title'] ) . "'";
		$row  = self::read( $sheet_id, "$name!1:1", 'ROWS' );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		$headers = array_map( 'strval', $row );
		$known   = count( $headers );
		$rows    = array();
		foreach ( $leads as $lead ) {
			$rows[] = self::row( $lead, $headers );
		}

		if ( count( $headers ) > $known ) {
			$missing = count( $headers ) - $tabs[ $tab ]['columns'];
			if ( $missing > 0 ) {
				$wider = self::change(
					$sheet_id,
					array(
						array(
							'appendDimension' => array(
								'sheetId'   => $tab,
								'dimension' => 'COLUMNS',
								'length'    => $missing,
							),
						),
					)
				);
				if ( is_wp_error( $wider ) ) {
					return $wider;
				}
				$tabs[ $tab ]['columns'] = count( $headers );
			}
			$range  = "$name!" . self::column( $known ) . '1';
			$titles = Google_Account::request(
				'PUT',
				$sheet_id . '/values/' . rawurlencode( $range ) . '?valueInputOption=RAW',
				array( 'values' => array( array_slice( $headers, $known ) ) )
			);
			if ( is_wp_error( $titles ) ) {
				return $titles;
			}
		}

		// An earlier try may have arrived although its answer got lost.
		if ( max( array_column( $leads, 'sheet_tries' ) ) > 0 ) {
			$id_column   = (int) array_search( self::titles()['id'], $headers, true );
			$date_column = (int) array_search( self::titles()['date'], $headers, true );
			$ids         = self::read( $sheet_id, "$name!" . self::column( $id_column ) . ':' . self::column( $id_column ), 'COLUMNS' );
			$dates       = is_wp_error( $ids ) ? $ids : self::read( $sheet_id, "$name!" . self::column( $date_column ) . ':' . self::column( $date_column ), 'COLUMNS' );
			if ( is_wp_error( $dates ) ) {
				return $dates;
			}
			$present = array();
			foreach ( $ids as $line => $id ) {
				$present[ $id . '|' . ( $dates[ $line ] ?? '' ) ] = true;
			}
			$rows = array_filter(
				$rows,
				static function ( $row ) use ( $present, $id_column, $date_column ) {
					return ! isset( $present[ $row[ $id_column ] . '|' . $row[ $date_column ] ] );
				}
			);
			if ( ! $rows ) {
				return true;
			}
		}

		// RAW keeps answers as plain text: nobody can send you a formula.
		$added = Google_Account::request(
			'POST',
			$sheet_id . '/values/' . rawurlencode( "$name!A1" ) . ':append?valueInputOption=RAW&insertDataOption=INSERT_ROWS',
			array( 'values' => array_values( $rows ) )
		);
		if ( is_wp_error( $added ) ) {
			return $added;
		}
		return count( $rows ) === (int) ( $added['updates']['updatedRows'] ?? 0 ) ? true : new \WP_Error( 'busy' );
	}

	/**
	 * Finds or creates the tab of a form. It is remembered by its ID, so tabs
	 * and forms can be renamed.
	 *
	 * @param string  $sheet_id Sheet ID.
	 * @param int     $form_id  Form ID.
	 * @param string  $title    Form title.
	 * @param array[] $tabs     Tabs of the sheet.
	 * @return int|\WP_Error Tab ID.
	 */
	private static function tab( $sheet_id, $form_id, $title, array &$tabs ) {
		$saved = get_option( self::TABS_OPTION );
		$known = is_array( $saved ) && ( $saved['sheet'] ?? '' ) === $sheet_id ? (array) $saved['tabs'] : array();
		if ( isset( $known[ $form_id ], $tabs[ $known[ $form_id ] ] ) ) {
			return $known[ $form_id ];
		}

		$title = trim( mb_substr( preg_replace( '~[\[\]*?/\\\\:\x00-\x1F]+~', ' ', $title ), 0, 80 ), " '" );
		$title = '' === $title ? "Form $form_id" : $title;
		$tab   = self::tab_called( $title, $tabs );
		if ( null !== $tab && in_array( $tab, $known, true ) ) {
			$title .= " ($form_id)";
			$tab    = self::tab_called( $title, $tabs );
		}
		if ( null === $tab ) {
			do {
				$tab = wp_rand( 1, 2000000000 );
			} while ( isset( $tabs[ $tab ] ) );
			$created = self::change(
				$sheet_id,
				array(
					array(
						'addSheet' => array(
							'properties' => array(
								'sheetId'        => $tab,
								'title'          => $title,
								'gridProperties' => array(
									'rowCount'       => 100,
									'columnCount'    => 26,
									'frozenRowCount' => 1,
								),
							),
						),
					),
					array(
						'repeatCell' => array(
							'range'  => array(
								'sheetId'     => $tab,
								'endRowIndex' => 1,
							),
							'cell'   => array( 'userEnteredFormat' => array( 'textFormat' => array( 'bold' => true ) ) ),
							'fields' => 'userEnteredFormat.textFormat.bold',
						),
					),
				)
			);
			if ( is_wp_error( $created ) ) {
				return $created;
			}
			$tabs[ $tab ] = array(
				'title'   => $title,
				'columns' => 26,
			);
		}

		$known[ $form_id ] = $tab;
		update_option(
			self::TABS_OPTION,
			array(
				'sheet' => $sheet_id,
				'tabs'  => $known,
			),
			false
		);
		return $tab;
	}

	/**
	 * The tab with a title. Google ignores upper and lower case here.
	 *
	 * @param string  $title Title.
	 * @param array[] $tabs  Tabs.
	 * @return int|null
	 */
	private static function tab_called( $title, array $tabs ) {
		foreach ( $tabs as $id => $tab ) {
			if ( mb_strtolower( $tab['title'] ) === mb_strtolower( $title ) ) {
				return $id;
			}
		}
		return null;
	}

	/**
	 * One lead as a row in the order of the headings. Answers without a
	 * heading get a new one at the end.
	 *
	 * @param array    $lead    Lead.
	 * @param string[] $headers Headings.
	 * @return array
	 */
	private static function row( array $lead, array &$headers ) {
		$titles = self::titles();
		$cells  = array(
			array( $titles['id'], (string) $lead['id'] ),
			array( $titles['date'], get_date_from_gmt( $lead['created_at'] ) ),
			array( $titles['page'], $lead['page_url'] ),
		);
		foreach ( $lead['answers'] as $answer ) {
			$cells[] = array( '' === $answer['label'] ? $answer['key'] : $answer['label'], (string) $answer['display'] );
		}

		$row = array();
		foreach ( $cells as list( $title, $value ) ) {
			// Two questions with the same label use two columns.
			$column = null;
			foreach ( array_keys( $headers, $title, true ) as $place ) {
				if ( ! isset( $row[ $place ] ) ) {
					$column = $place;
					break;
				}
			}
			if ( null === $column ) {
				$column    = count( $headers );
				$headers[] = $title;
			}
			$row[ $column ] = $value;
		}
		$row += array_fill( 0, count( $headers ), '' );
		ksort( $row );
		return $row;
	}

	/**
	 * Headings of the first columns. Not translated: a new site language must
	 * not start new columns.
	 *
	 * @return string[]
	 */
	private static function titles() {
		return array(
			'id'   => 'Lead ID',
			'date' => 'Received',
			'page' => 'Sent from page',
		);
	}

	/**
	 * Reads one row or column.
	 *
	 * @param string $sheet_id  Sheet ID.
	 * @param string $range     Range.
	 * @param string $dimension ROWS or COLUMNS.
	 * @return array|\WP_Error
	 */
	private static function read( $sheet_id, $range, $dimension ) {
		$data = Google_Account::request( 'GET', $sheet_id . '/values/' . rawurlencode( $range ) . '?majorDimension=' . $dimension );
		return is_wp_error( $data ) ? $data : ( $data['values'][0] ?? array() );
	}

	/**
	 * Changes the sheet's structure.
	 *
	 * @param string  $sheet_id Sheet ID.
	 * @param array[] $requests Changes.
	 * @return array|\WP_Error
	 */
	private static function change( $sheet_id, array $requests ) {
		return Google_Account::request( 'POST', $sheet_id . ':batchUpdate', array( 'requests' => $requests ) );
	}

	/**
	 * Letters of a column.
	 *
	 * @param int $index Number from 0.
	 * @return string
	 */
	private static function column( $index ) {
		$letters = '';
		for ( ++$index; $index > 0; $index = intdiv( $index - 1, 26 ) ) {
			$letters = chr( 65 + ( $index - 1 ) % 26 ) . $letters;
		}
		return $letters;
	}
}
