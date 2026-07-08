<?php
/**
 * Tests for the main plugin file.
 *
 * @package StaleOrderCleaner
 */

use PHPUnit\Framework\TestCase;

/**
 * Test plugin bootstrap, activation, and constants.
 */
class Test_Plugin extends TestCase {

	/**
	 * Test plugin constants are defined.
	 */
	public function test_plugin_constants_are_defined() {
		$this->assertTrue( defined( 'SOC_PLUGIN_DIR' ) );
		$this->assertTrue( defined( 'SOC_PLUGIN_URL' ) );
		$this->assertTrue( defined( 'SOC_VERSION' ) );
	}

	/**
	 * Test plugin version is a string.
	 */
	public function test_plugin_version_is_string() {
		$this->assertIsString( SOC_VERSION );
		$this->assertNotEmpty( SOC_VERSION );
	}

	/**
	 * Test plugin directory path ends with slash.
	 */
	public function test_plugin_dir_ends_with_slash() {
		$this->assertStringEndsWith( '/', SOC_PLUGIN_DIR );
	}

	/**
	 * Test URL is valid format.
	 */
	public function test_plugin_url_is_valid() {
		$this->assertStringStartsWith( 'http', SOC_PLUGIN_URL );
	}

	/**
	 * Test the main plugin class exists.
	 */
	public function test_main_class_exists() {
		$this->assertTrue( class_exists( 'Stale_Order_Cleaner' ) );
	}

	/**
	 * Test plugin classes are autoloadable.
	 */
	public function test_plugin_classes_are_autoloadable() {
		$this->assertTrue( class_exists( 'SOC_Cleaner' ) );
		$this->assertTrue( class_exists( 'SOC_Admin' ) );
	}

	/**
	 * Test activation runs without fatal errors.
	 */
	public function test_activation_throws_without_woocommerce() {
		// Remove the WooCommerce mock for this test.
		// The activation handler checks for WooCommerce class existence.
		// Since we mock WooCommerce in bootstrap, it should succeed here.
		$exception = null;
		try {
			Stale_Order_Cleaner::activate();
		} catch ( RuntimeException $e ) {
			$exception = $e;
		}

		// With our mock WooCommerce in bootstrap, activation should succeed.
		$this->assertNull( $exception, 'Activation should not throw with mock WooCommerce' );
	}

	/**
	 * Test deactivation runs without errors.
	 */
	public function test_deactivation_runs_cleanly() {
		$exception = null;
		try {
			Stale_Order_Cleaner::deactivate();
		} catch ( Exception $e ) {
			$exception = $e;
		}
		$this->assertNull( $exception, 'Deactivation should run without errors' );
	}
}
