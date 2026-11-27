<?php
/**
 * Admin dashboard: lead list, single lead view, status updates, delete and CSV export.
 *
 * @package SmartLeadManager
 */

defined( 'ABSPATH' ) || exit;

class SLM_Admin {

	const CAP  = 'manage_options';
	const PAGE = 'slm-leads';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_slm_update_lead', array( __CLASS__, 'update_lead' ) );
		add_action( 'admin_post_slm_delete_lead', array( __CLASS__, 'delete_lead' ) );
		add_action( 'admin_post_slm_export', array( __CLASS__, 'export' ) );
	}

	public static function menu() {
		$counts = SLM_DB::counts();
		$bubble = $counts['new'] ? ' <span class="awaiting-mod">' . (int) $counts['new'] . '</span>' : '';

		add_menu_page(
			__( 'Leads', 'smart-lead-manager' ),
			__( 'Leads', 'smart-lead-manager' ) . $bubble,
			self::CAP,
			self::PAGE,
			array( __CLASS__, 'render_page' ),
			'dashicons-groups',
			26
		);
	}

	private static function page_url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'admin.php' ) );
	}

	public static function render_page() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to view leads.', 'smart-lead-manager' ) );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only screen parameters.
		$view = isset( $_GET['view'] ) ? sanitize_key( $_GET['view'] ) : '';
		$id   = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		$msg  = isset( $_GET['slm_msg'] ) ? sanitize_key( $_GET['slm_msg'] ) : '';
		// phpcs:enable

		self::styles();

		echo '<div class="wrap slm-admin">';

		$notices = array(
			'updated' => __( 'Lead updated.', 'smart-lead-manager' ),
			'deleted' => __( 'Lead deleted.', 'smart-lead-manager' ),
		);
		if ( isset( $notices[ $msg ] ) ) {
			printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( $notices[ $msg ] ) );
		}

		if ( 'lead' === $view && $id ) {
			self::render_single( $id );
		} else {
			self::render_list();
		}

		echo '</div>';
	}

	private static function render_list() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$status = isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : '';
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable

		$per_page = 20;
		$result   = SLM_DB::query(
			array(
				'status'   => $status,
				'search'   => $search,
				'paged'    => $paged,
				'per_page' => $per_page,
			)
		);
		$counts   = SLM_DB::counts();
		$statuses = SLM_DB::statuses();

		$export_url = wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'slm_export',
					'status' => $status,
					's'      => $search,
				),
				admin_url( 'admin-post.php' )
			),
			'slm_export'
		);
		?>
		<h1 class="wp-heading-inline"><?php esc_html_e( 'Leads', 'smart-lead-manager' ); ?></h1>
		<a href="<?php echo esc_url( $export_url ); ?>" class="page-title-action"><?php esc_html_e( 'Export CSV', 'smart-lead-manager' ); ?></a>
		<hr class="wp-header-end">

		<div class="slm-cards">
			<div class="slm-card"><span><?php echo (int) $counts['all']; ?></span><?php esc_html_e( 'Total leads', 'smart-lead-manager' ); ?></div>
			<?php foreach ( $statuses as $key => $label ) : ?>
				<div class="slm-card slm-card-<?php echo esc_attr( $key ); ?>"><span><?php echo (int) $counts[ $key ]; ?></span><?php echo esc_html( $label ); ?></div>
			<?php endforeach; ?>
		</div>

		<ul class="subsubsub">
			<li><a href="<?php echo esc_url( self::page_url() ); ?>" class="<?php echo '' === $status ? 'current' : ''; ?>"><?php esc_html_e( 'All', 'smart-lead-manager' ); ?> <span class="count">(<?php echo (int) $counts['all']; ?>)</span></a></li>
			<?php foreach ( $statuses as $key => $label ) : ?>
				<li>| <a href="<?php echo esc_url( self::page_url( array( 'status' => $key ) ) ); ?>" class="<?php echo $status === $key ? 'current' : ''; ?>"><?php echo esc_html( $label ); ?> <span class="count">(<?php echo (int) $counts[ $key ]; ?>)</span></a></li>
			<?php endforeach; ?>
		</ul>

		<form method="get" class="slm-search">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
			<?php if ( $status ) : ?>
				<input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>">
			<?php endif; ?>
			<p class="search-box">
				<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Name, email, phone, subject', 'smart-lead-manager' ); ?>">
				<button class="button"><?php esc_html_e( 'Search leads', 'smart-lead-manager' ); ?></button>
			</p>
		</form>

		<table class="wp-list-table widefat fixed striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Name', 'smart-lead-manager' ); ?></th>
					<th><?php esc_html_e( 'Email', 'smart-lead-manager' ); ?></th>
					<th><?php esc_html_e( 'Phone', 'smart-lead-manager' ); ?></th>
					<th><?php esc_html_e( 'Subject', 'smart-lead-manager' ); ?></th>
					<th><?php esc_html_e( 'Status', 'smart-lead-manager' ); ?></th>
					<th><?php esc_html_e( 'Received', 'smart-lead-manager' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php if ( ! $result['items'] ) : ?>
				<tr><td colspan="6"><?php esc_html_e( 'No leads found.', 'smart-lead-manager' ); ?></td></tr>
			<?php endif; ?>

			<?php
			foreach ( $result['items'] as $lead ) :
				$view_url   = self::page_url(
					array(
						'view' => 'lead',
						'id'   => $lead->id,
					)
				);
				$delete_url = wp_nonce_url(
					add_query_arg(
						array(
							'action' => 'slm_delete_lead',
							'id'     => $lead->id,
						),
						admin_url( 'admin-post.php' )
					),
					'slm_delete_lead_' . $lead->id
				);
				?>
				<tr>
					<td>
						<strong><a href="<?php echo esc_url( $view_url ); ?>"><?php echo esc_html( $lead->name ); ?></a></strong>
						<div class="row-actions">
							<span><a href="<?php echo esc_url( $view_url ); ?>"><?php esc_html_e( 'View', 'smart-lead-manager' ); ?></a> | </span>
							<span class="trash"><a href="<?php echo esc_url( $delete_url ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Delete this lead permanently?', 'smart-lead-manager' ) ); ?>');"><?php esc_html_e( 'Delete', 'smart-lead-manager' ); ?></a></span>
						</div>
					</td>
					<td><a href="mailto:<?php echo esc_attr( $lead->email ); ?>"><?php echo esc_html( $lead->email ); ?></a></td>
					<td><?php echo esc_html( $lead->phone ? $lead->phone : '—' ); ?></td>
					<td><?php echo esc_html( $lead->subject ? $lead->subject : '—' ); ?></td>
					<td><?php self::badge( $lead->status ); ?></td>
					<td><?php echo esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $lead->created_at ) ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		$pages = (int) ceil( $result['total'] / $per_page );
		if ( $pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">';
			echo wp_kses_post(
				paginate_links(
					array(
						'base'    => add_query_arg( 'paged', '%#%' ),
						'format'  => '',
						'current' => $paged,
						'total'   => $pages,
					)
				)
			);
			echo '</div></div>';
		}
	}

	private static function render_single( $id ) {
		$lead = SLM_DB::get( $id );
		if ( ! $lead ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Lead not found.', 'smart-lead-manager' ) . '</p></div>';
			return;
		}
		?>
		<a href="<?php echo esc_url( self::page_url() ); ?>">&larr; <?php esc_html_e( 'Back to leads', 'smart-lead-manager' ); ?></a>
		<h1><?php echo esc_html( $lead->name ); ?> <?php self::badge( $lead->status ); ?></h1>

		<div class="slm-single">
			<div class="postbox slm-box">
				<h2><?php esc_html_e( 'Lead details', 'smart-lead-manager' ); ?></h2>
				<table class="form-table">
					<tr><th><?php esc_html_e( 'Email', 'smart-lead-manager' ); ?></th><td><a href="mailto:<?php echo esc_attr( $lead->email ); ?>"><?php echo esc_html( $lead->email ); ?></a></td></tr>
					<tr><th><?php esc_html_e( 'Phone', 'smart-lead-manager' ); ?></th><td><?php echo esc_html( $lead->phone ? $lead->phone : '—' ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Subject', 'smart-lead-manager' ); ?></th><td><?php echo esc_html( $lead->subject ? $lead->subject : '—' ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Message', 'smart-lead-manager' ); ?></th><td><?php echo nl2br( esc_html( $lead->message ) ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Source page', 'smart-lead-manager' ); ?></th><td><a href="<?php echo esc_url( $lead->source_url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $lead->source_url ); ?></a></td></tr>
					<tr><th><?php esc_html_e( 'Received', 'smart-lead-manager' ); ?></th><td><?php echo esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $lead->created_at ) ); ?></td></tr>
				</table>
			</div>

			<div class="postbox slm-box">
				<h2><?php esc_html_e( 'Manage', 'smart-lead-manager' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="slm_update_lead">
					<input type="hidden" name="id" value="<?php echo (int) $lead->id; ?>">
					<?php wp_nonce_field( 'slm_update_lead_' . $lead->id ); ?>
					<p>
						<label for="slm-status"><strong><?php esc_html_e( 'Status', 'smart-lead-manager' ); ?></strong></label><br>
						<select name="status" id="slm-status">
							<?php foreach ( SLM_DB::statuses() as $key => $label ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $lead->status, $key ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</p>
					<p>
						<label for="slm-notes"><strong><?php esc_html_e( 'Internal notes', 'smart-lead-manager' ); ?></strong></label><br>
						<textarea name="notes" id="slm-notes" rows="6" class="large-text"><?php echo esc_textarea( (string) $lead->notes ); ?></textarea>
					</p>
					<?php submit_button( __( 'Save lead', 'smart-lead-manager' ), 'primary', 'submit', false ); ?>
				</form>
			</div>
		</div>
		<?php
	}

	public static function update_lead() {
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;

		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'smart-lead-manager' ), 403 );
		}
		check_admin_referer( 'slm_update_lead_' . $id );

		$status = isset( $_POST['status'] ) ? sanitize_key( $_POST['status'] ) : 'new';
		$notes  = isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '';

		SLM_DB::update( $id, $status, $notes );

		wp_safe_redirect(
			self::page_url(
				array(
					'view'    => 'lead',
					'id'      => $id,
					'slm_msg' => 'updated',
				)
			)
		);
		exit;
	}

	public static function delete_lead() {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;

		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'smart-lead-manager' ), 403 );
		}
		check_admin_referer( 'slm_delete_lead_' . $id );

		SLM_DB::delete( $id );

		wp_safe_redirect( self::page_url( array( 'slm_msg' => 'deleted' ) ) );
		exit;
	}

	/**
	 * Stream the current (filtered) lead list as a CSV download.
	 */
	public static function export() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'smart-lead-manager' ), 403 );
		}
		check_admin_referer( 'slm_export' );

		$result = SLM_DB::query(
			array(
				'status'   => isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : '',
				'search'   => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
				'per_page' => 0,
			)
		);

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=leads-' . gmdate( 'Y-m-d' ) . '.csv' );

		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" ); // UTF-8 BOM so Excel shows special characters correctly.
		fputcsv( $out, array( 'ID', 'Name', 'Email', 'Phone', 'Subject', 'Message', 'Status', 'Notes', 'Source URL', 'Received' ) );

		foreach ( $result['items'] as $lead ) {
			fputcsv(
				$out,
				array_map(
					array( __CLASS__, 'csv_safe' ),
					array( $lead->id, $lead->name, $lead->email, $lead->phone, $lead->subject, $lead->message, $lead->status, $lead->notes, $lead->source_url, $lead->created_at )
				)
			);
		}
		fclose( $out );
		exit;
	}

	/**
	 * Prevent CSV/formula injection when the file is opened in Excel or Sheets.
	 */
	private static function csv_safe( $value ) {
		$value = (string) $value;
		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			$value = "'" . $value;
		}
		return $value;
	}

	private static function badge( $status ) {
		$statuses = SLM_DB::statuses();
		$label    = isset( $statuses[ $status ] ) ? $statuses[ $status ] : $status;
		printf( '<span class="slm-badge slm-badge-%s">%s</span>', esc_attr( $status ), esc_html( $label ) );
	}

	private static function styles() {
		?>
		<style>
			.slm-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 12px; margin: 18px 0; }
			.slm-card { background: #fff; border: 1px solid #dcdcde; border-radius: 8px; padding: 14px 16px; color: #50575e; }
			.slm-card span { display: block; font-size: 26px; font-weight: 700; color: #1d2327; line-height: 1.3; }
			.slm-badge { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; vertical-align: middle; }
			.slm-badge-new { background: #dbeafe; color: #1e40af; }
			.slm-badge-contacted { background: #fef3c7; color: #92400e; }
			.slm-badge-qualified { background: #ede9fe; color: #5b21b6; }
			.slm-badge-won { background: #dcfce7; color: #166534; }
			.slm-badge-lost { background: #fee2e2; color: #991b1b; }
			.slm-search { clear: both; }
			.slm-single { display: grid; grid-template-columns: 2fr 1fr; gap: 20px; margin-top: 16px; }
			.slm-box { padding: 0 18px 18px; }
			@media (max-width: 960px) { .slm-single { grid-template-columns: 1fr; } }
		</style>
		<?php
	}
}
