<?php
/**
 * Digest computation: orders for a local-date period, totals, list.
 * Cancelled and failed orders are excluded from every count/total
 * in this file (see tvdd_get_orders_for_period). Refunded orders
 * are counted at full value in the free total; Pro subtracts refunds.
 * Reads only via wc_get_orders() / WC_Order, never direct SQL.
 * Period filtering is done in PHP on the order's local date, so
 * timezone handling is explicit and testable. On a very large
 * store this loads all orders to filter them; that is a known
 * scaling limitation, documented in the release test notes, not a
 * correctness bug for a small store.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Get orders whose local calendar date falls in [ $start_date, $end_date ).
 * Dates are strings 'Y-m-d' in the site timezone.
 *
 * @return WC_Order[]
 */
function tvdd_get_orders_for_period( $start_date, $end_date ) {
	$tz = wp_timezone();
	$orders = wc_get_orders(
		array(
			'limit'  => -1,
			'type'   => 'shop_order',
			'status' => array( 'wc-pending', 'wc-processing', 'wc-on-hold', 'wc-completed', 'wc-refunded' ),
		)
	);
	$out = array();
	foreach ( $orders as $order ) {
		if ( ! $order instanceof WC_Order ) {
			continue;
		}
		// Cancelled and failed orders are excluded from count, total,
		// gross, top products, CSV and weekly totals, even if a query
		// ever returns them: a digest presented as sales must not count
		// orders that never completed. Refunded orders are still counted
		// at full value in the free digest total; the Pro summary
		// corrects that with its refunds line.
		if ( in_array( $order->get_status(), array( 'cancelled', 'failed' ), true ) ) {
			continue;
		}
		$created = $order->get_date_created();
		if ( ! $created ) {
			continue;
		}
		$local_date = $created->setTimezone( $tz )->format( 'Y-m-d' );
		if ( $local_date >= $start_date && $local_date < $end_date ) {
			$out[] = $order;
		}
	}
	usort(
		$out,
		function ( $a, $b ) {
			$da = $a->get_date_created();
			$db = $b->get_date_created();
			if ( ! $da || ! $db ) {
				return 0;
			}
			return $da->getTimestamp() - $db->getTimestamp();
		}
	);
	return $out;
}

/**
 * Build the digest data array for a local-date period.
 *
 * @return array
 */
function tvdd_get_digest_data( $start_date, $end_date ) {
	$orders = tvdd_get_orders_for_period( $start_date, $end_date );
	$count = count( $orders );
	$total = 0.0;
	$list = array();
	foreach ( $orders as $order ) {
		$total += (float) $order->get_total();
		$created = $order->get_date_created();
		$list[] = array(
			'id'         => $order->get_id(),
			'date'       => $created ? $created->setTimezone( wp_timezone() )->format( 'Y-m-d H:i' ) : '',
			'status'     => $order->get_status(),
			'status_label' => wc_get_order_status_name( $order->get_status() ),
			'customer'   => $order->get_billing_email() ? $order->get_billing_email() : $order->get_formatted_billing_full_name(),
			'total'      => (float) $order->get_total(),
			'total_formatted' => tvdd_format_price( $order->get_total() ),
			'items'      => count( $order->get_items() ),
		);
	}
	return array(
		'start_date'      => $start_date,
		'end_date'        => $end_date,
		'orders'          => $orders,
		'count'           => $count,
		'total'           => $total,
		'total_formatted' => tvdd_format_price( $total ),
		'list'            => $list,
	);
}

/**
 * Plain-text money formatting for emails. wc_price() returns HTML,
 * which is wrong in a plain-text digest body.
 */
function tvdd_format_price( $amount ) {
	$symbol = function_exists( 'get_woocommerce_currency_symbol' ) ? get_woocommerce_currency_symbol() : '$';
	// WooCommerce returns the symbol HTML-encoded (e.g. &#36; for $);
	// a plain-text email needs the literal character.
	$symbol = html_entity_decode( $symbol, ENT_QUOTES, 'UTF-8' );
	$decimals = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2;
	return $symbol . number_format( (float) $amount, $decimals, '.', ',' );
}

/** Yesterday's digest data, in the site timezone. */
function tvdd_get_yesterday_data() {
	$tz = wp_timezone();
	$today = new DateTimeImmutable( 'today', $tz );
	$yesterday = $today->modify( '-1 day' );
	return tvdd_get_digest_data( $yesterday->format( 'Y-m-d' ), $today->format( 'Y-m-d' ) );
}

/**
 * Build the plain-text body for a daily digest.
 * Pro sections are appended by filter when Pro is on.
 */
