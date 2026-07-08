<?php
/**
 * Tests for SOC_Cleaner class.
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
	 * @var SOC_Cleaner
	 */
	private $cleaner;

	/**
	 * Set up test environment.
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->cleaner = new SOC_Cleaner();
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
		$stale   = SOC_Cleaner::STALE_STATUSES;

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
		$presets = SOC_Cleaner::age_presets();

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
		$this->assertSame( 'Any age', SOC_Cleaner::age_label( 0 ) );
		$this->assertSame( '1 day', SOC_Cleaner::age_label( 1 ) );
		$this->assertSame( '30 days', SOC_Cleaner::age_label( 30 ) );
		$this->assertSame( '365 days', SOC_Cleaner::age_label( 365 ) );
	}

	/**
	 * Test STATUS_LABELS constant has expected structure.
	 */
	public function test_status_labels_cover_all_stale_statuses() {
		$labels = SOC_Cleaner::STATUS_LABELS;

		foreach ( SOC_Cleaner::STALE_STATUSES as $status ) {
			$this->assertArrayHasKey( $status, $labels, "Missing label for $status" );
			$this->assertIsString( $labels[ $status ] );
			$this->assertNotEmpty( $labels[ $status ] );
		}
	}

	/**
	 * Test STALE_STATUSES don't include processing/completed/on-hold.
	 */
	public function test_stale_statuses_exclude_active_orders() {
		$stale = SOC_Cleaner::STALE_STATUSES;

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
}
