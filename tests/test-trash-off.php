<?php
/**
 * Tests for a site that has the trash turned off (EMPTY_TRASH_DAYS is 0).
 *
 * These only run when the suite is started with SOCLEAN_TEST_TRASH_DAYS=0, because a PHP constant cannot be
 * changed once it is set. `composer test` runs them.
 *
 * @package StaleOrderCleaner
 */

use PHPUnit\Framework\TestCase;

/**
 * Trash off: "move to the trash" must be refused, never turned into a permanent delete.
 */
class Test_Trash_Off extends TestCase {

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
		if ( 0 !== EMPTY_TRASH_DAYS ) {
			$this->markTestSkipped( 'Run with SOCLEAN_TEST_TRASH_DAYS=0 to test a site with the trash turned off.' );
		}
		WC_Order_Query::reset();
		WC_Order::reset();
		$this->admin = new Soclean_Admin();
	}

	/**
	 * The trash is reported as unavailable.
	 */
	public function test_trash_is_not_available() {
		$this->assertSame( 0, Soclean_Cleaner::trash_days() );
		$this->assertFalse( Soclean_Cleaner::trash_available() );
	}

	/**
	 * The cleaner changes nothing in trash mode, and does not fall back to deleting.
	 */
	public function test_cleaner_refuses_trash_mode() {
		$order                  = new WC_Order( 1 );
		WC_Order_Query::$orders = array( $order );

		$result = ( new Soclean_Cleaner() )->delete_orders( array( 'wc-pending' ), 0, false, true );

		$this->assertSame( array( 'deleted' => 0, 'trashed' => 0, 'skipped' => 0, 'total' => 0 ), $result );
		$this->assertSame( 0, WC_Order_Query::$queries, 'No query ran' );
		$this->assertSame( 'pending', $order->get_status() );
		$this->assertNotFalse( wc_get_order( 1 ) );
	}

	/**
	 * A dry run in trash mode still counts, so a scan works on these sites.
	 */
	public function test_dry_run_still_counts() {
		WC_Order_Query::$orders = array( new WC_Order( 1 ), new WC_Order( 2 ) );

		$result = ( new Soclean_Cleaner() )->delete_orders( array( 'wc-pending' ), 0, true, true );

		$this->assertSame( 2, $result['total'] );
	}

	/**
	 * The AJAX action refuses with a clear message and touches nothing.
	 */
	public function test_ajax_refuses_trash_mode() {
		$order                  = new WC_Order( 1 );
		WC_Order_Query::$orders = array( $order );
		$_POST                  = array( 'statuses' => array( 'wc-pending' ), 'age_days' => 0, 'mode' => 'trash', 'nonce' => 'x' );

		try {
			$this->admin->ajax_delete();
			$this->fail( 'Expected Soclean_Test_Exit exception' );
		} catch ( Soclean_Test_Exit $e ) {
			$data = $e->get_data();
		}

		$this->assertFalse( $data['success'] );
		$this->assertStringContainsString( 'trash is turned off', $data['data']['message'] );
		$this->assertStringContainsString( 'Nothing was changed', $data['data']['message'] );
		$this->assertSame( 0, WC_Order_Query::$queries );
		$this->assertNotFalse( wc_get_order( 1 ) );
	}

	/**
	 * Permanent delete still works on these sites.
	 */
	public function test_permanent_delete_still_works() {
		WC_Order_Query::$orders = array( new WC_Order( 1 ) );
		$_POST                  = array( 'statuses' => array( 'wc-pending' ), 'age_days' => 0, 'mode' => 'delete', 'nonce' => 'x' );

		try {
			$this->admin->ajax_delete();
			$this->fail( 'Expected Soclean_Test_Exit exception' );
		} catch ( Soclean_Test_Exit $e ) {
			$data = $e->get_data();
		}

		$this->assertTrue( $data['success'] );
		$this->assertFalse( wc_get_order( 1 ) );
	}

	/**
	 * A batch in trash mode changes nothing when the trash is off.
	 */
	public function test_batch_refuses_trash_mode() {
		$order = new WC_Order( 1 );
		WC_Order_Query::$orders = array( $order );

		$result = ( new Soclean_Cleaner() )->process_batch( array( 'wc-pending' ), time(), true, 10 );

		$this->assertSame( array( 'trashed' => 0, 'deleted' => 0, 'failed' => 0, 'remaining' => 0, 'stalled' => false ), $result );
		$this->assertSame( 'pending', $order->get_status() );
		$this->assertArrayHasKey( 1, WC_Order::$registry );
	}

	/**
	 * The page turns the trash option off, selects permanent delete, and says why.
	 */
	public function test_page_disables_trash_option() {
		ob_start();
		$this->admin->render_page();
		$output = ob_get_clean();

		$this->assertMatchesRegularExpression( '/value="trash"[^>]*disabled/', $output );
		$this->assertMatchesRegularExpression( '/value="delete"[^>]*checked/', $output );
		$this->assertStringContainsString( 'EMPTY_TRASH_DAYS is 0', $output );
		// No promise of "0 days" next to the disabled option.
		$this->assertStringNotContainsString( 'can be restored for', $output );
	}
}