function tvdd_build_digest_body( $data ) {
	$lines = array();
	/* translators: %1$s: start date */
	$lines[] = sprintf( __( 'Daily digest for %1$s', 'tryvertising-daily-digest' ), $data['start_date'] );
	$lines[] = '';
	/* translators: %1$d: order count, %2$s: total */
	$lines[] = sprintf( __( 'Orders: %1$d', 'tryvertising-daily-digest' ), $data['count'] );
	/* translators: %1$s: total */
	$lines[] = sprintf( __( 'Total: %1$s', 'tryvertising-daily-digest' ), $data['total_formatted'] );
	$lines[] = '';
	if ( 0 === $data['count'] ) {
		$lines[] = __( 'No orders yesterday.', 'tryvertising-daily-digest' );
	} else {
		$lines[] = __( 'Orders:', 'tryvertising-daily-digest' );
		foreach ( $data['list'] as $row ) {
			/* translators: %1$d: order id, %2$s: date, %3$s: status, %4$s: customer, %5$s: total */
			$lines[] = sprintf( __( '#%1$d — %2$s — %3$s — %4$s — %5$s', 'tryvertising-daily-digest' ), $row['id'], $row['date'], $row['status_label'], $row['customer'], $row['total_formatted'] );
		}
	}
	$lines[] = '';
	$extra = apply_filters( 'tvdd_digest_extra_lines', array(), $data );
	if ( is_array( $extra ) && ! empty( $extra ) ) {
		foreach ( $extra as $line ) {
			$lines[] = $line;
		}
		$lines[] = '';
	}
	$lines[] = __( 'Sent by Tryvertising Daily Digest.', 'tryvertising-daily-digest' );
	return implode( "\n", $lines );
}

/** Recipients for a digest: free = the single configured recipient. */
function tvdd_get_recipients() {
	$s = tvdd_get_settings();
	$to = array();
	if ( ! empty( $s['recipient'] ) ) {
		$to[] = $s['recipient'];
	}
	$to = apply_filters( 'tvdd_digest_recipients', $to );
	$to = array_values( array_unique( array_filter( array_map( 'sanitize_email', $to ) ) ) );
	return $to;
}

/** Log a sent (or failed) digest, newest first, capped at 20. */
function tvdd_log_digest( $date, $type, $data, $sent ) {
	$log = get_option( 'tvdd_digest_log', array() );
	if ( ! is_array( $log ) ) {
		$log = array();
	}
	array_unshift(
		$log,
		array(
			'date'            => $date,
			'type'            => $type,
			'count'           => $data['count'],
			'total_formatted' => $data['total_formatted'],
			'sent'            => $sent ? 1 : 0,
		)
	);
	update_option( 'tvdd_digest_log', array_slice( $log, 0, 20 ) );
}

/**
 * Send yesterday's digest. Returns array with sent/count/total.
 */
function tvdd_send_yesterday_digest() {
	$data = tvdd_get_yesterday_data();
	$to = tvdd_get_recipients();
	if ( empty( $to ) ) {
		tvdd_log_digest( $data['start_date'], 'daily', $data, false );
		return array(
			'sent'            => false,
			'count'           => $data['count'],
			'total_formatted' => $data['total_formatted'],
		);
	}
	/* translators: %1$s: date, %2$d: order count */
	$subject = sprintf( __( 'Daily digest: %1$s — %2$d order(s)', 'tryvertising-daily-digest' ), $data['start_date'], $data['count'] );
	$attachments = apply_filters( 'tvdd_digest_attachments', array(), $data );
	$sent = tvdd_send_digest_email( $to, $subject, tvdd_build_digest_body( $data ), $attachments );
	if ( is_array( $attachments ) ) {
		foreach ( $attachments as $file ) {
			if ( is_string( $file ) && file_exists( $file ) && 0 === strpos( $file, get_temp_dir() ) ) {
				wp_delete_file( $file );
			}
		}
	}
	tvdd_log_digest( $data['start_date'], 'daily', $data, $sent );
	return array(
		'sent'            => $sent,
		'count'           => $data['count'],
		'total_formatted' => $data['total_formatted'],
	);
}

/** Cron handler: send yesterday's digest, then schedule tomorrow. */
function tvdd_run_daily_digest() {
	$s = tvdd_get_settings();
	if ( 'yes' === $s['enabled'] ) {
		tvdd_send_yesterday_digest();
		if ( tvdd_is_pro() && function_exists( 'tvdd_maybe_send_weekly_digest' ) ) {
			tvdd_maybe_send_weekly_digest();
		}
	}
	tvdd_schedule_next_digest();
}

/** Schedule the next digest at the configured send time. */
function tvdd_schedule_next_digest() {
	if ( wp_next_scheduled( 'tvdd_daily_digest' ) ) {
		return;
	}
	$s = tvdd_get_settings();
	$tz = wp_timezone();
	$parts = explode( ':', $s['send_time'] );
	$hour = isset( $parts[0] ) ? (int) $parts[0] : 7;
	$minute = isset( $parts[1] ) ? (int) $parts[1] : 0;
	$today = new DateTimeImmutable( 'today', $tz );
	$target = $today->setTime( $hour, $minute );
	$now = new DateTimeImmutable( 'now', $tz );
	if ( $target <= $now ) {
		$target = $target->modify( '+1 day' );
	}
	wp_schedule_single_event( $target->getTimestamp(), 'tvdd_daily_digest' );
}
