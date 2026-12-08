<?php
/**
 * Query and deletion engine for stale WooCommerce orders.
 *
 * @package StaleOrderCleaner
 */

defined( 'ABSPATH' ) || exit;

/**
 * Core cleaner class - scans, counts, and safely deletes stale orders.
 */
class SOC_Cleaner {

	/**
	 * Order statuses considered "stale" and safe to delete.
	 *
	 * @var string[]
	 */
	const STALE_STATUSES = array( 'wc-pending', 'wc-failed', 'wc-cancelled', 'wc-draft', 'wc-trash' );

	/**
	 * The readable labels for each stale status.
	 *
	 * @var string[]
	 */
	const STATUS_LABELS = array(
		'wc-pending'   => 'Pending Payment',
		'wc-failed'    => 'Failed',
		'wc-cancelled' => 'Cancelled',
		'wc-draft'     => 'Draft',
		'wc-trash'     => 'Trashed',
	);

	/**
	 * Get a count of stale orders grouped by status.
	 *
	 * @param int $age_days Only count orders older than this many days. 0 = all.
	 *
	 * @return array<string, int> Status key => count.
	 */
	public function count_by_status( $age_days = 0 ) {
		$counts = array();
		foreach ( self::STALE_STATUSES as $status ) {
			$counts[ $status ] = $this->count_orders( $status, $age_days );
		}
		return $counts;
	}

	/**
	 * Count orders for a single status, optionally filtered by age.
	 *
	 * @param string $status   WC order status (with wc- prefix).
	 * @param int    $age_days Minimum age in days. 0 = no age filter.
	 *
	 * @return int
	 */
	public function count_orders( $status, $age_days = 0 ) {
		$args = $this->build_query_args( $status, $age_days, true );
		$query = new WC_Order_Query( $args );
		return count( $query->get_orders() );
	}

	/**
	 * Delete stale orders matching the given filters.
	 *
	 * @param string[] $statuses List of statuses (with wc- prefix).
	 * @param int      $age_days Only delete orders older than this.
	 * @param bool     $dry_run  If true, return count instead of deleting.
	 *
	 * @return array{deleted: int, total: int} Result stats.
	 */
	public function delete_orders( array $statuses, $age_days = 0, $dry_run = false ) {
		$deleted = 0;
		$total   = 0;

		foreach ( $statuses as $status ) {
			if ( ! in_array( $status, self::STALE_STATUSES, true ) ) {
				continue;
			}

			$args  = $this->build_query_args( $status, $age_days, false );
			$query = new WC_Order_Query( $args );
			$orders = $query->get_orders();

			$total += count( $orders );

			if ( $dry_run ) {
				continue;
			}

			foreach ( $orders as $order ) {
				if ( is_a( $order, 'WC_Order' ) ) {
					$order->delete( true ); // Force delete (not trash).
					++$deleted;
				}
			}
		}

		return array(
			'deleted' => $deleted,
			'total'   => $total,
		);
	}

	/**
	 * Build args for WC_Order_Query.
	 *
	 * @param string $status   Order status.
	 * @param int    $age_days Age filter.
	 * @param bool   $count    Whether this is a count query.
	 *
	 * @return array
	 */
	private function build_query_args( $status, $age_days, $count ) {
		$args = array(
			// WooCommerce stores drafts as 'checkout-draft'; this plugin calls them 'wc-draft'.
			'status'  => 'wc-draft' === $status ? 'checkout-draft' : str_replace( 'wc-', '', $status ),
			'limit'   => $count ? -1 : -1,
			'return'  => $count ? 'ids' : 'objects',
			'orderby' => 'date',
			'order'   => 'ASC',
		);

		if ( $age_days > 0 ) {
			$args['date_created'] = '<' . ( time() - $age_days * DAY_IN_SECONDS );
		}

		// HPOS compatibility.
		if ( $this->is_hpos_enabled() ) {
			$args['hpos'] = true;
		}

		return $args;
	}

	/**
	 * Check if HPOS is enabled.
	 *
	 * @return bool
	 */
	private function is_hpos_enabled() {
		if ( ! class_exists( 'Automattic\WooCommerce\Utilities\OrderUtil' ) ) {
			return false;
		}
		return \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	}

	/**
	 * Format a time-duration label for the age filter dropdown.
	 *
	 * @param int $days Number of days.
	 *
	 * @return string
	 */
	public static function age_label( $days ) {
		if ( 0 === $days ) {
			return __( 'Any age', 'stale-order-cleaner' );
		}
		/* translators: %d number of days */
		return sprintf( _n( '%d day', '%d days', $days, 'stale-order-cleaner' ), $days );
	}

	/**
	 * Get available age presets.
	 *
	 * @return array<int, string> Days => label.
	 */
	public static function age_presets() {
		return array(
			0   => self::age_label( 0 ),
			7   => self::age_label( 7 ),
			14  => self::age_label( 14 ),
			30  => self::age_label( 30 ),
			60  => self::age_label( 60 ),
			90  => self::age_label( 90 ),
			180 => self::age_label( 180 ),
			365 => self::age_label( 365 ),
		);
	}
}
