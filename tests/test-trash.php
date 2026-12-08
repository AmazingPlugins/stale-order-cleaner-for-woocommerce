<?php
/**
 * Tests for moving orders to the trash instead of deleting them (trash on).
 *
 * @package StaleOrderCleaner
 */

use PHPUnit\Framework\TestCase;

/**
 * Trash mode, with the trash turned on (the default).
 */
class Test_Trash extends TestCase {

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
		if ( 0 === EMPTY_TRASH_DAYS ) {
			$this->markTestSkipped( 'These tests need the trash turned on. Test_Trash_Off covers the other case.' );
		}
		WC_Order_Query::reset();
		WC_Order::reset();
		$this->cleaner = new Soclean_Cleaner();
		$this->admin   = new Soclean_Admin();
	}

	/**
	 * Tear down.
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['soclean_test_nonce_ok'], $GLOBALS['soclean_test_can'] );
		WC_Order::reset();
		parent::tearDown();
	}

	/**
	 * Build orders and make the query find them.
	 *
	 * @param int $count How many.
	 *
	 * @return WC_Order[]
	 */
	private function find_orders( $count ) {
		$orders = array();
		for ( $i = 1; $i <= $count; $i++ ) {
			$orders[] = new WC_Order( $i );
		}
		WC_Order_Query::$orders = $orders;
		return $orders;
	}

	/**
	 * Run an AJAX handler and return the decoded JSON.
	 *
	 * @param string $method Handler.
	 *
	 * @return array
	 */
	private function call_ajax( $method ) {
		try {
			$this->admin->$method();
		} catch ( Soclean_Test_Exit $e ) {
			return $e->get_data();
		}
		$this->fail( 'Expected Soclean_Test_Exit exception' );
	}

	/**
	 * The trash is on by default, with WordPress's 30 days.
	 */
	public function test_trash_is_available_by_default() {
		$this->assertSame( 30, Soclean_Cleaner::trash_days() );
		$this->assertTrue( Soclean_Cleaner::trash_available() );
	}

	/**
	 * Trash mode moves orders to the trash and does not remove them.
	 */
	public function test_trash_mode_moves_orders_to_trash() {
		$orders = $this->find_orders( 3 );

		$result = $this->cleaner->delete_orders( array( 'wc-pending' ), 0, false, true );

		$this->assertSame( 3, $result['trashed'] );
		$this->assertSame( 0, $result['deleted'] );
		$this->assertSame( 0, $result['skipped'] );
		$this->assertSame( 3, $result['total'] );
		foreach ( $orders as $order ) {
			$this->assertSame( 'trash', $order->get_status() );
			$this->assertNotFalse( wc_get_order( $order->get_id() ), 'The order still exists' );
		}
	}

	/**
	 * Delete mode is unchanged: the orders are gone.
	 */
	public function test_delete_mode_still_removes_orders() {
		$orders = $this->find_orders( 2 );

		$result = $this->cleaner->delete_orders( array( 'wc-pending' ), 0, false );

		$this->assertSame( 2, $result['deleted'] );
		$this->assertSame( 0, $result['trashed'] );
		foreach ( $orders as $order ) {
			$this->assertFalse( wc_get_order( $order->get_id() ) );
		}
	}

	/**
	 * Orders already in the trash are counted as skipped and are not loaded or changed.
	 */
	public function test_trash_mode_skips_orders_already_in_trash() {
		$orders = $this->find_orders( 4 );
		foreach ( $orders as $order ) {
			$order->status = 'trash';
		}

		$result = $this->cleaner->delete_orders( array( 'wc-trash' ), 0, false, true );

		$this->assertSame( 4, $result['skipped'] );
		$this->assertSame( 0, $result['trashed'] );
		$this->assertSame( 0, $result['deleted'] );
		$this->assertSame( 'ids', WC_Order_Query::$last_args['return'], 'Only ids were read, no order objects' );
		foreach ( $orders as $order ) {
			$this->assertNotFalse( wc_get_order( $order->get_id() ) );
		}
	}

	/**
	 * A mix of statuses trashes the trashable ones and skips the trashed ones.
	 */
	public function test_trash_mode_mixed_statuses() {
		$this->find_orders( 2 );

		$result = $this->cleaner->delete_orders( array( 'wc-pending', 'wc-trash' ), 0, false, true );

		$this->assertSame( 2, $result['trashed'], 'The pending orders' );
		$this->assertSame( 2, $result['skipped'], 'The query returns two for the trash status too' );
		$this->assertSame( 4, $result['total'] );
	}

	/**
	 * Orders this run moves to the trash are not counted as "already in the trash".
	 *
	 * The statuses are handled in order, so the Trashed status comes after the others. It must be counted
	 * before anything is moved.
	 */
	public function test_orders_trashed_by_this_run_are_not_counted_as_already_trashed() {
		$a         = new WC_Order( 1 );
		$b         = new WC_Order( 2 );
		$old       = new WC_Order( 3 );
		$old->status = 'trash';
		WC_Order_Query::$orders           = array( $a, $b, $old );
		WC_Order_Query::$filter_by_status = true;

		$result = $this->cleaner->delete_orders( array( 'wc-pending', 'wc-trash' ), 0, false, true );

		$this->assertSame( 2, $result['trashed'] );
		$this->assertSame( 1, $result['skipped'], 'Only the order that was already in the trash' );
		$this->assertSame( 3, $result['total'] );
		$this->assertSame( 'trash', $a->get_status() );
	}

	/**
	 * Sending the same status twice does not double the skipped count.
	 */
	public function test_duplicate_trash_status_is_counted_once() {
		$old         = new WC_Order( 3 );
		$old->status = 'trash';
		WC_Order_Query::$orders           = array( $old );
		WC_Order_Query::$filter_by_status = true;

		$result = $this->cleaner->delete_orders( array( 'wc-trash', 'wc-trash' ), 0, false, true );

		$this->assertSame( 1, $result['skipped'] );
		$this->assertSame( 1, $result['total'] );
	}

	/**
	 * If the order did not end up in the trash, it is reported as deleted, not as trashed.
	 */
	public function test_trash_mode_reports_orders_that_were_removed_for_good() {
		$this->find_orders( 3 );
		WC_Order::$trash_is_permanent = true;

		$result = $this->cleaner->delete_orders( array( 'wc-pending' ), 0, false, true );

		$this->assertSame( 0, $result['trashed'] );
		$this->assertSame( 3, $result['deleted'] );
	}

	/**
	 * A dry run in trash mode changes nothing.
	 */
	public function test_dry_run_in_trash_mode_changes_nothing() {
		$orders = $this->find_orders( 3 );

		$result = $this->cleaner->delete_orders( array( 'wc-pending', 'wc-trash' ), 0, true, true );

		$this->assertSame( 6, $result['total'] );
		$this->assertSame( 3, $result['skipped'] );
		$this->assertSame( 0, $result['trashed'] );
		$this->assertSame( 0, $result['deleted'] );
		foreach ( $orders as $order ) {
			$this->assertSame( 'pending', $order->get_status() );
		}
	}

	/**
	 * Scan reports how many orders can be moved and how many are already in the trash.
	 */
	public function test_scan_reports_trashable_and_already_trashed() {
		$this->find_orders( 3 );
		$_POST = array( 'statuses' => array( 'wc-pending', 'wc-trash' ), 'age_days' => 0, 'nonce' => 'x' );

		$data = $this->call_ajax( 'ajax_scan' )['data'];

		$this->assertSame( 6, $data['total'] );
		$this->assertSame( 3, $data['already_trashed'] );
		$this->assertSame( 3, $data['trashable'] );
		$this->assertSame( 'Move 3 orders to the trash', $data['i18n']['trashLabel'] );
		$this->assertSame( 'Delete all 6 matching orders', $data['i18n']['deleteLabel'] );
		$this->assertStringContainsString( 'Move 3 orders to the trash?', $data['i18n']['confirmTrash'] );
		$this->assertStringContainsString( 'for 30 days', $data['i18n']['confirmTrash'] );
		$this->assertStringContainsString( '3 orders are already in the trash', $data['i18n']['confirmTrash'] );
		$this->assertStringContainsString( 'permanently delete 6 orders', $data['i18n']['confirmDelete'] );
	}

	/**
	 * Only trashed orders: the trash button has nothing to do.
	 */
	public function test_scan_with_only_trashed_orders() {
		$this->find_orders( 2 );
		$_POST = array( 'statuses' => array( 'wc-trash' ), 'age_days' => 0, 'nonce' => 'x' );

		$data = $this->call_ajax( 'ajax_scan' )['data'];

		$this->assertSame( 0, $data['trashable'] );
		$this->assertStringContainsString( 'already in the trash', $data['i18n']['trashLabel'] );
	}

	/**
	 * The delete action needs an explicit mode, and a bad one changes nothing.
	 *
	 * @dataProvider bad_modes
	 *
	 * @param mixed $mode Mode value, or null for none.
	 */
	public function test_delete_requires_a_valid_mode( $mode ) {
		$orders = $this->find_orders( 2 );
		$_POST  = array( 'statuses' => array( 'wc-pending' ), 'age_days' => 0, 'nonce' => 'x' );
		if ( null !== $mode ) {
			$_POST['mode'] = $mode;
		}

		$data = $this->call_ajax( 'ajax_delete' );

		$this->assertFalse( $data['success'] );
		$this->assertStringContainsString( 'Choose whether', $data['data']['message'] );
		$this->assertSame( 0, WC_Order_Query::$queries, 'No query ran' );
		foreach ( $orders as $order ) {
			$this->assertSame( 'pending', $order->get_status() );
		}
	}

	/**
	 * Bad mode values.
	 *
	 * @return array
	 */
	public function bad_modes() {
		return array(
			'missing'   => array( null ),
			'empty'     => array( '' ),
			'unknown'   => array( 'archive' ),
			'uppercase' => array( 'TRASH-ISH' ),
		);
	}

	/**
	 * Trash action reports what it did and sends fresh summary cards.
	 */
	public function test_delete_in_trash_mode_message_and_cards() {
		$orders = $this->find_orders( 2 );
		$_POST  = array( 'statuses' => array( 'wc-pending' ), 'age_days' => 0, 'mode' => 'trash', 'nonce' => 'x' );

		$data = $this->call_ajax( 'ajax_delete' );

		$this->assertTrue( $data['success'] );
		$this->assertSame( 2, $data['data']['trashed'] );
		$this->assertSame( 0, $data['data']['deleted'] );
		$this->assertStringContainsString( '2 orders moved to the trash.', $data['data']['i18n']['done'] );
		$this->assertStringContainsString( 'Restore them from WooCommerce > Orders > Trash within 30 days', $data['data']['i18n']['done'] );
		$this->assertStringContainsString( 'soclean-card', $data['data']['cards'] );
		foreach ( $orders as $order ) {
			$this->assertSame( 'trash', $order->get_status() );
		}
	}

	/**
	 * The trash message mentions skipped orders, and says plainly when orders were removed for good.
	 */
	public function test_delete_in_trash_mode_message_mentions_skipped_and_removed() {
		$this->find_orders( 2 );
		WC_Order::$trash_is_permanent = true;
		$_POST                        = array( 'statuses' => array( 'wc-pending', 'wc-trash' ), 'age_days' => 0, 'mode' => 'trash', 'nonce' => 'x' );

		$done = $this->call_ajax( 'ajax_delete' )['data']['i18n']['done'];

		$this->assertStringContainsString( '2 orders are already in the trash and were left alone.', $done );
		$this->assertStringContainsString( '2 orders could not be moved to the trash and were deleted permanently.', $done );
		$this->assertStringStartsWith( 'No orders were moved to the trash.', $done );
	}

	/**
	 * Permanent delete keeps its own message.
	 */
	public function test_delete_in_delete_mode() {
		$orders = $this->find_orders( 2 );
		$_POST  = array( 'statuses' => array( 'wc-pending' ), 'age_days' => 0, 'mode' => 'delete', 'nonce' => 'x' );

		$data = $this->call_ajax( 'ajax_delete' );

		$this->assertSame( '2 orders deleted.', $data['data']['i18n']['done'] );
		$this->assertSame( 2, $data['data']['deleted'] );
		$this->assertFalse( wc_get_order( $orders[0]->get_id() ) );
	}

	/**
	 * With the trash on, the page defaults to moving orders to the trash.
	 */
	public function test_page_defaults_to_trash() {
		ob_start();
		$this->admin->render_page();
		$output = ob_get_clean();

		$this->assertMatchesRegularExpression( '/value="trash"[^>]*checked/', $output );
		$this->assertDoesNotMatchRegularExpression( '/value="trash"[^>]*disabled/', $output );
		$this->assertDoesNotMatchRegularExpression( '/value="delete"[^>]*checked/', $output );
		$this->assertStringContainsString( 'can be restored for 30 days', $output );
		$this->assertStringNotContainsString( 'turned off', $output );
	}
}
