<?php
/**
 * Plugin Name: Stale Order Cleaner for WooCommerce
 * Plugin URI:  https://amazingplugins.com/plugins/stale-order-cleaner/
 * Description: Find and delete stale WooCommerce orders - pending, failed, cancelled, draft, and trashed - in one click. Declutter your orders table.
 * Version:     1.1.0
 * Author:      AmazingPlugins
 * Author URI:  https://amazingplugins.com
 * License:     GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: stale-order-cleaner
 * Domain Path: /languages
 * Requires Plugins: woocommerce
 * Requires PHP: 7.4
 * WC requires at least: 7.0
 * WC tested up to: 11.3
 *
 * @package StaleOrderCleaner
 */

defined( 'ABSPATH' ) || exit;

// Declare compatibility with High-Performance Order Storage (custom order tables).
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

/**
 * Main plugin class.
 */
final class Stale_Order_Cleaner {

	/**
	 * Plugin version.
	 */
	const VERSION = '1.1.0';

	/**
	 * Plugin file.
	 */
	const FILE = __FILE__;

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Get singleton instance.
	 */
	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		// The singleton is created on plugins_loaded at priority 20. Hooking init() onto
		// plugins_loaded here would register it at priority 10, which has already run,
		// so it would never be called. Initialise directly.
		$this->init();
	}

	/**
	 * Initialize plugin.
	 */
	public function init() {
		// Require WooCommerce.
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		$this->define_constants();
		$this->includes();
		$this->init_hooks();
	}

	/**
	 * Define plugin constants.
	 */
	private function define_constants() {
		if ( ! defined( 'SOC_PLUGIN_DIR' ) ) {
			define( 'SOC_PLUGIN_DIR', plugin_dir_path( self::FILE ) );
		}
		if ( ! defined( 'SOC_PLUGIN_URL' ) ) {
			define( 'SOC_PLUGIN_URL', plugin_dir_url( self::FILE ) );
		}
		if ( ! defined( 'SOC_VERSION' ) ) {
			define( 'SOC_VERSION', self::VERSION );
		}
	}

	/**
	 * Include required files.
	 */
	private function includes() {
		require_once SOC_PLUGIN_DIR . 'includes/class-cleaner.php';
		require_once SOC_PLUGIN_DIR . 'includes/class-exporter.php';
		require_once SOC_PLUGIN_DIR . 'includes/class-admin.php';
	}

	/**
	 * Initialize hooks.
	 */
	private function init_hooks() {
		add_action( 'init', array( $this, 'load_textdomain' ) );

		$admin = new SOC_Admin();
		$admin->init();
	}

	/**
	 * Load plugin text domain.
	 */
	public function load_textdomain() {
		load_plugin_textdomain(
			'stale-order-cleaner',
			false,
			dirname( plugin_basename( self::FILE ) ) . '/languages'
		);
	}

	/**
	 * Activation hook.
	 */
	public static function activate() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			deactivate_plugins( plugin_basename( self::FILE ) );
			wp_die(
				esc_html__( 'WooCommerce must be installed and active to use Stale Order Cleaner.', 'stale-order-cleaner' ),
				esc_html__( 'Plugin Activation Error', 'stale-order-cleaner' ),
				array( 'back_link' => true )
			);
		}

		// Clear any stale permalinks.
		flush_rewrite_rules();
	}

	/**
	 * Deactivation hook.
	 */
	public static function deactivate() {
		flush_rewrite_rules();
	}
}

/**
 * Initialize the plugin.
 */
function stale_order_cleaner_init() {
	return Stale_Order_Cleaner::instance();
}

// Kick off.
add_action( 'plugins_loaded', 'stale_order_cleaner_init', 20 );

// Register hooks.
register_activation_hook( __FILE__, array( 'Stale_Order_Cleaner', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Stale_Order_Cleaner', 'deactivate' ) );
