<?php
/**
 * Tests for Soclean_Cleaner class.
 *
 * @package StaleOrderCleaner
 */

use PHPUnit\Framework\TestCase;

/**
 * Test the order query and deletion engine.
 */
class Test_Cleaner extends TestCase {

	/**
	 * Cleaner instance.
	 *
	 * @var Soclean_Cleaner
	 */
	private $cleaner;

	/**
	 * Set up test environment.
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->cleaner = new Soclean_Cleaner();
		WC_Order_Query::reset();
	}

	/**
	 * Build fake orders for the query mock.
	 *
	 * @param int    $count  How many.
	 * @param string $status Order status.
	 *
	 * @return WC_Order[]
	 */
	private function make_orders( $count, $status = 'pending' ) {
		$orders = array();
		for ( $i = 1; $i <= $count; $i++ ) {
			$order         = new WC_Order( $i );
			$order->status = $status;
			$orders[]      = $order;
		}
		return $orders;
	}

	/**
	 * Test that count_by_status() returns all expected statuses.
	 */
	public function test_count_by_status_returns_all_statuses() {
		$counts = $this->cleaner->count_by_status();

		$expected = array( 'wc-pending', 'wc-failed', 'wc-cancelled', 'wc-draft', 'wc-trash' );
		foreach ( $expected as $status ) {
			$this->assertArrayHasKey( $status, $counts, "Missing status key: $status" );
			$this->assertIsInt( $counts[ $status ], "Count for $status should be integer" );
			$this->assertGreaterThanOrEqual( 0, $counts[ $status ], "Count for $status should be >= 0" );
		}
	}

	/**
	 * Test that total stale count equals sum of individual statuses.
	 */
	public function test_total_is_sum_of_statuses() {
		$counts  = $this->cleaner->count_by_status();
		$total   = array_sum( $counts );
		$stale   = Soclean_Cleaner::STALE_STATUSES;

		// Manually sum from the method.
		$manual_sum = 0;
		foreach ( $stale as $status ) {
			$manual_sum += $this->cleaner->count_orders( $status );
		}

		$this->assertSame( $total, $manual_sum, 'Total should equal sum of all status counts' );
	}

	/**
	 * Test age presets are returned correctly.
	 */
	public function test_age_presets_returns_expected_values() {
		$presets = Soclean_Cleaner::age_presets();

		$this->assertArrayHasKey( 0, $presets );
		$this->assertArrayHasKey( 7, $presets );
		$this->assertArrayHasKey( 30, $presets );
		$this->assertArrayHasKey( 90, $presets );
		$this->assertArrayHasKey( 365, $presets );

		// Labels should be strings.
		foreach ( $presets as $days => $label ) {
			$this->assertIsString( $label, "Label for $days days should be string" );
			$this->assertNotEmpty( $label, "Label for $days days should not be empty" );
		}
	}

	/**
	 * Test age_label returns correct format.
	 */
	public function test_age_label_returns_correct_format() {
		$this->assertSame( 'Any age', Soclean_Cleaner::age_label( 0 ) );
		$this->assertSame( '1 day', Soclean_Cleaner::age_label( 1 ) );
		$this->assertSame( '30 days', Soclean_Cleaner::age_label( 30 ) );
		$this->assertSame( '365 days', Soclean_Cleaner::age_label( 365 ) );
	}

	/**
	 * Test STATUS_LABELS constant has expected structure.
	 */
	public function test_status_labels_cover_all_stale_statuses() {
		$labels = Soclean_Cleaner::STATUS_LABELS;

		foreach ( Soclean_Cleaner::STALE_STATUSES as $status ) {
			$this->assertArrayHasKey( $status, $labels, "Missing label for $status" );
			$this->assertIsString( $labels[ $status ] );
			$this->assertNotEmpty( $labels[ $status ] );
		}
	}

	/**
	 * Test STALE_STATUSES don't include processing/completed/on-hold.
	 */
	public function test_stale_statuses_exclude_active_orders() {
		$stale = Soclean_Cleaner::STALE_STATUSES;

		$this->assertNotContains( 'wc-processing', $stale );
		$this->assertNotContains( 'wc-completed', $stale );
		$this->assertNotContains( 'wc-on-hold', $stale );
	}

	/**
	 * Test delete_orders with dry_run=true returns counts without deleting.
	 */
	public function test_dry_run_returns_counts() {
		$result = $this->cleaner->delete_orders(
			array( 'wc-pending', 'wc-failed' ),
			0,
			true
		);

		$this->assertArrayHasKey( 'deleted', $result );
		$this->assertArrayHasKey( 'total', $result );
		$this->assertSame( 0, $result['deleted'], 'Dry run should not delete' );
		$this->assertIsInt( $result['total'] );
	}

