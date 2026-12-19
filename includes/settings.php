<?php
/**
 * Settings: send time, recipient, enable flag, digest log display.
 * All settings registration happens on admin_init and the menu on
 * admin_menu, never on plugins_loaded (wp-admin includes are not
 * loaded at that point).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function tvdd_get_settings() {
	$defaults = array(
		'enabled'   => 'yes',
		'send_time' => '07:00',
		'recipient' => get_option( 'admin_email', '' ),
	);
	$saved = get_option( 'tvdd_settings', array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	return array_merge( $defaults, $saved );
}

function tvdd_settings_init() {
	add_settings_section( 'tvdd_main', null, '__return_null', 'tvdd-settings' );
	add_settings_field(
		'tvdd_enabled',
		__( 'Enable daily digest', 'tryvertising-daily-digest' ),
		'tvdd_render_checkbox_field',
		'tvdd-settings',
		'tvdd_main',
		array(
			'key'   => 'enabled',
			'label' => __( 'Send yesterday\'s orders digest each morning.', 'tryvertising-daily-digest' ),
		)
	);
	add_settings_field(
		'tvdd_send_time',
		__( 'Send time', 'tryvertising-daily-digest' ),
		'tvdd_render_time_field',
		'tvdd-settings',
		'tvdd_main',
		array(
			'key'         => 'send_time',
			'description' => __( 'Time of day, in the site timezone, when the digest is sent.', 'tryvertising-daily-digest' ),
		)
	);
	add_settings_field(
		'tvdd_recipient',
		__( 'Recipient', 'tryvertising-daily-digest' ),
		'tvdd_render_email_field',
		'tvdd-settings',
		'tvdd_main',
		array(
			'key'         => 'recipient',
			'description' => __( 'One email address in the free version. Multiple and per-role recipients are a Pro feature.', 'tryvertising-daily-digest' ),
		)
	);
	register_setting( 'tvdd_settings_group', 'tvdd_settings', 'tvdd_sanitize_settings' );
}
add_action( 'admin_init', 'tvdd_settings_init' );

/** Reschedule when the send time changes. */
function tvdd_reschedule_on_settings_save( $old_value, $value ) {
	if ( ! is_array( $value ) ) {
		return;
	}
	$old_time = isset( $old_value['send_time'] ) ? $old_value['send_time'] : '';
	$new_time = isset( $value['send_time'] ) ? $value['send_time'] : '';
	if ( $old_time !== $new_time ) {
		wp_clear_scheduled_hook( 'tvdd_daily_digest' );
		tvdd_schedule_next_digest();
	}
}
add_action( 'update_option_tvdd_settings', 'tvdd_reschedule_on_settings_save', 10, 2 );

