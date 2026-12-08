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
					'loadingList'   => esc_html__( 'Loading orders…', 'stale-order-cleaner' ),
					'deleteIdle'    => esc_html__( 'Delete matching orders', 'stale-order-cleaner' ),
					'previous'      => esc_html__( 'Previous', 'stale-order-cleaner' ),
					'next'          => esc_html__( 'Next', 'stale-order-cleaner' ),
					'colOrder'      => esc_html__( 'Order', 'stale-order-cleaner' ),
					'colDate'       => esc_html__( 'Date', 'stale-order-cleaner' ),
					'colStatus'     => esc_html__( 'Status', 'stale-order-cleaner' ),
					'colCustomer'   => esc_html__( 'Customer', 'stale-order-cleaner' ),
					'colTotal'      => esc_html__( 'Total', 'stale-order-cleaner' ),
					'noCustomer'    => esc_html__( 'No name', 'stale-order-cleaner' ),
					'deleting'      => esc_html__( 'Deleting…', 'stale-order-cleaner' ),
					'stopping'      => esc_html__( 'Stopping after this batch…', 'stale-order-cleaner' ),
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

				<?php $trash_ok = SOC_Cleaner::trash_available(); ?>
				<fieldset class="soc-mode">
					<legend><strong><?php echo esc_html__( 'When I delete:', 'stale-order-cleaner' ); ?></strong></legend>
					<label class="soc-radio">
						<input type="radio" name="soc_mode" value="trash" <?php checked( $trash_ok ); ?> <?php disabled( ! $trash_ok ); ?>>
						<?php
						if ( $trash_ok ) {
							echo esc_html(
								sprintf(
									/* translators: %d number of days the trash is kept */
									_n( 'Move to the trash (can be restored for %d day)', 'Move to the trash (can be restored for %d days)', SOC_Cleaner::trash_days(), 'stale-order-cleaner' ),
									SOC_Cleaner::trash_days()
								)
							);
						} else {
							// No days to promise when the trash is off.
							echo esc_html__( 'Move to the trash', 'stale-order-cleaner' );
						}
						?>
					</label>
					<label class="soc-radio">
						<input type="radio" name="soc_mode" value="delete" <?php checked( ! $trash_ok ); ?>>
						<?php echo esc_html__( 'Delete permanently (cannot be undone)', 'stale-order-cleaner' ); ?>
					</label>
					<?php if ( ! $trash_ok ) : ?>
						<p class="description soc-mode-note">
							<?php echo esc_html__( 'The trash is turned off on this site (EMPTY_TRASH_DAYS is 0 in wp-config.php), so orders cannot be moved there.', 'stale-order-cleaner' ); ?>
						</p>
					<?php endif; ?>
				</fieldset>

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
					<button type="button" class="button soc-btn-stop" id="soc-btn-stop" hidden>
						<?php echo esc_html__( 'Stop after this batch', 'stale-order-cleaner' ); ?>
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

		$statuses = $this->request_statuses();
		$age_days = isset( $_POST['age_days'] ) ? absint( $_POST['age_days'] ) : 0;

		if ( empty( $statuses ) ) {
			wp_send_json_error( array( 'message' => __( 'Select at least one order status.', 'stale-order-cleaner' ) ) );
		}

		// Ask for trash-mode counts so orders already in the trash are reported separately.
		$result    = $this->cleaner->delete_orders( $statuses, $age_days, true, true );
		$total     = $result['total'];
		$already   = $result['skipped'];
		$trashable = $total - $already;
		$days      = SOC_Cleaner::trash_days();

		$confirm_trash = sprintf(
			/* translators: %d number of orders */
			_n( 'Move %d order to the trash?', 'Move %d orders to the trash?', $trashable, 'stale-order-cleaner' ),
			$trashable
		) . ' ' . sprintf(
			/* translators: %d number of days */
			_n( 'Orders in the trash can be restored from WooCommerce > Orders > Trash for %d day.', 'Orders in the trash can be restored from WooCommerce > Orders > Trash for %d days.', max( 1, $days ), 'stale-order-cleaner' ),
			$days
		);

		if ( $already > 0 ) {
			$confirm_trash .= ' ' . $this->already_in_trash_note( $already );
		}

		wp_send_json_success(
			array(
				'total'           => $total,
				'trashable'       => $trashable,
				'already_trashed' => $already,
				'i18n'            => array(
					/* translators: %d number of orders found */
					'found'         => sprintf( _n( '%d order found', '%d orders found', $total, 'stale-order-cleaner' ), $total ),
					'none'          => __( 'No stale orders match your filters.', 'stale-order-cleaner' ),
					/* translators: %d number of orders */
					'deleteLabel'   => sprintf( _n( 'Delete %d matching order', 'Delete all %d matching orders', $total, 'stale-order-cleaner' ), $total ),
					'trashLabel'    => $trashable > 0
						/* translators: %d number of orders */
						? sprintf( _n( 'Move %d order to the trash', 'Move %d orders to the trash', $trashable, 'stale-order-cleaner' ), $trashable )
						: __( 'Nothing to move: these orders are already in the trash', 'stale-order-cleaner' ),
					/* translators: %d number of orders */
					'confirmDelete' => sprintf( _n( 'Are you sure you want to permanently delete %d order? This cannot be undone.', 'Are you sure you want to permanently delete %d orders? This cannot be undone.', $total, 'stale-order-cleaner' ), $total ),
					'confirmTrash'  => $confirm_trash,
				),
			)
		);
	}

	/**
	 * AJAX: one page of the orders that match the filters (read-only).
	 */
	public function ajax_list() {
		$this->verify_request();

		$statuses = $this->request_statuses();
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

		$statuses = $this->request_statuses();
		$age_days = isset( $_POST['age_days'] ) ? absint( $_POST['age_days'] ) : 0;

		if ( empty( $statuses ) ) {
			wp_send_json_error( array( 'message' => __( 'Select at least one order status.', 'stale-order-cleaner' ) ) );
		}

		$mode = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : '';

		if ( ! in_array( $mode, array( 'trash', 'delete' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Choose whether to move the orders to the trash or delete them permanently.', 'stale-order-cleaner' ) ) );
		}

		$to_trash = 'trash' === $mode;

		// Refuse rather than turn "move to the trash" into a permanent delete.
		if ( $to_trash && ! SOC_Cleaner::trash_available() ) {
			wp_send_json_error( array( 'message' => __( 'The trash is turned off on this site (EMPTY_TRASH_DAYS is 0), so orders cannot be moved there. Nothing was changed. Choose "Delete permanently" or turn the trash on in wp-config.php.', 'stale-order-cleaner' ) ) );
		}

		// One request handles one batch. The page repeats the request until nothing is left, sending back the
		// age line and the running totals. The first request has no age line yet.
		$run_cutoff = isset( $_POST['cutoff'] ) ? absint( $_POST['cutoff'] ) : 0;
		$first      = 0 === $run_cutoff;
		$cutoff     = SOC_Cleaner::run_cutoff( $age_days, $run_cutoff );
		$batch_size = isset( $_POST['batch_size'] ) ? absint( $_POST['batch_size'] ) : SOC_Cleaner::BATCH_SIZE;

		$trashed_so_far = isset( $_POST['trashed'] ) ? absint( $_POST['trashed'] ) : 0;
		$deleted_so_far = isset( $_POST['deleted'] ) ? absint( $_POST['deleted'] ) : 0;
		$skipped        = isset( $_POST['skipped'] ) ? absint( $_POST['skipped'] ) : 0;

		// Orders already in the trash cannot be trashed again. Count them once, before this run moves anything,
		// so orders the run puts in the trash are not counted as "already there".
		if ( $first && $to_trash && in_array( 'wc-trash', $statuses, true ) ) {
			$skipped = $this->cleaner->count_matching( array( 'wc-trash' ), $cutoff );
		}

		$batch = $this->cleaner->process_batch( $statuses, $cutoff, $to_trash, $batch_size );

		$trashed   = $trashed_so_far + $batch['trashed'];
		$deleted   = $deleted_so_far + $batch['deleted'];
		$remaining = $batch['remaining'];
		$finished  = 0 === $remaining || $batch['stalled'];

		ob_start();
		$this->render_cards();

		wp_send_json_success(
			array(
				'trashed'   => $trashed,
				'deleted'   => $deleted,
				'skipped'   => $skipped,
				'remaining' => $remaining,
				'cutoff'    => $cutoff,
				'done'      => $finished,
				'stalled'   => $batch['stalled'],
				'cards'     => ob_get_clean(),
				'i18n'      => $this->run_messages( $to_trash, $trashed, $deleted, $skipped, $remaining, $batch['stalled'] ),
			)
		);
	}

	/**
	 * The messages for a delete or trash run, for every way the page may need to end or report it.
	 *
	 * `done` is the final message, `progress` is shown between batches, and `stopped` is shown when the run ends
	 * early (the Stop button, or a failed request) while orders are still waiting.
	 *
	 * @param bool $to_trash  Trash mode.
	 * @param int  $trashed   Orders moved to the trash so far in the run.
	 * @param int  $deleted   Orders deleted for good so far in the run.
	 * @param int  $skipped   Orders that were already in the trash and left alone.
	 * @param int  $remaining Orders still matching.
	 * @param bool $stalled   Whether the last batch made no progress.
	 *
	 * @return array<string, string>
	 */
	private function run_messages( $to_trash, $trashed, $deleted, $skipped, $remaining, $stalled ) {
		if ( $to_trash ) {
			$parts = array();

			if ( $trashed > 0 ) {
				$days    = SOC_Cleaner::trash_days();
				$parts[] = sprintf(
					/* translators: %d number of orders */
					_n( '%d order moved to the trash.', '%d orders moved to the trash.', $trashed, 'stale-order-cleaner' ),
					$trashed
				);
				$parts[] = sprintf(
					/* translators: %d number of days */
					_n( 'Restore them from WooCommerce > Orders > Trash within %d day, before WooCommerce empties the trash.', 'Restore them from WooCommerce > Orders > Trash within %d days, before WooCommerce empties the trash.', $days, 'stale-order-cleaner' ),
					$days
				);
			} else {
				$parts[] = __( 'No orders were moved to the trash.', 'stale-order-cleaner' );
			}

			if ( $skipped > 0 ) {
				$parts[] = $this->already_in_trash_note( $skipped );
			}

			if ( $deleted > 0 ) {
				$parts[] = sprintf(
					/* translators: %d number of orders */
					_n( '%d order could not be moved to the trash and was deleted permanently.', '%d orders could not be moved to the trash and were deleted permanently.', $deleted, 'stale-order-cleaner' ),
					$deleted
				);
			}

			$done = implode( ' ', $parts );

			$progress = sprintf(
				/* translators: 1: orders moved so far, 2: orders still waiting */
				_n( '%1$d order moved to the trash so far, %2$d left…', '%1$d orders moved to the trash so far, %2$d left…', $trashed, 'stale-order-cleaner' ),
				$trashed,
				$remaining
			);
		} else {
			/* translators: %d number of orders deleted */
			$done = sprintf( _n( '%d order deleted.', '%d orders deleted.', $deleted, 'stale-order-cleaner' ), $deleted );

			$progress = sprintf(
				/* translators: 1: orders deleted so far, 2: orders still waiting */
				_n( '%1$d order deleted so far, %2$d left…', '%1$d orders deleted so far, %2$d left…', $deleted, 'stale-order-cleaner' ),
				$deleted,
				$remaining
			);
		}

		$waiting = sprintf(
			/* translators: %d number of orders */
			_n( '%d matching order is still waiting. Run a new scan to see it.', '%d matching orders are still waiting. Run a new scan to see them.', $remaining, 'stale-order-cleaner' ),
			$remaining
		);

		$stopped = $done . ' ' . $waiting;

		if ( $stalled ) {
			$done = $done . ' ' . sprintf(
				/* translators: %d number of orders */
				_n( 'Stopped: %d order could not be handled, so the run ended instead of repeating. Check the order in WooCommerce.', 'Stopped: %d orders could not be handled, so the run ended instead of repeating. Check the orders in WooCommerce.', $remaining, 'stale-order-cleaner' ),
				$remaining
			);
		}

		return array(
			'done'     => $done,
			'progress' => $progress,
			'stopped'  => $stopped,
		);
	}

	/**
	 * The statuses sent with a request, as a list of plain strings.
	 *
	 * Anything that is not a list (a single string, a nested array) gives an empty list, so the caller answers
	 * "Select at least one order status" instead of failing on the input.
	 *
	 * @return string[]
	 */
	private function request_statuses() {
		$raw = isset( $_POST['statuses'] ) ? wp_unslash( $_POST['statuses'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce is checked by the caller, each value is sanitized below.

		if ( ! is_array( $raw ) ) {
			return array();
		}

		$statuses = array();
		foreach ( $raw as $value ) {
			if ( is_string( $value ) ) {
				$statuses[] = sanitize_text_field( $value );
			}
		}

		return $statuses;
	}

	/**
	 * Sentence about orders that were already in the trash.
	 *
	 * @param int $count Number of orders.
	 *
	 * @return string
	 */
	private function already_in_trash_note( $count ) {
		return sprintf(
			/* translators: %d number of orders */
			_n( '%d order is already in the trash and was left alone.', '%d orders are already in the trash and were left alone.', $count, 'stale-order-cleaner' ),
			$count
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

		$statuses = $this->request_statuses();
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