	/**
	 * Test delete_orders ignores invalid statuses.
	 */
	public function test_delete_orders_filters_invalid_statuses() {
		$result = $this->cleaner->delete_orders(
			array( 'wc-processing', 'wc-completed', 'wc-invalid-status' ),
			0,
			false
		);

		// These are not stale statuses, so nothing should be deleted.
		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'deleted', $result );
	}

	/**
	 * Test delete_orders with zero selected statuses returns zero.
	 */
	public function test_delete_orders_empty_statuses() {
		$result = $this->cleaner->delete_orders( array(), 0, false );

		$this->assertSame( 0, $result['deleted'] );
		$this->assertSame( 0, $result['total'] );
	}

	/**
	 * count_orders() reads the total from a one-row paginated id query.
	 */
	public function test_count_orders_uses_paginated_id_query() {
		WC_Order_Query::$orders = $this->make_orders( 7 );

		$this->assertSame( 7, $this->cleaner->count_orders( 'wc-pending', 30 ) );
		$this->assertTrue( WC_Order_Query::$last_args['paginate'] );
		$this->assertSame( 1, WC_Order_Query::$last_args['limit'] );
		$this->assertSame( 'ids', WC_Order_Query::$last_args['return'] );
	}

	/**
	 * A dry run counts ids and never asks for full order objects.
	 */
	public function test_dry_run_does_not_load_order_objects() {
		WC_Order_Query::$orders = $this->make_orders( 5 );

		$result = $this->cleaner->delete_orders( array( 'wc-pending', 'wc-failed' ), 0, true );

		$this->assertSame( 10, $result['total'] );
		$this->assertSame( 0, $result['deleted'] );
		$this->assertSame( 'ids', WC_Order_Query::$last_args['return'] );
	}

	/**
	 * list_orders() ignores statuses that are not stale and runs no query.
	 */
	public function test_list_orders_ignores_non_stale_statuses() {
		$result = $this->cleaner->list_orders( array( 'wc-completed', 'wc-processing', 'wc-on-hold' ), 0, 1 );

		$this->assertSame( array(), $result['rows'] );
		$this->assertSame( 0, $result['total'] );
		$this->assertSame( 0, WC_Order_Query::$queries );
	}

	/**
	 * list_orders() maps statuses and passes the paging arguments.
	 */
	public function test_list_orders_query_arguments() {
		WC_Order_Query::$orders = $this->make_orders( 3 );

		$this->cleaner->list_orders( array( 'wc-draft', 'wc-trash', 'wc-pending', 'wc-completed' ), 30, 2, 10 );

		$args = WC_Order_Query::$last_args;
		$this->assertSame( array( 'checkout-draft', 'trash', 'pending' ), $args['status'] );
		$this->assertSame( 10, $args['limit'] );
		$this->assertSame( 2, $args['page'] );
		$this->assertSame( 'date ID', $args['orderby'] );
		$this->assertArrayNotHasKey( 'paged', $args );
		$this->assertTrue( $args['paginate'] );
		$this->assertArrayHasKey( 'date_created', $args );
	}

	/**
	 * list_orders() returns one page and the overall totals.
	 */
	public function test_list_orders_pages() {
		WC_Order_Query::$orders = $this->make_orders( 60 );

		$page1 = $this->cleaner->list_orders( array( 'wc-pending' ), 0, 1 );
		$page3 = $this->cleaner->list_orders( array( 'wc-pending' ), 0, 3 );

		$this->assertCount( 25, $page1['rows'] );
		$this->assertCount( 10, $page3['rows'] );
		$this->assertSame( 60, $page3['total'] );
		$this->assertSame( 3, $page3['pages'] );
		$this->assertSame( 3, $page3['page'] );
		$this->assertSame( 51, $page3['rows'][0]['id'] );
	}

	/**
	 * Page and per-page values are clamped.
	 */
	public function test_list_orders_clamps_paging() {
		WC_Order_Query::$orders = $this->make_orders( 3 );

		$result = $this->cleaner->list_orders( array( 'wc-pending' ), 0, 0, 500 );

		$this->assertSame( 1, $result['page'] );
		$this->assertSame( 1, WC_Order_Query::$last_args['page'] );
		$this->assertSame( 100, WC_Order_Query::$last_args['limit'] );
	}

	/**
	 * Rows contain plain text values for display.
	 */
	public function test_list_orders_row_format() {
		$order         = new WC_Order( 42 );
		$order->status = 'checkout-draft';
		$order->first  = 'Ada';
		$order->last   = 'Lovelace';

		WC_Order_Query::$orders = array( $order );

		$row = $this->cleaner->list_orders( array( 'wc-draft' ), 0, 1 )['rows'][0];

		$this->assertSame( 42, $row['id'] );
		$this->assertSame( '42', $row['number'] );
		$this->assertSame( '2026-01-15', $row['date'] );
		$this->assertSame( 'Draft', $row['status'] );
		$this->assertSame( 'Ada Lovelace', $row['customer'] );
		$this->assertSame( '$10.00', $row['total'] );
		$this->assertStringContainsString( 'post=42', $row['edit_url'] );
	}

	/**
	 * Guest orders with no name give an empty customer value.
	 */
	public function test_list_orders_guest_without_name() {
		WC_Order_Query::$orders = $this->make_orders( 1 );

		$row = $this->cleaner->list_orders( array( 'wc-pending' ), 0, 1 )['rows'][0];

		$this->assertSame( '', $row['customer'] );
	}
}
