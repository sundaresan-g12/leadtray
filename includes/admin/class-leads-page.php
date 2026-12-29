<?php
/**
 * Leads page.
 *
 * @package LeadTray
 */

namespace LeadTray\Admin;

use LeadTray\Forms;
use LeadTray\Google_Account;
use LeadTray\Leads;
use LeadTray\Sheets;

defined( 'ABSPATH' ) || exit;

/**
 * Lists leads, shows one, deletes.
 */
final class Leads_Page {

	const PER_PAGE = 20;

	/**
	 * Longest text shown for one lead in the list.
	 */
	const NAME_LENGTH    = 80;
	const SUMMARY_LENGTH = 110;

	/**
	 * Deletes leads, then returns to the list.
	 *
	 * @return void
	 */
	public static function handle() {
		Admin::require_access();

		if ( isset( $_GET['action'], $_GET['lead'] ) && 'delete' === $_GET['action'] ) {
			$ids = array( absint( $_GET['lead'] ) );
			check_admin_referer( 'leadtray_delete_lead_' . $ids[0] );
		} elseif ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && 'delete' === ( $_POST['action'] ?? '' ) ) {
			check_admin_referer( 'leadtray_delete_leads' );
			$ids = isset( $_POST['leads'] ) && is_array( $_POST['leads'] ) ? array_map( 'absint', $_POST['leads'] ) : array();
		} else {
			return;
		}

