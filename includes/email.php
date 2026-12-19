<?php
/**
 * Email sending for digests. Plain text only.
 * Delivery depends on the mail setup on the site; on a local test
 * site with no mail transport, wp_mail fails and the digest is
 * logged as not sent, not as sent.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function tvdd_send_digest_email( $to, $subject, $body, $attachments = array() ) {
	if ( empty( $to ) ) {
		return false;
	}
	return (bool) wp_mail( $to, $subject, $body, array(), $attachments );
}

function tvdd_send_test_email() {
	$to = tvdd_get_recipients();
	if ( empty( $to ) ) {
		return false;
	}
	/* translators: %1$s: site name */
	$body = sprintf( __( 'This is a test email from Tryvertising Daily Digest on %1$s. No digest was logged.', 'tryvertising-daily-digest' ), get_bloginfo( 'name' ) );
	return tvdd_send_digest_email( $to, __( 'Daily Digest test email', 'tryvertising-daily-digest' ), $body );
}
