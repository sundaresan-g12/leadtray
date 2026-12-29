<?php
/**
 * Settings page.
 *
 * @package LeadTray
 */

namespace LeadTray\Admin;

use LeadTray\Google_Account;
use LeadTray\Leads;
use LeadTray\Mailer;
use LeadTray\Settings;
use LeadTray\Sheets;

defined( 'ABSPATH' ) || exit;

/**
 * Prints the settings form. WordPress saves it through options.php.
 */
final class Settings_Page {

	const TEST_ACTION  = 'leadtray_test_email';
	const CHECK_ACTION = 'leadtray_check_sheet';
	const DISCONNECT   = 'leadtray_disconnect_google';

	/**
	 * Disconnects the Google account before output starts.
	 *
	 * @return void
	 */
	public static function handle() {
		if ( 'disconnect' !== ( $_GET['action'] ?? '' ) ) {
			return;
		}
		Admin::require_access();
		check_admin_referer( self::DISCONNECT );
		Google_Account::disconnect();
		wp_safe_redirect( Admin::url( 'leadtray-settings', array( 'notice' => 'disconnected' ) ) );
		exit;
	}

	/**
	 * Checks the connection to the sheet whose link is typed in the form.
	 *
	 * @return void
	 */
	public static function check_sheet() {
		$failed = __( 'Not connected.', 'leadtray' );
		if ( ! current_user_can( Admin::CAPABILITY ) || ! check_ajax_referer( self::CHECK_ACTION, false, false ) ) {
			self::answer( false, $failed, __( 'Reload this page and try again.', 'leadtray' ), 403 );
		}
		$sheet_id = Sheets::id_from_link( isset( $_POST['value'] ) && is_string( $_POST['value'] ) ? sanitize_text_field( wp_unslash( $_POST['value'] ) ) : '' );
		if ( '' === $sheet_id ) {
			self::answer( false, $failed, __( 'Paste the link to your Google Sheet first.', 'leadtray' ) );
		}
		$title = Sheets::check( $sheet_id );
		if ( is_wp_error( $title ) ) {
			self::answer( false, $failed, Google_Account::message( $title->get_error_code() ) );
		}
		if ( Leads::count_waiting() && 'site' !== Sheets::mode() ) {
			Sheets::start();
		}
		/* translators: %s: name of the Google Sheet. */
		self::answer( true, __( 'Connected.', 'leadtray' ), sprintf( __( 'LeadTray can add leads to "%s".', 'leadtray' ), $title ) );
	}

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
		$raw = isset( $_POST['value'] ) && is_string( $_POST['value'] ) ? trim( wp_unslash( $_POST['value'] ) ) : '';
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
			<?php
			settings_errors();
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks a fixed message.
			if ( 'disconnected' === ( $_GET['notice'] ?? '' ) ) {
				Admin::notice( 'success', __( 'Google account disconnected. New leads are saved in LeadTray.', 'leadtray' ) );
			}
			?>
			<form method="post" action="options.php" class="leadtray-settings" id="leadtray-settings">
				<?php settings_fields( 'leadtray' ); ?>

				<?php self::render_storage(); ?>

				<section class="leadtray-settings__row">
					<div class="leadtray-settings__intro">
						<h2><?php esc_html_e( 'Notification emails', 'leadtray' ); ?></h2>
						<p><?php esc_html_e( 'Get an email for every new lead. Leads are saved either way.', 'leadtray' ); ?></p>
					</div>
					<div class="leadtray-settings__box">
						<label class="leadtray-settings__label" for="leadtray-notify"><?php esc_html_e( 'Send new leads to', 'leadtray' ); ?></label>
						<div class="leadtray-settings__line">
							<input type="email" id="leadtray-notify" name="<?php echo esc_attr( $name ); ?>[notify_email]" value="<?php echo esc_attr( Settings::get( 'notify_email' ) ); ?>" aria-describedby="leadtray-notify-help">
							<?php self::render_test( self::TEST_ACTION, 'leadtray-notify', 'mail', __( 'Send test email', 'leadtray' ), __( 'Sending…', 'leadtray' ) ); ?>
						</div>
						<p class="leadtray-settings__help" id="leadtray-notify-help"><?php esc_html_e( 'Leave it empty to turn these emails off.', 'leadtray' ); ?></p>
						<?php self::render_result( 'leadtray-notify' ); ?>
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
							<span><strong><?php esc_html_e( 'Keep my data', 'leadtray' ); ?></strong> <?php esc_html_e( 'Forms, leads and settings stay in the database, ready if you install LeadTray again. Only the Google key is removed.', 'leadtray' ); ?></span>
						</label>
						<label>
							<input type="radio" name="<?php echo esc_attr( $name ); ?>[delete_data]" value="1" <?php checked( $delete ); ?>>
							<span><strong><?php esc_html_e( 'Delete everything', 'leadtray' ); ?></strong> <?php esc_html_e( 'Forms, leads and settings are removed for good. Your Google Sheet stays.', 'leadtray' ); ?></span>
						</label>
						<div role="status">
							<div class="leadtray-message"><?php Admin::icon( 'warning' ); ?><p><strong><?php esc_html_e( 'Deleting the plugin will also delete every lead saved in LeadTray.', 'leadtray' ); ?></strong> <?php esc_html_e( 'This cannot be undone.', 'leadtray' ); ?></p></div>
						</div>
					</fieldset>
				</section>

