<?php
/**
 * Settings page.
 *
 * @package LeadTray
 */

namespace LeadTray\Admin;

use LeadTray\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Prints the settings form. WordPress saves it through options.php.
 */
final class Settings_Page {

	/**
	 * Prints the page.
	 *
	 * @return void
	 */
	public static function render() {
		Admin::require_access();
		$name = Settings::OPTION;
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'LeadTray settings', 'leadtray' ); ?></h1>
			<?php settings_errors(); ?>
			<form method="post" action="options.php">
				<?php settings_fields( 'leadtray' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="leadtray-notify"><?php esc_html_e( 'Send new leads to', 'leadtray' ); ?></label></th>
						<td>
							<input type="email" class="regular-text" id="leadtray-notify" name="<?php echo esc_attr( $name ); ?>[notify_email]" value="<?php echo esc_attr( Settings::get( 'notify_email' ) ); ?>">
							<p class="description"><?php esc_html_e( 'This address gets an email for every new lead. Leave it empty to turn these emails off. Leads are saved either way.', 'leadtray' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Rate limit', 'leadtray' ); ?></th>
						<td>
							<label>
								<input type="number" class="small-text" min="1" max="1000" name="<?php echo esc_attr( $name ); ?>[rate_max]" value="<?php echo esc_attr( Settings::get( 'rate_max' ) ); ?>">
								<?php esc_html_e( 'tries per visitor in', 'leadtray' ); ?>
							</label>
							<label>
								<input type="number" class="small-text" min="1" max="1440" name="<?php echo esc_attr( $name ); ?>[rate_minutes]" value="<?php echo esc_attr( Settings::get( 'rate_minutes' ) ); ?>">
								<?php esc_html_e( 'minutes', 'leadtray' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'People in one office often share an address and count as one visitor.', 'leadtray' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'When the plugin is deleted', 'leadtray' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[delete_data]" value="1" <?php checked( Settings::get( 'delete_data' ) ); ?>>
								<?php esc_html_e( 'Also delete all forms, leads and settings', 'leadtray' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'This cannot be undone. Unticked, your data stays in the database.', 'leadtray' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
