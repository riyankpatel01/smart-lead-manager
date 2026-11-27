<?php
/**
 * Plugin Name:       Smart Lead Manager
 * Plugin URI:        https://github.com/riyankpatel01/smart-lead-manager
 * Description:       Capture leads with a lightweight contact form shortcode and manage them from a clean admin dashboard with statuses, notes, search and CSV export.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Riyank Patel
 * Author URI:        https://riyankpatel01.github.io
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       smart-lead-manager
 */

defined( 'ABSPATH' ) || exit;

define( 'SLM_VERSION', '1.0.0' );
define( 'SLM_FILE', __FILE__ );
define( 'SLM_PATH', plugin_dir_path( __FILE__ ) );
define( 'SLM_URL', plugin_dir_url( __FILE__ ) );

require_once SLM_PATH . 'includes/class-slm-db.php';
require_once SLM_PATH . 'includes/class-slm-form.php';
require_once SLM_PATH . 'includes/class-slm-admin.php';

register_activation_hook( __FILE__, array( 'SLM_DB', 'install' ) );

add_action(
	'plugins_loaded',
	function () {
		// Run the table migration again if the plugin was updated.
		if ( get_option( 'slm_db_version' ) !== SLM_VERSION ) {
			SLM_DB::install();
		}

		load_plugin_textdomain( 'smart-lead-manager', false, dirname( plugin_basename( SLM_FILE ) ) . '/languages' );

		SLM_Form::init();

		if ( is_admin() ) {
			SLM_Admin::init();
		}
	}
);
