<?php
/**
 * Test bootstrap for Stale Order Cleaner.
 *
 * @package StaleOrderCleaner
 */

define( 'ABSPATH', true );

// Mock WordPress functions used by the plugin.
if ( ! function_exists( 'plugin_dir_path' ) ) {
	function plugin_dir_path( $file ) {
		return dirname( $file ) . '/';
	}
}

if ( ! function_exists( 'plugin_dir_url' ) ) {
	function plugin_dir_url( $file ) {
		return 'http://example.com/wp-content/plugins/' . basename( dirname( $file ) ) . '/';
	}
}

if ( ! function_exists( 'plugin_basename' ) ) {
	function plugin_basename( $file ) {
		return basename( dirname( $file ) ) . '/' . basename( $file );
	}
}

if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = '' ) {
		return $text;
	}
}

if ( ! function_exists( '_n' ) ) {
	function _n( $single, $plural, $number, $domain = '' ) {
		return $number === 1 ? $single : $plural;
	}
}

if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $text ) {
		return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( $text ) {
		return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $text, $domain = '' ) {
		return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_attr__' ) ) {
	function esc_attr__( $text, $domain = '' ) {
		return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'admin_url' ) ) {
	function admin_url( $path = '' ) {
		return 'http://example.com/wp-admin/' . ltrim( $path, '/' );
	}
}

if ( ! function_exists( 'wp_create_nonce' ) ) {
	function wp_create_nonce( $action = -1 ) {
		return 'test-nonce-' . $action;
	}
}

if ( ! function_exists( 'check_ajax_referer' ) ) {
	function check_ajax_referer( $action, $query_arg = false, $die = true ) {
		return ! isset( $GLOBALS['soc_test_nonce_ok'] ) || $GLOBALS['soc_test_nonce_ok'];
	}
}

if ( ! function_exists( 'wp_verify_nonce' ) ) {
	function wp_verify_nonce( $nonce, $action = -1 ) {
		return ( ! isset( $GLOBALS['soc_test_nonce_ok'] ) || $GLOBALS['soc_test_nonce_ok'] ) ? 1 : false;
	}
}

if ( ! function_exists( 'wp_cache_flush_runtime' ) ) {
	function wp_cache_flush_runtime() {
		$GLOBALS['soc_test_cache_flushes'] = ( $GLOBALS['soc_test_cache_flushes'] ?? 0 ) + 1;
		return true;
	}
}

if ( ! function_exists( 'wp_cache_supports' ) ) {
	function wp_cache_supports( $feature ) {
		return ! isset( $GLOBALS['soc_test_cache_supports'] ) || $GLOBALS['soc_test_cache_supports'];
	}
}

if ( ! function_exists( 'nocache_headers' ) ) {
	function nocache_headers() {}
}

if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( $capability ) {
		return ! isset( $GLOBALS['soc_test_can'] ) || $GLOBALS['soc_test_can'];
	}
}

if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( $value ) {
		if ( is_array( $value ) ) {
			return array_map( 'wp_unslash', $value );
		}
		return stripslashes( $value );
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $str ) {
		return trim( $str );
	}
}

if ( ! function_exists( 'absint' ) ) {
	function absint( $maybeint ) {
		return abs( intval( $maybeint ) );
	}
}

if ( ! function_exists( 'add_action' ) ) {
	function add_action( $tag, $function_to_add, $priority = 10, $accepted_args = 1 ) {
		return true;
	}
}

if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( $tag, $function_to_add, $priority = 10, $accepted_args = 1 ) {
		return true;
	}
}

if ( ! function_exists( 'add_submenu_page' ) ) {
	function add_submenu_page( $parent_slug, $page_title, $menu_title, $capability, $menu_slug, $function = '' ) {
		return 'test_page_hook';
	}
}

if ( ! function_exists( 'wp_enqueue_style' ) ) {
	function wp_enqueue_style( $handle, $src = '', $deps = array(), $ver = false, $media = 'all' ) {
		return true;
	}
}

if ( ! function_exists( 'wp_enqueue_script' ) ) {
	function wp_enqueue_script( $handle, $src = '', $deps = array(), $ver = false, $in_footer = false ) {
		return true;
	}
}

if ( ! function_exists( 'wp_localize_script' ) ) {
	function wp_localize_script( $handle, $object_name, $l10n ) {
		return true;
	}
}

if ( ! function_exists( 'woocommerce' ) ) {
	function woocommerce() {
		return new stdClass();
	}
}

/**
 * Mock WooCommerce main class.
 */
if ( ! class_exists( 'WooCommerce' ) ) {
	class WooCommerce {
		public $version = '9.2.0';
	}
}

if ( ! function_exists( 'register_activation_hook' ) ) {
	function register_activation_hook( $file, $function ) {
		return true;
	}
}

if ( ! function_exists( 'register_deactivation_hook' ) ) {
	function register_deactivation_hook( $file, $function ) {
		return true;
	}
}

if ( ! function_exists( 'flush_rewrite_rules' ) ) {
	function flush_rewrite_rules() {
		return true;
	}
}

if ( ! function_exists( 'load_plugin_textdomain' ) ) {
	function load_plugin_textdomain( $domain, $deprecated = false, $plugin_rel_path = '' ) {
		return true;
	}
}

if ( ! function_exists( 'deactivate_plugins' ) ) {
	function deactivate_plugins( $plugins, $silent = false, $network_wide = null ) {
		return true;
	}
}

