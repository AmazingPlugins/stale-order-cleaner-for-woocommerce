<?php
/**
 * CSV export of the orders a scan matches.
 *
 * @package StaleOrderCleaner
 */

defined( 'ABSPATH' ) || exit;

/**
 * Writes the matching orders to a stream as CSV, one batch at a time.
 *
 * The file has no email address, phone number or street address. It is for
 * checking what a delete will remove against a backup.
 */
class Soclean_Exporter {

	/**
	 * Orders loaded per batch.
	 *
	 * @var int
	 */
	const BATCH_SIZE = 500;

	/**
	 * Cleaner instance.
	 *
	 * @var Soclean_Cleaner
	 */
	private $cleaner;

	/**
	 * Constructor.
	 *
	 * @param Soclean_Cleaner|null $cleaner Cleaner to query with.
	 */
	public function __construct( $cleaner = null ) {
		$this->cleaner = $cleaner ? $cleaner : new Soclean_Cleaner();
	}

	/**
	 * Column headings, in file order.
	 *
	 * @return string[]
	 */
	public function columns() {
		return array(
			__( 'Order number', 'stale-order-cleaner-for-woocommerce' ),
			__( 'Date created', 'stale-order-cleaner-for-woocommerce' ),
			__( 'Status', 'stale-order-cleaner-for-woocommerce' ),
			__( 'Total', 'stale-order-cleaner-for-woocommerce' ),
			__( 'Currency', 'stale-order-cleaner-for-woocommerce' ),
			__( 'Payment method', 'stale-order-cleaner-for-woocommerce' ),
			__( 'Customer name', 'stale-order-cleaner-for-woocommerce' ),
		);
	}

	/**
	 * File name for the download.
	 *
	 * @return string
	 */
	public function filename() {
		return 'stale-orders-' . gmdate( 'Y-m-d' ) . '.csv';
	}

	/**
	 * Write the header row and every matching order to an open stream.
	 *
	 * @param resource $handle     Writable stream.
	 * @param string[] $statuses   Statuses (with wc- prefix). Non-stale ones are ignored.
	 * @param int      $age_days   Only orders older than this many days. 0 = all.
	 * @param int      $batch_size Orders per batch.
	 *
	 * @return int Number of order rows written.
	 */
	public function write( $handle, array $statuses, $age_days = 0, $batch_size = self::BATCH_SIZE ) {
		$this->put( $handle, $this->columns() );

		$written = 0;
		$page    = 1;

		do {
			$batch = $this->cleaner->get_page( $statuses, $age_days, $page, $batch_size );

			foreach ( $batch['orders'] as $order ) {
				$this->put( $handle, $this->row( $order ) );
				++$written;
			}

			$pages = $batch['pages'];
			++$page;
			unset( $batch );

			$this->free_memory();
		} while ( $page <= $pages );

		return $written;
	}

	/**
	 * Drop the orders WooCommerce cached while loading a batch.
	 *
	 * WooCommerce keeps every order it loads in the in-memory object cache. Without this, memory grows with
	 * every batch and a large export runs out of it. Persistent caches such as Redis are not touched. An object
	 * cache that cannot flush its runtime cache is skipped: calling it anyway makes WordPress log a notice,
	 * and a notice printed during the download would end up inside the CSV.
	 */
	private function free_memory() {
		if ( function_exists( 'wp_cache_flush_runtime' ) && function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_runtime' ) ) {
			wp_cache_flush_runtime();
		}
	}

	/**
	 * Write one CSV line. The empty escape character keeps fputcsv() the same on every PHP version.
	 *
	 * @param resource $handle Stream.
	 * @param string[] $fields Cells.
	 */
	private function put( $handle, array $fields ) {
		fputcsv( $handle, $fields, ',', '"', '' );
	}

	/**
	 * One CSV row for an order.
	 *
	 * @param WC_Order $order Order.
	 *
	 * @return string[]
	 */
	public function row( $order ) {
		$created = $order->get_date_created();
		$name    = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );

		return array(
			self::safe_cell( (string) $order->get_order_number() ),
			$created ? $created->date( 'Y-m-d H:i:s' ) : '',
			self::safe_cell( $this->cleaner->status_label( $order ) ),
			(string) $order->get_total(),
			self::safe_cell( (string) $order->get_currency() ),
			self::safe_cell( (string) $order->get_payment_method_title() ),
			self::safe_cell( $name ),
		);
	}

	/**
	 * Stop a spreadsheet from running a cell as a formula.
	 *
	 * Excel, LibreOffice and Google Sheets treat a cell that starts with = + - @
	 * (or a tab or carriage return) as a formula. A customer could put one in a
	 * name field. A leading apostrophe makes it plain text.
	 *
	 * @param string $value Cell text.
	 *
	 * @return string
	 */
	public static function safe_cell( $value ) {
		if ( '' !== $value && false !== strpos( "=+-@\t\r", $value[0] ) ) {
			return "'" . $value;
		}

		return $value;
	}
}
