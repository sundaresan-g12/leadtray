<?php
/**
 * Notification emails.
 *
 * @package LeadTray
 */

namespace LeadTray;

defined( 'ABSPATH' ) || exit;

/**
 * Emails new leads to the address in the settings, and tests that this works.
 */
final class Mailer {

	/**
	 * Sends the notification.
	 *
	 * @param array $lead Lead.
	 * @return string sent, failed or off.
	 */
	public static function notify( array $lead ) {
		$to = Settings::get( 'notify_email' );
		if ( ! is_email( $to ) ) {
			return 'off';
		}

		// The sender's name keeps mail apps from stacking different leads into one conversation.
		/* translators: 1: site name, 2: who sent the form, 3: form title. */
		$subject = sprintf( __( '[%1$s] New lead: %2$s (%3$s)', 'leadtray' ), self::site_name(), self::sender( $lead ), $lead['form_title'] );

		$lines = array();
		foreach ( $lead['answers'] as $answer ) {
			$lines[] = $answer['label'] . ': ' . ( '' !== $answer['display'] ? $answer['display'] : '-' );
		}
		$lines[] = '';
		if ( '' !== $lead['page_url'] ) {
			/* translators: %s: page address. */
			$lines[] = sprintf( __( 'Sent from: %s', 'leadtray' ), $lead['page_url'] );
		}
		// With "Google Sheet only" the lead soon leaves the website.
		$link = 'sheet' === Sheets::mode() ? Sheets::link() : admin_url( 'admin.php?page=leadtray&lead=' . $lead['id'] );
		/* translators: %s: link to the lead. */
		$lines[] = sprintf( __( 'View this lead: %s', 'leadtray' ), $link );

		$headers = is_email( $lead['email'] ) ? array( 'Reply-To: ' . $lead['email'] ) : array();

		return self::send( $to, $subject, $lines, self::lead_html( $lead, $link ), $headers ) ? 'sent' : 'failed';
	}

	/**
	 * Sends a test email.
	 *
	 * @param string $to Valid email address.
	 * @return bool Whether the website handed it over for delivery.
	 */
	public static function test( $to ) {
		$site = self::site_name();
		/* translators: %s: site name. */
		$text = sprintf( __( 'This is a test from %s. New leads can reach you at this address.', 'leadtray' ), $site );
		return self::send(
			$to,
			/* translators: %s: site name. */
			sprintf( __( '[%s] LeadTray test email', 'leadtray' ), $site ),
			array( $text, '', home_url( '/' ) ),
			self::layout( __( 'Test email', 'leadtray' ), __( 'It works', 'leadtray' ), $text, '<p style="margin:0;font-size:16px;line-height:1.6;color:#111827">' . esc_html( $text ) . '</p>' )
		);
	}

	/**
	 * Who sent the form: the name, else the email address, else the form's title.
	 *
	 * @param array $lead Lead.
	 * @return string
	 */
	private static function sender( array $lead ) {
		foreach ( $lead['answers'] as $answer ) {
			if ( 'text' === $answer['type'] && '' !== $answer['display'] && false !== strpos( $answer['key'], 'name' ) ) {
				return $answer['display'];
			}
		}
		return '' !== $lead['email'] ? $lead['email'] : $lead['form_title'];
	}

	/**
	 * A phone number as a link target, without its extension.
	 *
	 * @param string $phone Phone number.
	 * @return string
	 */
	private static function tel( $phone ) {
		$phone = preg_split( '/[ext#]/i', $phone )[0];
		return ( '+' === substr( trim( $phone ), 0, 1 ) ? '+' : '' ) . preg_replace( '/\D/', '', $phone );
	}

	/**
	 * Name, colour and logo at the top of emails.
	 *
	 * @return array
	 */
	private static function brand() {
		$defaults = array(
			'name'       => self::site_name(),
			'color'      => '#2563EB',
			'logo'       => '',
			'logo_width' => 160,
		);
		/**
		 * Filters the look of emails. Email apps do not show SVG: use a PNG or JPG
		 * logo. Buttons have white text, so choose a colour that is dark enough.
		 *
		 * @param array $brand name, color (#rrggbb), logo (full address) and logo_width (pixels).
		 */
		$brand          = wp_parse_args( apply_filters( 'leadtray_email_brand', $defaults ), $defaults );
		$color          = sanitize_hex_color( $brand['color'] );
		$brand['color'] = $color ? $color : $defaults['color'];
		return $brand;
	}

