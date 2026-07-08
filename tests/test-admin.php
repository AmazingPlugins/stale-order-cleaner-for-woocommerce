<?php
/**
 * Tests for SOC_Admin class.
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
	 * @var SOC_Admin
	 */
	private $admin;

	/**
	 * Set up test environment.
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->admin = new SOC_Admin();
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

		$this->assertStringContainsString( 'soc-wrap', $output );
		$this->assertStringContainsString( 'Stale Order Cleaner', $output );
		$this->assertStringContainsString( 'soc-cards', $output );
		$this->assertStringContainsString( 'soc-btn-scan', $output );
		$this->assertStringContainsString( 'soc-btn-delete', $output );
		$this->assertStringContainsString( 'soc-results', $output );
		$this->assertStringContainsString( 'soc-loading', $output );
	}

	/**
	 * Test render_page includes status checkboxes.
	 */
	public function test_render_page_includes_status_filters() {
		ob_start();
		$this->admin->render_page();
		$output = ob_get_clean();

		foreach ( SOC_Cleaner::STATUS_LABELS as $label ) {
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

		$this->assertStringContainsString( 'soc-age', $output );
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
			$this->fail( 'Expected SOC_Test_Exit exception' );
		} catch ( SOC_Test_Exit $e ) {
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
			$this->fail( 'Expected SOC_Test_Exit exception' );
		} catch ( SOC_Test_Exit $e ) {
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
			$this->fail( 'Expected SOC_Test_Exit exception' );
		} catch ( SOC_Test_Exit $e ) {
			$data = $e->get_data();
			$this->assertTrue( $data['success'], 'Should return success for valid statuses' );
			$this->assertArrayHasKey( 'total', $data['data'] );
			$this->assertIsInt( $data['data']['total'] );
		}
	}
}
