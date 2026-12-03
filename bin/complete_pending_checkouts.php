<?php

/**
 * Copyright © OXID eSales AG. All rights reserved.
 * See LICENSE file for license details.
 */

/**
 * Completes Amazon Pay Express checkouts the customer did not come back from, see
 * OxidSolutionCatalysts\AmazonPay\Core\PendingCheckoutService.
 *
 * Run it by a cron job, e.g. every 5 minutes:
 *   php source/modules/osc/amazonpay/bin/complete_pending_checkouts.php [--shop-id=1]
 *
 * Command line only: the script refuses to run in a web request.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$shopId = 1;
foreach (array_slice($argv, 1) as $argument) {
    if (preg_match('/^--shop-id=(\d+)$/', $argument, $matches)) {
        $shopId = (int)$matches[1];
        continue;
    }
    fwrite(STDERR, 'Usage: php ' . $argv[0] . ' [--shop-id=<id>]' . PHP_EOL);
    exit(2);
}

// installed copy below source/modules/osc/amazonpay, or the package below vendor/
$bootstrapFiles = [
    dirname(__DIR__, 4) . '/bootstrap.php',
    dirname(__DIR__, 4) . '/source/bootstrap.php',
];
$bootstrap = '';
foreach ($bootstrapFiles as $bootstrapFile) {
    if (is_file($bootstrapFile)) {
        $bootstrap = $bootstrapFile;
        break;
    }
}
if ($bootstrap === '') {
    fwrite(STDERR, 'OXID bootstrap.php not found' . PHP_EOL);
    exit(1);
}

// the shop to work for (EE), read by the shop configuration while booting
$_GET['shp'] = $shopId;
require_once $bootstrap;

// one run at a time, a slow run must not overlap with the next one
$lockFile = \OxidEsales\Eshop\Core\Registry::getConfig()->getConfigParam('sCompileDir')
    . '/amazonpay_pending_checkouts_' . $shopId . '.lock';
$lock = fopen($lockFile, 'c');
if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
    fwrite(STDERR, 'Another run is still active' . PHP_EOL);
    exit(1);
}

try {
    $results = oxNew(\OxidSolutionCatalysts\AmazonPay\Core\PendingCheckoutService::class)
        ->completePendingCheckouts(new \OxidSolutionCatalysts\AmazonPay\Core\Logger());
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception) . ': ' . $exception->getMessage() . PHP_EOL);
    exit(1);
} finally {
    flock($lock, LOCK_UN);
    fclose($lock);
}

foreach ($results as $orderNr => $result) {
    echo 'Order ' . $orderNr . ': ' . $result . PHP_EOL;
}
echo count($results) . ' pending Amazon Pay checkout(s) checked' . PHP_EOL;
exit(0);
