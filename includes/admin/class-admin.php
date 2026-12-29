<?php
/**
 * Admin menu.
 *
 * @package LeadTray
 */

namespace LeadTray\Admin;

use LeadTray\Settings;
use function LeadTray\asset_version;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the pages. All of them are for administrators only.
 */
final class Admin {

	const CAPABILITY = 'manage_options';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_init', array( self::class, 'settings' ) );
	}

	/**
	 * Adds the menu. Each page handles its own changes before output starts.
	 *
	 * @return void
	 */
	public static function menu() {
		add_menu_page( 'LeadTray', 'LeadTray', self::CAPABILITY, 'leadtray', array( Leads_Page::class, 'render' ), 'dashicons-email-alt', 26 );
		$leads    = add_submenu_page( 'leadtray', __( 'Leads', 'leadtray' ), __( 'Leads', 'leadtray' ), self::CAPABILITY, 'leadtray', array( Leads_Page::class, 'render' ) );
		$forms    = add_submenu_page( 'leadtray', __( 'Forms', 'leadtray' ), __( 'Forms', 'leadtray' ), self::CAPABILITY, 'leadtray-forms', array( Forms_Page::class, 'render' ) );
		$settings = add_submenu_page( 'leadtray', __( 'LeadTray settings', 'leadtray' ), __( 'Settings', 'leadtray' ), self::CAPABILITY, 'leadtray-settings', array( Settings_Page::class, 'render' ) );

		add_action( 'load-' . $leads, array( Leads_Page::class, 'handle' ) );
		add_action( 'load-' . $forms, array( Forms_Page::class, 'handle' ) );

		add_action(
			'admin_enqueue_scripts',
			static function ( $hook ) use ( $leads, $forms, $settings ) {
				if ( ! in_array( $hook, array( $leads, $forms, $settings ), true ) ) {
					return;
				}
				wp_enqueue_style( 'leadtray-admin', LEADTRAY_URL . 'assets/css/admin.css', array(), asset_version( 'assets/css/admin.css' ) );
				if ( $hook === $forms ) {
					wp_enqueue_script( 'leadtray-admin-forms', LEADTRAY_URL . 'assets/js/admin-forms.js', array(), asset_version( 'assets/js/admin-forms.js' ), true );
				}
			}
		);
	}

	/**
	 * Registers the settings with WordPress, which checks nonce and capability.
	 *
	 * @return void
	 */
	public static function settings() {
		register_setting(
			'leadtray',
			Settings::OPTION,
			array(
				'type'              => 'object',
				'sanitize_callback' => array( Settings::class, 'sanitize' ),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Stops anyone who is not an administrator.
	 *
	 * @return void
	 */
	public static function require_access() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'leadtray' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Address of a plugin page.
	 *
	 * @param string $page Page slug.
	 * @param array  $args Query arguments.
	 * @return string
	 */
	public static function url( $page, array $args = array() ) {
		return add_query_arg( array( 'page' => $page ) + $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Prints a notice.
	 *
	 * @param string $type success or error.
	 * @param string $text Message.
	 * @return void
	 */
	public static function notice( $type, $text ) {
		printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $type ), esc_html( $text ) );
	}

	/**
	 * Shows a stored UTC time in the site's timezone and format.
	 *
	 * @param string $utc MySQL date in UTC.
	 * @return string
	 */
	public static function date( $utc ) {
		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $utc . ' UTC' ) );
	}
}
