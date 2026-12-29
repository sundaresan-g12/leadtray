<?php
/**
 * Plugin Name:       LeadTray
 * Description:       Build forms, place them with a shortcode and save every lead on your website, in a Google Sheet or both.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            LeadTray
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       leadtray
 * Update URI:        false
 *
 * @package LeadTray
 */

namespace LeadTray;

defined( 'ABSPATH' ) || exit;

define( 'LEADTRAY_FILE', __FILE__ );
define( 'LEADTRAY_DIR', plugin_dir_path( __FILE__ ) );
define( 'LEADTRAY_URL', plugin_dir_url( __FILE__ ) );

/**
 * Version of a CSS or JS file for its address. It follows the file's modified
 * time, so browsers load a changed file without a new plugin version.
 *
 * @param string $file Path inside the plugin.
 * @return string
 */
function asset_version( $file ) {
	return (string) filemtime( LEADTRAY_DIR . $file );
}

require LEADTRAY_DIR . 'includes/class-installer.php';
require LEADTRAY_DIR . 'includes/class-settings.php';
require LEADTRAY_DIR . 'includes/class-fields.php';
require LEADTRAY_DIR . 'includes/class-forms.php';
require LEADTRAY_DIR . 'includes/class-leads.php';
require LEADTRAY_DIR . 'includes/class-rate-limiter.php';
require LEADTRAY_DIR . 'includes/class-mailer.php';
require LEADTRAY_DIR . 'includes/class-google-account.php';
require LEADTRAY_DIR . 'includes/class-sheets.php';
require LEADTRAY_DIR . 'includes/class-submission.php';
require LEADTRAY_DIR . 'includes/class-renderer.php';

register_activation_hook( __FILE__, array( Installer::class, 'install' ) );

register_deactivation_hook(
	__FILE__,
	static function () {
		wp_clear_scheduled_hook( Sheets::HOOK );
	}
);

add_action( 'plugins_loaded', array( Installer::class, 'maybe_install' ) );

Submission::register();
Sheets::register();
Renderer::register();

if ( is_admin() ) {
	require LEADTRAY_DIR . 'includes/admin/class-admin.php';
	require LEADTRAY_DIR . 'includes/admin/class-forms-page.php';
	require LEADTRAY_DIR . 'includes/admin/class-leads-page.php';
	require LEADTRAY_DIR . 'includes/admin/class-settings-page.php';
	Admin\Admin::register();
}
