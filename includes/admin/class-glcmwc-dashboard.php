<?php
/**
 * Dashboard tab.
 *
 * @package GrowthLab_Checkout_Monitor_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Headline numbers, daily chart, top issues and splits.
 *
 * @since 1.0.0
 */
final class GLCMWC_Dashboard {

	/**
	 * Ranges offered, in days.
	 *
	 * @var int[]
	 */
	const RANGES = array( 1, 7, 30 );

	/**
	 * Render the dashboard.
	 *
	 * @return void
	 */
	public static function render() {
		// Read-only range selector, whitelisted.
		$days = isset( $_GET['range'] ) ? absint( $_GET['range'] ) : 7; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$days = in_array( $days, self::RANGES, true ) ? $days : 7;

		$summary = GLCMWC_Event_Repository::summary( $days );
		$orders  = self::orders_placed( $days );
		$rate    = ( $summary['attempts'] + $orders ) > 0 ? $summary['attempts'] / ( $summary['attempts'] + $orders ) * 100 : 0;

		self::range_links( $days );

		if ( 0 === $summary['attempts'] && empty( $summary['by_source'] ) ) {
			self::empty_state();

			return;
		}

		echo '<div class="glcmwc-cards">';
		self::card( __( 'Failed attempts', 'growthlab-checkout-monitor-for-woocommerce' ), esc_html( number_format_i18n( $summary['attempts'] ) ) );
		self::card( __( 'Lost revenue', 'growthlab-checkout-monitor-for-woocommerce' ), wp_kses_post( GLCMWC_Admin::money( $summary['lost'] ) ), 'glcmwc-card--bad' );
		self::card(
			__( 'Recovered revenue', 'growthlab-checkout-monitor-for-woocommerce' ),
			wp_kses_post( GLCMWC_Admin::money( $summary['recovered'] ) ),
			'glcmwc-card--good',
			/* translators: %s: number of recovered attempts. */
			sprintf( __( '%s attempts recovered', 'growthlab-checkout-monitor-for-woocommerce' ), number_format_i18n( $summary['recovered_attempts'] ) )
		);
		self::card(
			__( 'Failure rate', 'growthlab-checkout-monitor-for-woocommerce' ),
			esc_html( number_format_i18n( $rate, 1 ) . '%' ),
			'',
			/* translators: %s: number of orders. */
			sprintf( __( 'vs %s orders placed', 'growthlab-checkout-monitor-for-woocommerce' ), number_format_i18n( $orders ) )
		);
		echo '</div>';

		echo '<div class="glcmwc-panel">';
		echo '<h2>' . esc_html__( 'Failed vs recovered attempts', 'growthlab-checkout-monitor-for-woocommerce' ) . '</h2>';
		self::chart( GLCMWC_Event_Repository::series( $days ), 1 === $days );
		echo '</div>';

		echo '<div class="glcmwc-columns">';
		self::top_issues();
		echo '<div class="glcmwc-panel">';
		self::split( __( 'By source', 'growthlab-checkout-monitor-for-woocommerce' ), $summary['by_source'], 'source' );
		self::split( __( 'By payment method', 'growthlab-checkout-monitor-for-woocommerce' ), $summary['by_gateway'], 'gateway' );
		echo '</div>';
		echo '</div>';

		echo '<p class="description">' . esc_html__( 'Failed attempts and revenue exclude JavaScript errors and ignored issues. An attempt counts as recovered when the same shopper places an order within one hour.', 'growthlab-checkout-monitor-for-woocommerce' ) . '</p>';
	}

	/**
	 * Successful orders placed in the range.
	 *
	 * @param int $days Range in days.
	 * @return int
	 */
	private static function orders_placed( $days ) {
		$result = wc_get_orders(
			array(
				'date_created' => '>' . ( time() - $days * DAY_IN_SECONDS ),
				'status'       => GLCMWC_Recovery::success_statuses(),
				'limit'        => 1,
				'paginate'     => true,
				'return'       => 'ids',
			)
		);

		return is_object( $result ) && isset( $result->total ) ? (int) $result->total : 0;
	}

