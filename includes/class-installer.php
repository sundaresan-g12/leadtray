<?php
/**
 * Database tables.
 *
 * @package LeadTray
 */

namespace LeadTray;

defined( 'ABSPATH' ) || exit;

/**
 * Creates the plugin's tables and keeps them up to date.
 */
final class Installer {

	const DB_VERSION = '2';
	const DB_OPTION  = 'leadtray_db_version';

	/**
	 * Runs the installer after an update, or on a new site of a network.
	 *
	 * @return void
	 */
	public static function maybe_install() {
		if ( self::DB_VERSION !== get_option( self::DB_OPTION ) ) {
			self::install();
		}
	}

	/**
	 * Creates or updates the tables.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$forms   = Forms::table();
		$leads   = Leads::table();
		$limits  = Rate_Limiter::table();

		// "definition" holds steps > fields > conditions as JSON, so new field
		// types, more steps and conditional logic need no table changes.
		dbDelta(
			"CREATE TABLE {$forms} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  form_key varchar(64) NOT NULL,
  title varchar(200) NOT NULL DEFAULT '',
  definition longtext NOT NULL,
  settings longtext NOT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY form_key (form_key)
) {$charset};"
		);

		// "data" holds each answer with its label and type, so a lead stays
		// readable after its form is edited or deleted.
		dbDelta(
			"CREATE TABLE {$leads} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  form_id bigint(20) unsigned NOT NULL,
  form_title varchar(200) NOT NULL DEFAULT '',
  email varchar(190) NOT NULL DEFAULT '',
  data longtext NOT NULL,
  page_url varchar(500) NOT NULL DEFAULT '',
  email_status varchar(20) NOT NULL DEFAULT 'pending',
  sheet_status varchar(20) NOT NULL DEFAULT '',
  sheet_tries int(10) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY form_created (form_id,created_at),
  KEY email (email),
  KEY sheet_status (sheet_status)
) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$limits} (
  bucket char(64) NOT NULL,
  hits int(10) unsigned NOT NULL DEFAULT 0,
  expires_at bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (bucket),
  KEY expires_at (expires_at)
) {$charset};"
		);

		update_option( self::DB_OPTION, self::DB_VERSION );
	}
}
