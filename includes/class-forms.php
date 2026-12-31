<?php
/**
 * Forms storage.
 *
 * @package LeadTray
 */

namespace LeadTray;

defined( 'ABSPATH' ) || exit;

/**
 * Loads, checks and saves form definitions.
 */
final class Forms {

	/** Version of the JSON layout in the "definition" column. */
	const DEFINITION_VERSION = 1;

	/** Longest field key. */
	const KEY_LENGTH = 50;

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'leadtray_forms';
	}

	/**
	 * Default look and wording of a form.
	 *
	 * @return array
	 */
	public static function default_settings() {
		return array(
			'submit_label'    => __( 'Send', 'leadtray' ),
			'success_title'   => __( 'Thank you!', 'leadtray' ),
			'success_message' => __( 'Thank you. We have received your message.', 'leadtray' ),
			'success_display' => 'message',
			'built_in_styles' => true,
			'html_id'         => '',
			'form_class'      => '',
			'field_class'     => '',
			'full_class'      => '',
			'button_class'    => '',
			'success_class'   => '',
			'error_class'     => '',
		);
	}

	/**
	 * All forms, by title.
	 *
	 * @return array[]
	 */
	public static function all() {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY title, id', self::table() ), ARRAY_A );
		return array_map( array( self::class, 'hydrate' ), $rows ? $rows : array() );
	}

	/**
	 * One form by its ID.
	 *
	 * @param int $id Form ID.
	 * @return array|null
	 */
	public static function find( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), $id ), ARRAY_A );
		return $row ? self::hydrate( $row ) : null;
	}

	/**
	 * One form by the key used in its shortcode, or by its ID.
	 *
	 * @param string $ref Form key or ID.
	 * @return array|null
	 */
	public static function find_by_ref( $ref ) {
		global $wpdb;
		$ref = trim( (string) $ref );
		if ( ctype_digit( $ref ) ) {
			return self::find( (int) $ref );
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE form_key = %s', self::table(), $ref ), ARRAY_A );
		return $row ? self::hydrate( $row ) : null;
	}

	/**
	 * Every field of a form, across its steps.
	 *
	 * @param array $form Form.
	 * @return array[]
	 */
	public static function fields( array $form ) {
		$fields = array();
		foreach ( $form['definition']['steps'] as $step ) {
			$fields = array_merge( $fields, $step['fields'] );
		}
		return $fields;
	}

	/**
	 * Creates or updates a form.
	 *
	 * @param int   $id    Form ID, or 0 for a new form.
	 * @param array $input Unslashed title, definition and settings.
	 * @return int|\WP_Error Form ID, or what needs correcting.
	 */
	public static function save( $id, array $input ) {
		global $wpdb;

		$title = mb_substr( sanitize_text_field( (string) ( $input['title'] ?? '' ) ), 0, 200 );
		if ( '' === $title ) {
			return new \WP_Error( 'title', __( 'Give the form a name.', 'leadtray' ) );
		}

		$definition = self::sanitize_definition( $input['definition'] ?? null );
		if ( is_wp_error( $definition ) ) {
			return $definition;
		}

		$now = gmdate( 'Y-m-d H:i:s' );
		$row = array(
			'title'      => $title,
			'definition' => wp_json_encode( $definition, JSON_UNESCAPED_UNICODE ),
			'settings'   => wp_json_encode( self::sanitize_settings( $input['settings'] ?? array() ), JSON_UNESCAPED_UNICODE ),
			'updated_at' => $now,
		);

		if ( $id ) {
			$saved = $wpdb->update( self::table(), $row, array( 'id' => $id ), '%s', '%d' );
		} else {
			$row['form_key']   = self::unique_key( $title );
			$row['created_at'] = $now;
			$saved             = $wpdb->insert( self::table(), $row, '%s' );
			$id                = (int) $wpdb->insert_id;
		}

		return false === $saved ? new \WP_Error( 'database', __( 'The form could not be saved. Please try again.', 'leadtray' ) ) : (int) $id;
	}

	/**
	 * Deletes a form. Its leads are kept.
	 *
	 * @param int $id Form ID.
	 * @return bool
	 */
	public static function delete( $id ) {
		global $wpdb;
		return (bool) $wpdb->delete( self::table(), array( 'id' => $id ), '%d' );
	}

	/**
	 * Rebuilds a definition from untrusted input, keeping only known parts.
	 *
	 * @param mixed $raw Decoded JSON.
	 * @return array|\WP_Error
	 */
	public static function sanitize_definition( $raw ) {
		$steps = array();
		$keys  = array();
		$count = 0;

		$raw_steps = is_array( $raw ) && isset( $raw['steps'] ) && is_array( $raw['steps'] ) ? array_values( $raw['steps'] ) : array();

		// Keys already set are reserved first, so a new field never takes one over.
		foreach ( $raw_steps as $raw_step ) {
			foreach ( is_array( $raw_step ) && isset( $raw_step['fields'] ) && is_array( $raw_step['fields'] ) ? $raw_step['fields'] : array() as $raw_field ) {
				$key = self::clean_key( self::text( $raw_field, 'key' ) );
				if ( '' === $key ) {
					continue;
				}
				if ( in_array( $key, $keys, true ) ) {
					/* translators: %s: field key. */
					return new \WP_Error( 'key', sprintf( __( 'Two fields use the key "%s". Give each field its own key.', 'leadtray' ), $key ) );
				}
				$keys[] = $key;
			}
		}

		foreach ( $raw_steps as $index => $raw_step ) {
			$fields     = array();
			$raw_fields = is_array( $raw_step ) && isset( $raw_step['fields'] ) && is_array( $raw_step['fields'] ) ? $raw_step['fields'] : array();
			foreach ( $raw_fields as $raw_field ) {
				$field = self::sanitize_field( is_array( $raw_field ) ? $raw_field : array(), $keys );
				if ( is_wp_error( $field ) ) {
					return $field;
				}
				$keys[]   = $field['key'];
				$fields[] = $field;
				++$count;
			}
			$steps[] = array(
				'id'         => 'step_' . ( $index + 1 ),
				'title'      => self::text( $raw_step, 'title' ),
				'fields'     => $fields,
				'conditions' => array(), // Reserved: when to show this step.
			);
		}

		if ( ! $count ) {
			return new \WP_Error( 'fields', __( 'Add at least one field.', 'leadtray' ) );
		}

		return array(
			'version' => self::DEFINITION_VERSION,
			'steps'   => $steps,
		);
	}

	/**
	 * Checks one field.
	 *
	 * @param array    $raw  Raw field.
	 * @param string[] $used Keys taken in this form, including this field's own.
	 * @return array|\WP_Error
	 */
	private static function sanitize_field( array $raw, array $used ) {
		$label = self::text( $raw, 'label' );
		if ( '' === $label ) {
			return new \WP_Error( 'label', __( 'Every field needs a label.', 'leadtray' ) );
		}

		$type = self::text( $raw, 'type' );
		if ( ! isset( Fields::types()[ $type ] ) ) {
			/* translators: %s: field label. */
			return new \WP_Error( 'type', sprintf( __( 'Choose a type for "%s".', 'leadtray' ), $label ) );
		}

		// The key names the answer in saved leads. It is made from the label once
		// and then changes only when someone edits the key itself.
		$key = self::clean_key( self::text( $raw, 'key' ) );
		if ( '' === $key ) {
			$base = trim( substr( self::clean_key( $label ), 0, 40 ), '_-' );
			$base = '' !== $base ? $base : 'field';
			$key  = $base;
			for ( $n = 2; in_array( $key, $used, true ); $n++ ) {
				$key = $base . '_' . $n;
			}
		}

		$options = array();
		if ( 'select' === $type ) {
			foreach ( isset( $raw['options'] ) && is_array( $raw['options'] ) ? $raw['options'] : array() as $option ) {
				$option_label = self::text( $option, 'label' );
				$value        = self::text( $option, 'value' );
				$value        = '' !== $value ? $value : $option_label;
				if ( '' !== $option_label ) {
					$options[ $value ] = array(
						'value' => $value,
						'label' => $option_label,
						'url'   => self::clean_url( self::text( $option, 'url' ) ),
					);
				}
			}
			// Editor pages opened before an update still send the pages to open as a separate list.
			foreach ( isset( $raw['redirects'] ) && is_array( $raw['redirects'] ) ? $raw['redirects'] : array() as $redirect ) {
				$name  = self::text( $redirect, 'option' );
				$url   = self::clean_url( self::text( $redirect, 'url' ) );
				$match = null;
				foreach ( $options as $value => $option ) {
					if ( $name === $option['label'] || $name === $option['value'] ) {
						$match = $value;
						break;
					}
				}
				if ( null === $match || '' === $url ) {
					/* translators: 1: field label, 2: option name. */
					return new \WP_Error( 'redirect', sprintf( __( 'Pages to open in "%1$s": check the line for "%2$s". Write an existing option, then => and a page, such as Option => /page/.', 'leadtray' ), $label, $name ) );
				}
				$options[ $match ]['url'] = $url;
			}
			$options = array_values( $options );
			if ( ! $options ) {
				/* translators: %s: field label. */
				return new \WP_Error( 'options', sprintf( __( 'Add at least one option to "%s".', 'leadtray' ), $label ) );
			}
		}

		$default = 'textarea' === $type && isset( $raw['default'] ) && is_string( $raw['default'] ) ? sanitize_textarea_field( $raw['default'] ) : self::text( $raw, 'default' );
		if ( 'select' === $type && ! in_array( $default, array_column( $options, 'value' ), true ) ) {
			$default = '';
		}

		return array(
			'key'         => $key,
			'type'        => $type,
			'label'       => $label,
			'placeholder' => self::text( $raw, 'placeholder' ),
			'default'     => $default,
			'required'    => ! empty( $raw['required'] ),
			'width'       => 'full' === self::text( $raw, 'width' ) ? 'full' : 'half',
			'html_id'     => sanitize_html_class( self::text( $raw, 'html_id' ) ),
			'options'     => $options,
			'conditions'  => array(), // Reserved: when to show this field.
		);
	}

	/**
	 * Checks a form's look and wording.
	 *
	 * @param mixed $raw Raw settings.
	 * @return array
	 */
	public static function sanitize_settings( $raw ) {
		$raw      = is_array( $raw ) ? $raw : array();
		$defaults = self::default_settings();
		$display  = self::text( $raw, 'success_display' );
		$clean    = array(
			'submit_label'    => self::text( $raw, 'submit_label' ),
			'success_title'   => self::text( $raw, 'success_title' ),
			'success_message' => self::text( $raw, 'success_message' ),
			'success_display' => in_array( $display, array( 'button', 'replace' ), true ) ? $display : 'message',
			'built_in_styles' => ! empty( $raw['built_in_styles'] ),
			'html_id'         => sanitize_html_class( self::text( $raw, 'html_id' ) ),
		);
		foreach ( array( 'submit_label', 'success_message' ) as $name ) {
			if ( '' === $clean[ $name ] ) {
				$clean[ $name ] = $defaults[ $name ];
			}
		}
		foreach ( array( 'form_class', 'field_class', 'full_class', 'button_class', 'success_class', 'error_class' ) as $name ) {
			$clean[ $name ] = implode( ' ', array_filter( array_map( 'sanitize_html_class', explode( ' ', self::text( $raw, $name ) ) ) ) );
		}
		return $clean;
	}

	/**
	 * Page to open after sending, set by the first dropdown answer that has one.
	 *
	 * @param array $form    Form.
	 * @param array $answers Clean answers.
	 * @return string Full address, or ''.
	 */
	public static function redirect_url( array $form, array $answers ) {
		$values = array_column( $answers, 'value', 'key' );
		foreach ( self::fields( $form ) as $field ) {
			foreach ( $field['options'] as $option ) {
				if ( ! empty( $option['url'] ) && $option['value'] === ( $values[ $field['key'] ] ?? '' ) ) {
					return '/' === $option['url'][0] ? home_url( $option['url'] ) : $option['url'];
				}
			}
		}
		return '';
	}

	/**
	 * A page of this site as "/path/", or a full http(s) address. Paths are
	 * stored without the domain, so they survive a move to another one.
	 *
	 * @param string $url Typed address.
	 * @return string
	 */
	private static function clean_url( $url ) {
		if ( '' === $url || preg_match( '#^https?://#i', $url ) ) {
			return esc_url_raw( $url, array( 'http', 'https' ) );
		}
		return esc_url_raw( '/' . ltrim( $url, '/\\' ) );
	}

	/**
	 * Turns text into a key: small letters, digits, _ and -.
	 *
	 * @param string $text Typed key or label.
	 * @return string Key, or '' when nothing usable is left.
	 */
	private static function clean_key( $text ) {
		$key = preg_replace( '/[^a-z0-9_-]+/', '_', strtolower( remove_accents( $text ) ) );
		return trim( substr( trim( $key, '_-' ), 0, self::KEY_LENGTH ), '_-' );
	}

	/**
	 * A single-line text value from an untrusted array.
	 *
	 * @param mixed  $source Array to read.
	 * @param string $name   Key.
	 * @return string
	 */
	private static function text( $source, $name ) {
		return is_array( $source ) && isset( $source[ $name ] ) && is_string( $source[ $name ] ) ? sanitize_text_field( $source[ $name ] ) : '';
	}

	/**
	 * Shortcode key for a new form.
	 *
	 * @param string $title Form title.
	 * @return string
	 */
	private static function unique_key( $title ) {
		$base = trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( remove_accents( $title ) ) ), '-' );
		$base = substr( $base, 0, 50 );
		// Digits alone would read as an ID in the shortcode.
		if ( '' === $base || ctype_digit( $base ) ) {
			$base = rtrim( 'form-' . $base, '-' );
		}
		$key = $base;
		for ( $n = 2; self::find_by_ref( $key ); $n++ ) {
			$key = $base . '-' . $n;
		}
		return $key;
	}

	/**
	 * Turns a table row into a form.
	 *
	 * @param array $row Table row.
	 * @return array
	 */
	private static function hydrate( array $row ) {
		$definition = json_decode( $row['definition'], true );
		$settings   = json_decode( $row['settings'], true );

		$row['id']         = (int) $row['id'];
		$row['definition'] = is_array( $definition ) && isset( $definition['steps'] ) ? $definition : array(
			'version' => self::DEFINITION_VERSION,
			'steps'   => array(),
		);
		$row['settings']   = wp_parse_args( is_array( $settings ) ? $settings : array(), self::default_settings() );
		return $row;
	}
}