	/**
	 * Range selector.
	 *
	 * @param int $current Selected range.
	 * @return void
	 */
	private static function range_links( $current ) {
		$labels = array(
			1  => __( 'Last 24 hours', 'growthlab-checkout-monitor-for-woocommerce' ),
			7  => __( 'Last 7 days', 'growthlab-checkout-monitor-for-woocommerce' ),
			30 => __( 'Last 30 days', 'growthlab-checkout-monitor-for-woocommerce' ),
		);

		echo '<ul class="subsubsub glcmwc-range">';
		$links = array();
		foreach ( $labels as $days => $label ) {
			$links[] = sprintf(
				'<li><a href="%1$s"%2$s>%3$s</a></li>',
				esc_url( GLCMWC_Admin_URL::page( 'dashboard', array( 'range' => $days ) ) ),
				$days === $current ? ' class="current" aria-current="page"' : '',
				esc_html( $label )
			);
		}
		echo implode( ' | ', $links ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each item escaped above.
		echo '</ul><div class="clear"></div>';
	}

	/**
	 * One stat card. $value must already be escaped.
	 *
	 * @param string $label    Label.
	 * @param string $value    Escaped HTML value.
	 * @param string $modifier Extra CSS class.
	 * @param string $note     Small text under the value.
	 * @return void
	 */
	private static function card( $label, $value, $modifier = '', $note = '' ) {
		echo '<div class="glcmwc-card ' . esc_attr( $modifier ) . '">';
		echo '<span class="glcmwc-card__label">' . esc_html( $label ) . '</span>';
		echo '<span class="glcmwc-card__value">' . $value . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the caller.

		if ( '' !== $note ) {
			echo '<span class="glcmwc-card__note">' . esc_html( $note ) . '</span>';
		}

		echo '</div>';
	}

	/**
	 * Server-rendered SVG bar chart: failed attempts with the recovered share inside.
	 *
	 * @param array $series Bucket => failed, recovered.
	 * @param bool  $hourly Whether buckets are hours.
	 * @return void
	 */
	private static function chart( array $series, $hourly ) {
		$width  = 1100;
		$height = 260;
		$left   = 36;
		$bottom = 28;
		$top    = 12;
		$plot_w = $width - $left - 8;
		$plot_h = $height - $top - $bottom;
		$count  = max( 1, count( $series ) );
		$max    = 1;

		foreach ( $series as $point ) {
			$max = max( $max, (int) $point['failed'] );
		}

		$max   = (int) ( ceil( $max / 4 ) * 4 );
		$slot  = $plot_w / $count;
		$bar   = max( 2, $slot * 0.62 );
		$every = (int) max( 1, ceil( $count / 10 ) );

		$title = __( 'Failed and recovered checkout attempts over time', 'growthlab-checkout-monitor-for-woocommerce' );

		echo '<svg class="glcmwc-chart" viewBox="0 0 ' . (int) $width . ' ' . (int) $height . '" role="img" aria-label="' . esc_attr( $title ) . '">';

		for ( $g = 0; $g <= 4; $g++ ) {
			$y     = $top + $plot_h - ( $plot_h * $g / 4 );
			$value = (int) ( $max * $g / 4 );
			echo '<line class="glcmwc-chart__grid" x1="' . esc_attr( $left ) . '" x2="' . esc_attr( $width - 8 ) . '" y1="' . esc_attr( $y ) . '" y2="' . esc_attr( $y ) . '" />';
			echo '<text class="glcmwc-chart__axis" x="' . esc_attr( $left - 6 ) . '" y="' . esc_attr( $y + 4 ) . '" text-anchor="end">' . esc_html( number_format_i18n( $value ) ) . '</text>';
		}

		$i = 0;
		foreach ( $series as $label => $point ) {
			$x        = $left + $slot * $i + ( $slot - $bar ) / 2;
			$failed_h = $plot_h * (int) $point['failed'] / $max;
			$rec_h    = $plot_h * (int) $point['recovered'] / $max;
			$base     = $top + $plot_h;
			$tooltip  = sprintf(
				/* translators: 1: date or hour, 2: failed attempts, 3: recovered attempts. */
				__( '%1$s: %2$d failed, %3$d recovered', 'growthlab-checkout-monitor-for-woocommerce' ),
				$label,
				(int) $point['failed'],
				(int) $point['recovered']
			);

			echo '<g><title>' . esc_html( $tooltip ) . '</title>';
			echo '<rect class="glcmwc-chart__failed" x="' . esc_attr( round( $x, 2 ) ) . '" y="' . esc_attr( round( $base - $failed_h, 2 ) ) . '" width="' . esc_attr( round( $bar, 2 ) ) . '" height="' . esc_attr( round( $failed_h, 2 ) ) . '" rx="2" />';

			if ( $rec_h > 0 ) {
				echo '<rect class="glcmwc-chart__recovered" x="' . esc_attr( round( $x, 2 ) ) . '" y="' . esc_attr( round( $base - $rec_h, 2 ) ) . '" width="' . esc_attr( round( $bar, 2 ) ) . '" height="' . esc_attr( round( $rec_h, 2 ) ) . '" rx="2" />';
			}

			echo '</g>';

			if ( 0 === $i % $every ) {
				$text = $hourly ? substr( (string) $label, 11, 2 ) . ':00' : wp_date( 'M j', (int) strtotime( $label . ' 12:00:00 UTC' ), new DateTimeZone( 'UTC' ) );
				echo '<text class="glcmwc-chart__axis" x="' . esc_attr( round( $x + $bar / 2, 2 ) ) . '" y="' . esc_attr( $height - 8 ) . '" text-anchor="middle">' . esc_html( $text ) . '</text>';
			}

			++$i;
		}

		echo '</svg>';
		echo '<p class="glcmwc-legend"><span class="glcmwc-legend__failed"></span>' . esc_html__( 'Failed', 'growthlab-checkout-monitor-for-woocommerce' ) . ' <span class="glcmwc-legend__recovered"></span>' . esc_html__( 'Recovered', 'growthlab-checkout-monitor-for-woocommerce' ) . '</p>';
	}

	/**
	 * Top open issues.
	 *
	 * @return void
	 */
	private static function top_issues() {
		$result = GLCMWC_Event_Repository::query_issues(
			array(
				'status'   => 'open',
				'per_page' => 5,
				'orderby'  => 'event_count',
				'order'    => 'DESC',
			)
		);

		echo '<div class="glcmwc-panel">';
		echo '<h2>' . esc_html__( 'Top open issues', 'growthlab-checkout-monitor-for-woocommerce' ) . '</h2>';

		if ( empty( $result['rows'] ) ) {
			echo '<p>' . esc_html__( 'No open issues.', 'growthlab-checkout-monitor-for-woocommerce' ) . '</p></div>';

			return;
		}

		echo '<table class="widefat striped"><thead><tr>';
		echo '<th>' . esc_html__( 'Error', 'growthlab-checkout-monitor-for-woocommerce' ) . '</th>';
		echo '<th>' . esc_html__( 'Events', 'growthlab-checkout-monitor-for-woocommerce' ) . '</th>';
		echo '<th>' . esc_html__( 'Lost', 'growthlab-checkout-monitor-for-woocommerce' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $result['rows'] as $row ) {
			$url      = GLCMWC_Admin_URL::page( 'events', array( 'fingerprint' => $row['fingerprint'] ) );
			$currency = '' !== $row['currency'] ? $row['currency'] : get_woocommerce_currency();

			echo '<tr>';
			echo '<td><a href="' . esc_url( $url ) . '">' . esc_html( wp_trim_words( $row['sample_message'], 16 ) ) . '</a><br /><span class="description">' . esc_html( GLCMWC_Admin::source_label( $row['source'] ) ) . '</span></td>';
			echo '<td>' . esc_html( number_format_i18n( (int) $row['event_count'] ) ) . '</td>';
			echo '<td>' . wp_kses_post( wc_price( (float) $row['lost'], array( 'currency' => $currency ) ) ) . '</td>';
			echo '</tr>';
		}

		echo '</tbody></table>';
		echo '<p><a href="' . esc_url( GLCMWC_Admin_URL::page( 'issues' ) ) . '">' . esc_html__( 'All issues', 'growthlab-checkout-monitor-for-woocommerce' ) . ' &rarr;</a></p>';
		echo '</div>';
	}

	/**
	 * Horizontal bar list.
	 *
	 * @param string $title Heading.
	 * @param array  $rows  Rows with attempts and a key column.
	 * @param string $key   Column holding the label: source or gateway.
	 * @return void
	 */
	private static function split( $title, array $rows, $key ) {
		echo '<h2>' . esc_html( $title ) . '</h2>';

		if ( empty( $rows ) ) {
			echo '<p class="description">' . esc_html__( 'Nothing yet.', 'growthlab-checkout-monitor-for-woocommerce' ) . '</p>';

			return;
		}

		$max = 1;
		foreach ( $rows as $row ) {
			$max = max( $max, (int) $row['attempts'] );
		}

		echo '<ul class="glcmwc-bars">';
		foreach ( $rows as $row ) {
			$label = 'source' === $key ? GLCMWC_Admin::source_label( $row['source'] ) : GLCMWC_Admin::gateway_label( $row['gateway'] );
			$pct   = round( (int) $row['attempts'] / $max * 100 );

			echo '<li><span class="glcmwc-bars__label">' . esc_html( $label ) . '</span>';
			echo '<span class="glcmwc-bars__track"><span class="glcmwc-bars__fill" style="width:' . esc_attr( $pct ) . '%"></span></span>';
			echo '<span class="glcmwc-bars__value">' . esc_html( number_format_i18n( (int) $row['attempts'] ) ) . '</span></li>';
		}
		echo '</ul>';
	}

	/**
	 * Shown before the first failure is recorded.
	 *
	 * @return void
	 */
	private static function empty_state() {
		echo '<div class="glcmwc-panel glcmwc-empty">';
		echo '<h2>' . esc_html__( 'No failed checkouts yet', 'growthlab-checkout-monitor-for-woocommerce' ) . '</h2>';
		echo '<p>' . esc_html__( 'Monitoring is on. Failed checkout attempts on the classic and block checkout will appear here as they happen.', 'growthlab-checkout-monitor-for-woocommerce' ) . '</p>';
		echo '<p>' . esc_html__( 'Admins and shop managers are ignored by default, so your own test orders will not show. Log out, or send a test failure:', 'growthlab-checkout-monitor-for-woocommerce' ) . '</p>';
		GLCMWC_Admin::test_button();
		echo '</div>';
	}
}
