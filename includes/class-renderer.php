<?php
/**
 * Draws forms on the site.
 *
 * @package LeadTray
 */

namespace LeadTray;

defined( 'ABSPATH' ) || exit;

/**
 * The [leadtray form="..."] shortcode.
 */
final class Renderer {

	const SHORTCODE = 'leadtray';

	/**
	 * Times each form was drawn on this page, to keep HTML ids unique.
	 *
	 * @var int[]
	 */
	private static $drawn = array();

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_shortcode( self::SHORTCODE, array( self::class, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( self::class, 'early_styles' ) );
	}

	/**
	 * Loads the styles in the page head when the content holds a form.
	 * Elsewhere the shortcode loads them itself.
	 *
	 * @return void
	 */
	public static function early_styles() {
		$post = is_singular() ? get_post() : null;
		if ( $post && has_shortcode( $post->post_content, self::SHORTCODE ) ) {
			self::enqueue_style();
		}
	}

	/**
	 * Loads the stylesheet.
	 *
	 * @return void
	 */
	private static function enqueue_style() {
		wp_enqueue_style( 'leadtray-form', LEADTRAY_URL . 'assets/css/form.css', array(), asset_version( 'assets/css/form.css' ) );
	}

	/**
	 * HTML id of a form, also used as the link target after sending.
	 *
	 * @param array $form Form.
	 * @return string
	 */
	public static function html_id( array $form ) {
		return '' !== $form['settings']['html_id'] ? $form['settings']['html_id'] : 'leadtray-' . $form['id'];
	}

