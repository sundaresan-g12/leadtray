<?php
/**
 * Admin menu.
 *
 * @package LeadTray
 */

namespace LeadTray\Admin;

use LeadTray\Google_Account;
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
		add_action( 'wp_ajax_' . Settings_Page::TEST_ACTION, array( Settings_Page::class, 'send_test' ) );
		add_action( 'wp_ajax_' . Settings_Page::CHECK_ACTION, array( Settings_Page::class, 'check_sheet' ) );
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
		add_action( 'load-' . $settings, array( Settings_Page::class, 'handle' ) );

		add_action(
			'admin_enqueue_scripts',
			static function ( $hook ) use ( $leads, $forms, $settings ) {
				if ( ! in_array( $hook, array( $leads, $forms, $settings ), true ) ) {
					return;
				}
				wp_enqueue_style( 'leadtray-admin', LEADTRAY_URL . 'assets/css/admin.css', array(), asset_version( 'assets/css/admin.css' ) );
				foreach ( $hook === $settings ? array( 'admin-forms', 'admin-settings' ) : array( 'admin-forms' ) as $script ) {
					wp_enqueue_script( 'leadtray-' . $script, LEADTRAY_URL . "assets/js/$script.js", array(), asset_version( "assets/js/$script.js" ), true );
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
		// Saved before the settings, which depend on the connected account.
		register_setting(
			'leadtray',
			Google_Account::OPTION,
			array(
				'type'              => 'object',
				'sanitize_callback' => array( Google_Account::class, 'sanitize' ),
				'show_in_rest'      => false,
			)
		);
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
	 * Prints the plugin's header with links to its pages.
	 *
	 * @param string $current Slug of the page being shown.
	 * @return void
	 */
	public static function header( $current ) {
		$pages = array(
			'leadtray'          => __( 'Leads', 'leadtray' ),
			'leadtray-forms'    => __( 'Forms', 'leadtray' ),
			'leadtray-settings' => __( 'Settings', 'leadtray' ),
		);
		?>
		<div class="leadtray-header">
			<div class="leadtray-header__brand"><span class="leadtray-header__mark"><?php self::icon( 'tray' ); ?></span>LeadTray</div>
			<nav class="leadtray-header__nav" aria-label="LeadTray">
				<?php foreach ( $pages as $page => $label ) : ?>
					<a href="<?php echo esc_url( self::url( $page ) ); ?>"<?php echo $page === $current ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
		</div>
		<?php
	}

	/**
	 * Prints a decorative icon.
	 *
	 * @param string $name Name of the icon.
	 * @return void
	 */
	public static function icon( $name ) {
		$paths = array(
			'tray'    => 'M4 13l3-8h10l3 8v6H4zM4 13h5l1.5 3h3l1.5-3h5',
			'plus'    => 'M12 5v14M5 12h14',
			'mail'    => 'M3 6h18v12H3zM3 7l9 6 9-6',
			'back'    => 'M19 12H5M11 6l-6 6 6 6',
			'check'   => 'M5 12l5 5 9-10',
			'warning' => 'M12 4l9 16H3zM12 10v4M12 17v.5',
			'copy'    => 'M11 9h7a2 2 0 0 1 2 2v7a2 2 0 0 1-2 2h-7a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2zM5 15V6a2 2 0 0 1 2-2h8',
		);
		printf( '<svg class="leadtray-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="%s"/></svg>', esc_attr( $paths[ $name ] ) );
	}

	/**
	 * Prints a button that copies a text. It follows the element with that text.
	 *
	 * @param string $text Text to copy.
	 * @return void
	 */
	public static function copy_button( $text ) {
		?>
		<button type="button" class="leadtray-btn" data-leadtray-copy="<?php echo esc_attr( $text ); ?>" data-leadtray-copied="<?php esc_attr_e( 'Copied', 'leadtray' ); ?>"><?php self::icon( 'copy' ); ?><span aria-live="polite"><?php esc_html_e( 'Copy', 'leadtray' ); ?></span></button>
		<?php
	}

	/**
	 * Prints the box that asks before deleting. The script fills it in.
	 *
	 * @param string $cancel  Text of the button that keeps everything.
	 * @param string $confirm Text of the button that deletes.
	 * @return void
	 */
	public static function delete_dialog( $cancel, $confirm ) {
		?>
		<dialog class="leadtray-dialog" id="leadtray-delete" aria-labelledby="leadtray-delete-title">
			<h2 id="leadtray-delete-title"></h2>
			<p></p>
			<div class="leadtray-dialog__actions">
				<button type="button" class="leadtray-btn" autofocus><?php echo esc_html( $cancel ); ?></button>
				<a class="leadtray-btn leadtray-btn--danger" href="#"><?php echo esc_html( $confirm ); ?></a>
			</div>
		</dialog>
		<?php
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