	/**
	 * A lead as HTML.
	 *
	 * @param array  $lead Lead.
	 * @param string $link Where to view the lead.
	 * @return string
	 */
	private static function lead_html( array $lead, $link ) {
		$color = self::brand()['color'];
		$style = 'color:' . $color . ';text-decoration:underline';
		$rows  = '';
		$phone = '';
		foreach ( $lead['answers'] as $answer ) {
			$value = esc_html( $answer['display'] );
			if ( '' === $answer['display'] ) {
				$value = '<span style="color:#667085;font-weight:400">' . esc_html__( 'Not given', 'leadtray' ) . '</span>';
			} elseif ( 'email' === $answer['type'] ) {
				$value = sprintf( '<a href="%s" style="%s">%s</a>', esc_url( 'mailto:' . $answer['value'] ), $style, $value );
			} elseif ( 'tel' === $answer['type'] ) {
				$phone = '' !== $phone ? $phone : $answer['value'];
				$value = sprintf( '<a href="%s" style="%s">%s</a>', esc_url( 'tel:' . self::tel( $answer['value'] ) ), $style, $value );
			} elseif ( 'url' === $answer['type'] ) {
				$value = sprintf( '<a href="%s" style="%s">%s</a>', esc_url( $answer['value'], array( 'http', 'https' ) ), $style, $value );
			} else {
				$value = nl2br( $value );
			}
			$rows .= sprintf(
				'<tr><td style="padding:14px 0;border-top:1px solid #E4E9F1"><div style="font-size:13px;line-height:1.4;color:#667085">%s</div><div style="margin-top:3px;font-size:16px;line-height:1.5;font-weight:600;color:#111827;word-break:break-word">%s</div></td></tr>',
				esc_html( $answer['label'] ),
				$value
			);
		}

		$buttons = '';
		if ( is_email( $lead['email'] ) ) {
			$buttons .= self::button( 'mailto:' . $lead['email'], __( 'Reply by email', 'leadtray' ), '#FFFFFF', $color, $color );
		}
		if ( '' !== $phone ) {
			$buttons .= self::button( 'tel:' . self::tel( $phone ), __( 'Call', 'leadtray' ), $color, '#FFFFFF', $color );
		}

		/* translators: 1: date, 2: time. */
		$when = sprintf( __( '%1$s at %2$s', 'leadtray' ), get_date_from_gmt( $lead['created_at'], get_option( 'date_format' ) ), get_date_from_gmt( $lead['created_at'], get_option( 'time_format' ) ) );
		/* translators: %s: date and time. */
		$foot = esc_html( sprintf( __( 'Received %s', 'leadtray' ), $when ) );
		if ( '' !== $lead['page_url'] ) {
			$foot .= '<br>' . sprintf(
				/* translators: %s: page address. */
				esc_html__( 'Sent from: %s', 'leadtray' ),
				sprintf( '<a href="%s" style="color:#667085;word-break:break-all">%s</a>', esc_url( $lead['page_url'] ), esc_html( $lead['page_url'] ) )
			);
		}

		$body = ( '' !== $buttons ? '<div style="margin:0 0 18px">' . $buttons . '</div>' : '' )
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">' . $rows . '</table>'
			. '<p style="margin:0;padding:18px 0 0;border-top:1px solid #E4E9F1;font-size:13px;line-height:1.6;color:#667085">' . $foot . '</p>'
			. sprintf( '<p style="margin:14px 0 0;font-size:14px;line-height:1.6"><a href="%s" style="%s">%s</a></p>', esc_url( $link ), $style, esc_html__( 'View this lead', 'leadtray' ) );

		$contact = implode( ' · ', array_filter( array( $lead['email'], $phone ) ) );
		return self::layout( $lead['form_title'], self::sender( $lead ), $contact, $body );
	}

