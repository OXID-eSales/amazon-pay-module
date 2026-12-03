<?php

/**
 * Copyright © OXID eSales AG. All rights reserved.
 * See LICENSE file for license details.
 */

declare(strict_types=1);

namespace OxidSolutionCatalysts\AmazonPay\Command;

use OxidEsales\Eshop\Core\Registry;
use OxidSolutionCatalysts\AmazonPay\Core\Logger;
use OxidSolutionCatalysts\AmazonPay\Core\PendingCheckoutService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\FlockStore;
use Throwable;

/**
 * Completes Amazon Pay Express checkouts the customer did not come back from, see PendingCheckoutService.
 * Run it by a cron job, e.g. every 5 minutes:
 *   vendor/bin/oe-console osc:amazonpay:complete-pending-checkouts [--shop-id=<id>]
 */
class CompletePendingCheckoutsCommand extends Command
{
    protected function configure(): void
    {
        $this->setDescription(
            'Completes Amazon Pay Express checkouts the customer did not come back from'
            . ' (module setting amazonPayPendingCheckoutMinutes)'
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // one run at a time, a slow run must not overlap with the next one
        $lock = (new LockFactory(new FlockStore()))->createLock(
            'osc_amazonpay_pending_checkouts_' . Registry::getConfig()->getShopId()
        );
        if (!$lock->acquire()) {
            $output->writeln('<comment>Another run is still active</comment>');
            return Command::FAILURE;
        }

        try {
            $results = oxNew(PendingCheckoutService::class)->completePendingCheckouts(new Logger());
        } catch (Throwable $exception) {
            $output->writeln('<error>' . get_class($exception) . ': ' . $exception->getMessage() . '</error>');
            return Command::FAILURE;
        } finally {
            $lock->release();
        }

        foreach ($results as $orderNr => $result) {
            $output->writeln('Order ' . $orderNr . ': ' . $result);
        }
        $output->writeln(count($results) . ' pending Amazon Pay checkout(s) checked');

        return Command::SUCCESS;
    }
}
