<?php
/**
 * Admin page for Stale Order Cleaner.
 *
 * @package StaleOrderCleaner
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin handler - registers menu, enqueues assets, renders page.
 */
class SOC_Admin {

	/**
	 * Cleaner instance.
	 *
	 * @var SOC_Cleaner
	 */
	private $cleaner;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->cleaner = new SOC_Cleaner();
	}

	/**
	 * Hook into WordPress admin.
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'add_admin_menu' ), 50 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_soc_scan', array( $this, 'ajax_scan' ) );
		add_action( 'wp_ajax_soc_list', array( $this, 'ajax_list' ) );
		add_action( 'wp_ajax_soc_delete', array( $this, 'ajax_delete' ) );
		add_action( 'admin_post_soc_export', array( $this, 'handle_export' ) );
	}

	/**
	 * Register submenu under WooCommerce.
	 */
	public function add_admin_menu() {
		return add_submenu_page(
			'woocommerce',
			__( 'Order Cleaner', 'stale-order-cleaner' ),
			__( 'Order Cleaner', 'stale-order-cleaner' ),
			'manage_woocommerce',
			'stale-order-cleaner',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Enqueue admin assets.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_assets( $hook ) {
		if ( 'woocommerce_page_stale-order-cleaner' !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'soc-admin',
			SOC_PLUGIN_URL . 'assets/admin.css',
			array(),
			SOC_VERSION
		);

		wp_enqueue_script(
			'soc-admin',
			SOC_PLUGIN_URL . 'assets/admin.js',
			array( 'jquery' ),
			SOC_VERSION,
			true
		);

		wp_localize_script(
			'soc-admin',
			'socData',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'exportUrl' => admin_url( 'admin-post.php' ),
				'nonce'     => wp_create_nonce( 'soc_nonce' ),
				'i18n'      => array(
					/* translators: %d number of orders */
					'confirmDelete' => esc_html__( 'Are you sure you want to permanently delete %d orders? This cannot be undone.', 'stale-order-cleaner' ),
					'loadingList'   => esc_html__( 'Loading orders…', 'stale-order-cleaner' ),
					'previous'      => esc_html__( 'Previous', 'stale-order-cleaner' ),
					'next'          => esc_html__( 'Next', 'stale-order-cleaner' ),
					'colOrder'      => esc_html__( 'Order', 'stale-order-cleaner' ),
					'colDate'       => esc_html__( 'Date', 'stale-order-cleaner' ),
					'colStatus'     => esc_html__( 'Status', 'stale-order-cleaner' ),
					'colCustomer'   => esc_html__( 'Customer', 'stale-order-cleaner' ),
					'colTotal'      => esc_html__( 'Total', 'stale-order-cleaner' ),
					'noCustomer'    => esc_html__( 'No name', 'stale-order-cleaner' ),
					'deleting'      => esc_html__( 'Deleting…', 'stale-order-cleaner' ),
					'error'         => esc_html__( 'Something went wrong. Please try again.', 'stale-order-cleaner' ),
					'emptyFilter'   => esc_html__( 'Select at least one order status to scan.', 'stale-order-cleaner' ),
				),
			)
		);
	}

	/**
	 * Render the admin page.
	 */
	public function render_page() {
		?>
		<div class="wrap soc-wrap">
			<h1><?php echo esc_html__( 'Stale Order Cleaner', 'stale-order-cleaner' ); ?></h1>
			<p class="soc-subtitle"><?php echo esc_html__( 'Find and remove orders that are cluttering your WooCommerce orders table.', 'stale-order-cleaner' ); ?></p>

			<!-- Status summary cards -->
			<div class="soc-cards" id="soc-cards">
				<?php $this->render_cards(); ?>
			</div>

			<!-- Scan form -->
			<div class="soc-scan-box">
				<h2><?php echo esc_html__( 'Scan Orders', 'stale-order-cleaner' ); ?></h2>
				<div class="soc-filters">
					<div class="soc-filter-group">
						<strong><?php echo esc_html__( 'Statuses:', 'stale-order-cleaner' ); ?></strong>
						<?php foreach ( SOC_Cleaner::STATUS_LABELS as $status_key => $label ) : ?>
							<label class="soc-checkbox">
								<input type="checkbox" name="soc_statuses[]" value="<?php echo esc_attr( $status_key ); ?>" checked>
								<?php echo esc_html( $label ); ?>
							</label>
						<?php endforeach; ?>
					</div>
					<div class="soc-filter-group">
						<strong><?php echo esc_html__( 'Minimum age:', 'stale-order-cleaner' ); ?></strong>
						<select name="soc_age" id="soc-age">
							<?php foreach ( SOC_Cleaner::age_presets() as $days => $label ) : ?>
								<option value="<?php echo esc_attr( $days ); ?>" <?php selected( $days, 30 ); ?>>
									<?php echo esc_html( $label ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</div>
				</div>

				<div class="soc-actions">
					<button type="button" class="button soc-btn-scan" id="soc-btn-scan">
						<?php echo esc_html__( 'Scan Orders', 'stale-order-cleaner' ); ?>
					</button>
					<button type="button" class="button soc-btn-export" id="soc-btn-export" disabled>
						<?php echo esc_html__( 'Export CSV', 'stale-order-cleaner' ); ?>
					</button>
					<button type="button" class="button button-primary soc-btn-delete" id="soc-btn-delete" disabled>
						<?php echo esc_html__( 'Delete matching orders', 'stale-order-cleaner' ); ?>
					</button>
				</div>
			</div>

			<!-- Results table -->
			<div id="soc-results" class="soc-results" style="display:none;">
				<h2><?php echo esc_html__( 'Results', 'stale-order-cleaner' ); ?></h2>
				<div id="soc-results-table"></div>
				<div id="soc-order-list" class="soc-order-list"></div>
			</div>

			<!-- Loading indicator -->
			<div id="soc-loading" class="soc-loading" style="display:none;">
				<span class="spinner is-active"></span>
				<span id="soc-loading-text"></span>
			</div>
		</div>
		<?php
	}

	/**
	 * Render summary cards for each stale status.
	 */
	private function render_cards() {
		$counts = $this->cleaner->count_by_status();
		?>
		<div class="soc-card soc-card-total">
			<span class="soc-card-number"><?php echo esc_html( array_sum( $counts ) ); ?></span>
			<span class="soc-card-label"><?php echo esc_html__( 'Total Stale', 'stale-order-cleaner' ); ?></span>
		</div>
		<?php foreach ( SOC_Cleaner::STATUS_LABELS as $status_key => $label ) : ?>
			<div class="soc-card soc-card-<?php echo esc_attr( str_replace( 'wc-', '', $status_key ) ); ?>">
				<span class="soc-card-number"><?php echo esc_html( $counts[ $status_key ] ?? 0 ); ?></span>
				<span class="soc-card-label"><?php echo esc_html( $label ); ?></span>
			</div>
		<?php endforeach; ?>
		<?php
	}

	/**
	 * AJAX: scan for matching orders (dry run).
	 */
	public function ajax_scan() {
		$this->verify_request();

		$statuses = isset( $_POST['statuses'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['statuses'] ) ) : array();
		$age_days = isset( $_POST['age_days'] ) ? absint( $_POST['age_days'] ) : 0;

		if ( empty( $statuses ) ) {
			wp_send_json_error( array( 'message' => __( 'Select at least one order status.', 'stale-order-cleaner' ) ) );
		}

		$result = $this->cleaner->delete_orders( $statuses, $age_days, true );

		wp_send_json_success(
			array(
				'total' => $result['total'],
				'i18n'  => array(
					/* translators: %d number of orders found */
					'found'       => sprintf( _n( '%d order found', '%d orders found', $result['total'], 'stale-order-cleaner' ), $result['total'] ),
					'none'        => __( 'No stale orders match your filters.', 'stale-order-cleaner' ),
					/* translators: %d number of orders */
					'deleteLabel' => sprintf( _n( 'Delete %d matching order', 'Delete all %d matching orders', $result['total'], 'stale-order-cleaner' ), $result['total'] ),
				),
			)
		);
	}

	/**
	 * AJAX: one page of the orders that match the filters (read-only).
	 */
	public function ajax_list() {
		$this->verify_request();

		$statuses = isset( $_POST['statuses'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['statuses'] ) ) : array();
		$age_days = isset( $_POST['age_days'] ) ? absint( $_POST['age_days'] ) : 0;
		$page     = isset( $_POST['page'] ) ? max( 1, absint( $_POST['page'] ) ) : 1;

		if ( empty( $statuses ) ) {
			wp_send_json_error( array( 'message' => __( 'Select at least one order status.', 'stale-order-cleaner' ) ) );
		}

		$result = $this->cleaner->list_orders( $statuses, $age_days, $page );

		wp_send_json_success(
			array(
				'rows'  => $result['rows'],
				'total' => $result['total'],
				'pages' => $result['pages'],
				'page'  => $result['page'],
				/* translators: 1: current page, 2: total pages */
				'label' => sprintf( __( 'Page %1$d of %2$d', 'stale-order-cleaner' ), $result['page'], max( 1, $result['pages'] ) ),
			)
		);
	}

	/**
	 * AJAX: delete matching orders.
	 */
	public function ajax_delete() {
		$this->verify_request();

		$statuses = isset( $_POST['statuses'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['statuses'] ) ) : array();
		$age_days = isset( $_POST['age_days'] ) ? absint( $_POST['age_days'] ) : 0;

		if ( empty( $statuses ) ) {
			wp_send_json_error( array( 'message' => __( 'Select at least one order status.', 'stale-order-cleaner' ) ) );
		}

		$result = $this->cleaner->delete_orders( $statuses, $age_days, false );

		wp_send_json_success(
			array(
				'deleted' => $result['deleted'],
				'i18n'    => array(
					/* translators: %d number of orders deleted */
					'done' => sprintf( _n( '%d order deleted.', '%d orders deleted.', $result['deleted'], 'stale-order-cleaner' ), $result['deleted'] ),
				),
			)
		);
	}

	/**
	 * Download the matching orders as a CSV file.
	 *
	 * Sent as a form POST to admin-post.php so the browser saves the file. Same nonce
	 * and capability as the AJAX actions. The file has no email, phone or address.
	 */
	public function handle_export() {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, 'soc_nonce' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'stale-order-cleaner' ), '', array( 'response' => 403 ) );
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'stale-order-cleaner' ), '', array( 'response' => 403 ) );
		}

		$raw      = isset( $_POST['statuses'] ) ? wp_unslash( $_POST['statuses'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below.
		$statuses = is_array( $raw ) ? array_map( 'sanitize_text_field', $raw ) : array();
		$age_days = isset( $_POST['age_days'] ) ? absint( $_POST['age_days'] ) : 0;

		if ( empty( $statuses ) ) {
			wp_die( esc_html__( 'Select at least one order status.', 'stale-order-cleaner' ), '', array( 'response' => 400 ) );
		}

		$exporter = new SOC_Exporter( $this->cleaner );

		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $exporter->filename() . '"' );
		header( 'X-Content-Type-Options: nosniff' );

		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 );
		}

		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" ); // UTF-8 byte order mark, so Excel reads accents correctly.
		$exporter->write( $out, $statuses, $age_days );
		fclose( $out );

		exit;
	}

	/**
	 * Verify AJAX nonce and permissions.
	 */
	private function verify_request() {
		if ( ! check_ajax_referer( 'soc_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'stale-order-cleaner' ) ) );
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'stale-order-cleaner' ) ) );
		}
	}
}
