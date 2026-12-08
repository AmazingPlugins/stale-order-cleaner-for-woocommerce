<?php
/**
 * Tests for Soclean_Admin class.
 *
 * @package StaleOrderCleaner
 */

use PHPUnit\Framework\TestCase;

/**
 * Test the admin page and AJAX handlers.
 */
class Test_Admin extends TestCase {

	/**
	 * Admin instance.
	 *
	 * @var Soclean_Admin
	 */
	private $admin;

	/**
	 * Set up test environment.
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->admin = new Soclean_Admin();
	}

	/**
	 * Test init hooks are registered.
	 */
	public function test_init_registers_hooks() {
		// The init method calls add_action/add_filter.
		// Since these are mocked in bootstrap, we just verify no error thrown.
		$this->admin->init();
		$this->assertTrue( true, 'init() should complete without errors' );
	}

	/**
	 * Test admin menu is added under WooCommerce.
	 */
	public function test_add_admin_menu_returns_page_hook() {
		$result = $this->admin->add_admin_menu();

		// add_submenu_page is mocked to return 'test_page_hook'.
		$this->assertSame( 'test_page_hook', $result );
	}

	/**
	 * Test enqueue_assets does nothing on wrong hook.
	 */
	public function test_enqueue_assets_skips_wrong_hook() {
		// Should not throw or error on a non-matching hook.
		$this->admin->enqueue_assets( 'some-other-page' );
		$this->assertTrue( true, 'enqueue_assets should silently skip non-matching hooks' );
	}

