<?php
/**
 * Immediate invite path must not POST again when the order already has a sent row.
 *
 * Run from the repo root:
 *   php tests/invitation-duplicate-guard-test.php
 */

if (!defined('ABSPATH')) {
    define('ABSPATH', __DIR__ . '/');
}

$failures = 0;
$invitation_rows = array();

function expect_true($actual, $message) {
    global $failures;
    if ($actual !== true) {
        $failures++;
        fwrite(STDERR, "FAIL: {$message}\n");
        return;
    }
    echo "OK: {$message}\n";
}

function expect_false($actual, $message) {
    expect_true($actual === false, $message);
}

class Kiyoh_Invitation_Guard_Wpdb {
    public $prefix = 'wp_';

    public function prepare($query, ...$args) {
        if (strpos($query, 'SHOW TABLES') !== false) {
            return $query;
        }
        return vsprintf(preg_replace('/%[dsd]/', '%s', $query), $args);
    }

    public function esc_like($text) {
        return $text;
    }

    public function get_var($query) {
        global $invitation_rows;
        if (strpos($query, 'SHOW TABLES') !== false) {
            return 'wp_kiyoh_invitations';
        }
        if (strpos($query, "status = 'sent'") !== false && strpos($query, 'order_id') !== false) {
            foreach ($invitation_rows as $row) {
                if ((int) $row['order_id'] === 42 && $row['status'] === 'sent') {
                    return (string) $row['id'];
                }
            }
            return null;
        }
        if (preg_match("/order_id = (\d+) AND status IN \(([^)]*)\)/", $query, $m)) {
            $order_id = (int) $m[1];
            $statuses = array_map(function ($s) {
                return trim($s, " '");
            }, explode(',', $m[2]));
            foreach ($invitation_rows as $row) {
                if ((int) $row['order_id'] === $order_id && in_array($row['status'], $statuses, true)) {
                    return (string) $row['id'];
                }
            }
            return null;
        }
        if (strpos($query, "status IN ('sent', 'scheduled', 'sending')") !== false) {
            foreach ($invitation_rows as $row) {
                if ((int) $row['order_id'] === 42 && in_array($row['status'], array('sent', 'scheduled', 'sending'), true)) {
                    return (string) $row['id'];
                }
            }
            return null;
        }
        return null;
    }
}

$wpdb = new Kiyoh_Invitation_Guard_Wpdb();

require_once __DIR__ . '/../kiyoh-woocommerce-plugin/kiyoh-woocommerce/includes/managers/class-invitation-manager.php';

expect_false(Kiyoh_Invitation_Manager::has_pending_or_sent_invitation(42), 'no row means the order may be invited');

$invitation_rows[] = array('id' => 7, 'order_id' => 42, 'status' => 'sent');
expect_true(Kiyoh_Invitation_Manager::has_pending_or_sent_invitation(42), 'a sent row blocks another immediate invite');

$invitation_rows[] = array('id' => 8, 'order_id' => 99, 'status' => 'scheduled');
expect_true(Kiyoh_Invitation_Manager::has_pending_or_sent_invitation(99), 'a scheduled row is treated as pending');

// Status hooks: an order whose invite already failed must not be POSTed again.
expect_false(Kiyoh_Invitation_Manager::has_invitation_attempt(500), 'attempt guard: no row means the order may be invited');

$invitation_rows[] = array('id' => 20, 'order_id' => 501, 'status' => 'error');
expect_true(Kiyoh_Invitation_Manager::has_invitation_attempt(501), 'attempt guard: a retryable error row is left to the hourly retry');
expect_false(Kiyoh_Invitation_Manager::has_pending_or_sent_invitation(501), 'pending/sent check alone does not see the error row (old gap)');

$invitation_rows[] = array('id' => 21, 'order_id' => 502, 'status' => 'failed_final');
expect_true(Kiyoh_Invitation_Manager::has_invitation_attempt(502), 'attempt guard: a permanent failure (e.g. MAIL_LIMIT_EXCEED) is not re-sent on the next status change');

$invitation_rows[] = array('id' => 22, 'order_id' => 503, 'status' => 'skipped');
expect_false(Kiyoh_Invitation_Manager::has_invitation_attempt(503), 'attempt guard: a skipped row (order was ineligible) still allows a later invite');

$invitation_rows[] = array('id' => 23, 'order_id' => 504, 'status' => 'sent');
expect_true(Kiyoh_Invitation_Manager::has_invitation_attempt(504), 'attempt guard: a sent row blocks another invite');

$invitation_rows[] = array('id' => 24, 'order_id' => 505, 'status' => 'sending');
expect_true(Kiyoh_Invitation_Manager::has_invitation_attempt(505), 'attempt guard: a row being sent blocks another invite');

// The status hook and the scheduler must use the attempt guard.
$source = file_get_contents(__DIR__ . '/../kiyoh-woocommerce-plugin/kiyoh-woocommerce/includes/managers/class-invitation-manager.php');
$handler = substr($source, strpos($source, 'public function handle_order_status_change'), 4000);
expect_true(strpos($handler, 'self::has_invitation_attempt($order_id)') !== false, 'handle_order_status_change uses the attempt guard before the immediate send');
$scheduler = substr($source, strpos($source, 'private function schedule_order_invitation'), 1500);
expect_true(substr_count($scheduler, 'self::has_invitation_attempt($order_id)') === 2, 'schedule_order_invitation uses the attempt guard before and inside the lock');

if ($failures > 0) {
    fwrite(STDERR, "{$failures} failed\n");
    exit(1);
}

echo "All invitation duplicate guard checks passed\n";