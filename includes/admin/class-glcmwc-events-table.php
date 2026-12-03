<?php
/**
 * Event log tab.
 *
 * @package GrowthLab_Checkout_Monitor_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Every failed attempt, filterable, with a per-session timeline.
 *
 * @since 1.0.0
 */
final class GLCMWC_Events_Table extends WP_List_Table {

	/**
	 * Day ranges offered.
	 *
	 * @var int[]
	 */
	const DAY_CHOICES = array( 1, 7, 30, 90 );

	/**
	 * Active filters.
	 *
	 * @var array
	 */
	private $filters = array();

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'event',
				'plural'   => 'events',
				'ajax'     => false,
			)
		);

		$this->filters = self::read_filters();
	}

	/**
	 * Read and whitelist filters from the query string.
	 *
	 * @return array
	 */
	public static function read_filters() {
		// Read-only filters; each is whitelisted or pattern-checked again in the repository.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$get = function ( $key ) {
			return isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
		};
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$days    = absint( $get( 'days' ) );
		$session = $get( 'session' );

		return array(
			// A session timeline looks across the whole retention period.
			'days'          => '' !== $session ? 90 : ( in_array( $days, self::DAY_CHOICES, true ) ? $days : 7 ),
			'source'        => in_array( $get( 'source' ), GLCMWC_Event_Repository::SOURCES, true ) ? $get( 'source' ) : '',
			'gateway'       => sanitize_key( $get( 'gateway' ) ),
			'checkout_type' => in_array( $get( 'checkout_type' ), array( 'classic', 'block' ), true ) ? $get( 'checkout_type' ) : '',
			'status'        => in_array( $get( 'outcome' ), array( 'recovered', 'lost' ), true ) ? $get( 'outcome' ) : '',
			'fingerprint'   => GLCMWC_Event_Repository::is_fingerprint( $get( 'fingerprint' ) ) ? $get( 'fingerprint' ) : '',
			'session'       => 1 === preg_match( '/^[a-f0-9]{64}$/', $session ) ? $session : '',
		);
	}

	/**
	 * Render the tab.
	 *
	 * @return void
	 */
	public static function render_page() {
		$table = new self();
		$table->prepare_items();
		$table->context_heading();

		echo '<form method="get">';
		echo '<input type="hidden" name="page" value="' . esc_attr( GLCMWC_Admin_URL::SLUG ) . '" />';
		echo '<input type="hidden" name="tab" value="events" />';

		foreach ( array( 'fingerprint', 'session' ) as $key ) {
			if ( '' !== $table->filters[ $key ] ) {
				echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $table->filters[ $key ] ) . '" />';
			}
		}

		$table->display();
		echo '</form>';
	}

	/**
	 * Heading when viewing one issue or one session.
	 *
	 * @return void
	 */
	private function context_heading() {
		$clear = '<a href="' . esc_url( GLCMWC_Admin_URL::page( 'events' ) ) . '">' . esc_html__( 'Show all events', 'growthlab-checkout-monitor-for-woocommerce' ) . '</a>';

		if ( '' !== $this->filters['session'] ) {
			echo '<h2>' . esc_html__( 'Session timeline', 'growthlab-checkout-monitor-for-woocommerce' ) . '</h2>';
			echo '<p>' . esc_html__( 'Every failed attempt by this shopper, oldest first.', 'growthlab-checkout-monitor-for-woocommerce' ) . ' ' . $clear . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.

			return;
		}

		if ( '' !== $this->filters['fingerprint'] ) {
			$issue = GLCMWC_Event_Repository::get_issue( $this->filters['fingerprint'] );

			if ( $issue ) {
				echo '<h2>' . esc_html__( 'Events for issue', 'growthlab-checkout-monitor-for-woocommerce' ) . '</h2>';
				echo '<p><strong>' . esc_html( $issue['sample_message'] ) . '</strong> ' . $clear . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
			}
		}
	}

	/**
	 * Columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		return array(
			'created_at'    => __( 'Time', 'growthlab-checkout-monitor-for-woocommerce' ),
			'message'       => __( 'Error', 'growthlab-checkout-monitor-for-woocommerce' ),
			'source'        => __( 'Source', 'growthlab-checkout-monitor-for-woocommerce' ),
			'gateway'       => __( 'Payment method', 'growthlab-checkout-monitor-for-woocommerce' ),
			'checkout_type' => __( 'Checkout', 'growthlab-checkout-monitor-for-woocommerce' ),
			'cart_total'    => __( 'Cart', 'growthlab-checkout-monitor-for-woocommerce' ),
			'customer_type' => __( 'Customer', 'growthlab-checkout-monitor-for-woocommerce' ),
			'outcome'       => __( 'Outcome', 'growthlab-checkout-monitor-for-woocommerce' ),
		);
	}

	/**
	 * Load rows.
	 *
	 * @return void
	 */
	public function prepare_items() {
		$per_page = 25;
		$args     = $this->filters;

		$args['per_page'] = $per_page;
		$args['page']     = $this->get_pagenum();
		$args['order']    = '' !== $this->filters['session'] ? 'ASC' : 'DESC';

		$result = GLCMWC_Event_Repository::query_events( $args );

		$this->items           = $result['rows'];
		$this->_column_headers = array( $this->get_columns(), array(), array(), 'message' );

		$this->set_pagination_args(
			array(
				'total_items' => $result['total'],
				'per_page'    => $per_page,
			)
		);
	}

	/**
	 * Filter controls and export button above the table.
	 *
	 * @param string $which top or bottom.
	 * @return void
	 */
	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}

		echo '<div class="alignleft actions">';

		if ( '' === $this->filters['session'] ) {
			$this->select(
				'days',
				__( 'Date range', 'growthlab-checkout-monitor-for-woocommerce' ),
				array(
					'1'  => __( 'Last 24 hours', 'growthlab-checkout-monitor-for-woocommerce' ),
					'7'  => __( 'Last 7 days', 'growthlab-checkout-monitor-for-woocommerce' ),
					'30' => __( 'Last 30 days', 'growthlab-checkout-monitor-for-woocommerce' ),
					'90' => __( 'Last 90 days', 'growthlab-checkout-monitor-for-woocommerce' ),
				),
				(string) $this->filters['days'],
				false
			);
		}

		$sources = array();
		foreach ( GLCMWC_Event_Repository::SOURCES as $source ) {
			$sources[ $source ] = GLCMWC_Admin::source_label( $source );
		}
		$this->select( 'source', __( 'All sources', 'growthlab-checkout-monitor-for-woocommerce' ), $sources, $this->filters['source'] );

		$gateways = array();
		foreach ( GLCMWC_Event_Repository::gateways() as $gateway ) {
			$gateways[ $gateway ] = GLCMWC_Admin::gateway_label( $gateway );
		}
		$this->select( 'gateway', __( 'All payment methods', 'growthlab-checkout-monitor-for-woocommerce' ), $gateways, $this->filters['gateway'] );

		$this->select(
			'checkout_type',
			__( 'All checkouts', 'growthlab-checkout-monitor-for-woocommerce' ),
			array(
				'classic' => __( 'Classic', 'growthlab-checkout-monitor-for-woocommerce' ),
				'block'   => __( 'Block', 'growthlab-checkout-monitor-for-woocommerce' ),
			),
			$this->filters['checkout_type']
		);

		$this->select(
			'outcome',
			__( 'Any outcome', 'growthlab-checkout-monitor-for-woocommerce' ),
			array(
				'lost'      => __( 'Lost', 'growthlab-checkout-monitor-for-woocommerce' ),
				'recovered' => __( 'Recovered', 'growthlab-checkout-monitor-for-woocommerce' ),
			),
			$this->filters['status']
		);

		submit_button( __( 'Filter', 'growthlab-checkout-monitor-for-woocommerce' ), '', 'filter_action', false );

		$export = add_query_arg(
			array_merge(
				array(
					'action'   => 'glcmwc_export',
					'_wpnonce' => wp_create_nonce( 'glcmwc_export' ),
					'days'     => $this->filters['days'],
					'outcome'  => $this->filters['status'],
				),
				array_intersect_key( $this->filters, array_flip( array( 'source', 'gateway', 'checkout_type', 'fingerprint', 'session' ) ) )
			),
			admin_url( 'admin-post.php' )
		);

		echo ' <a class="button" href="' . esc_url( $export ) . '">' . esc_html__( 'Export CSV', 'growthlab-checkout-monitor-for-woocommerce' ) . '</a>';
		echo '</div>';
	}

	/**
	 * A labelled select.
	 *
	 * @param string $name        Field name.
	 * @param string $placeholder First option label.
	 * @param array  $options     Value => label.
	 * @param string $current     Selected value.
	 * @param bool   $with_empty  Whether to include the empty "all" option.
	 * @return void
	 */
	private function select( $name, $placeholder, array $options, $current, $with_empty = true ) {
		$id = 'glcmwc-filter-' . $name;

		echo '<label class="screen-reader-text" for="' . esc_attr( $id ) . '">' . esc_html( $placeholder ) . '</label>';
		echo '<select name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '">';

		if ( $with_empty ) {
			echo '<option value="">' . esc_html( $placeholder ) . '</option>';
		}

		foreach ( $options as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( (string) $current, (string) $value, false ) . '>' . esc_html( $label ) . '</option>';
		}

		echo '</select> ';
	}

	/**
	 * Message column with row actions.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_message( $item ) {
		$html = esc_html( $item['message'] );

		if ( '' !== $item['error_code'] ) {
			$html .= '<br /><code>' . esc_html( $item['error_code'] ) . '</code>';
		}

		$actions = array(
			'issue' => '<a href="' . esc_url( GLCMWC_Admin_URL::page( 'events', array( 'fingerprint' => $item['fingerprint'] ) ) ) . '">' . esc_html__( 'Same error', 'growthlab-checkout-monitor-for-woocommerce' ) . '</a>',
		);

		if ( '' !== $item['session_hash'] && '' === $this->filters['session'] ) {
			$actions['session'] = '<a href="' . esc_url( GLCMWC_Admin_URL::page( 'events', array( 'session' => $item['session_hash'] ) ) ) . '">' . esc_html__( 'View session', 'growthlab-checkout-monitor-for-woocommerce' ) . '</a>';
		}

		return $html . $this->row_actions( $actions );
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
			case 'created_at':
				return esc_html( GLCMWC_Admin::local_time( $item['created_at'] ) );
			case 'source':
				return esc_html( GLCMWC_Admin::source_label( $item['source'] ) );
			case 'gateway':
				return esc_html( GLCMWC_Admin::gateway_label( $item['gateway'] ) );
			case 'checkout_type':
				return esc_html( 'block' === $item['checkout_type'] ? __( 'Block', 'growthlab-checkout-monitor-for-woocommerce' ) : ( 'classic' === $item['checkout_type'] ? __( 'Classic', 'growthlab-checkout-monitor-for-woocommerce' ) : '—' ) );
			case 'cart_total':
				$currency = '' !== $item['currency'] ? $item['currency'] : get_woocommerce_currency();
				$items    = sprintf(
					/* translators: %d: number of items. */
					_n( '%d item', '%d items', (int) $item['items_count'], 'growthlab-checkout-monitor-for-woocommerce' ),
					(int) $item['items_count']
				);
				return wp_kses_post( wc_price( (float) $item['cart_total'], array( 'currency' => $currency ) ) ) . '<br /><span class="description">' . esc_html( $items ) . '</span>';
			case 'customer_type':
				return esc_html( 'registered' === $item['customer_type'] ? __( 'Registered', 'growthlab-checkout-monitor-for-woocommerce' ) : __( 'Guest', 'growthlab-checkout-monitor-for-woocommerce' ) );
			case 'outcome':
				return $this->outcome( $item );
		}

		return '';
	}

	/**
	 * Recovered / lost badge, linking to the order when the user can see it.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	private function outcome( $item ) {
		if ( 'js' === $item['source'] ) {
			return '<span class="glcmwc-status">' . esc_html__( 'Logged', 'growthlab-checkout-monitor-for-woocommerce' ) . '</span>';
		}

		if ( empty( $item['recovered_order_id'] ) ) {
			return '<span class="glcmwc-status glcmwc-status--lost">' . esc_html__( 'Lost', 'growthlab-checkout-monitor-for-woocommerce' ) . '</span>';
		}

		$order_id = (int) $item['recovered_order_id'];
		$order    = wc_get_order( $order_id );
		/* translators: %s: order number. */
		$label = sprintf( __( 'Recovered #%s', 'growthlab-checkout-monitor-for-woocommerce' ), $order ? $order->get_order_number() : $order_id );

		if ( $order && current_user_can( 'edit_shop_orders' ) ) {
			return '<a class="glcmwc-status glcmwc-status--recovered" href="' . esc_url( $order->get_edit_order_url() ) . '">' . esc_html( $label ) . '</a>';
		}

		return '<span class="glcmwc-status glcmwc-status--recovered">' . esc_html( $label ) . '</span>';
	}

	/**
	 * Empty table text.
	 *
	 * @return void
	 */
	public function no_items() {
		esc_html_e( 'No failed checkout attempts match these filters.', 'growthlab-checkout-monitor-for-woocommerce' );
	}
}
