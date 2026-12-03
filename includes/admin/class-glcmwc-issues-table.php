<?php
/**
 * Issues tab.
 *
 * @package GrowthLab_Checkout_Monitor_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * One row per unique error, with bulk Resolve / Ignore / Reopen.
 *
 * @since 1.0.0
 */
final class GLCMWC_Issues_Table extends WP_List_Table {

	/**
	 * Status filter.
	 *
	 * @var string
	 */
	private $status = 'open';

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'issue',
				'plural'   => 'issues',
				'ajax'     => false,
			)
		);

		// Read-only filter, whitelisted.
		$status       = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'open'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$this->status = in_array( $status, array_merge( GLCMWC_Event_Repository::STATUSES, array( 'all' ) ), true ) ? $status : 'open';
	}

	/**
	 * Handle bulk actions before output. Called on load-{page}.
	 *
	 * @return void
	 */
	public static function handle_bulk_action() {
		$map = array(
			'resolve' => 'resolved',
			'ignore'  => 'ignored',
			'reopen'  => 'open',
		);

		$action = '';

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified with check_admin_referer() below before anything changes.
		if ( isset( $_POST['action'] ) && '-1' !== $_POST['action'] ) {
			$action = sanitize_key( wp_unslash( $_POST['action'] ) );
		} elseif ( isset( $_POST['action2'] ) && '-1' !== $_POST['action2'] ) {
			$action = sanitize_key( wp_unslash( $_POST['action2'] ) );
		}

		if ( ! isset( $map[ $action ] ) ) {
			return;
		}

		check_admin_referer( 'bulk-issues' );

		if ( ! current_user_can( GLCMWC_Admin::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'growthlab-checkout-monitor-for-woocommerce' ), '', array( 'response' => 403 ) );
		}

		$ids = isset( $_POST['issue'] ) && is_array( $_POST['issue'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['issue'] ) ) : array();
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		GLCMWC_Event_Repository::set_issue_status( $ids, $map[ $action ] );

		wp_safe_redirect( GLCMWC_Admin_URL::page( 'issues', array( 'glcmwc_notice' => 'updated' ) ) );
		exit;
	}

	/**
	 * Render the tab.
	 *
	 * @return void
	 */
	public static function render_page() {
		$table = new self();
		$table->prepare_items();

		echo '<form method="post">';
		$table->views();
		$table->display();
		echo '</form>';
	}

	/**
	 * Status views.
	 *
	 * @return array
	 */
	protected function get_views() {
		$counts = GLCMWC_Event_Repository::issue_status_counts();
		$labels = array(
			'open'     => __( 'Open', 'growthlab-checkout-monitor-for-woocommerce' ),
			'resolved' => __( 'Resolved', 'growthlab-checkout-monitor-for-woocommerce' ),
			'ignored'  => __( 'Ignored', 'growthlab-checkout-monitor-for-woocommerce' ),
			'all'      => __( 'All', 'growthlab-checkout-monitor-for-woocommerce' ),
		);
		$views  = array();

		foreach ( $labels as $status => $label ) {
			$count            = 'all' === $status ? array_sum( $counts ) : $counts[ $status ];
			$views[ $status ] = sprintf(
				'<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
				esc_url( GLCMWC_Admin_URL::page( 'issues', array( 'status' => $status ) ) ),
				$status === $this->status ? ' class="current" aria-current="page"' : '',
				esc_html( $label ),
				esc_html( number_format_i18n( $count ) )
			);
		}

		return $views;
	}

	/**
	 * Columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		return array(
			'cb'          => '<input type="checkbox" />',
			'message'     => __( 'Error', 'growthlab-checkout-monitor-for-woocommerce' ),
			'source'      => __( 'Source', 'growthlab-checkout-monitor-for-woocommerce' ),
			'event_count' => __( 'Events', 'growthlab-checkout-monitor-for-woocommerce' ),
			'lost'        => __( 'Lost revenue', 'growthlab-checkout-monitor-for-woocommerce' ),
			'first_seen'  => __( 'First seen', 'growthlab-checkout-monitor-for-woocommerce' ),
			'last_seen'   => __( 'Last seen', 'growthlab-checkout-monitor-for-woocommerce' ),
			'status'      => __( 'Status', 'growthlab-checkout-monitor-for-woocommerce' ),
		);
	}

	/**
	 * Sortable columns.
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		return array(
			'event_count' => array( 'event_count', true ),
			'lost'        => array( 'lost', true ),
			'first_seen'  => array( 'first_seen', true ),
			'last_seen'   => array( 'last_seen', true ),
		);
	}

	/**
	 * Bulk actions.
	 *
	 * @return array
	 */
	protected function get_bulk_actions() {
		return array(
			'resolve' => __( 'Mark resolved', 'growthlab-checkout-monitor-for-woocommerce' ),
			'ignore'  => __( 'Ignore', 'growthlab-checkout-monitor-for-woocommerce' ),
			'reopen'  => __( 'Reopen', 'growthlab-checkout-monitor-for-woocommerce' ),
		);
	}

	/**
	 * Load rows.
	 *
	 * @return void
	 */
	public function prepare_items() {
		$per_page = 20;

		// Read-only sorting values, whitelisted in the repository.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'last_seen';
		$order   = isset( $_GET['order'] ) ? sanitize_key( wp_unslash( $_GET['order'] ) ) : 'desc';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$result = GLCMWC_Event_Repository::query_issues(
			array(
				'status'   => 'all' === $this->status ? '' : $this->status,
				'per_page' => $per_page,
				'page'     => $this->get_pagenum(),
				'orderby'  => $orderby,
				'order'    => $order,
			)
		);

		$this->items           = $result['rows'];
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'message' );

		$this->set_pagination_args(
			array(
				'total_items' => $result['total'],
				'per_page'    => $per_page,
			)
		);
	}

	/**
	 * Checkbox column.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_cb( $item ) {
		return '<input type="checkbox" name="issue[]" value="' . esc_attr( $item['fingerprint'] ) . '" />';
	}

	/**
	 * Message column.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_message( $item ) {
		$url  = GLCMWC_Admin_URL::page( 'events', array( 'fingerprint' => $item['fingerprint'] ) );
		$html = '<a class="row-title" href="' . esc_url( $url ) . '">' . esc_html( $item['sample_message'] ) . '</a>';

		if ( '' !== $item['error_code'] ) {
			$html .= '<br /><code>' . esc_html( $item['error_code'] ) . '</code>';
		}

		return $html;
	}

	/**
	 * Default column renderer.
	 *
	 * @param array  $item        Row.
	 * @param string $column_name Column.
	 * @return string
	 */
	protected function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'source':
				return esc_html( GLCMWC_Admin::source_label( $item['source'] ) );
			case 'event_count':
				return esc_html( number_format_i18n( (int) $item['event_count'] ) );
			case 'lost':
				$currency = '' !== $item['currency'] ? $item['currency'] : get_woocommerce_currency();
				return wp_kses_post( wc_price( (float) $item['lost'], array( 'currency' => $currency ) ) );
			case 'first_seen':
			case 'last_seen':
				return esc_html( GLCMWC_Admin::local_time( $item[ $column_name ] ) );
			case 'status':
				return '<span class="glcmwc-status glcmwc-status--' . esc_attr( $item['status'] ) . '">' . esc_html( GLCMWC_Admin::status_label( $item['status'] ) ) . '</span>';
		}

		return '';
	}

	/**
	 * Empty table text.
	 *
	 * @return void
	 */
	public function no_items() {
		esc_html_e( 'No issues here.', 'growthlab-checkout-monitor-for-woocommerce' );
	}
}
