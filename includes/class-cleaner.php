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
class Soclean_Cleaner {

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
	 * Orders handled per request when moving to the trash or deleting.
	 *
	 * @var int
	 */
	const BATCH_SIZE = 100;

	/**
	 * Largest batch a request may ask for.
	 *
	 * @var int
	 */
	const MAX_BATCH_SIZE = 200;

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
	 * Days WooCommerce keeps an order in the trash before it empties the trash. 0 means the site has the trash turned off.
	 *
	 * @return int
	 */
	public static function trash_days() {
		return defined( 'EMPTY_TRASH_DAYS' ) ? (int) EMPTY_TRASH_DAYS : 30;
	}

	/**
	 * Whether "move to trash" really is restorable on this site.
	 *
	 * With EMPTY_TRASH_DAYS set to 0 in wp-config.php WordPress has no trash: with legacy order storage
	 * delete( false ) removes the order for good, and with HPOS the order is cleared out at the next daily
	 * cleanup. Neither is a trash, so the plugin refuses to offer it.
	 *
	 * @return bool
	 */
	public static function trash_available() {
		return self::trash_days() > 0;
	}

	/**
	 * Delete or trash stale orders matching the given filters.
	 *
	 * @param string[] $statuses List of statuses (with wc- prefix).
	 * @param int      $age_days Only touch orders older than this.
	 * @param bool     $dry_run  If true, only count. Nothing is changed.
	 * @param bool     $to_trash If true, move orders to the trash instead of deleting them. Orders already
	 *                           in the trash are left alone and counted as skipped.
	 *
	 * @return array{deleted: int, trashed: int, skipped: int, total: int} Result stats. `deleted` is orders
	 *                                                                      removed for good, `trashed` is orders moved to the trash.
	 */
	public function delete_orders( array $statuses, $age_days = 0, $dry_run = false, $to_trash = false ) {
		$deleted = 0;
		$trashed = 0;
		$skipped = 0;
		$total   = 0;

		// Never turn a "move to trash" request into a permanent delete because the trash is off.
		if ( $to_trash && ! $dry_run && ! self::trash_available() ) {
			return compact( 'deleted', 'trashed', 'skipped', 'total' );
		}

		// Orders already in the trash cannot be trashed again. Count them before anything is moved, so orders this
		// run puts in the trash are not counted as "already there". Never load or change them.
		$already_in_trash = 0;
		if ( $to_trash && in_array( 'wc-trash', $statuses, true ) ) {
			$already_in_trash = $this->count_orders( 'wc-trash', $age_days );
		}

		foreach ( $statuses as $status ) {
			if ( ! in_array( $status, self::STALE_STATUSES, true ) ) {
				continue;
			}

			if ( $to_trash && 'wc-trash' === $status ) {
				$total   += $already_in_trash;
				$skipped += $already_in_trash;
				// Count once even if the status was sent twice.
				$already_in_trash = 0;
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
				if ( ! is_a( $order, 'WC_Order' ) ) {
					continue;
				}

				if ( ! $to_trash ) {
					$order->delete( true ); // Force delete (not trash).
					++$deleted;
					continue;
				}

				// Check where the order ended up. If something else made the removal permanent, say so.
				$id = $order->get_id();
				$order->delete( false );
				$after = wc_get_order( $id );

				if ( $after && 'trash' === $after->get_status() ) {
					++$trashed;
				} else {
					++$deleted;
				}
			}
		}

		return compact( 'deleted', 'trashed', 'skipped', 'total' );
	}

	/**
	 * The age line for one run, as a timestamp: orders created before it match.
	 *
	 * A run is many requests. The line is fixed when the run starts and sent back with every request, so an order
	 * that grows old enough halfway through, or a new order a customer places meanwhile, is never picked up. With no
	 * age filter the line is "now", so orders placed after the run began are left alone. A client cannot move the
	 * line later than the age filter allows.
	 *
	 * @param int $age_days    Minimum age in days. 0 = no age filter.
	 * @param int $run_cutoff  The line the run started with, or 0 on the first request.
	 *
	 * @return int
	 */
	public static function run_cutoff( $age_days, $run_cutoff = 0 ) {
		$now   = time();
		$limit = $age_days > 0 ? $now - (int) $age_days * DAY_IN_SECONDS : $now;
		$given = (int) $run_cutoff;

		return ( $given > 0 && $given < $limit ) ? $given : $limit;
	}

	/**
	 * Count the orders in the given statuses created before the cutoff.
	 *
	 * @param string[] $statuses Statuses (with wc- prefix).
	 * @param int      $cutoff   Timestamp from run_cutoff().
	 *
	 * @return int
	 */
	public function count_matching( array $statuses, $cutoff ) {
		$statuses = array_values( array_intersect( $statuses, self::STALE_STATUSES ) );
		if ( empty( $statuses ) ) {
			return 0;
		}

		$args             = $this->batch_query_args( $statuses, $cutoff );
		$args['limit']    = 1;
		$args['paginate'] = true;

		$results = ( new WC_Order_Query( $args ) )->get_orders();

		return isset( $results->total ) ? (int) $results->total : 0;
	}

