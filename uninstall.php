<?php
/** Remove only this plugin's settings; never touch source navigation menus. */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}
delete_option( 'mhdn_settings' );
