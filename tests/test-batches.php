<?php
/**
 * Tests for moving orders to the trash or deleting them in batches.
 *
 * @package StaleOrderCleaner
 */

use PHPUnit\Framework\TestCase;

/**
 * Batched trash and delete.
 */
class Test_Batches extends TestCase {

	/**
	 * Cleaner.
	 *
	 * @var Soclean_Cleaner
	 */
	private $cleaner;

	/**
	 * Admin.
	 *
	 * @var Soclean_Admin
	 */
	private $admin;

	/**
	 * Set up.
	 */
	protected function setUp(): void {
		parent::setUp();
		WC_Order_Query::reset();
		WC_Order::reset();
		WC_Order_Query::$filter_by_status = true;
		$this->cleaner                    = new Soclean_Cleaner();
		$this->admin                      = new Soclean_Admin();
		$GLOBALS['soclean_test_nonce_ok']     = true;
		$GLOBALS['soclean_test_can']          = true;
	}

	/**
	 * Tear down.
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['soclean_test_nonce_ok'], $GLOBALS['soclean_test_can'] );
		WC_Order::reset();
		$_POST = array();
		parent::tearDown();
	}

	/**
	 * Make orders the query finds.
	 *
	 * @param int    $count  How many.
	 * @param string $status Their status.
	 * @param int    $first  Id of the first one.
	 *
	 * @return WC_Order[]
	 */
	private function make_orders( $count, $status = 'pending', $first = 1 ) {
		$orders = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$order         = new WC_Order( $first + $i );
			$order->status = $status;
			$orders[]      = $order;
		}
		WC_Order_Query::$orders = array_merge( WC_Order_Query::$orders, $orders );
		return $orders;
	}

	/**
	 * Run an AJAX handler and return the decoded JSON.
	 *
	 * @param array $post Request.
	 *
	 * @return array
	 */
	private function delete_request( array $post ) {
		$_POST = array_merge( array( 'statuses' => array( 'wc-pending' ), 'age_days' => 0, 'nonce' => 'x' ), $post );
		try {
			$this->admin->ajax_delete();
		} catch ( Soclean_Test_Exit $e ) {
			return $e->get_data();
		}
		$this->fail( 'Expected Soclean_Test_Exit exception' );
	}

	/**
	 * A batch handles only as many orders as it was given, and says how many are left.
	 */
	public function test_a_batch_handles_batch_size_orders_and_reports_the_rest() {
		$this->make_orders( 5 );

		$result = $this->cleaner->process_batch( array( 'wc-pending' ), time(), false, 2 );

		$this->assertSame( 2, $result['deleted'] );
		$this->assertSame( 3, $result['remaining'] );
		$this->assertFalse( $result['stalled'] );
		$this->assertCount( 3, WC_Order::$registry );
	}

	/**
	 * Repeating batches ends with nothing left.
	 */
	public function test_repeating_batches_clears_everything() {
		$this->make_orders( 5 );
		$deleted = 0;
		for ( $i = 0; $i < 10; $i++ ) {
			$result  = $this->cleaner->process_batch( array( 'wc-pending' ), time(), false, 2 );
			$deleted += $result['deleted'];
			if ( 0 === $result['remaining'] ) {
				break;
			}
		}
		$this->assertSame( 5, $deleted );
		$this->assertCount( 0, WC_Order::$registry );
	}

	/**
	 * The batch size is clamped to 1 to 200.
	 */
	public function test_batch_size_is_clamped() {
		$this->make_orders( 250 );

		$big = $this->cleaner->process_batch( array( 'wc-pending' ), time(), false, 99999 );
		$this->assertSame( Soclean_Cleaner::MAX_BATCH_SIZE, $big['deleted'] );
		$this->assertSame( 50, $big['remaining'] );

		$small = $this->cleaner->process_batch( array( 'wc-pending' ), time(), false, 0 );
		$this->assertSame( 1, $small['deleted'] );
	}

	/**
	 * Only ids are queried, in a stable order, with the age line.
	 */
	public function test_query_asks_for_ids_in_stable_order_with_the_cutoff() {
		$this->make_orders( 1 );
		$cutoff = 1700000000;

		$this->cleaner->process_batch( array( 'wc-pending' ), $cutoff, false, 10 );

		// The first query of the batch is the count, then the ids query, then the count again.
		$this->assertSame( 'ids', WC_Order_Query::$last_args['return'] );
		$this->assertSame( '<' . $cutoff, WC_Order_Query::$last_args['date_created'] );
		$this->assertSame( 'date ID', WC_Order_Query::$last_args['orderby'] );
	}

	/**
	 * Trash mode moves orders to the trash, leaves orders already there alone, and does not count them as left.
	 */
	public function test_trash_mode_leaves_trashed_orders_alone() {
		if ( 0 === EMPTY_TRASH_DAYS ) {
			$this->markTestSkipped( 'Needs the trash on.' );
		}
		$pending = $this->make_orders( 3, 'pending', 1 );
		$trashed = $this->make_orders( 2, 'trash', 10 );

		$result = $this->cleaner->process_batch( array( 'wc-pending', 'wc-trash' ), time(), true, 2 );

		$this->assertSame( 2, $result['trashed'] );
		$this->assertSame( 0, $result['deleted'] );
		$this->assertSame( 1, $result['remaining'], 'Only the one pending order is left; the trashed ones are not in the count' );
		$this->assertSame( 'trash', $trashed[0]->get_status() );
		$this->assertSame( 'trash', $pending[0]->get_status() );
		$this->assertSame( 'pending', $pending[2]->get_status() );
	}

	/**
	 * An order that refuses to go makes the batch report a stall instead of looping forever.
	 */
	public function test_a_batch_that_changes_nothing_is_stalled() {
		$orders                  = $this->make_orders( 2 );
		WC_Order::$blocked_ids   = array( 1, 2 );

		$result = $this->cleaner->process_batch( array( 'wc-pending' ), time(), false, 10 );

		$this->assertSame( 2, $result['deleted'], 'The call tried both' );
		$this->assertSame( 2, $result['remaining'] );
		$this->assertTrue( $result['stalled'] );
		$this->assertSame( 'pending', $orders[0]->get_status() );
	}

	/**
	 * In trash mode an order that stays where it is counts as failed, not trashed.
	 */
	public function test_trash_mode_counts_an_order_that_stays_as_failed() {
		if ( 0 === EMPTY_TRASH_DAYS ) {
			$this->markTestSkipped( 'Needs the trash on.' );
		}
		$this->make_orders( 3 );
		WC_Order::$blocked_ids = array( 2 );

		$result = $this->cleaner->process_batch( array( 'wc-pending' ), time(), true, 10 );

		$this->assertSame( 2, $result['trashed'] );
		$this->assertSame( 1, $result['failed'] );
		$this->assertSame( 1, $result['remaining'] );
		$this->assertFalse( $result['stalled'], 'Progress was made' );
	}

	/**
	 * The age line is fixed at the start of a run and cannot be pushed later by the request.
	 */
	public function test_run_cutoff() {
		$now = time();

		$first = Soclean_Cleaner::run_cutoff( 30, 0 );
		$this->assertEqualsWithDelta( $now - 30 * DAY_IN_SECONDS, $first, 2 );

		$this->assertSame( $first - 500, Soclean_Cleaner::run_cutoff( 30, $first - 500 ), 'An earlier line from the run start is kept' );
		$this->assertEqualsWithDelta( $first, Soclean_Cleaner::run_cutoff( 30, $now + 99999 ), 2, 'A later line is pulled back to the age filter' );
		$this->assertEqualsWithDelta( $now, Soclean_Cleaner::run_cutoff( 0, 0 ), 2, 'No age filter means "created before the run started"' );
		$this->assertSame( $now - 100, Soclean_Cleaner::run_cutoff( 0, $now - 100 ) );
	}

	/**
	 * The first request starts a run: it returns the age line and, when there is more, says it is not done.
	 */
	public function test_first_request_returns_cutoff_progress_and_not_done() {
		$this->make_orders( 5 );

		$data = $this->delete_request( array( 'mode' => 'delete', 'batch_size' => 2 ) );

		$this->assertTrue( $data['success'] );
		$d = $data['data'];
		$this->assertFalse( $d['done'] );
		$this->assertSame( 2, $d['deleted'] );
		$this->assertSame( 3, $d['remaining'] );
		$this->assertGreaterThan( 0, $d['cutoff'] );
		$this->assertSame( '2 orders deleted so far, 3 left…', $d['i18n']['progress'] );
		$this->assertStringContainsString( '3 matching orders are still waiting. Run a new scan to see them.', $d['i18n']['stopped'] );
		$this->assertStringContainsString( 'soclean-card', $d['cards'] );
	}

	/**
	 * A whole run: the totals add up across requests and the last one is done.
	 */
	public function test_a_whole_run_adds_up() {
		$this->make_orders( 5 );
		$post = array( 'mode' => 'delete', 'batch_size' => 2 );

		for ( $i = 0; $i < 6; $i++ ) {
			$data = $this->delete_request( $post )['data'];
			$post = array_merge( $post, array( 'cutoff' => $data['cutoff'], 'trashed' => $data['trashed'], 'deleted' => $data['deleted'], 'skipped' => $data['skipped'] ) );
			if ( $data['done'] ) {
				break;
			}
		}

		$this->assertTrue( $data['done'] );
		$this->assertSame( 5, $data['deleted'] );
		$this->assertSame( 0, $data['remaining'] );
		$this->assertSame( '5 orders deleted.', $data['i18n']['done'] );
		$this->assertCount( 0, WC_Order::$registry );
		$this->assertSame( 3, $i + 1, 'Three requests: 2 + 2 + 1' );
	}

	/**
	 * In trash mode the number of orders already in the trash is counted on the first request only, so orders the
	 * run itself trashes are never counted as "already there".
	 */
	public function test_skipped_is_counted_once_on_the_first_request() {
		if ( 0 === EMPTY_TRASH_DAYS ) {
			$this->markTestSkipped( 'Needs the trash on.' );
		}
		$this->make_orders( 4, 'pending', 1 );
		$this->make_orders( 2, 'trash', 10 );
		$post = array( 'mode' => 'trash', 'statuses' => array( 'wc-pending', 'wc-trash' ), 'batch_size' => 2 );

		$first = $this->delete_request( $post )['data'];
		$this->assertSame( 2, $first['skipped'] );
		$this->assertSame( 2, $first['trashed'] );

		$post   = array_merge( $post, array( 'cutoff' => $first['cutoff'], 'trashed' => $first['trashed'], 'deleted' => $first['deleted'], 'skipped' => $first['skipped'] ) );
		$second = $this->delete_request( $post )['data'];

		$this->assertTrue( $second['done'] );
		$this->assertSame( 2, $second['skipped'], 'Still 2: the 4 orders the run trashed are not counted as already there' );
		$this->assertSame( 4, $second['trashed'] );
		$this->assertStringContainsString( '4 orders moved to the trash.', $second['i18n']['done'] );
		$this->assertStringContainsString( '2 orders are already in the trash and were left alone.', $second['i18n']['done'] );
	}

	/**
	 * A stalled run ends with a clear message and is marked done, so the page stops asking.
	 */
	public function test_stalled_run_ends_with_a_message() {
		$this->make_orders( 2 );
		WC_Order::$blocked_ids = array( 1, 2 );

		$d = $this->delete_request( array( 'mode' => 'delete' ) )['data'];

		$this->assertTrue( $d['done'] );
		$this->assertTrue( $d['stalled'] );
		$this->assertStringContainsString( 'Stopped: 2 orders could not be handled', $d['i18n']['done'] );
	}

	/**
	 * The totals sent back by the page only change message wording, never what is processed.
	 */
	public function test_totals_from_the_page_do_not_widen_what_is_processed() {
		$this->make_orders( 2 );
		$completed         = $this->make_orders( 1, 'completed', 20 );

		$this->delete_request( array( 'mode' => 'delete', 'cutoff' => 1, 'trashed' => 999, 'deleted' => 999, 'skipped' => 999 ) );

		$this->assertSame( 'completed', $completed[0]->get_status() );
		$this->assertArrayHasKey( 20, WC_Order::$registry );
	}
}
