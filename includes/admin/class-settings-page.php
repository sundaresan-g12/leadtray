<?php
/**
 * Settings page.
 *
 * @package LeadTray
 */

namespace LeadTray\Admin;

use LeadTray\Mailer;
use LeadTray\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Prints the settings form. WordPress saves it through options.php.
 */
final class Settings_Page {

	const TEST_ACTION = 'leadtray_test_email';

	/**
	 * Sends a test email to the address typed in the form, saved or not.
	 *
	 * @return void
	 */
	public static function send_test() {
		if ( ! current_user_can( Admin::CAPABILITY ) || ! check_ajax_referer( self::TEST_ACTION, false, false ) ) {
			self::answer( false, __( 'The test email was not sent.', 'leadtray' ), __( 'Reload this page and try again.', 'leadtray' ), 403 );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Refused below unless it is a plain address.
		$raw = isset( $_POST['email'] ) && is_string( $_POST['email'] ) ? trim( wp_unslash( $_POST['email'] ) ) : '';
		$to  = sanitize_email( $raw );
		if ( '' === $to || $to !== $raw || ! is_email( $to ) ) {
			self::answer( false, __( 'The test email was not sent.', 'leadtray' ), __( 'Enter a valid email address first.', 'leadtray' ) );
		}

		if ( Mailer::test( $to ) ) {
			/* translators: %s: email address. */
			self::answer( true, __( 'Test email sent.', 'leadtray' ), sprintf( __( 'Look for it at %s, also in the spam folder.', 'leadtray' ), $to ) );
		}
		self::answer( false, __( 'The test email was not sent.', 'leadtray' ), __( 'This website cannot send email yet. Ask your hosting company, or set up an email (SMTP) plugin, then test again. New leads are still saved.', 'leadtray' ) );
	}

	/**
	 * Answers the test button and stops.
	 *
	 * @param bool   $sent   Whether the email was sent.
	 * @param string $title  What happened.
	 * @param string $text   What to do next.
	 * @param int    $status HTTP status.
	 * @return void
	 */
	private static function answer( $sent, $title, $text, $status = 200 ) {
		wp_send_json(
			array(
				'sent'  => $sent,
				'title' => $title,
				'text'  => $text,
			),
			$status
		);
	}

	/**
	 * Prints the page.
	 *
	 * @return void
	 */
	public static function render() {
		Admin::require_access();
		$name   = Settings::OPTION;
		$delete = (bool) Settings::get( 'delete_data' );
		Admin::header( 'leadtray-settings' );
		?>
		<div class="wrap leadtray-page">
			<div class="leadtray-title">
				<div>
					<h1><?php esc_html_e( 'Settings', 'leadtray' ); ?></h1>
					<p><?php esc_html_e( 'These apply to all your forms.', 'leadtray' ); ?></p>
				</div>
			</div>
			<hr class="wp-header-end">
			<?php settings_errors(); ?>
			<form method="post" action="options.php" class="leadtray-settings" id="leadtray-settings">
				<?php settings_fields( 'leadtray' ); ?>

				<section class="leadtray-settings__row">
					<div class="leadtray-settings__intro">
						<h2><?php esc_html_e( 'Notification emails', 'leadtray' ); ?></h2>
						<p><?php esc_html_e( 'Get an email for every new lead. Leads are saved in LeadTray either way.', 'leadtray' ); ?></p>
					</div>
					<div class="leadtray-settings__box">
						<label class="leadtray-settings__label" for="leadtray-notify"><?php esc_html_e( 'Send new leads to', 'leadtray' ); ?></label>
						<div class="leadtray-settings__line">
							<input type="email" id="leadtray-notify" name="<?php echo esc_attr( $name ); ?>[notify_email]" value="<?php echo esc_attr( Settings::get( 'notify_email' ) ); ?>" aria-describedby="leadtray-notify-help">
							<?php // The script shows this button, because it cannot work without it. ?>
							<button type="button" class="leadtray-btn" id="leadtray-test" hidden
								data-leadtray-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
								data-leadtray-action="<?php echo esc_attr( self::TEST_ACTION ); ?>"
								data-leadtray-nonce="<?php echo esc_attr( wp_create_nonce( self::TEST_ACTION ) ); ?>"
								data-leadtray-busy="<?php esc_attr_e( 'Sending…', 'leadtray' ); ?>"
								data-leadtray-error="<?php esc_attr_e( 'The test did not finish.', 'leadtray' ); ?>"
								data-leadtray-help="<?php esc_attr_e( 'Reload this page and try again.', 'leadtray' ); ?>"><?php Admin::icon( 'mail' ); ?><span><?php esc_html_e( 'Send test email', 'leadtray' ); ?></span></button>
						</div>
						<p class="leadtray-settings__help" id="leadtray-notify-help"><?php esc_html_e( 'Leave it empty to turn these emails off.', 'leadtray' ); ?></p>
						<div role="status" id="leadtray-test-result">
							<div class="leadtray-message" hidden><?php Admin::icon( 'check' ); ?><?php Admin::icon( 'warning' ); ?><p><strong></strong> <span></span></p></div>
						</div>
					</div>
				</section>

				<section class="leadtray-settings__row">
					<div class="leadtray-settings__intro">
						<h2><?php esc_html_e( 'Spam protection', 'leadtray' ); ?></h2>
						<p><?php esc_html_e( 'Stops one visitor from sending your forms again and again.', 'leadtray' ); ?></p>
					</div>
					<fieldset class="leadtray-settings__box" aria-describedby="leadtray-rate-help">
						<legend class="leadtray-settings__label"><?php esc_html_e( 'Limit per visitor', 'leadtray' ); ?></legend>
						<div class="leadtray-settings__line">
							<label><input type="number" min="1" max="1000" required name="<?php echo esc_attr( $name ); ?>[rate_max]" value="<?php echo esc_attr( Settings::get( 'rate_max' ) ); ?>"> <?php esc_html_e( 'tries in', 'leadtray' ); ?></label>
							<label><input type="number" min="1" max="1440" required name="<?php echo esc_attr( $name ); ?>[rate_minutes]" value="<?php echo esc_attr( Settings::get( 'rate_minutes' ) ); ?>"> <?php esc_html_e( 'minutes', 'leadtray' ); ?></label>
						</div>
						<p class="leadtray-settings__help" id="leadtray-rate-help"><?php esc_html_e( 'People in one office often share an address and count as one visitor, so do not set this too low.', 'leadtray' ); ?></p>
					</fieldset>
				</section>

				<section class="leadtray-settings__row">
					<div class="leadtray-settings__intro">
						<h2><?php esc_html_e( 'Your data', 'leadtray' ); ?></h2>
						<p><?php esc_html_e( 'Choose what happens to your forms and leads later.', 'leadtray' ); ?></p>
					</div>
					<fieldset class="leadtray-settings__box leadtray-choices">
						<legend class="leadtray-settings__label"><?php esc_html_e( 'If LeadTray is deleted from this website', 'leadtray' ); ?></legend>
						<label>
							<input type="radio" name="<?php echo esc_attr( $name ); ?>[delete_data]" value="0" <?php checked( ! $delete ); ?>>
							<span><strong><?php esc_html_e( 'Keep my data', 'leadtray' ); ?></strong> <?php esc_html_e( 'Forms, leads and settings stay in the database, ready if you install LeadTray again.', 'leadtray' ); ?></span>
						</label>
						<label>
							<input type="radio" name="<?php echo esc_attr( $name ); ?>[delete_data]" value="1" <?php checked( $delete ); ?>>
							<span><strong><?php esc_html_e( 'Delete everything', 'leadtray' ); ?></strong> <?php esc_html_e( 'Forms, leads and settings are removed for good.', 'leadtray' ); ?></span>
						</label>
						<div role="status">
							<div class="leadtray-message"><?php Admin::icon( 'warning' ); ?><p><strong><?php esc_html_e( 'Deleting the plugin will also delete every lead.', 'leadtray' ); ?></strong> <?php esc_html_e( 'This cannot be undone.', 'leadtray' ); ?></p></div>
						</div>
					</fieldset>
				</section>

				<div class="leadtray-settings__save">
					<button type="submit" class="leadtray-btn leadtray-btn--primary"><?php esc_html_e( 'Save changes', 'leadtray' ); ?></button>
					<span role="status" id="leadtray-unsaved" data-leadtray-text="<?php esc_attr_e( 'You have unsaved changes', 'leadtray' ); ?>"></span>
				</div>
			</form>
		</div>
		<?php
	}
}
