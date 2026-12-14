<?php
/**
 * Default invitation type is shop-only for new installs and code fallbacks.
 *
 * Run from the repo root:
 *   php tests/invitation-default-type-test.php
 */

$root = dirname(__DIR__);
$failures = 0;

function expect_true($actual, $message) {
    global $failures;
    if (!$actual) {
        $failures++;
        fwrite(STDERR, "FAIL: {$message}\n");
        return;
    }
    echo "OK: {$message}\n";
}

function expect_false($actual, $message) {
    expect_true(!$actual, $message);
}

$activator = file_get_contents($root . '/kiyoh-woocommerce-plugin/kiyoh-woocommerce/includes/class-kiyoh-activator.php');
expect_true(
    strpos($activator, "'invitation_type' => 'shop_only'") !== false,
    'activation default invitation_type is shop_only'
);
expect_false(
    preg_match("/'invitations'\\s*=>\\s*array\\([\\s\\S]*?'invitation_type'\\s*=>\\s*'shop_and_product'/", $activator) === 1,
    'activation defaults do not set invitation_type to shop_and_product'
);

$manager = file_get_contents($root . '/kiyoh-woocommerce-plugin/kiyoh-woocommerce/includes/managers/class-invitation-manager.php');
expect_true(
    strpos($manager, ": 'shop_only';") !== false && strpos($manager, 'get_invitation_type') !== false,
    'invitation manager fallback when invitation_type is unset is shop_only'
);

$admin = file_get_contents($root . '/kiyoh-woocommerce-plugin/kiyoh-woocommerce/admin/class-kiyoh-admin.php');
expect_true(
    strpos($admin, "get_option('invitations', 'invitation_type', 'shop_only')") !== false,
    'settings API field defaults invitation_type to shop_only'
);
expect_true(
    preg_match("/'options'\\s*=>\\s*array\\(\\s*'shop_only'/s", $admin) === 1,
    'settings API lists Shop Reviews Only first'
);

$display = file_get_contents($root . '/kiyoh-woocommerce-plugin/kiyoh-woocommerce/admin/partials/kiyoh-admin-display.php');
expect_true(
    strpos($display, '<option value="shop_only"') < strpos($display, '<option value="shop_and_product"'),
    'admin invite type select lists shop_only before shop_and_product'
);
expect_true(
    strpos($display, ": 'shop_only', 'shop_only')") !== false,
    'admin invite type select uses shop_only as the unsaved fallback'
);
expect_true(
    strpos($display, 'product reviews package on your Kiyoh account') !== false,
    'admin invite type help mentions the product reviews package'
);

$upgrade_start = strpos($activator, 'public static function maybe_upgrade()');
$upgrade_block = substr($activator, $upgrade_start, 900);
expect_false(
    strpos($upgrade_block, 'invitation_type') !== false,
    'maybe_upgrade does not migrate invitation_type'
);

if ($failures > 0) {
    fwrite(STDERR, "{$failures} failed\n");
    exit(1);
}

echo "All invitation default type checks passed\n";