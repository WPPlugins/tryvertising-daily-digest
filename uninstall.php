<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
delete_option( 'tvdd_settings' );
delete_option( 'tvdd_pro_settings' );
delete_option( 'tvdd_digest_log' );
wp_clear_scheduled_hook( 'tvdd_daily_digest' );
