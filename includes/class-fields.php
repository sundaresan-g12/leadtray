<?php
/**
 * Field types.
 *
 * @package LeadTray
 */

namespace LeadTray;

defined( 'ABSPATH' ) || exit;

/**
 * Knows how to check and draw each field type. A new type is added here.
 */
final class Fields {

	/**
	 * Available types.
	 *
	 * @return array Type => label.
	 */
	public static function types() {
		return array(
			'text'     => __( 'Text', 'leadtray' ),
			'email'    => __( 'Email', 'leadtray' ),
			'tel'      => __( 'Phone', 'leadtray' ),
			'url'      => __( 'Website', 'leadtray' ),
			'textarea' => __( 'Long text', 'leadtray' ),
			'select'   => __( 'Dropdown', 'leadtray' ),
		);
	}

	/**
	 * Longest answer accepted for a type, in characters.
	 *
	 * @param string $type Field type.
	 * @return int
	 */
	public static function max_length( $type ) {
		$limits = array(
			'email'    => 190,
			'tel'      => 40,
			'url'      => 300,
			'textarea' => 5000,
		);
		return $limits[ $type ] ?? 200;
	}

	/**
	 * Checks and sanitises one submitted answer.
	 *
	 * @param array $field Field definition.
	 * @param mixed $raw   Unslashed value from the request, or null when missing.
	 * @return string|\WP_Error Clean value, or what the visitor should correct.
	 */
	public static function clean( array $field, $raw ) {
		if ( null !== $raw && ! is_string( $raw ) ) {
			return new \WP_Error( 'invalid', __( 'This answer is not valid.', 'leadtray' ) );
		}

		$raw = trim( (string) $raw );

		if ( '' === $raw ) {
			return empty( $field['required'] ) ? '' : new \WP_Error( 'required', __( 'Please fill in this field.', 'leadtray' ) );
		}

		if ( mb_strlen( $raw ) > self::max_length( $field['type'] ) ) {
			/* translators: %s: number of characters. */
			return new \WP_Error( 'too_long', sprintf( __( 'Please use at most %s characters.', 'leadtray' ), number_format_i18n( self::max_length( $field['type'] ) ) ) );
		}

		switch ( $field['type'] ) {
			case 'email':
				$value = sanitize_email( $raw );
				if ( $value !== $raw || ! is_email( $value ) ) {
					return new \WP_Error( 'invalid', __( 'Enter an email address like name@example.com.', 'leadtray' ) );
				}
				return $value;

			case 'tel':
				$value  = sanitize_text_field( $raw );
				$digits = strlen( preg_replace( '/\D/', '', $value ) );
				if ( ! preg_match( '/^[0-9+()\-.\/\sextEXT#]+$/', $value ) || $digits < 5 || $digits > 20 ) {
					return new \WP_Error( 'invalid', __( 'Enter a phone number using digits.', 'leadtray' ) );
				}
				return $value;

			case 'url':
				$value = self::clean_url( $raw );
				return '' !== $value ? $value : new \WP_Error( 'invalid', __( 'Enter a website like example.com.', 'leadtray' ) );

			case 'select':
				// Only an answer the form offers is accepted.
				foreach ( $field['options'] as $option ) {
					if ( $option['value'] === $raw ) {
						return $option['value'];
					}
				}
				return new \WP_Error( 'invalid', __( 'Choose one of the options.', 'leadtray' ) );

			case 'textarea':
				$value = sanitize_textarea_field( $raw );
				break;

			default:
				$value = sanitize_text_field( $raw );
		}

		// Everything was markup or broken text: say so rather than save a blank.
		return '' !== $value ? $value : new \WP_Error( 'invalid', __( 'Please use plain text.', 'leadtray' ) );
	}

	/**
	 * Accepts "example.com" as well as a full http(s) address.
	 *
	 * @param string $raw Submitted value.
	 * @return string Full address, or '' when it is not a website.
	 */
	private static function clean_url( $raw ) {
		if ( preg_match( '/[\s<>"\'\\\\]/', $raw ) ) {
			return '';
		}
		if ( ! preg_match( '#^[a-z][a-z0-9+.\-]*://#i', $raw ) ) {
			$raw = 'https://' . $raw;
		}

		$parts = wp_parse_url( $raw );
		if ( ! $parts || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return '';
		}
		// Letters of any alphabet, so names such as "münchen.de" pass.
		if ( ! preg_match( '/^(?:[\p{L}\p{M}\p{N}](?:[\p{L}\p{M}\p{N}\-]*[\p{L}\p{M}\p{N}])?\.)+[\p{L}\p{M}][\p{L}\p{M}\p{N}\-]+$/u', $parts['host'] ) ) {
			return '';
		}
		return esc_url_raw( $raw, array( 'http', 'https' ) );
	}

	/**
	 * What people see for a saved value: the option's label for a dropdown.
	 *
	 * @param array  $field Field definition.
	 * @param string $value Clean value.
	 * @return string
	 */
	public static function display_value( array $field, $value ) {
		if ( 'select' === $field['type'] ) {
			foreach ( $field['options'] as $option ) {
				if ( $option['value'] === $value ) {
					return $option['label'];
				}
			}
		}
		return $value;
	}

	/**
	 * HTML of the input itself, without its label.
	 *
	 * @param array  $field Field definition.
	 * @param string $id    HTML id.
	 * @param string $name  Input name.
	 * @return string Escaped HTML.
	 */
	public static function control( array $field, $id, $name ) {
		$common = sprintf( ' id="%s" name="%s"%s', esc_attr( $id ), esc_attr( $name ), empty( $field['required'] ) ? '' : ' required' );

		if ( 'select' === $field['type'] ) {
			$html = '<select' . $common . '>';
			if ( '' !== $field['placeholder'] ) {
				$html .= '<option value="">' . esc_html( $field['placeholder'] ) . '</option>';
			}
			foreach ( $field['options'] as $option ) {
				$html .= sprintf(
					'<option value="%s"%s>%s</option>',
					esc_attr( $option['value'] ),
					selected( $field['default'], $option['value'], false ),
					esc_html( $option['label'] )
				);
			}
			return $html . '</select>';
		}

		$common .= sprintf( ' maxlength="%d"', self::max_length( $field['type'] ) );
		if ( '' !== $field['placeholder'] ) {
			$common .= sprintf( ' placeholder="%s"', esc_attr( $field['placeholder'] ) );
		}

		if ( 'textarea' === $field['type'] ) {
			return '<textarea rows="4"' . $common . '>' . esc_textarea( $field['default'] ) . '</textarea>';
		}

		// A website stays a text input, so browsers accept "example.com" too.
		$types = array(
			'email' => 'type="email" autocomplete="email"',
			'tel'   => 'type="tel" autocomplete="tel"',
			'url'   => 'type="text" inputmode="url" autocapitalize="none"',
		);
		return sprintf( '<input %s%s value="%s">', $types[ $field['type'] ] ?? 'type="text"', $common, esc_attr( $field['default'] ) );
	}
}
