<?php
/**
 * Uninstall routine.
 *
 * Removes the plugin's options. Form posts are user content and are kept.
 *
 * @package ELCFT_Custom_Form_Type
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_site_option( 'elcft_secret' );

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids' ) ) as $elcft_site_id ) {
		switch_to_blog( $elcft_site_id );
		delete_option( 'elcft_version' );
		restore_current_blog();
	}
} else {
	delete_option( 'elcft_version' );
}
