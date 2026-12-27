<?php
/**
 * Plugin Name: MH Universal DrillNav
 * Description: An accessible, customizable mobile drill-down navigation plugin for WordPress with Elementor-friendly triggers and optional WooCommerce integration.
 * Version: 1.4.1
 * Requires PHP: 7.4
 * Requires at least: 6.1
 * Author: Mohammad Pour
 * Text Domain: mh-universal-drillnav
 * License: GPL-2.0-or-later
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( class_exists( 'MHDN_Plugin', false ) ) { return; }
define( 'MHDN_VERSION', '1.4.1' );
define( 'MHDN_DIR', plugin_dir_path( __FILE__ ) );
define( 'MHDN_URL', plugin_dir_url( __FILE__ ) );
require_once MHDN_DIR . 'includes/i18n.php';
require_once MHDN_DIR . 'includes/source.php';
require_once MHDN_DIR . 'includes/renderer.php';
require_once MHDN_DIR . 'includes/plugin.php';
require_once MHDN_DIR . 'includes/admin.php';
register_activation_hook( __FILE__, array( 'MHDN_Plugin', 'activate' ) );
add_action( 'plugins_loaded', array( 'MHDN_Plugin', 'instance' ) );