		wp_safe_redirect( Admin::url( 'leadtray', array( 'deleted' => Leads::delete( $ids ) ) + self::position() ) );
		exit;
	}

	/**
	 * Prints the page.
	 *
	 * @return void
	 */
	public static function render() {
		Admin::require_access();
		Admin::header( 'leadtray' );
		echo '<div class="wrap leadtray-page">';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only chooses what to show.
		if ( isset( $_GET['lead'] ) ) {
			self::render_lead( absint( $_GET['lead'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		} else {
			self::render_list();
		}
		echo '</div>';
	}

	/**
	 * The form filter and page number of the list, for links that return to it.
	 *
	 * @return array
	 */
	private static function position() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only chooses what to show.
		return array_filter(
			array(
				'form_id' => absint( $_GET['form_id'] ?? 0 ),
				'paged'   => absint( $_GET['paged'] ?? 0 ),
			)
		);
		// phpcs:enable
	}

	/**
	 * Prints the list.
	 *
	 * @return void
	 */
	private static function render_list() {
		$position = self::position();
		$form_id  = $position['form_id'] ?? 0;
		$counts   = Leads::counts();
		$all      = array_sum( array_column( $counts, 'total' ) );
		$total    = $form_id ? ( $counts[ $form_id ]['total'] ?? 0 ) : $all;
		$pages    = max( 1, (int) ceil( $total / self::PER_PAGE ) );
		$page     = min( $pages, max( 1, $position['paged'] ?? 1 ) );
		$leads    = Leads::page( $form_id, self::PER_PAGE, $page );
		$latest   = Leads::page( 0, 1, 1 );
		?>
		<div class="leadtray-title">
			<div>
				<h1><?php esc_html_e( 'Leads', 'leadtray' ); ?></h1>
				<p><?php esc_html_e( 'Answers sent through your forms, newest first.', 'leadtray' ); ?></p>
			</div>
		</div>
		<hr class="wp-header-end">
		<?php
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks a fixed message.
		$deleted = isset( $_GET['deleted'] ) ? absint( $_GET['deleted'] ) : null;
		if ( null !== $deleted ) {
			/* translators: %s: number of leads. */
			Admin::notice( 'success', sprintf( _n( '%s lead deleted.', '%s leads deleted.', $deleted, 'leadtray' ), number_format_i18n( $deleted ) ) );
		}
		if ( $latest && 'failed' === $latest[0]['email_status'] ) :
			?>
			<div class="leadtray-alert">
				<?php Admin::icon( 'warning' ); ?>
				<p><strong><?php esc_html_e( 'The latest notification email was not sent.', 'leadtray' ); ?></strong> <?php esc_html_e( 'Your leads are still saved here.', 'leadtray' ); ?> <?php self::settings_link(); ?></p>
			</div>
			<?php
		endif;

		$mode    = Sheets::mode();
		$waiting = 'site' === $mode ? 0 : Leads::count_waiting();
		$error   = (string) get_option( Sheets::ERROR_OPTION, '' );
		if ( $waiting && '' !== $error ) :
			?>
			<div class="leadtray-alert">
				<?php Admin::icon( 'warning' ); ?>
				<?php /* translators: %s: number of leads. */ ?>
				<p><strong><?php echo esc_html( sprintf( _n( '%s lead is not in your Google Sheet yet.', '%s leads are not in your Google Sheet yet.', $waiting, 'leadtray' ), number_format_i18n( $waiting ) ) ); ?></strong> <?php echo esc_html( Google_Account::message( $error ) ); ?> <?php self::settings_link(); ?></p>
			</div>
			<?php
		elseif ( 'sheet' === $mode ) :
			?>
			<div class="leadtray-alert leadtray-alert--info">
				<?php Admin::icon( 'check' ); ?>
				<p><strong><?php esc_html_e( 'New leads go to your Google Sheet only.', 'leadtray' ); ?></strong> <a href="<?php echo esc_url( Sheets::link() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open the sheet', 'leadtray' ); ?></a></p>
			</div>
			<?php
		endif;

		if ( ! $leads ) {
			if ( $all ) {
				echo '<div class="leadtray-toolbar">';
				self::render_filter( $form_id, $counts, $all );
				echo '</div>';
			}
			?>
			<div class="leadtray-empty">
				<span class="leadtray-empty__mark"><?php Admin::icon( 'tray' ); ?></span>
				<h2><?php 'sheet' === $mode ? esc_html_e( 'No leads here', 'leadtray' ) : esc_html_e( 'No leads yet', 'leadtray' ); ?></h2>
				<p><?php 'sheet' === $mode ? esc_html_e( 'Only leads that still wait for your Google Sheet appear here.', 'leadtray' ) : esc_html_e( 'They appear here as soon as someone sends a form. Put a form on a page to start.', 'leadtray' ); ?></p>
				<a class="leadtray-btn leadtray-btn--primary" href="<?php echo esc_url( Admin::url( 'leadtray-forms' ) ); ?>"><?php esc_html_e( 'Go to forms', 'leadtray' ); ?></a>
			</div>
			<?php
			return;
		}

		$here = array_filter(
			array(
				'form_id' => $form_id,
				'paged'   => $page > 1 ? $page : 0,
			)
		);
		?>
		<form method="post" action="<?php echo esc_url( Admin::url( 'leadtray', $here ) ); ?>" id="leadtray-leads">
			<?php wp_nonce_field( 'leadtray_delete_leads' ); ?>
			<div class="leadtray-toolbar">
				<?php self::render_filter( $form_id, $counts, $all ); ?>
				<div class="leadtray-selection">
					<?php /* translators: %s: number of leads. */ ?>
					<strong aria-live="polite" data-leadtray-count="<?php esc_attr_e( '%s selected', 'leadtray' ); ?>"></strong>
					<button type="reset" class="leadtray-btn"><?php esc_html_e( 'Clear', 'leadtray' ); ?></button>
					<button type="submit" class="leadtray-btn leadtray-btn--danger" name="action" value="delete"
						data-leadtray-one="<?php esc_attr_e( 'Delete this lead?', 'leadtray' ); ?>"
						data-leadtray-many="<?php /* translators: %s: number of leads. */ esc_attr_e( 'Delete %s leads?', 'leadtray' ); ?>"
						data-leadtray-warning="<?php esc_attr_e( 'This cannot be undone.', 'leadtray' ); ?>"><?php esc_html_e( 'Delete selected', 'leadtray' ); ?></button>
				</div>
			</div>
			<?php // The roles keep this a table for screen readers when small screens show it as cards. ?>
			<table class="leadtray-table leadtray-leads" role="table">
				<thead role="rowgroup">
					<tr role="row">
						<th scope="col" role="columnheader"><input type="checkbox" data-leadtray-all aria-label="<?php esc_attr_e( 'Select all leads on this page', 'leadtray' ); ?>"></th>
						<th scope="col" role="columnheader"><?php esc_html_e( 'Lead', 'leadtray' ); ?></th>
						<th scope="col" role="columnheader"><?php esc_html_e( 'Other answers', 'leadtray' ); ?></th>
						<th scope="col" role="columnheader"><?php esc_html_e( 'Form', 'leadtray' ); ?></th>
						<th scope="col" role="columnheader"><?php esc_html_e( 'Received', 'leadtray' ); ?></th>
						<th scope="col" role="columnheader"><?php esc_html_e( 'Email to you', 'leadtray' ); ?></th>
						<th scope="col" role="columnheader"><?php esc_html_e( 'Actions', 'leadtray' ); ?></th>
					</tr>
				</thead>
				<tbody role="rowgroup">
					<?php
					foreach ( $leads as $lead ) {
						self::render_row( $lead, $here );
					}
					?>
				</tbody>
			</table>
		</form>
		<div class="leadtray-foot">
			<?php /* translators: %s: number of leads. */ ?>
			<span><?php echo esc_html( sprintf( _n( '%s lead', '%s leads', $total, 'leadtray' ), number_format_i18n( $total ) ) ); ?></span>
			<?php if ( $pages > 1 ) : ?>
				<nav aria-label="<?php esc_attr_e( 'Pages', 'leadtray' ); ?>">
					<?php
					echo wp_kses_post(
						paginate_links(
							array(
								'base'      => add_query_arg( 'paged', '%#%', Admin::url( 'leadtray', $form_id ? array( 'form_id' => $form_id ) : array() ) ),
								'format'    => '',
								'current'   => $page,
								'total'     => $pages,
								'prev_text' => __( 'Previous', 'leadtray' ),
								'next_text' => __( 'Next', 'leadtray' ),
							)
						)
					);
					?>
				</nav>
			<?php endif; ?>
		</div>
		<?php
		Admin::delete_dialog( __( 'Cancel', 'leadtray' ), __( 'Delete for good', 'leadtray' ) );
	}

	/**
	 * Prints the links that filter by form.
	 *
	 * @param int     $current Form shown, or 0 for all.
	 * @param array[] $counts  Leads per form.
	 * @param int     $all     Number of all leads.
	 * @return void
	 */
	private static function render_filter( $current, array $counts, $all ) {
		$views = array(
			0 => array(
				'title' => __( 'All forms', 'leadtray' ),
				'total' => $all,
			),
		) + $counts;
		echo '<nav class="leadtray-filter" aria-label="' . esc_attr__( 'Filter by form', 'leadtray' ) . '">';
		foreach ( $views as $form_id => $view ) {
			printf(
				'<a href="%s"%s>%s <span>%s</span></a>',
				esc_url( Admin::url( 'leadtray', $form_id ? array( 'form_id' => $form_id ) : array() ) ),
				$current === $form_id ? ' aria-current="page"' : '',
				esc_html( $view['title'] ),
				esc_html( number_format_i18n( $view['total'] ) )
			);
		}
		echo '</nav>';
	}

	/**
	 * Prints one lead in the list.
	 *
	 * @param array $lead Lead.
	 * @param array $here Filter and page number to return to.
	 * @return void
	 */
	private static function render_row( array $lead, array $here ) {
		$name     = self::name( $lead );
		$url      = Admin::url( 'leadtray', array( 'lead' => $lead['id'] ) + $here );
		$received = strtotime( $lead['created_at'] . ' UTC' );
		?>
		<tr role="row">
			<td role="cell" class="leadtray-leads__select">
				<?php /* translators: %s: lead name. */ ?>
				<input type="checkbox" name="leads[]" value="<?php echo esc_attr( $lead['id'] ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Select %s', 'leadtray' ), $name ) ); ?>">
			</td>
			<th scope="row" role="rowheader" class="leadtray-leads__name">
				<a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $name ); ?></a>
				<?php if ( '' !== $lead['email'] ) : ?>
					<small><a href="<?php echo esc_url( 'mailto:' . $lead['email'] ); ?>"><?php echo esc_html( $lead['email'] ); ?></a></small>
				<?php endif; ?>
			</th>
			<td role="cell" class="leadtray-leads__answers"><?php echo esc_html( self::summary( $lead ) ); ?></td>
			<td role="cell" class="leadtray-leads__form"><?php echo esc_html( $lead['form_title'] ); ?></td>
			<td role="cell" class="leadtray-leads__date">
				<?php echo esc_html( wp_date( get_option( 'date_format' ), $received ) ); ?>
				<small><?php echo esc_html( wp_date( get_option( 'time_format' ), $received ) ); ?></small>
			</td>
			<td role="cell" class="leadtray-leads__status"><?php self::render_status( $lead['email_status'], true ); ?></td>
			<td role="cell" class="leadtray-leads__actions">
				<div>
					<?php /* translators: %s: lead name. */ ?>
					<a class="leadtray-btn" href="<?php echo esc_url( $url ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'View %s', 'leadtray' ), $name ) ); ?>"><?php esc_html_e( 'View', 'leadtray' ); ?></a>
					<?php self::render_delete( $lead['id'], $name, __( 'Delete', 'leadtray' ), $here ); ?>
				</div>
			</td>
		</tr>
		<?php
	}

	/**
	 * Prints one lead.
	 *
	 * @param int $id Lead ID.
	 * @return void
	 */
	private static function render_lead( $id ) {
		$lead = Leads::find( $id );
		$here = self::position();
		?>
		<a class="leadtray-back" href="<?php echo esc_url( Admin::url( 'leadtray', $here ) ); ?>"><?php Admin::icon( 'back' ); ?><?php esc_html_e( 'All leads', 'leadtray' ); ?></a>
		<?php if ( ! $lead ) : ?>
			<div class="leadtray-title">
				<div>
					<h1><?php esc_html_e( 'Lead not found', 'leadtray' ); ?></h1>
					<p><?php esc_html_e( 'This lead does not exist. It may have been deleted.', 'leadtray' ); ?></p>
				</div>
			</div>
			<hr class="wp-header-end">
			<?php
			return;
		endif;

		$name = self::name( $lead );
		$form = Forms::find( $lead['form_id'] );
		?>
		<div class="leadtray-title">
			<div>
				<h1><?php echo esc_html( $name ); ?></h1>
				<?php /* translators: %s: date and time. */ ?>
				<p><?php echo esc_html( sprintf( __( 'Received %s', 'leadtray' ), Admin::date( $lead['created_at'] ) ) ); ?></p>
			</div>
			<div class="leadtray-title__actions">
				<?php if ( '' !== $lead['email'] ) : ?>
					<a class="leadtray-btn leadtray-btn--primary" href="<?php echo esc_url( 'mailto:' . $lead['email'] ); ?>"><?php Admin::icon( 'mail' ); ?><?php esc_html_e( 'Reply by email', 'leadtray' ); ?></a>
				<?php endif; ?>
				<?php self::render_delete( $lead['id'], $name, __( 'Delete lead', 'leadtray' ), $here ); ?>
			</div>
		</div>
		<hr class="wp-header-end">

		<div class="leadtray-lead">
			<section class="leadtray-lead__answers">
				<h2><?php esc_html_e( 'Answers', 'leadtray' ); ?></h2>
				<dl>
					<?php foreach ( $lead['answers'] as $answer ) : ?>
						<div>
							<dt><?php echo esc_html( $answer['label'] ); ?></dt>
							<dd><?php self::render_answer( $answer ); ?></dd>
						</div>
					<?php endforeach; ?>
				</dl>
			</section>
			<section class="leadtray-lead__details">
				<h2><?php esc_html_e( 'Details', 'leadtray' ); ?></h2>
				<dl>
					<div>
						<dt><?php esc_html_e( 'Form', 'leadtray' ); ?></dt>
						<dd>
							<?php
							if ( $form ) {
								$form_url = Admin::url(
									'leadtray-forms',
									array(
										'action' => 'edit',
										'form'   => $form['id'],
									)
								);
								printf( '<a href="%s">%s</a>', esc_url( $form_url ), esc_html( $lead['form_title'] ) );
							} else {
								echo esc_html( $lead['form_title'] );
							}
							?>
						</dd>
					</div>
					<?php if ( '' !== $lead['page_url'] ) : ?>
						<div>
							<dt><?php esc_html_e( 'Sent from page', 'leadtray' ); ?></dt>
							<dd><a href="<?php echo esc_url( $lead['page_url'] ); ?>"><?php echo esc_html( $lead['page_url'] ); ?></a></dd>
						</div>
					<?php endif; ?>
					<div>
						<dt><?php esc_html_e( 'Email to you', 'leadtray' ); ?></dt>
						<dd>
							<?php self::render_status( $lead['email_status'] ); ?>
							<?php if ( 'failed' === $lead['email_status'] ) : ?>
								<p><?php esc_html_e( 'This lead is saved, but the email about it did not go out.', 'leadtray' ); ?> <?php self::settings_link(); ?></p>
							<?php endif; ?>
						</dd>
					</div>
					<?php if ( '' !== $lead['sheet_status'] ) : ?>
						<div>
							<dt><?php esc_html_e( 'Google Sheet', 'leadtray' ); ?></dt>
							<dd>
								<?php if ( Sheets::SENT === $lead['sheet_status'] ) : ?>
									<span class="leadtray-status leadtray-status--sent"><?php Admin::icon( 'check' ); ?><span><?php esc_html_e( 'Added', 'leadtray' ); ?></span></span>
								<?php else : ?>
									<span class="leadtray-status"><span><?php esc_html_e( 'Waiting', 'leadtray' ); ?></span></span>
								<?php endif; ?>
							</dd>
						</div>
					<?php endif; ?>
				</dl>
			</section>
		</div>
		<?php
		Admin::delete_dialog( __( 'Cancel', 'leadtray' ), __( 'Delete for good', 'leadtray' ) );
	}

	/**
	 * Prints one answer.
	 *
	 * @param array $answer Saved answer.
	 * @return void
	 */
	private static function render_answer( array $answer ) {
		$text = $answer['display'];
		if ( '' === $text ) {
			echo '<span class="leadtray-muted">' . esc_html__( 'No answer', 'leadtray' ) . '</span>';
			return;
		}
		switch ( $answer['type'] ) {
			case 'email':
				?>
				<div class="leadtray-copy">
					<a href="<?php echo esc_url( 'mailto:' . $answer['value'] ); ?>"><?php echo esc_html( $text ); ?></a>
					<?php Admin::copy_button( $answer['value'] ); ?>
				</div>
				<?php
				break;
			case 'url':
				printf( '<a href="%s" target="_blank" rel="noopener noreferrer nofollow">%s</a>', esc_url( $answer['value'], array( 'http', 'https' ) ), esc_html( $text ) );
				break;
			case 'textarea':
				echo nl2br( esc_html( $text ) );
				break;
			default:
				echo esc_html( $text );
		}
	}

	/**
	 * Prints a link that deletes a lead after asking.
	 *
	 * @param int    $id   Lead ID.
	 * @param string $name Lead name.
	 * @param string $text Link text.
	 * @param array  $here Filter and page number to return to.
	 * @return void
	 */
	private static function render_delete( $id, $name, $text, array $here ) {
		$args = array(
			'action' => 'delete',
			'lead'   => $id,
		);
		printf(
			'<a class="leadtray-btn leadtray-btn--delete" href="%1$s" aria-label="%2$s" data-leadtray-delete="%3$s" data-leadtray-warning="%4$s">%5$s</a>',
			esc_url( wp_nonce_url( Admin::url( 'leadtray', $args + $here ), 'leadtray_delete_lead_' . $id ) ),
			/* translators: %s: lead name. */
			esc_attr( sprintf( __( 'Delete %s', 'leadtray' ), $name ) ),
			/* translators: %s: lead name. */
			esc_attr( sprintf( __( 'Delete %s?', 'leadtray' ), $name ) ),
			esc_attr__( 'The lead and its answers will be removed. This cannot be undone.', 'leadtray' ),
			esc_html( $text )
		);
	}

	/**
	 * Prints whether the notification email went out.
	 *
	 * @param string $status  Stored status.
	 * @param bool   $in_list Small screens have no column heading, so name it there.
	 * @return void
	 */
	private static function render_status( $status, $in_list = false ) {
		$labels = array(
			'sent'   => __( 'Sent', 'leadtray' ),
			'failed' => __( 'Not sent', 'leadtray' ),
			'off'    => __( 'Off', 'leadtray' ),
		);
		$known  = isset( $labels[ $status ] );
		echo '<span class="leadtray-status leadtray-status--' . esc_attr( $known ? $status : 'pending' ) . '">';
		if ( 'sent' === $status || 'failed' === $status ) {
			Admin::icon( 'sent' === $status ? 'check' : 'warning' );
		}
		echo '<span>';
		if ( $in_list ) {
			echo '<span class="leadtray-small-only">' . esc_html__( 'Email:', 'leadtray' ) . '</span> ';
		}
		echo esc_html( $known ? $labels[ $status ] : __( 'Not confirmed', 'leadtray' ) ) . '</span></span>';
	}

	/**
	 * Prints the link to the settings.
	 *
	 * @return void
	 */
	private static function settings_link() {
		printf( '<a href="%s">%s</a>', esc_url( Admin::url( 'leadtray-settings' ) ), esc_html__( 'Check the settings', 'leadtray' ) );
	}

	/**
	 * The answer that names a lead: the first that is not an email address.
	 *
	 * @param array $lead Lead.
	 * @return int|string|null Its position in the answers.
	 */
	private static function name_index( array $lead ) {
		foreach ( $lead['answers'] as $index => $answer ) {
			if ( 'email' !== $answer['type'] && '' !== $answer['display'] ) {
				return $index;
			}
		}
		return null;
	}

	/**
	 * Name of a lead.
	 *
	 * @param array $lead Lead.
	 * @return string
	 */
	private static function name( array $lead ) {
		$index = self::name_index( $lead );
		/* translators: %d: lead number. */
		return null === $index ? sprintf( __( 'Lead %d', 'leadtray' ), $lead['id'] ) : self::shorten( $lead['answers'][ $index ]['display'], self::NAME_LENGTH );
	}

	/**
	 * The other answers in one line, without the name and email shown beside it.
	 *
	 * @param array $lead Lead.
	 * @return string
	 */
	private static function summary( array $lead ) {
		$parts = array();
		$name  = self::name_index( $lead );
		foreach ( $lead['answers'] as $index => $answer ) {
			if ( $index !== $name && '' !== $answer['display'] && ! ( 'email' === $answer['type'] && $answer['value'] === $lead['email'] ) ) {
				$parts[] = $answer['display'];
			}
		}
		return self::shorten( implode( ', ', $parts ), self::SUMMARY_LENGTH );
	}

	/**
	 * Cuts a long text.
	 *
	 * @param string $text   Text.
	 * @param int    $length Most characters to keep.
	 * @return string
	 */
	private static function shorten( $text, $length ) {
		return mb_strlen( $text ) > $length ? rtrim( mb_substr( $text, 0, $length ) ) . '…' : $text;
	}
}
