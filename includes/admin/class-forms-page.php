<?php
/**
 * Forms page.
 *
 * @package LeadTray
 */

namespace LeadTray\Admin;

use LeadTray\Fields;
use LeadTray\Forms;
use LeadTray\Leads;

defined( 'ABSPATH' ) || exit;

/**
 * Lists forms and edits one.
 */
final class Forms_Page {

	/**
	 * A form that could not be saved, kept so nothing typed is lost.
	 *
	 * @var array|null
	 */
	private static $draft = null;

	/**
	 * What to correct in the draft.
	 *
	 * @var string
	 */
	private static $error = '';

	/**
	 * Saves or deletes a form, then redirects.
	 *
	 * @return void
	 */
	public static function handle() {
		Admin::require_access();
		$id = absint( $_GET['form'] ?? 0 );

		if ( 'delete' === ( $_GET['action'] ?? '' ) && $id ) {
			check_admin_referer( 'leadtray_delete_form_' . $id );
			Forms::delete( $id );
			wp_safe_redirect( Admin::url( 'leadtray-forms', array( 'notice' => 'deleted' ) ) );
			exit;
		}

		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! isset( $_POST['leadtray_definition'] ) ) {
			return;
		}
		check_admin_referer( 'leadtray_save_form_' . $id );

		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Forms::save() rebuilds every value.
		$input = array(
			'title'      => is_string( $_POST['leadtray_title'] ?? null ) ? wp_unslash( $_POST['leadtray_title'] ) : '',
			'definition' => is_string( $_POST['leadtray_definition'] ) ? json_decode( wp_unslash( $_POST['leadtray_definition'] ), true ) : null,
			'settings'   => is_array( $_POST['leadtray_settings'] ?? null ) ? wp_unslash( $_POST['leadtray_settings'] ) : array(),
		);
		// phpcs:enable

		$saved = $id && ! Forms::find( $id )
			? new \WP_Error( 'missing', __( 'This form no longer exists.', 'leadtray' ) )
			: Forms::save( $id, $input );

		if ( is_wp_error( $saved ) ) {
			self::$error = $saved->get_error_message();
			self::$draft = $input;
			return;
		}

