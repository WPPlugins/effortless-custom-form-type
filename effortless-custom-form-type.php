<?php
/**
 * Plugin Name: EffortLess Custom Form Type
 * Description: Stores each contact form as a custom post type edited with blocks, shows it inline or in a popup, submits it by AJAX and sends the result with wp_mail().
 * Version: 0.5.12
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: domclic
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Donate link: https://id7.dev/donate/?plugin=effortless-custom-form-type
 * Text Domain: effortless-custom-form-type
 * Network: true
 *
 * @package ELCFT_Custom_Form_Type
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ELCFT_VERSION', '0.5.12' );
define( 'ELCFT_FILE', __FILE__ );

require_once plugin_dir_path( __FILE__ ) . 'includes/class-donate-notice.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-elcft-fields.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-elcft-entries.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-elcft-custom-form-type.php';

add_action( 'plugins_loaded', array( 'ELCFT_Custom_Form_Type', 'init' ) );

register_activation_hook( __FILE__, array( 'ELCFT_Custom_Form_Type', 'activate' ) );