if ( ! function_exists( 'wp_die' ) ) {
	function wp_die( $message = '', $title = '', $args = array() ) {
		throw new RuntimeException( is_string( $message ) ? $message : 'wp_die called' );
	}
}

if ( ! function_exists( 'selected' ) ) {
	function selected( $selected, $current = true, $echo = true ) {
		$result = (string) $selected === (string) $current ? ' selected="selected"' : '';
		if ( $echo ) {
			echo $result;
		}
		return $result;
	}
}

if ( ! function_exists( 'wp_send_json_success' ) ) {
	function wp_send_json_success( $data = null ) {
		throw new SOC_Test_Exit( json_encode( array( 'success' => true, 'data' => $data ) ) );
	}
}

if ( ! function_exists( 'wp_send_json_error' ) ) {
	function wp_send_json_error( $data = null ) {
		throw new SOC_Test_Exit( json_encode( array( 'success' => false, 'data' => $data ) ) );
	}
}

if ( ! function_exists( 'get_option' ) ) {
	function get_option( $name, $default = false ) {
		return 'date_format' === $name ? 'Y-m-d' : $default;
	}
}

if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( $text ) {
		return trim( strip_tags( $text ) );
	}
}

if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $data ) {
		return json_encode( $data );
	}
}

/**
 * Mock WooCommerce order class.
 */
class WC_Order {
	public $id;
	public $status;
	public $data_store;
	public $number;
	public $first = '';
	public $last = '';
	public $total_html = '<span class="amount">&#36;10.00</span>';
	public $total = '10.00';
	public $currency = 'USD';
	public $payment = 'Credit card';

	public function __construct( $id = 0 ) {
		$this->id     = $id;
		$this->number = (string) $id;
		$this->status = 'pending';
	}

	public function get_id() {
		return $this->id;
	}

	public function get_order_number() {
		return $this->number;
	}

	public function get_status() {
		return $this->status;
	}

	public function get_date_created() {
		return new SOC_Test_Date();
	}

	public function get_billing_first_name() {
		return $this->first;
	}

	public function get_billing_last_name() {
		return $this->last;
	}

	public function get_total() {
		return $this->total;
	}

	public function get_currency() {
		return $this->currency;
	}

	public function get_payment_method_title() {
		return $this->payment;
	}

	public function get_formatted_order_total() {
		return $this->total_html;
	}

	public function get_edit_order_url() {
		return 'http://example.com/wp-admin/post.php?post=' . $this->id . '&action=edit';
	}

	public function delete( $force = false ) {
		// Simulate deletion.
	}
}

/**
 * Minimal stand-in for WC_DateTime.
 */
class SOC_Test_Date {
	public function date_i18n( $format = '' ) {
		return '2026-01-15';
	}

	public function date( $format = '' ) {
		return '2026-01-15 09:30:00';
	}
}

/**
 * Mock WooCommerce Order Query.
 *
 * Set WC_Order_Query::$orders to the orders the next query should "find".
 * The args of the last query are kept in WC_Order_Query::$last_args.
 */
class WC_Order_Query {
	public static $orders    = array();
	public static $last_args = null;
	public static $queries   = 0;

	private $args;

	public function __construct( $args = array() ) {
		$this->args = $args;
	}

	public function get_orders() {
		self::$last_args = $this->args;
		++self::$queries;

		if ( empty( $this->args['paginate'] ) ) {
			return self::$orders;
		}

		$limit = isset( $this->args['limit'] ) ? (int) $this->args['limit'] : -1;
		$paged = isset( $this->args['page'] ) ? (int) $this->args['page'] : 1;
		$total = count( self::$orders );

		$result                = new stdClass();
		$result->total         = $total;
		$result->max_num_pages = $limit > 0 ? (int) ceil( $total / $limit ) : 1;
		$result->orders        = $limit > 0 ? array_slice( self::$orders, ( $paged - 1 ) * $limit, $limit ) : self::$orders;

		return $result;
	}

	public static function reset() {
		self::$orders    = array();
		self::$last_args = null;
		self::$queries   = 0;
	}
}

/**
 * Exception to catch wp_send_json_* in tests.
 */
class SOC_Test_Exit extends RuntimeException {
	public $json;

	public function __construct( $json ) {
		$this->json = $json;
		parent::__construct( $json );
	}

	public function get_data() {
		return json_decode( $this->json, true );
	}
}

// Register this with WP_Mock if available, otherwise just define.
spl_autoload_register(
	function ( $class ) {
		// Load plugin classes.
		$prefixes = array( 'SOC_' );
		foreach ( $prefixes as $prefix ) {
			if ( strncmp( $class, $prefix, strlen( $prefix ) ) === 0 ) {
				$file = __DIR__ . '/../includes/class-' . strtolower( str_replace( '_', '-', $class ) ) . '.php';
				if ( file_exists( $file ) ) {
					require_once $file;
				}
			}
		}
	}
);

// Define plugin constants directly for testing.
define( 'SOC_PLUGIN_DIR', __DIR__ . '/../' );
define( 'SOC_PLUGIN_URL', 'http://example.com/wp-content/plugins/stale-order-cleaner/' );
define( 'SOC_VERSION', '1.0.0' );

// WordPress constants.
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}

/**
 * PHPUnit bootstrap.
 */
require_once __DIR__ . '/../stale-order-cleaner-for-woocommerce.php';
require_once __DIR__ . '/../vendor/autoload.php';
