<?php
/**
 * Tests for Soclean_Exporter.
 *
 * @package StaleOrderCleaner
 */

use PHPUnit\Framework\TestCase;

/**
 * Test the CSV export.
 */
class Test_Exporter extends TestCase {

	/**
	 * Exporter under test.
	 *
	 * @var Soclean_Exporter
	 */
	private $exporter;

	/**
	 * Set up.
	 */
	protected function setUp(): void {
		parent::setUp();
		WC_Order_Query::reset();
		$this->exporter = new Soclean_Exporter();
	}

	/**
	 * Build fake orders.
	 *
	 * @param int $count How many.
	 *
	 * @return WC_Order[]
	 */
	private function make_orders( $count ) {
		$orders = array();
		for ( $i = 1; $i <= $count; $i++ ) {
			$orders[] = new WC_Order( $i );
		}
		return $orders;
	}

	/**
	 * Run the export into memory and parse it back.
	 *
	 * @param string[] $statuses   Statuses.
	 * @param int      $batch_size Batch size.
	 *
	 * @return array{0: array, 1: int} Parsed rows and the written count.
	 */
	private function export( array $statuses, $batch_size = 500 ) {
		$handle  = fopen( 'php://memory', 'w+' );
		$written = $this->exporter->write( $handle, $statuses, 0, $batch_size );
		rewind( $handle );
		$rows = array();
		while ( false !== ( $row = fgetcsv( $handle, 0, ',', '"', '' ) ) ) {
			$rows[] = $row;
		}
		fclose( $handle );
		return array( $rows, $written );
	}

	/**
	 * Header row, in the documented order, with no personal-data columns.
	 */
	public function test_columns_have_no_personal_contact_data() {
		$columns = $this->exporter->columns();

		$this->assertSame(
			array( 'Order number', 'Date created', 'Status', 'Total', 'Currency', 'Payment method', 'Customer name' ),
			$columns
		);
		foreach ( $columns as $column ) {
			$this->assertDoesNotMatchRegularExpression( '/mail|phone|address/i', $column );
		}
	}

	/**
	 * An empty result still gives a valid file with only the header.
	 */
	public function test_empty_export_is_header_only() {
		list( $rows, $written ) = $this->export( array( 'wc-pending' ) );

		$this->assertSame( 0, $written );
		$this->assertCount( 1, $rows );
	}

	/**
	 * Every order is written once, across several batches.
	 */
	public function test_export_writes_every_order_across_batches() {
		WC_Order_Query::$orders = $this->make_orders( 7 );

		list( $rows, $written ) = $this->export( array( 'wc-pending' ), 3 );

		$this->assertSame( 7, $written );
		$this->assertCount( 8, $rows, 'header + 7 orders' );
		$this->assertSame( array( '1', '2', '3', '4', '5', '6', '7' ), array_column( array_slice( $rows, 1 ), 0 ) );
	}

	/**
	 * The query runs once per batch, not once per order.
	 */
	public function test_export_queries_per_batch() {
		WC_Order_Query::$orders = $this->make_orders( 10 );

		$this->export( array( 'wc-pending' ), 4 );

		$this->assertSame( 3, WC_Order_Query::$queries );
	}

	/**
	 * The in-memory cache is cleared after every batch so memory stays flat.
	 */
	public function test_export_clears_runtime_cache_after_each_batch() {
		WC_Order_Query::$orders           = $this->make_orders( 10 );
		$GLOBALS['soclean_test_cache_flushes'] = 0;

		$this->export( array( 'wc-pending' ), 4 );

		$this->assertSame( 3, $GLOBALS['soclean_test_cache_flushes'] );
	}

	/**
	 * An object cache that cannot flush its runtime cache is left alone, so no notice can reach the file.
	 */
	public function test_export_skips_flush_when_object_cache_does_not_support_it() {
		WC_Order_Query::$orders                = $this->make_orders( 10 );
		$GLOBALS['soclean_test_cache_flushes']     = 0;
		$GLOBALS['soclean_test_cache_supports']    = false;

		list( , $written ) = $this->export( array( 'wc-pending' ), 4 );
		unset( $GLOBALS['soclean_test_cache_supports'] );

		$this->assertSame( 10, $written, 'The export still completes' );
		$this->assertSame( 0, $GLOBALS['soclean_test_cache_flushes'] );
	}

	/**
	 * Statuses that are not stale export nothing and run no query.
	 */
	public function test_export_ignores_non_stale_statuses() {
		WC_Order_Query::$orders = $this->make_orders( 3 );

		list( $rows, $written ) = $this->export( array( 'wc-completed', 'wc-processing' ) );

		$this->assertSame( 0, $written );
		$this->assertSame( 0, WC_Order_Query::$queries );
	}

	/**
	 * Row values.
	 */
	public function test_row_values() {
		$order         = new WC_Order( 42 );
		$order->status = 'checkout-draft';
		$order->first  = 'Ada';
		$order->last   = 'Lovelace';

		$this->assertSame(
			array( '42', '2026-01-15 09:30:00', 'Draft', '10.00', 'USD', 'Credit card', 'Ada Lovelace' ),
			$this->exporter->row( $order )
		);
	}

	/**
	 * Cells that start like a formula are made plain text.
	 *
	 * @dataProvider formula_provider
	 *
	 * @param string $input    Cell text.
	 * @param string $expected Safe text.
	 */
	public function test_safe_cell( $input, $expected ) {
		$this->assertSame( $expected, Soclean_Exporter::safe_cell( $input ) );
	}

	/**
	 * Cases for test_safe_cell().
	 *
	 * @return array
	 */
	public function formula_provider() {
		return array(
			'equals'          => array( '=HYPERLINK("http://x","y")', '\'=HYPERLINK("http://x","y")' ),
			'plus'            => array( '+1+1', '\'+1+1' ),
			'minus'           => array( '-2+3', '\'-2+3' ),
			'at'              => array( '@SUM(A1)', '\'@SUM(A1)' ),
			'tab'             => array( "\t=1", "'\t=1" ),
			'carriage return' => array( "\r=1", "'\r=1" ),
			'plain name'      => array( 'Ada Lovelace', 'Ada Lovelace' ),
			'empty'           => array( '', '' ),
			'inner equals'    => array( 'a=b', 'a=b' ),
		);
	}

	/**
	 * A malicious customer name and payment title are neutralised in the file.
	 */
	public function test_row_neutralises_formulas_in_text_fields() {
		$order          = new WC_Order( 1 );
		$order->first   = '=cmd|calc';
		$order->last    = '';
		$order->payment = '+SUM(1)';

		$row = $this->exporter->row( $order );

		$this->assertSame( "'=cmd|calc", $row[6] );
		$this->assertSame( "'+SUM(1)", $row[5] );
	}

	/**
	 * Commas, quotes and line breaks are quoted by the CSV writer and read back unchanged.
	 */
	public function test_csv_quoting_round_trip() {
		$order         = new WC_Order( 5 );
		$order->first  = 'Smith, "Bob"';
		$order->last   = "Jr\nII";
		WC_Order_Query::$orders = array( $order );

		list( $rows ) = $this->export( array( 'wc-pending' ) );

		$this->assertSame( "Smith, \"Bob\" Jr\nII", $rows[1][6] );
		$this->assertCount( 7, $rows[1] );
	}

	/**
	 * The file name carries the date and is a csv.
	 */
	public function test_filename() {
		$this->assertMatchesRegularExpression( '/^stale-orders-\d{4}-\d{2}-\d{2}\.csv$/', $this->exporter->filename() );
	}
}
