<?php
/**
 * Leads table.
 *
 * @package LeadTray
 */

namespace LeadTray\Admin;

use LeadTray\Leads;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Leads, newest first, in the standard WordPress table.
 */
final class Leads_Table extends \WP_List_Table {

	const PER_PAGE = 20;

	/**
	 * Leads per form.
	 *
	 * @var array[]
	 */
	private $counts = array();

	/**
	 * Sets up the table.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'lead',
				'plural'   => 'leads',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		return array(
			'cb'           => '<input type="checkbox">',
			'lead'         => __( 'Lead', 'leadtray' ),
			'email'        => __( 'Email', 'leadtray' ),
			'form_title'   => __( 'Form', 'leadtray' ),
			'created_at'   => __( 'Received', 'leadtray' ),
			'email_status' => __( 'Notification email', 'leadtray' ),
		);
	}

	/**
	 * Bulk actions.
	 *
	 * @return array
	 */
	protected function get_bulk_actions() {
		return array( 'delete' => __( 'Delete', 'leadtray' ) );
	}

	/**
	 * Form chosen in the filter.
	 *
	 * @return int
	 */
	private function form_id() {
		return absint( $_GET['form_id'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only a filter.
	}

	/**
	 * Loads the leads of the current page.
	 *
	 * @return void
	 */
	public function prepare_items() {
		$this->counts          = Leads::counts();
		$this->_column_headers = array( $this->get_columns(), array(), array(), 'lead' );

		$form_id = $this->form_id();
		$total   = $form_id ? ( $this->counts[ $form_id ]['total'] ?? 0 ) : array_sum( array_column( $this->counts, 'total' ) );
		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => self::PER_PAGE,
			)
		);
		$this->items = Leads::page( $form_id, self::PER_PAGE, $this->get_pagenum() );
	}

	/**
	 * Links that filter by form.
	 *
	 * @return array
	 */
	protected function get_views() {
		$current = $this->form_id();
		$views   = array( 0 => array( __( 'All', 'leadtray' ), array_sum( array_column( $this->counts, 'total' ) ) ) );
		foreach ( $this->counts as $form_id => $form ) {
			$views[ $form_id ] = array( $form['title'], $form['total'] );
		}
		$links = array();
		foreach ( $views as $form_id => $view ) {
			$links[ 'form-' . $form_id ] = sprintf(
				'<a href="%s"%s>%s <span class="count">(%s)</span></a>',
				esc_url( Admin::url( 'leadtray', $form_id ? array( 'form_id' => $form_id ) : array() ) ),
				$current === $form_id ? ' class="current" aria-current="page"' : '',
				esc_html( $view[0] ),
				esc_html( number_format_i18n( $view[1] ) )
			);
		}
		return $links;
	}

	/**
	 * Text of an empty table.
	 *
	 * @return void
	 */
	public function no_items() {
		esc_html_e( 'No leads yet. They appear here as soon as someone sends a form.', 'leadtray' );
	}

	/**
	 * Checkbox.
	 *
	 * @param array $item Lead.
	 * @return string
	 */
	protected function column_cb( $item ) {
		return sprintf( '<input type="checkbox" name="leads[]" value="%d" aria-label="%s">', $item['id'], esc_attr__( 'Select this lead', 'leadtray' ) );
	}

	/**
	 * First answer that is not an email address, linked to the lead.
	 *
	 * @param array $item Lead.
	 * @return string
	 */
	protected function column_lead( $item ) {
		$title = '';
		foreach ( $item['answers'] as $answer ) {
			if ( 'email' !== $answer['type'] && '' !== $answer['display'] ) {
				$title = $answer['display'];
				break;
			}
		}
		/* translators: %d: lead number. */
		$title = '' !== $title ? $title : sprintf( __( 'Lead %d', 'leadtray' ), $item['id'] );
		$title = mb_strlen( $title ) > 80 ? mb_substr( $title, 0, 80 ) . '…' : $title;
		$url   = Admin::url( 'leadtray', array( 'lead' => $item['id'] ) );

		$actions = array(
			'view'   => sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html__( 'View', 'leadtray' ) ),
			'delete' => sprintf(
				'<a class="submitdelete" href="%s" onclick="return confirm(%s)">%s</a>',
				esc_url( Leads_Page::delete_url( $item['id'] ) ),
				esc_attr( wp_json_encode( __( 'Delete this lead for good?', 'leadtray' ) ) ),
				esc_html__( 'Delete', 'leadtray' )
			),
		);
		return sprintf( '<strong><a class="row-title" href="%s">%s</a></strong>', esc_url( $url ), esc_html( $title ) ) . $this->row_actions( $actions );
	}

	/**
	 * Every other column.
	 *
	 * @param array  $item        Lead.
	 * @param string $column_name Column.
	 * @return string
	 */
	protected function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'email':
				return '' !== $item['email'] ? sprintf( '<a href="%s">%s</a>', esc_url( 'mailto:' . $item['email'] ), esc_html( $item['email'] ) ) : '&mdash;';
			case 'created_at':
				return esc_html( Admin::date( $item['created_at'] ) );
			case 'email_status':
				return esc_html( Leads_Page::email_status( $item['email_status'] ) );
			default:
				return esc_html( $item[ $column_name ] ?? '' );
		}
	}
}