	/**
	 * Move one batch of matching orders to the trash, or delete them for good.
	 *
	 * Ids only come out of the query and each order is loaded, handled and dropped from memory in turn, so a store
	 * with tens of thousands of stale orders is processed in many small requests instead of one big one.
	 * Orders already in the trash are never touched in trash mode.
	 *
	 * @param string[] $statuses   Statuses (with wc- prefix).
	 * @param int      $cutoff     Timestamp from run_cutoff().
	 * @param bool     $to_trash   True to move to the trash, false to delete permanently.
	 * @param int      $batch_size Orders to handle in this call, 1 to MAX_BATCH_SIZE.
	 *
	 * @return array{trashed: int, deleted: int, failed: int, remaining: int, stalled: bool} `failed` is orders still
	 *               in place after the attempt. `remaining` is the count that still matches. `stalled` is true when the
	 *               batch made no progress while orders remain, so the caller must stop instead of looping.
	 */
	public function process_batch( array $statuses, $cutoff, $to_trash, $batch_size = self::BATCH_SIZE ) {
		$result = array(
			'trashed'   => 0,
			'deleted'   => 0,
			'failed'    => 0,
			'remaining' => 0,
			'stalled'   => false,
		);

		// Never turn a "move to trash" request into a permanent delete because the trash is off.
		if ( $to_trash && ! self::trash_available() ) {
			return $result;
		}

		$batch_size = max( 1, min( self::MAX_BATCH_SIZE, (int) $batch_size ) );
		$statuses   = array_values( array_unique( array_intersect( $statuses, self::STALE_STATUSES ) ) );
		if ( $to_trash ) {
			$statuses = array_values( array_diff( $statuses, array( 'wc-trash' ) ) );
		}
		if ( empty( $statuses ) ) {
			return $result;
		}

		$before = $this->count_matching( $statuses, $cutoff );

		$args          = $this->batch_query_args( $statuses, $cutoff );
		$args['limit'] = $batch_size;
		$ids           = ( new WC_Order_Query( $args ) )->get_orders();
		$ids           = is_array( $ids ) ? $ids : array();

		foreach ( $ids as $id ) {
			$order = wc_get_order( $id );
			if ( ! is_a( $order, 'WC_Order' ) ) {
				continue;
			}

			if ( ! $to_trash ) {
				$order->delete( true ); // Force delete (not trash).
				++$result['deleted'];
				continue;
			}

			// Check where the order ended up. If something else made the removal permanent, say so.
			$order->delete( false );
			$after = wc_get_order( $id );

			if ( ! $after ) {
				++$result['deleted'];
			} elseif ( 'trash' === $after->get_status() ) {
				++$result['trashed'];
			} else {
				++$result['failed'];
			}
		}

		$this->free_memory();

		$result['remaining'] = $this->count_matching( $statuses, $cutoff );
		$result['stalled']   = $result['remaining'] > 0 && $result['remaining'] >= $before;

		return $result;
	}

	/**
	 * Query args for the ids of the orders in the given statuses created before the cutoff, oldest first.
	 *
	 * @param string[] $statuses Statuses (with wc- prefix).
	 * @param int      $cutoff   Timestamp. Orders created before it match.
	 *
	 * @return array
	 */
	private function batch_query_args( array $statuses, $cutoff ) {
		$args = array(
			'status'  => array_map( array( $this, 'map_status' ), $statuses ),
			'return'  => 'ids',
			// Date alone is not unique (bulk-created orders share a timestamp), so add the id for a stable order.
			'orderby' => 'date ID',
			'order'   => 'ASC',
		);

		if ( $cutoff > 0 ) {
			$args['date_created'] = '<' . (int) $cutoff;
		}

		if ( $this->is_hpos_enabled() ) {
			$args['hpos'] = true;
		}

		return $args;
	}

	/**
	 * Drop the orders WooCommerce cached while loading a batch, so memory does not grow with the run.
	 *
	 * Persistent caches such as Redis are not touched. An object cache that cannot flush its runtime cache is
	 * skipped, because calling it anyway makes WordPress log a notice.
	 */
	private function free_memory() {
		if ( function_exists( 'wp_cache_flush_runtime' ) && function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_runtime' ) ) {
			wp_cache_flush_runtime();
		}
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
			return __( 'Any age', 'stale-order-cleaner-for-woocommerce' );
		}
		/* translators: %d number of days */
		return sprintf( _n( '%d day', '%d days', $days, 'stale-order-cleaner-for-woocommerce' ), $days );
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
