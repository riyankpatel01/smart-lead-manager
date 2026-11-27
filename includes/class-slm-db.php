<?php
/**
 * Database layer: creates the leads table and handles all queries.
 *
 * @package SmartLeadManager
 */

defined( 'ABSPATH' ) || exit;

class SLM_DB {

	/**
	 * Lead statuses (key => label).
	 */
	public static function statuses() {
		return array(
			'new'       => __( 'New', 'smart-lead-manager' ),
			'contacted' => __( 'Contacted', 'smart-lead-manager' ),
			'qualified' => __( 'Qualified', 'smart-lead-manager' ),
			'won'       => __( 'Won', 'smart-lead-manager' ),
			'lost'      => __( 'Lost', 'smart-lead-manager' ),
		);
	}

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'slm_leads';
	}

	/**
	 * Create or upgrade the leads table with dbDelta.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE $table (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(100) NOT NULL,
			email varchar(190) NOT NULL,
			phone varchar(30) NOT NULL DEFAULT '',
			subject varchar(200) NOT NULL DEFAULT '',
			message text NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'new',
			notes text NULL,
			source_url varchar(255) NOT NULL DEFAULT '',
			ip_address varchar(45) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY status (status),
			KEY email (email),
			KEY created_at (created_at)
		) $charset;";

		dbDelta( $sql );
		update_option( 'slm_db_version', SLM_VERSION );
	}

	/**
	 * Insert a lead. Returns the new ID or false.
	 */
	public static function insert( array $data ) {
		global $wpdb;
		$now = current_time( 'mysql' );

		$ok = $wpdb->insert(
			self::table(),
			array(
				'name'       => $data['name'],
				'email'      => $data['email'],
				'phone'      => $data['phone'],
				'subject'    => $data['subject'],
				'message'    => $data['message'],
				'status'     => 'new',
				'source_url' => $data['source_url'],
				'ip_address' => $data['ip_address'],
				'created_at' => $now,
				'updated_at' => $now,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		return $ok ? (int) $wpdb->insert_id : false;
	}

	public static function get( $id ) {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Search, filter and paginate leads.
	 *
	 * @param array $args search, status, per_page (0 = all), paged, orderby, order.
	 * @return array{items: array, total: int}
	 */
	public static function query( array $args = array() ) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'search'   => '',
				'status'   => '',
				'per_page' => 20,
				'paged'    => 1,
				'orderby'  => 'created_at',
				'order'    => 'DESC',
			)
		);

		$table  = self::table();
		$where  = array( '1=1' );
		$params = array();

		if ( '' !== $args['status'] && array_key_exists( $args['status'], self::statuses() ) ) {
			$where[]  = 'status = %s';
			$params[] = $args['status'];
		}

		if ( '' !== $args['search'] ) {
			$like     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[]  = '(name LIKE %s OR email LIKE %s OR phone LIKE %s OR subject LIKE %s)';
			$params   = array_merge( $params, array( $like, $like, $like, $like ) );
		}

		// Whitelist sorting to prevent SQL injection through ORDER BY.
		$orderby = in_array( $args['orderby'], array( 'created_at', 'name', 'email', 'status' ), true ) ? $args['orderby'] : 'created_at';
		$order   = 'ASC' === strtoupper( $args['order'] ) ? 'ASC' : 'DESC';

		$where_sql = implode( ' AND ', $where );
		$count_sql = "SELECT COUNT(*) FROM $table WHERE $where_sql";
		$items_sql = "SELECT * FROM $table WHERE $where_sql ORDER BY $orderby $order";

		$total = (int) ( $params
			? $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			: $wpdb->get_var( $count_sql ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		$per_page = (int) $args['per_page'];
		if ( $per_page > 0 ) {
			$items_sql .= ' LIMIT %d OFFSET %d';
			$params[]   = $per_page;
			$params[]   = ( max( 1, (int) $args['paged'] ) - 1 ) * $per_page;
		}

		$items = $params
			? $wpdb->get_results( $wpdb->prepare( $items_sql, $params ) ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			: $wpdb->get_results( $items_sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		return array(
			'items' => $items,
			'total' => $total,
		);
	}

	/**
	 * Update a lead's status and notes.
	 */
	public static function update( $id, $status, $notes ) {
		global $wpdb;

		if ( ! array_key_exists( $status, self::statuses() ) ) {
			return false;
		}

		return false !== $wpdb->update(
			self::table(),
			array(
				'status'     => $status,
				'notes'      => $notes,
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => (int) $id ),
			array( '%s', '%s', '%s' ),
			array( '%d' )
		);
	}

	public static function delete( $id ) {
		global $wpdb;
		return (bool) $wpdb->delete( self::table(), array( 'id' => (int) $id ), array( '%d' ) );
	}

	/**
	 * Number of leads per status, plus 'all'.
	 */
	public static function counts() {
		global $wpdb;
		$table  = self::table();
		$rows   = $wpdb->get_results( "SELECT status, COUNT(*) AS total FROM $table GROUP BY status" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$counts = array_fill_keys( array_keys( self::statuses() ), 0 );

		foreach ( $rows as $row ) {
			$counts[ $row->status ] = (int) $row->total;
		}
		$counts['all'] = array_sum( $counts );

		return $counts;
	}
}