function tvdd_sanitize_settings( $input ) {
	$out = array();
	$out['enabled'] = ( isset( $input['enabled'] ) && 'yes' === $input['enabled'] ) ? 'yes' : 'no';
	$time = isset( $input['send_time'] ) ? sanitize_text_field( wp_unslash( $input['send_time'] ) ) : '07:00';
	if ( ! preg_match( '/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $time ) ) {
		$time = '07:00';
	}
	$out['send_time'] = $time;
	$out['recipient'] = isset( $input['recipient'] ) ? sanitize_email( wp_unslash( $input['recipient'] ) ) : '';
	if ( '' === $out['recipient'] ) {
		$out['recipient'] = get_option( 'admin_email', '' );
	}
	return $out;
}

function tvdd_render_checkbox_field( $args ) {
	$s = tvdd_get_settings();
	printf(
		'<label><input type="checkbox" name="tvdd_settings[%s]" value="yes" %s> %s</label>',
		esc_attr( $args['key'] ),
		checked( 'yes', $s[ $args['key'] ], false ),
		esc_html( $args['label'] )
	);
}

function tvdd_render_time_field( $args ) {
	$s = tvdd_get_settings();
	printf(
		'<input type="time" name="tvdd_settings[%s]" value="%s">',
		esc_attr( $args['key'] ),
		esc_attr( $s[ $args['key'] ] )
	);
	if ( ! empty( $args['description'] ) ) {
		echo '<p class="description">' . esc_html( $args['description'] ) . '</p>';
	}
}

function tvdd_render_email_field( $args ) {
	$s = tvdd_get_settings();
	printf(
		'<input type="email" class="regular-text" name="tvdd_settings[%s]" value="%s">',
		esc_attr( $args['key'] ),
		esc_attr( $s[ $args['key'] ] )
	);
	if ( ! empty( $args['description'] ) ) {
		echo '<p class="description">' . esc_html( $args['description'] ) . '</p>';
	}
}

function tvdd_settings_page() {
	if ( isset( $_POST['tvdd_test_email'] ) && check_admin_referer( 'tvdd_test_email' ) ) {
		$sent = tvdd_send_test_email();
		if ( $sent ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Test digest email sent.', 'tryvertising-daily-digest' ) . '</p></div>';
		} else {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Test digest email could not be sent. Check the mail setup on this site.', 'tryvertising-daily-digest' ) . '</p></div>';
		}
	}
	if ( isset( $_POST['tvdd_send_now'] ) && check_admin_referer( 'tvdd_send_now' ) ) {
		$result = tvdd_send_yesterday_digest();
		if ( $result['sent'] ) {
			/* translators: %1$d: order count, %2$s: total */
			echo '<div class="notice notice-success"><p>' . esc_html( sprintf( __( 'Yesterday\'s digest sent: %1$d order(s), %2$s.', 'tryvertising-daily-digest' ), $result['count'], $result['total_formatted'] ) ) . '</p></div>';
		} else {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Yesterday\'s digest could not be sent. Check the mail setup on this site.', 'tryvertising-daily-digest' ) . '</p></div>';
		}
	}
	$tz = wp_timezone();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Tryvertising Daily Digest', 'tryvertising-daily-digest' ); ?></h1>
		<p><?php esc_html_e( 'One email each morning with yesterday\'s orders, even on zero-order days. Delivery depends on the mail setup on this site.', 'tryvertising-daily-digest' ); ?></p>
		<form method="post" action="options.php">
			<?php settings_fields( 'tvdd_settings_group' ); ?>
			<?php do_settings_sections( 'tvdd-settings' ); ?>
			<?php submit_button(); ?>
		</form>
		<hr>
		<form method="post">
			<?php wp_nonce_field( 'tvdd_test_email' ); ?>
			<?php submit_button( __( 'Send test email', 'tryvertising-daily-digest' ), 'secondary', 'tvdd_test_email' ); ?>
		</form>
		<form method="post">
			<?php wp_nonce_field( 'tvdd_send_now' ); ?>
			<?php submit_button( __( 'Send yesterday\'s digest now', 'tryvertising-daily-digest' ), 'secondary', 'tvdd_send_now' ); ?>
		</form>
		<?php if ( tvdd_is_pro() ) : ?>
			<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=tvdd-pro-settings' ) ); ?>"><?php esc_html_e( 'Pro settings: weekly digest, low-stock threshold, extra recipients, CSV attachment.', 'tryvertising-daily-digest' ); ?></a></p>
		<?php endif; ?>
		<h2><?php esc_html_e( 'Recent digests', 'tryvertising-daily-digest' ); ?></h2>
		<?php tvdd_render_digest_log(); ?>
		<p class="description">
			<?php
			/* translators: %1$s: site timezone name */
			echo esc_html( sprintf( __( 'Site timezone: %1$s. "Yesterday" means the previous calendar day in that timezone.', 'tryvertising-daily-digest' ), $tz->getName() ) );
			?>
		</p>
	</div>
	<?php
}

function tvdd_render_digest_log() {
	$log = get_option( 'tvdd_digest_log', array() );
	if ( ! is_array( $log ) || empty( $log ) ) {
		echo '<p>' . esc_html__( 'No digests sent yet.', 'tryvertising-daily-digest' ) . '</p>';
		return;
	}
	echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Date', 'tryvertising-daily-digest' ) . '</th><th>' . esc_html__( 'Type', 'tryvertising-daily-digest' ) . '</th><th>' . esc_html__( 'Orders', 'tryvertising-daily-digest' ) . '</th><th>' . esc_html__( 'Total', 'tryvertising-daily-digest' ) . '</th><th>' . esc_html__( 'Sent', 'tryvertising-daily-digest' ) . '</th></tr></thead><tbody>';
	foreach ( $log as $row ) {
		echo '<tr><td>' . esc_html( isset( $row['date'] ) ? $row['date'] : '' ) . '</td><td>' . esc_html( isset( $row['type'] ) ? $row['type'] : '' ) . '</td><td>' . esc_html( isset( $row['count'] ) ? (string) $row['count'] : '' ) . '</td><td>' . esc_html( isset( $row['total_formatted'] ) ? $row['total_formatted'] : '' ) . '</td><td>' . esc_html( ! empty( $row['sent'] ) ? __( 'Yes', 'tryvertising-daily-digest' ) : __( 'No', 'tryvertising-daily-digest' ) ) . '</td></tr>';
	}
	echo '</tbody></table>';
}

function tvdd_register_menu() {
	add_submenu_page(
		'woocommerce',
		__( 'Daily Digest', 'tryvertising-daily-digest' ),
		__( 'Daily Digest', 'tryvertising-daily-digest' ),
		'manage_woocommerce',
		'tvdd-settings',
		'tvdd_settings_page'
	);
}
add_action( 'admin_menu', 'tvdd_register_menu' );
