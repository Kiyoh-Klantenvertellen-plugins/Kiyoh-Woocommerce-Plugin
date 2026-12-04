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

if ($failures > 0) {
    fwrite(STDERR, "{$failures} failed\n");
    exit(1);
}

echo "All invitation duplicate guard checks passed\n";