	/**
	 * A button. Email apps need the size on the link and the colour on its cell.
	 *
	 * @param string $url    Address.
	 * @param string $label  Text.
	 * @param string $text   Text colour.
	 * @param string $fill   Background colour.
	 * @param string $border Border colour.
	 * @return string
	 */
	private static function button( $url, $label, $text, $fill, $border ) {
		return sprintf(
			'<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="display:inline-table;margin:0 8px 8px 0;border-collapse:separate"><tr><td bgcolor="%1$s" style="border:1px solid %2$s;border-radius:8px;background:%1$s"><a href="%3$s" style="display:inline-block;padding:12px 20px;font-size:15px;line-height:20px;font-weight:600;color:%4$s;text-decoration:none">%5$s</a></td></tr></table>',
			esc_attr( $fill ),
			esc_attr( $border ),
			esc_url( $url ),
			esc_attr( $text ),
			esc_html( $label )
		);
	}

	/**
	 * The frame around every email. Tables and inline styles, because email
	 * apps ignore much of modern CSS.
	 *
	 * @param string $eyebrow Small line above the title.
	 * @param string $title   Title.
	 * @param string $preview Text shown next to the subject in the inbox.
	 * @param string $body    Escaped HTML.
	 * @return string
	 */
	private static function layout( $eyebrow, $title, $preview, $body ) {
		$brand = self::brand();
		$name  = esc_html( $brand['name'] );
		if ( '' !== $brand['logo'] ) {
			// The name shows in this style while images are blocked.
			$name = sprintf(
				'<img src="%s" width="%d" alt="%s" style="display:block;width:%2$dpx;max-width:100%%;height:auto;border:0;font-size:20px;font-weight:700;color:#111827">',
				esc_url( $brand['logo'] ),
				absint( $brand['logo_width'] ),
				esc_attr( $brand['name'] )
			);
		}
		return '<!DOCTYPE html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"' . ( is_rtl() ? ' dir="rtl"' : '' ) . '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light"><meta name="supported-color-schemes" content="light"><title>' . esc_html( $title ) . '</title></head>'
			. '<body style="margin:0;padding:0;background:#F3F6FB">'
			. '<div style="display:none;max-height:0;overflow:hidden;opacity:0">' . esc_html( $preview ) . '</div>'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#F3F6FB" style="background:#F3F6FB;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif"><tr><td align="center" style="padding:24px 12px">'
			. '<table role="presentation" width="560" cellpadding="0" cellspacing="0" border="0" bgcolor="#FFFFFF" style="width:100%;max-width:560px;background:#FFFFFF;border:1px solid #E4E9F1;border-radius:14px;border-collapse:separate;text-align:start">'
			. '<tr><td style="padding:22px 28px;border-bottom:1px solid #E4E9F1;font-size:20px;line-height:1.3;font-weight:700;color:#111827">' . $name . '</td></tr>'
			. '<tr><td style="padding:26px 28px 28px">'
			. '<p style="margin:0 0 6px;font-size:14px;line-height:1.4;font-weight:600;color:' . $brand['color'] . '">' . esc_html( $eyebrow ) . '</p>'
			. '<h1 style="margin:0 0 20px;font-size:26px;line-height:1.25;font-weight:700;color:#111827;word-break:break-word">' . esc_html( $title ) . '</h1>'
			. $body
			. '</td></tr></table></td></tr></table></body></html>';
	}

	/**
	 * Sends an email. A broken mail setup must not show an error, least of all
	 * to a visitor whose lead is already saved.
	 *
	 * @param string   $to      Address.
	 * @param string   $subject Subject.
	 * @param string[] $lines   Lines of text, for apps that do not show HTML.
	 * @param string   $html    The same as HTML.
	 * @param string[] $headers Headers.
	 * @return bool
	 */
	private static function send( $to, $subject, array $lines, $html, array $headers = array() ) {
		$text = static function ( $mail ) use ( $lines ) {
			$mail->AltBody = implode( "\n", $lines ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer's name.
		};
		add_action( 'phpmailer_init', $text );
		try {
			$headers[] = 'Content-Type: text/html; charset=UTF-8';
			return (bool) wp_mail( $to, $subject, $html, $headers );
		} catch ( \Throwable $e ) {
			return false;
		} finally {
			remove_action( 'phpmailer_init', $text );
		}
	}

	/**
	 * Name of the website as plain text.
	 *
	 * @return string
	 */
	private static function site_name() {
		return wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );
	}
}