		wp_safe_redirect(
			Admin::url(
				'leadtray-forms',
				array(
					'action' => 'edit',
					'form'   => $saved,
					'notice' => 'saved',
				)
			)
		);
		exit;
	}

	/**
	 * Prints the page.
	 *
	 * @return void
	 */
	public static function render() {
		Admin::require_access();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses what to show.
		if ( 'edit' === ( $_GET['action'] ?? '' ) ) {
			self::render_editor( absint( $_GET['form'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		} else {
			self::render_list();
		}
	}

	/**
	 * Prints the list of forms.
	 *
	 * @return void
	 */
	private static function render_list() {
		$forms   = Forms::all();
		$counts  = Leads::counts();
		$add_url = Admin::url( 'leadtray-forms', array( 'action' => 'edit' ) );
		Admin::header( 'leadtray-forms' );
		?>
		<div class="wrap leadtray-page">
			<div class="leadtray-title">
				<div>
					<h1><?php esc_html_e( 'Forms', 'leadtray' ); ?></h1>
					<p><?php esc_html_e( 'Create a form, then place it on any page with its shortcode.', 'leadtray' ); ?></p>
				</div>
				<?php if ( $forms ) : ?>
					<a class="leadtray-btn leadtray-btn--primary" href="<?php echo esc_url( $add_url ); ?>"><?php Admin::icon( 'plus' ); ?><?php esc_html_e( 'Add form', 'leadtray' ); ?></a>
				<?php endif; ?>
			</div>
			<hr class="wp-header-end">
			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks a fixed message.
			if ( 'deleted' === ( $_GET['notice'] ?? '' ) ) {
				Admin::notice( 'success', __( 'Form deleted. Its leads were kept.', 'leadtray' ) );
			}
			?>

			<?php if ( $forms ) : ?>
				<?php // The roles keep this a table for screen readers when small screens show it as cards. ?>
				<table class="leadtray-table leadtray-forms" role="table">
					<thead role="rowgroup">
						<tr role="row">
							<th scope="col" role="columnheader"><?php esc_html_e( 'Form', 'leadtray' ); ?></th>
							<th scope="col" role="columnheader"><?php esc_html_e( 'Shortcode', 'leadtray' ); ?></th>
							<th scope="col" role="columnheader"><?php esc_html_e( 'Leads', 'leadtray' ); ?></th>
							<th scope="col" role="columnheader"><?php esc_html_e( 'Last changed', 'leadtray' ); ?></th>
							<th scope="col" role="columnheader"><?php esc_html_e( 'Actions', 'leadtray' ); ?></th>
						</tr>
					</thead>
					<tbody role="rowgroup">
						<?php
						foreach ( $forms as $form ) {
							self::render_row( $form, $counts[ $form['id'] ]['total'] ?? 0 );
						}
						?>
					</tbody>
				</table>
				<?php Admin::delete_dialog( __( 'Keep form', 'leadtray' ), __( 'Delete form', 'leadtray' ) ); ?>
			<?php else : ?>
				<div class="leadtray-empty">
					<span class="leadtray-empty__mark"><?php Admin::icon( 'tray' ); ?></span>
					<h2><?php esc_html_e( 'No forms yet', 'leadtray' ); ?></h2>
					<p><?php esc_html_e( 'Add your first form. It starts with a name field and an email field, and you can change both.', 'leadtray' ); ?></p>
					<a class="leadtray-btn leadtray-btn--primary" href="<?php echo esc_url( $add_url ); ?>"><?php Admin::icon( 'plus' ); ?><?php esc_html_e( 'Add form', 'leadtray' ); ?></a>
				</div>
			<?php endif; ?>

			<div class="leadtray-steps">
				<h2><?php esc_html_e( 'Put a form on a page', 'leadtray' ); ?></h2>
				<ol>
					<li><div><strong><?php esc_html_e( 'Copy the shortcode', 'leadtray' ); ?></strong><span><?php esc_html_e( 'Use the Copy button next to the form.', 'leadtray' ); ?></span></div></li>
					<li><div><strong><?php esc_html_e( 'Paste it on a page', 'leadtray' ); ?></strong><span><?php esc_html_e( 'Edit the page, add a Shortcode block and paste it in.', 'leadtray' ); ?></span></div></li>
					<li><div><strong><?php esc_html_e( 'Update the page', 'leadtray' ); ?></strong><span><?php esc_html_e( 'The form appears there, and answers arrive in Leads.', 'leadtray' ); ?></span></div></li>
				</ol>
			</div>
		</div>
		<?php
	}

	/**
	 * Prints one form in the list.
	 *
	 * @param array $form  Form.
	 * @param int   $leads Number of saved leads.
	 * @return void
	 */
	private static function render_row( array $form, $leads ) {
		$edit_url   = Admin::url(
			'leadtray-forms',
			array(
				'action' => 'edit',
				'form'   => $form['id'],
			)
		);
		$delete_url = wp_nonce_url(
			Admin::url(
				'leadtray-forms',
				array(
					'action' => 'delete',
					'form'   => $form['id'],
				)
			),
			'leadtray_delete_form_' . $form['id']
		);
		$fields     = count( Forms::fields( $form ) );
		$changed    = strtotime( $form['updated_at'] . ' UTC' );
		$code       = '[leadtray form="' . $form['form_key'] . '"]';
		$warning    = __( 'Pages that use it will no longer show a form.', 'leadtray' );
		if ( $leads ) {
			/* translators: %s: number of leads. */
			$warning .= ' ' . sprintf( _n( 'Its %s lead is kept.', 'Its %s leads are kept.', $leads, 'leadtray' ), number_format_i18n( $leads ) );
		}
		?>
		<tr role="row">
			<th scope="row" role="rowheader" class="leadtray-forms__name">
				<a href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( $form['title'] ); ?></a>
				<?php /* translators: %s: number of fields. */ ?>
				<small><?php echo esc_html( sprintf( _n( '%s field', '%s fields', $fields, 'leadtray' ), number_format_i18n( $fields ) ) ); ?></small>
			</th>
			<td role="cell" class="leadtray-forms__code">
				<div>
					<code><?php echo esc_html( $code ); ?></code>
					<?php Admin::copy_button( $code ); ?>
				</div>
			</td>
			<td role="cell" class="leadtray-forms__leads">
				<a href="<?php echo esc_url( Admin::url( 'leadtray', array( 'form_id' => $form['id'] ) ) ); ?>"><b><?php echo esc_html( number_format_i18n( $leads ) ); ?></b> <span class="leadtray-small-only"><?php echo esc_html( _n( 'lead', 'leads', $leads, 'leadtray' ) ); ?></span></a>
			</td>
			<td role="cell" class="leadtray-forms__date">
				<span class="leadtray-small-only"><?php esc_html_e( 'Last changed', 'leadtray' ); ?></span>
				<?php echo esc_html( wp_date( get_option( 'date_format' ), $changed ) ); ?>
				<small><?php echo esc_html( wp_date( get_option( 'time_format' ), $changed ) ); ?></small>
			</td>
			<td role="cell" class="leadtray-forms__actions">
				<div>
					<?php /* translators: %s: form name. */ ?>
					<a class="leadtray-btn" href="<?php echo esc_url( $edit_url ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Edit %s', 'leadtray' ), $form['title'] ) ); ?>"><?php esc_html_e( 'Edit', 'leadtray' ); ?></a>
					<?php /* translators: %s: form name. */ ?>
					<a class="leadtray-btn leadtray-btn--delete" href="<?php echo esc_url( $delete_url ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Delete %s', 'leadtray' ), $form['title'] ) ); ?>" data-leadtray-delete="<?php echo esc_attr( sprintf( /* translators: %s: form name. */ __( 'Delete %s?', 'leadtray' ), $form['title'] ) ); ?>" data-leadtray-warning="<?php echo esc_attr( $warning ); ?>"><?php esc_html_e( 'Delete', 'leadtray' ); ?></a>
				</div>
			</td>
		</tr>
		<?php
	}

	/**
	 * Prints a form's shortcode with a copy button.
	 *
	 * @param array $form Form.
	 * @return void
	 */
	private static function shortcode( array $form ) {
		$code = '[leadtray form="' . $form['form_key'] . '"]';
		printf(
			'<code class="leadtray-code">%1$s</code> <button type="button" class="button button-small" data-leadtray-copy="%2$s">%3$s</button>',
			esc_html( $code ),
			esc_attr( $code ),
			esc_html__( 'Copy', 'leadtray' )
		);
	}

	/**
	 * Prints the editor.
	 *
	 * @param int $id Form ID, or 0 for a new form.
	 * @return void
	 */
	private static function render_editor( $id ) {
		$form = $id ? Forms::find( $id ) : null;
		if ( $id && ! $form ) {
			echo '<div class="wrap"><h1>' . esc_html__( 'Form', 'leadtray' ) . '</h1><p>' . esc_html__( 'This form does not exist.', 'leadtray' ) . '</p></div>';
			return;
		}

		$title    = $form['title'] ?? '';
		$settings = $form['settings'] ?? Forms::default_settings();
		$fields   = $form ? Forms::fields( $form ) : array(
			array(
				'type'     => 'text',
				'label'    => __( 'Name', 'leadtray' ),
				'required' => true,
			),
			array(
				'type'     => 'email',
				'label'    => __( 'Email', 'leadtray' ),
				'required' => true,
			),
		);

		if ( self::$draft ) {
			$title    = sanitize_text_field( self::$draft['title'] );
			$settings = Forms::sanitize_settings( self::$draft['settings'] );
			$steps    = self::$draft['definition']['steps'] ?? null;
			$fields   = is_array( $steps ) && is_array( $steps[0]['fields'] ?? null ) ? $steps[0]['fields'] : $fields;
		}

		$editor = array(
			'types'  => Fields::types(),
			'fields' => $fields,
			'keyMax' => Forms::KEY_LENGTH,
			'text'   => array(
				'label'         => __( 'Label', 'leadtray' ),
				'type'          => __( 'Type', 'leadtray' ),
				'width'         => __( 'Width', 'leadtray' ),
				'half'          => __( 'Half', 'leadtray' ),
				'full'          => __( 'Full', 'leadtray' ),
				'required'      => __( 'Required', 'leadtray' ),
				'placeholder'   => __( 'Example text', 'leadtray' ),
				'firstOption'   => __( 'Empty first option, such as "Please select"', 'leadtray' ),
				'default'       => __( 'Filled in at the start', 'leadtray' ),
				'defaultOption' => __( 'Option chosen at the start', 'leadtray' ),
				'options'       => __( 'Options, one per line', 'leadtray' ),
				'optionsHelp'   => __( 'To save a different value, write value|label.', 'leadtray' ),
				'redirects'     => __( 'Page to open after sending, one per line (optional)', 'leadtray' ),
				'redirectsHelp' => __( 'Write the option, then => and the page: Option => /page/', 'leadtray' ),
				'key'           => __( 'Key', 'leadtray' ),
				'keyAuto'       => __( 'Made from the label', 'leadtray' ),
				'htmlId'        => __( 'HTML id (advanced)', 'leadtray' ),
				'up'            => __( 'Move up', 'leadtray' ),
				'down'          => __( 'Move down', 'leadtray' ),
				'remove'        => __( 'Remove', 'leadtray' ),
				'newField'      => __( 'New field', 'leadtray' ),
				'copied'        => __( 'Copied', 'leadtray' ),
			),
		);

		$action = Admin::url( 'leadtray-forms', array( 'action' => 'edit' ) + ( $id ? array( 'form' => $id ) : array() ) );
		?>
		<div class="wrap">
			<h1><?php echo $id ? esc_html__( 'Edit form', 'leadtray' ) : esc_html__( 'Add form', 'leadtray' ); ?></h1>
			<p><a href="<?php echo esc_url( Admin::url( 'leadtray-forms' ) ); ?>">&larr; <?php esc_html_e( 'All forms', 'leadtray' ); ?></a></p>
			<?php
			if ( '' !== self::$error ) {
				Admin::notice( 'error', self::$error );
			} elseif ( 'saved' === ( $_GET['notice'] ?? '' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks a fixed message.
				Admin::notice( 'success', __( 'Form saved.', 'leadtray' ) );
			}
			?>
			<noscript><div class="notice notice-error"><p><?php esc_html_e( 'The form editor needs JavaScript.', 'leadtray' ); ?></p></div></noscript>

			<form method="post" action="<?php echo esc_url( $action ); ?>" id="leadtray-editor">
				<?php wp_nonce_field( 'leadtray_save_form_' . $id ); ?>
				<input type="hidden" name="leadtray_definition" value="">

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="leadtray-title"><?php esc_html_e( 'Form name', 'leadtray' ); ?></label></th>
						<td>
							<input type="text" class="regular-text" id="leadtray-title" name="leadtray_title" value="<?php echo esc_attr( $title ); ?>" maxlength="200" required>
							<p class="description"><?php esc_html_e( 'Visitors do not see this name.', 'leadtray' ); ?></p>
						</td>
					</tr>
					<?php if ( $form ) : ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Shortcode', 'leadtray' ); ?></th>
						<td>
							<?php self::shortcode( $form ); ?>
							<p class="description"><?php esc_html_e( 'Paste this on the page where the form should appear.', 'leadtray' ); ?></p>
						</td>
					</tr>
					<?php endif; ?>
				</table>

				<h2><?php esc_html_e( 'Fields', 'leadtray' ); ?></h2>
				<p class="description leadtray-intro"><?php esc_html_e( 'The key names the answer in saved leads. Leave it empty and it is made from the label when you save. If you change it later, earlier leads keep the old key. The HTML id is separate: it is only for your theme\'s styles and scripts.', 'leadtray' ); ?></p>
				<div id="leadtray-fields"></div>
				<p><button type="button" class="button" id="leadtray-add"><?php esc_html_e( 'Add field', 'leadtray' ); ?></button></p>

				<h2><?php esc_html_e( 'Button and thank-you message', 'leadtray' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php
					self::text_row( 'submit_label', __( 'Button text', 'leadtray' ), $settings );
					self::text_row( 'success_message', __( 'Thank-you message', 'leadtray' ), $settings );
					?>
					<tr>
						<th scope="row"><label for="leadtray-success_display"><?php esc_html_e( 'Show the message', 'leadtray' ); ?></label></th>
						<td>
							<select id="leadtray-success_display" name="leadtray_settings[success_display]">
								<option value="message"<?php selected( $settings['success_display'], 'message' ); ?>><?php esc_html_e( 'Below the form', 'leadtray' ); ?></option>
								<option value="button"<?php selected( $settings['success_display'], 'button' ); ?>><?php esc_html_e( 'On the button', 'leadtray' ); ?></option>
							</select>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Design', 'leadtray' ); ?></h2>
				<p>
					<label>
						<input type="checkbox" name="leadtray_settings[built_in_styles]" value="1" <?php checked( $settings['built_in_styles'] ); ?>>
						<?php esc_html_e( 'Use the built-in look. Untick it when your theme styles the form.', 'leadtray' ); ?>
					</label>
				</p>
				<details class="leadtray-advanced">
					<summary><?php esc_html_e( 'CSS classes from your theme (advanced)', 'leadtray' ); ?></summary>
					<table class="form-table" role="presentation">
						<?php
						self::text_row( 'html_id', __( 'Form HTML id', 'leadtray' ), $settings );
						self::text_row( 'form_class', __( 'Form', 'leadtray' ), $settings );
						self::text_row( 'field_class', __( 'Every field', 'leadtray' ), $settings );
						self::text_row( 'full_class', __( 'Full-width fields', 'leadtray' ), $settings );
						self::text_row( 'button_class', __( 'Button', 'leadtray' ), $settings );
						self::text_row( 'success_class', __( 'Thank-you message', 'leadtray' ), $settings );
						self::text_row( 'error_class', __( 'Error message', 'leadtray' ), $settings );
						?>
					</table>
				</details>

				<?php submit_button( __( 'Save form', 'leadtray' ) ); ?>
			</form>
			<script type="application/json" id="leadtray-editor-data"><?php echo wp_json_encode( $editor, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with < > & encoded. ?></script>
		</div>
		<?php
	}

	/**
	 * Prints a text setting as a table row.
	 *
	 * @param string $name     Setting.
	 * @param string $label    Label.
	 * @param array  $settings Current values.
	 * @return void
	 */
	private static function text_row( $name, $label, array $settings ) {
		printf(
			'<tr><th scope="row"><label for="leadtray-%1$s">%2$s</label></th><td><input type="text" class="regular-text" id="leadtray-%1$s" name="leadtray_settings[%1$s]" value="%3$s"></td></tr>',
			esc_attr( $name ),
			esc_html( $label ),
			esc_attr( $settings[ $name ] )
		);
	}
}
