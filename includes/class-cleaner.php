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
	 * Rows per page in the list of matching orders.
	 *
	 * @var int
	 */
	const LIST_PER_PAGE = 25;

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
		$args             = $this->build_query_args( $status, $age_days, true );
		$args['limit']    = 1;
		$args['paginate'] = true;
		$args['return']   = 'ids';

		$results = ( new WC_Order_Query( $args ) )->get_orders();

		return isset( $results->total ) ? (int) $results->total : 0;
	}

	/**
	 * Get one page of the orders that match the filters, oldest first.
	 *
	 * Read-only. Uses one paginated query, so only the requested page of orders is loaded.
	 *
	 * @param string[] $statuses List of statuses (with wc- prefix). Others are ignored.
	 * @param int      $age_days Only list orders older than this many days. 0 = all.
	 * @param int      $page     Page number, starting at 1.
	 * @param int      $per_page Rows per page.
	 *
	 * @return array{rows: array<int, array<string, mixed>>, total: int, pages: int, page: int}
	 */
	public function list_orders( array $statuses, $age_days = 0, $page = 1, $per_page = self::LIST_PER_PAGE ) {
		$per_page = min( 100, (int) $per_page );
		$result   = $this->get_page( $statuses, $age_days, $page, $per_page );

		$rows = array();
		foreach ( $result['orders'] as $order ) {
			$rows[] = $this->format_row( $order );
		}

		return array(
			'rows'  => $rows,
			'total' => $result['total'],
			'pages' => $result['pages'],
			'page'  => $result['page'],
		);
	}

	/**
	 * Get one page of matching order objects. Read-only.
	 *
	 * One paginated query, so only the requested page is loaded. Used by the list and the CSV export.
	 *
	 * @param string[] $statuses List of statuses (with wc- prefix). Others are ignored.
	 * @param int      $age_days Only orders older than this many days. 0 = all.
	 * @param int      $page     Page number, starting at 1.
	 * @param int      $per_page Orders per page, 1 to 500.
	 *
	 * @return array{orders: WC_Order[], total: int, pages: int, page: int}
	 */
	public function get_page( array $statuses, $age_days = 0, $page = 1, $per_page = self::LIST_PER_PAGE ) {
		$page     = max( 1, (int) $page );
		$per_page = max( 1, min( 500, (int) $per_page ) );
		$statuses = array_values( array_intersect( $statuses, self::STALE_STATUSES ) );

		$empty = array(
			'orders' => array(),
			'total'  => 0,
			'pages'  => 0,
			'page'   => $page,
		);

		if ( empty( $statuses ) ) {
			return $empty;
		}

		$args             = $this->build_query_args( $statuses[0], $age_days, false );
		$args['status']   = array_map( array( $this, 'map_status' ), $statuses );
		$args['limit']    = $per_page;
		$args['page']     = $page;
		// Date alone is not unique (bulk-created orders share a timestamp), so add the id to keep paging stable.
		$args['orderby']  = 'date ID';
		$args['paginate'] = true;
		$args['return']   = 'objects';

		$results = ( new WC_Order_Query( $args ) )->get_orders();

		if ( ! is_object( $results ) || ! isset( $results->orders ) ) {
			return $empty;
		}

		return array(
			'orders' => array_values( array_filter(
				$results->orders,
				static function ( $order ) {
					return is_a( $order, 'WC_Order' );
				}
			) ),
			'total'  => (int) $results->total,
			'pages'  => (int) $results->max_num_pages,
			'page'   => $page,
		);
	}

	/**
	 * Get the label for an order's status.
	 *
	 * @param WC_Order $order Order.
	 *
	 * @return string
	 */
	public function status_label( $order ) {
		$status = $order->get_status();
		$key    = 'checkout-draft' === $status ? 'wc-draft' : 'wc-' . $status;

		return isset( self::STATUS_LABELS[ $key ] ) ? self::STATUS_LABELS[ $key ] : $status;
	}

	/**
	 * Turn an order into the plain values shown in the list.
	 *
	 * @param WC_Order $order Order.
	 *
	 * @return array<string, mixed>
	 */
	private function format_row( $order ) {
		$created = $order->get_date_created();
		$name    = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );

		return array(
			'id'       => (int) $order->get_id(),
			'number'   => (string) $order->get_order_number(),
			'date'     => $created ? $created->date_i18n( get_option( 'date_format' ) ) : '',
			'status'   => $this->status_label( $order ),
			'total'    => html_entity_decode( wp_strip_all_tags( $order->get_formatted_order_total() ), ENT_QUOTES, 'UTF-8' ),
			'customer' => $name,
			'edit_url' => $order->get_edit_order_url(),
		);
	}

	/**
	 * Map a plugin status key to the status WooCommerce queries use.
	 *
	 * WooCommerce stores drafts as 'checkout-draft'; this plugin calls them 'wc-draft'.
	 *
	 * @param string $status Status with wc- prefix.
	 *
	 * @return string
	 */
	private function map_status( $status ) {
		return 'wc-draft' === $status ? 'checkout-draft' : str_replace( 'wc-', '', $status );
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

			if ( $dry_run ) {
				$total += $this->count_orders( $status, $age_days );
				continue;
			}

			$args   = $this->build_query_args( $status, $age_days, false );
			$query  = new WC_Order_Query( $args );
			$orders = $query->get_orders();

			$total += count( $orders );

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
			'status'  => $this->map_status( $status ),
			'limit'   => -1,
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