	/**
	 * Test render_page outputs expected HTML elements.
	 */
	public function test_render_page_contains_key_elements() {
		ob_start();
		$this->admin->render_page();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'soclean-wrap', $output );
		$this->assertStringContainsString( 'Stale Order Cleaner', $output );
		$this->assertStringContainsString( 'soclean-cards', $output );
		$this->assertStringContainsString( 'soclean-btn-scan', $output );
		$this->assertStringContainsString( 'soclean-btn-delete', $output );
		$this->assertStringContainsString( 'soclean-results', $output );
		$this->assertStringContainsString( 'soclean-loading', $output );
	}

	/**
	 * Test render_page includes status checkboxes.
	 */
	public function test_render_page_includes_status_filters() {
		ob_start();
		$this->admin->render_page();
		$output = ob_get_clean();

		foreach ( Soclean_Cleaner::STATUS_LABELS as $label ) {
			$this->assertStringContainsString( $label, $output, "Missing filter: $label" );
		}
	}

	/**
	 * Test render_page includes age dropdown.
	 */
	public function test_render_page_includes_age_filter() {
		ob_start();
		$this->admin->render_page();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'soclean-age', $output );
	}

	/**
	 * Test AJAX scan handler returns error for empty statuses.
	 */
	public function test_ajax_scan_empty_statuses_returns_error() {
		$_POST['statuses'] = array();
		$_POST['age_days'] = 30;
		$_POST['nonce']    = 'test';

		try {
			$this->admin->ajax_scan();
			$this->fail( 'Expected Soclean_Test_Exit exception' );
		} catch ( Soclean_Test_Exit $e ) {
			$data = $e->get_data();
			$this->assertFalse( $data['success'], 'Should return error for empty statuses' );
		}
	}

	/**
	 * Test AJAX delete handler returns error for empty statuses.
	 */
	public function test_ajax_delete_empty_statuses_returns_error() {
		$_POST['statuses'] = array();
		$_POST['age_days'] = 30;
		$_POST['nonce']    = 'test';

		try {
			$this->admin->ajax_delete();
			$this->fail( 'Expected Soclean_Test_Exit exception' );
		} catch ( Soclean_Test_Exit $e ) {
			$data = $e->get_data();
			$this->assertFalse( $data['success'], 'Should return error for empty statuses' );
		}
	}

	/**
	 * Test AJAX scan returns success with valid statuses.
	 */
	public function test_ajax_scan_valid_statuses() {
		$_POST['statuses'] = array( 'wc-pending', 'wc-failed' );
		$_POST['age_days'] = 30;
		$_POST['nonce']    = 'test';

		try {
			$this->admin->ajax_scan();
			$this->fail( 'Expected Soclean_Test_Exit exception' );
		} catch ( Soclean_Test_Exit $e ) {
			$data = $e->get_data();
			$this->assertTrue( $data['success'], 'Should return success for valid statuses' );
			$this->assertArrayHasKey( 'total', $data['data'] );
			$this->assertIsInt( $data['data']['total'] );
		}
	}

	/**
	 * Reset toggles and query mock after each test.
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['soclean_test_nonce_ok'], $GLOBALS['soclean_test_can'] );
		WC_Order_Query::reset();
		parent::tearDown();
	}

	/**
	 * Run an AJAX handler and return the decoded JSON it sent.
	 *
	 * @param string $method Handler method on Soclean_Admin.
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
	 * The page has a container for the order list and the new button label.
	 */
	public function test_render_page_has_order_list_container() {
		ob_start();
		$this->admin->render_page();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'soclean-order-list', $output );
		$this->assertStringNotContainsString( 'Delete Selected', $output );
	}

	/**
	 * Listing without statuses is an error.
	 */
	public function test_ajax_list_empty_statuses_returns_error() {
		$_POST = array( 'statuses' => array(), 'age_days' => 30, 'nonce' => 'x' );

		$this->assertFalse( $this->call_ajax( 'ajax_list' )['success'] );
	}

	/**
	 * Listing returns rows, totals and a page label.
	 */
	public function test_ajax_list_returns_page() {
		$orders = array();
		for ( $i = 1; $i <= 30; $i++ ) {
			$orders[] = new WC_Order( $i );
		}
		WC_Order_Query::$orders = $orders;
		$_POST                  = array( 'statuses' => array( 'wc-pending' ), 'age_days' => 30, 'page' => '2', 'nonce' => 'x' );

		$data = $this->call_ajax( 'ajax_list' );

		$this->assertTrue( $data['success'] );
		$this->assertCount( 5, $data['data']['rows'] );
		$this->assertSame( 30, $data['data']['total'] );
		$this->assertSame( 2, $data['data']['pages'] );
		$this->assertSame( 'Page 2 of 2', $data['data']['label'] );
	}

	/**
	 * The scan sends a label that says how many orders delete will remove.
	 */
	public function test_ajax_scan_sends_delete_label() {
		WC_Order_Query::$orders = array( new WC_Order( 1 ), new WC_Order( 2 ) );
		$_POST                  = array( 'statuses' => array( 'wc-pending' ), 'age_days' => 0, 'nonce' => 'x' );

		$data = $this->call_ajax( 'ajax_scan' );

		$this->assertSame( 2, $data['data']['total'] );
		$this->assertSame( 'Delete all 2 matching orders', $data['data']['i18n']['deleteLabel'] );
	}

	/**
	 * Every action refuses a bad nonce.
	 */
	public function test_ajax_actions_reject_bad_nonce() {
		$GLOBALS['soclean_test_nonce_ok'] = false;
		$_POST                        = array( 'statuses' => array( 'wc-pending' ), 'age_days' => 0, 'nonce' => 'bad' );

		foreach ( array( 'ajax_scan', 'ajax_list', 'ajax_delete' ) as $method ) {
			$data = $this->call_ajax( $method );
			$this->assertFalse( $data['success'], "$method should reject a bad nonce" );
			$this->assertSame( 'Security check failed.', $data['data']['message'] );
		}
		$this->assertSame( 0, WC_Order_Query::$queries, 'No query may run after a failed nonce check' );
	}

	/**
	 * Every action refuses a user without manage_woocommerce.
	 */
	public function test_ajax_actions_reject_missing_capability() {
		$GLOBALS['soclean_test_can'] = false;
		$_POST                   = array( 'statuses' => array( 'wc-pending' ), 'age_days' => 0, 'nonce' => 'x' );

		foreach ( array( 'ajax_scan', 'ajax_list', 'ajax_delete' ) as $method ) {
			$data = $this->call_ajax( $method );
			$this->assertFalse( $data['success'], "$method should reject a user without the capability" );
			$this->assertSame( 'You do not have permission to do this.', $data['data']['message'] );
		}
		$this->assertSame( 0, WC_Order_Query::$queries, 'No query may run without the capability' );
	}

	/**
	 * The export button is on the page, off until a scan finds orders.
	 */
	public function test_render_page_has_disabled_export_button() {
		ob_start();
		$this->admin->render_page();
		$output = ob_get_clean();

		$this->assertMatchesRegularExpression( '/id="soclean-btn-export"[^>]*disabled/', $output );
	}

	/**
	 * The export refuses a bad nonce and runs no query.
	 */
	public function test_export_rejects_bad_nonce() {
		$GLOBALS['soclean_test_nonce_ok'] = false;
		$_POST                        = array( 'statuses' => array( 'wc-pending' ), 'age_days' => 0, 'nonce' => 'bad' );

		$this->expectException( RuntimeException::class );
		$this->expectExceptionMessage( 'Security check failed.' );

		try {
			$this->admin->handle_export();
		} finally {
			$this->assertSame( 0, WC_Order_Query::$queries );
		}
	}

	/**
	 * The export refuses a user without manage_woocommerce and runs no query.
	 */
	public function test_export_rejects_missing_capability() {
		$GLOBALS['soclean_test_can'] = false;
		$_POST                   = array( 'statuses' => array( 'wc-pending' ), 'age_days' => 0, 'nonce' => 'x' );

		$this->expectException( RuntimeException::class );
		$this->expectExceptionMessage( 'You do not have permission to do this.' );

		try {
			$this->admin->handle_export();
		} finally {
			$this->assertSame( 0, WC_Order_Query::$queries );
		}
	}

	/**
	 * The export needs at least one status, and a string instead of a list is not accepted.
	 */
	public function test_export_requires_statuses() {
		foreach ( array( array(), 'wc-pending' ) as $statuses ) {
			$_POST = array( 'statuses' => $statuses, 'age_days' => 0, 'nonce' => 'x' );
			try {
				$this->admin->handle_export();
				$this->fail( 'Expected wp_die' );
			} catch ( RuntimeException $e ) {
				$this->assertSame( 'Select at least one order status.', $e->getMessage() );
			}
		}
		$this->assertSame( 0, WC_Order_Query::$queries );
	}

	/**
	 * Scan, list, delete and export all treat a statuses value that is not a list of strings as "no statuses",
	 * and none of them touches an order.
	 */
	public function test_every_action_rejects_statuses_that_are_not_a_list_of_strings() {
		foreach ( array( 'wc-pending', array( array( 'wc-pending' ) ), array( array() ) ) as $statuses ) {
			foreach ( array( 'ajax_scan', 'ajax_list', 'ajax_delete' ) as $action ) {
				$_POST = array( 'statuses' => $statuses, 'age_days' => 30, 'mode' => 'trash', 'nonce' => 'x' );
				$data  = $this->call_ajax( $action );
				$this->assertFalse( $data['success'], $action . ' should refuse ' . wp_json_encode( $statuses ) );
				$this->assertSame( 'Select at least one order status.', $data['data']['message'] );
			}
		}
		$this->assertSame( 0, WC_Order_Query::$queries );
	}

	/**
	 * A mixed list keeps its string values and drops the rest.
	 */
	public function test_mixed_statuses_keep_only_the_strings() {
		$_POST = array( 'statuses' => array( 'wc-pending', array( 'x' ), 'wc-failed' ), 'age_days' => 30, 'nonce' => 'x' );
		$data  = $this->call_ajax( 'ajax_scan' );
		$this->assertTrue( $data['success'] );
	}
}