	/**
	 * Shortcode output.
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'form' => '' ), $atts, self::SHORTCODE );
		$form = Forms::find_by_ref( $atts['form'] );
		if ( $form && Forms::fields( $form ) ) {
			return self::render( $form );
		}
		// Only an administrator is told that the shortcode points nowhere.
		return current_user_can( 'manage_options' )
			? '<p>' . esc_html__( 'LeadTray: this form does not exist. Check the shortcode. Only administrators see this note.', 'leadtray' ) . '</p>'
			: '';
	}

	/**
	 * HTML of a form.
	 *
	 * @param array $form Form.
	 * @return string Escaped HTML.
	 */
	private static function render( array $form ) {
		$id       = $form['id'];
		$settings = $form['settings'];
		$copy     = self::$drawn[ $id ] = ( self::$drawn[ $id ] ?? 0 ) + 1;
		$suffix   = $copy > 1 ? '-' . $copy : '';
		$html_id  = self::html_id( $form ) . $suffix;

		self::enqueue_style();
		wp_enqueue_script(
			'leadtray-form',
			LEADTRAY_URL . 'assets/js/form.js',
			array(),
			asset_version( 'assets/js/form.js' ),
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		// Relative addresses, so the form also works on another domain of the site.
		$config = array(
			'url'     => admin_url( 'admin-ajax.php', 'relative' ),
			'display' => $settings['success_display'],
			'sending' => __( 'Sending…', 'leadtray' ),
			'offline' => __( 'The form could not be sent. Check your connection and try again.', 'leadtray' ),
		);

		// Outcome of a submission sent without JavaScript.
		$status     = 1 === $copy ? self::returned_status( $id ) : '';
		$is_sent    = 'sent' === $status;
		$on_button  = 'button' === $settings['success_display'];
		$is_replace = 'replace' === $settings['success_display'];

		$html = sprintf(
			'<form class="%s" id="%s" action="%s" method="post" data-leadtray="%s">',
			esc_attr( self::classes( 'leadtray-form', $is_sent && $is_replace ? 'leadtray-form--sent' : '', $settings['built_in_styles'] ? 'leadtray-form--styled' : '', $settings['form_class'] ) ),
			esc_attr( $html_id ),
			esc_url( admin_url( 'admin-post.php', 'relative' ) ),
			esc_attr( wp_json_encode( $config ) )
		);

		foreach ( Forms::fields( $form ) as $field ) {
			$is_full  = 'full' === $field['width'];
			$field_id = ( '' !== $field['html_id'] ? $field['html_id'] : 'leadtray-' . $id . '-' . $field['key'] ) . $suffix;
			$html    .= sprintf(
				'<div class="%s"><label for="%s">%s</label>%s</div>',
				esc_attr( self::classes( 'leadtray-field', $is_full ? 'leadtray-field--full' : '', $settings['field_class'], $is_full ? $settings['full_class'] : '' ) ),
				esc_attr( $field_id ),
				esc_html( $field['label'] ),
				Fields::control( $field, $field_id, 'lt[' . $field['key'] . ']' )
			);
		}

		// Trap for bots. Styled inline, so it is hidden before any CSS loads.
		$html .= sprintf(
			'<div aria-hidden="true" style="position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%%)"><label>%s<input type="text" name="%s" value="" tabindex="-1" autocomplete="off"></label></div>',
			esc_html__( 'Leave this field empty', 'leadtray' ),
			esc_attr( Submission::TRAP )
		);

		$hidden = array(
			'action'        => Submission::ACTION,
			'leadtray_form' => $id,
		) + Submission::credentials( $id );
		foreach ( $hidden as $name => $value ) {
			$html .= sprintf( '<input type="hidden" name="%s" value="%s">', esc_attr( $name ), esc_attr( $value ) );
		}

		$html .= sprintf(
			'<button class="%s" type="submit">%s</button>',
			esc_attr( self::classes( 'leadtray-button', $settings['button_class'] ) ),
			esc_html( $is_sent && $on_button ? $settings['success_message'] : $settings['submit_label'] )
		);
		if ( $is_replace ) {
			$html .= self::thanks( $settings, $is_sent );
		} else {
			$html .= sprintf(
				'<p class="%s" role="status"%s>%s</p>',
				esc_attr( self::classes( 'leadtray-message', $on_button ? 'leadtray-sr-only' : 'leadtray-message--success', $on_button ? '' : $settings['success_class'] ) ),
				$is_sent ? '' : ' hidden',
				$is_sent ? esc_html( $settings['success_message'] ) : ''
			);
		}
		$html .= sprintf(
			'<p class="%s" role="alert"%s>%s</p>',
			esc_attr( self::classes( 'leadtray-message', 'leadtray-message--error', $settings['error_class'] ) ),
			$status && ! $is_sent ? '' : ' hidden',
			$status && ! $is_sent ? esc_html( Submission::message( $status ) ) : ''
		);

		return $html . '</form>';
	}

	/**
	 * Thank-you panel that takes the place of the form.
	 *
	 * @param array $settings Form settings.
	 * @param bool  $is_sent  Whether to show it already.
	 * @return string Escaped HTML.
	 */
	private static function thanks( array $settings, $is_sent ) {
		return sprintf(
			'<div class="%s" role="status" tabindex="-1"%s>'
			. '<svg class="leadtray-check" viewBox="0 0 72 72" aria-hidden="true" focusable="false"><circle cx="36" cy="36" r="33"/><path d="M22 37.5l9.5 9.5L51 27"/></svg>'
			. '%s<p class="leadtray-thanks__text">%s</p>'
			. '<p class="leadtray-thanks__next" hidden><span class="leadtray-thanks__bar" aria-hidden="true"></span><a href="#">%s</a></p>'
			. '</div>',
			esc_attr( self::classes( 'leadtray-thanks', $settings['success_class'] ) ),
			$is_sent ? '' : ' hidden',
			'' !== $settings['success_title'] ? '<p class="leadtray-thanks__title">' . esc_html( $settings['success_title'] ) . '</p>' : '',
			esc_html( $settings['success_message'] ),
			esc_html__( 'Opening the next page…', 'leadtray' )
		);
	}

	/**
	 * Outcome passed back in the address by Submission::handle_post().
	 *
	 * @param int $form_id Form ID.
	 * @return string Status, or ''.
	 */
	private static function returned_status( $form_id ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only picks a fixed message.
		if ( ! isset( $_GET['leadtray_status'], $_GET['leadtray_form'] ) || ! is_string( $_GET['leadtray_status'] ) || absint( $_GET['leadtray_form'] ) !== $form_id ) {
			return '';
		}
		return sanitize_key( $_GET['leadtray_status'] );
		// phpcs:enable
	}

	/**
	 * Joins class names.
	 *
	 * @param string ...$names Class names, some possibly empty.
	 * @return string
	 */
	private static function classes( ...$names ) {
		return implode( ' ', array_filter( $names ) );
	}
}