				<div class="leadtray-settings__save">
					<button type="submit" class="leadtray-btn leadtray-btn--primary"><?php esc_html_e( 'Save changes', 'leadtray' ); ?></button>
					<span role="status" id="leadtray-unsaved" data-leadtray-text="<?php esc_attr_e( 'You have unsaved changes', 'leadtray' ); ?>"></span>
				</div>
			</form>
			<?php Admin::delete_dialog( __( 'Cancel', 'leadtray' ), __( 'Disconnect', 'leadtray' ) ); ?>
		</div>
		<?php
	}

	/**
	 * Prints the choice where leads are saved, with the Google Sheets connection.
	 *
	 * @return void
	 */
	private static function render_storage() {
		$name    = Settings::OPTION;
		$mode    = Sheets::mode();
		$email   = Google_Account::email();
		$waiting = 'site' === $mode ? 0 : Leads::count_waiting();
		$error   = (string) get_option( Sheets::ERROR_OPTION, '' );
		$choices = array(
			'site'  => array( __( 'LeadTray only', 'leadtray' ), __( 'Leads stay on this website and appear under Leads.', 'leadtray' ) ),
			'both'  => array( __( 'LeadTray and Google Sheet', 'leadtray' ), __( 'Leads appear under Leads, and each new one is also added to your sheet.', 'leadtray' ) ),
			'sheet' => array( __( 'Google Sheet only', 'leadtray' ), __( 'Each new lead is removed from this website once it is in your sheet. Until then it waits under Leads, so none gets lost.', 'leadtray' ) ),
		);
		?>
		<section class="leadtray-settings__row">
			<div class="leadtray-settings__intro">
				<h2><?php esc_html_e( 'Where leads are saved', 'leadtray' ); ?></h2>
				<p><?php esc_html_e( 'Applies to new leads. Leads you already have stay where they are.', 'leadtray' ); ?></p>
			</div>
			<div class="leadtray-settings__box leadtray-storage<?php echo '' === $email ? '' : ' leadtray-storage--connected'; ?>">
				<fieldset class="leadtray-choices">
					<legend class="leadtray-settings__label"><?php esc_html_e( 'Save new leads in', 'leadtray' ); ?></legend>
					<?php foreach ( $choices as $value => $texts ) : ?>
						<label>
							<input type="radio" name="<?php echo esc_attr( $name ); ?>[save_to]" value="<?php echo esc_attr( $value ); ?>" <?php checked( $mode, $value ); ?>>
							<span><strong><?php echo esc_html( $texts[0] ); ?></strong> <?php echo esc_html( $texts[1] ); ?></span>
						</label>
					<?php endforeach; ?>
				</fieldset>

				<div class="leadtray-google">
					<h3><?php esc_html_e( 'Connect your Google Sheet', 'leadtray' ); ?></h3>
					<details<?php echo '' === $email ? ' open' : ''; ?>>
						<summary><?php esc_html_e( 'How to set this up', 'leadtray' ); ?></summary>
						<ol>
							<li><?php esc_html_e( 'Open console.cloud.google.com, sign in and create a project.', 'leadtray' ); ?></li>
							<li><?php esc_html_e( 'Search for "Google Sheets API" and click Enable.', 'leadtray' ); ?></li>
							<li><?php esc_html_e( 'Open "IAM & Admin", then "Service Accounts", and create a service account. It needs no roles.', 'leadtray' ); ?></li>
							<li><?php esc_html_e( 'Open the account, then "Keys", "Add key", "Create new key" and choose JSON. A file is downloaded. Keep it private.', 'leadtray' ); ?></li>
							<li><?php esc_html_e( 'Choose that file below, or paste its contents, and save.', 'leadtray' ); ?></li>
							<li><?php esc_html_e( 'Create a Google Sheet, click Share and add the service account\'s email address as Editor.', 'leadtray' ); ?></li>
							<li><?php esc_html_e( 'Paste the link to the sheet below and check the connection. To let others only view the sheet, share it with them as Viewer.', 'leadtray' ); ?></li>
						</ol>
					</details>

					<?php if ( '' !== $email ) : ?>
						<div class="leadtray-google__field">
							<span class="leadtray-settings__label"><?php esc_html_e( 'Share your sheet with this address, as Editor', 'leadtray' ); ?></span>
							<div class="leadtray-settings__line">
								<code><?php echo esc_html( $email ); ?></code>
								<?php Admin::copy_button( $email ); ?>
								<a class="leadtray-btn leadtray-btn--delete" href="<?php echo esc_url( wp_nonce_url( Admin::url( 'leadtray-settings', array( 'action' => 'disconnect' ) ), self::DISCONNECT ) ); ?>"
									data-leadtray-delete="<?php esc_attr_e( 'Disconnect this Google account?', 'leadtray' ); ?>"
									data-leadtray-warning="<?php esc_attr_e( 'New leads will be saved in LeadTray only. Your Google Sheet stays as it is.', 'leadtray' ); ?>"><?php esc_html_e( 'Disconnect', 'leadtray' ); ?></a>
							</div>
						</div>
					<?php endif; ?>

					<div class="leadtray-google__field">
						<label class="leadtray-settings__label" for="leadtray-key"><?php echo '' === $email ? esc_html__( 'Key file', 'leadtray' ) : esc_html__( 'Replace the key file (optional)', 'leadtray' ); ?></label>
						<div class="leadtray-settings__line">
							<textarea id="leadtray-key" name="<?php echo esc_attr( Google_Account::OPTION ); ?>" rows="2" autocomplete="off" spellcheck="false" aria-describedby="leadtray-key-help" placeholder="<?php esc_attr_e( 'Paste the contents of the JSON file', 'leadtray' ); ?>"></textarea>
							<input type="file" id="leadtray-key-file" accept=".json,application/json" aria-label="<?php esc_attr_e( 'Choose the key file', 'leadtray' ); ?>" hidden>
						</div>
						<p class="leadtray-settings__help" id="leadtray-key-help"><?php esc_html_e( 'The key is stored encrypted and is never shown again.', 'leadtray' ); ?></p>
					</div>

					<div class="leadtray-google__field">
						<label class="leadtray-settings__label" for="leadtray-sheet"><?php esc_html_e( 'Link to your Google Sheet', 'leadtray' ); ?></label>
						<div class="leadtray-settings__line">
							<input type="url" id="leadtray-sheet" name="<?php echo esc_attr( $name ); ?>[sheet_link]" value="<?php echo esc_attr( Sheets::link() ); ?>" placeholder="https://docs.google.com/spreadsheets/d/…" aria-describedby="leadtray-sheet-help">
							<?php
							if ( '' !== $email ) {
								self::render_test( self::CHECK_ACTION, 'leadtray-sheet', 'check', __( 'Check connection', 'leadtray' ), __( 'Checking…', 'leadtray' ) );
							}
							?>
						</div>
						<p class="leadtray-settings__help" id="leadtray-sheet-help"><?php esc_html_e( 'Each form gets its own tab. You can sort the rows and add columns, but keep the headings in the first row.', 'leadtray' ); ?></p>
						<?php self::render_result( 'leadtray-sheet' ); ?>
						<?php if ( $waiting && '' !== $error ) : ?>
							<div class="leadtray-message"><?php Admin::icon( 'warning' ); ?>
								<?php /* translators: %s: number of leads. */ ?>
								<p><strong><?php echo esc_html( sprintf( _n( '%s lead is waiting for your sheet.', '%s leads are waiting for your sheet.', $waiting, 'leadtray' ), number_format_i18n( $waiting ) ) ); ?></strong> <?php echo esc_html( Google_Account::message( $error ) ); ?> <?php esc_html_e( 'LeadTray keeps trying.', 'leadtray' ); ?></p>
							</div>
						<?php endif; ?>
					</div>
				</div>
			</div>
		</section>
		<?php
	}

	/**
	 * Prints a button that tests what is typed in a field. The script shows
	 * it, because it cannot work without it.
	 *
	 * @param string $action Ajax action.
	 * @param string $field  ID of the field.
	 * @param string $icon   Icon.
	 * @param string $label  Text.
	 * @param string $busy   Text while it runs.
	 * @return void
	 */
	private static function render_test( $action, $field, $icon, $label, $busy ) {
		?>
		<button type="button" class="leadtray-btn" hidden
			data-leadtray-test="<?php echo esc_attr( $field ); ?>"
			data-leadtray-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
			data-leadtray-action="<?php echo esc_attr( $action ); ?>"
			data-leadtray-nonce="<?php echo esc_attr( wp_create_nonce( $action ) ); ?>"
			data-leadtray-busy="<?php echo esc_attr( $busy ); ?>"
			data-leadtray-error="<?php esc_attr_e( 'The test did not finish.', 'leadtray' ); ?>"
			data-leadtray-help="<?php esc_attr_e( 'Reload this page and try again.', 'leadtray' ); ?>"><?php Admin::icon( $icon ); ?><span><?php echo esc_html( $label ); ?></span></button>
		<?php
	}

	/**
	 * Prints the place for a test's result.
	 *
	 * @param string $field ID of the tested field.
	 * @return void
	 */
	private static function render_result( $field ) {
		?>
		<div role="status" class="leadtray-result" id="<?php echo esc_attr( $field ); ?>-result">
			<div class="leadtray-message" hidden><?php Admin::icon( 'check' ); ?><?php Admin::icon( 'warning' ); ?><p><strong></strong> <span></span></p></div>
		</div>
		<?php
	}
}
