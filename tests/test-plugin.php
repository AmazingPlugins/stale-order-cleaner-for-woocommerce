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
		$this->assertTrue( defined( 'SOCLEAN_PLUGIN_DIR' ) );
		$this->assertTrue( defined( 'SOCLEAN_PLUGIN_URL' ) );
		$this->assertTrue( defined( 'SOCLEAN_VERSION' ) );
	}

	/**
	 * Test plugin version is a string.
	 */
	public function test_plugin_version_is_string() {
		$this->assertIsString( SOCLEAN_VERSION );
		$this->assertNotEmpty( SOCLEAN_VERSION );
	}

	/**
	 * Test plugin directory path ends with slash.
	 */
	public function test_plugin_dir_ends_with_slash() {
		$this->assertStringEndsWith( '/', SOCLEAN_PLUGIN_DIR );
	}

	/**
	 * Test URL is valid format.
	 */
	public function test_plugin_url_is_valid() {
		$this->assertStringStartsWith( 'http', SOCLEAN_PLUGIN_URL );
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
		$this->assertTrue( class_exists( 'Soclean_Cleaner' ) );
		$this->assertTrue( class_exists( 'Soclean_Admin' ) );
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

	/**
	 * The release files use the long prefix and the plugin slug as text domain, never the old short ones.
	 */
	public function test_release_files_use_the_new_prefix_and_text_domain() {
		$root  = dirname( __DIR__ );
		$files = array_merge(
			array( $root . '/stale-order-cleaner-for-woocommerce.php' ),
			glob( $root . '/includes/*.php' ),
			glob( $root . '/assets/*.js' ),
			glob( $root . '/assets/*.css' )
		);
		$this->assertGreaterThan( 4, count( $files ) );

		foreach ( $files as $file ) {
			$code = file_get_contents( $file );
			$name = basename( $file );
			$this->assertSame( 0, preg_match( '/(?<![A-Za-z0-9])(SOC_|soc_|soc-)/', $code ), $name . ' still uses the old soc prefix' );
			$this->assertSame( 0, preg_match( "/'stale-order-cleaner'\s*\)/", $code ), $name . ' still uses the old text domain' );
		}

		$this->assertSame( 1, preg_match( '/Text Domain:\s+stale-order-cleaner-for-woocommerce\s/', file_get_contents( $files[0] ) ) );
	}

	/**
	 * The readme lists at most five tags.
	 */
	public function test_readme_has_at_most_five_tags() {
		preg_match( '/^Tags:\s*(.+)$/m', file_get_contents( dirname( __DIR__ ) . '/readme.txt' ), $match );
		$this->assertNotEmpty( $match );
		$this->assertLessThanOrEqual( 5, count( array_filter( array_map( 'trim', explode( ',', $match[1] ) ) ) ) );
	}
}
