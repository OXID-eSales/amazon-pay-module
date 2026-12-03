<?php

/**
 * Copyright © OXID eSales AG. All rights reserved.
 * See LICENSE file for license details.
 */

declare(strict_types=1);

namespace OxidSolutionCatalysts\AmazonPay\Tests\Integration\Core\Repository;

use OxidSolutionCatalysts\AmazonPay\Core\Repository\LogRepository;
use PHPUnit\Framework\TestCase;

/**
 * The id columns of the log table hold 32 characters, a Checkout Session id (UUID) has 36
 */
class CheckoutSessionIdTest extends TestCase
{
    public function testUuidIsStoredWithoutDashesAndRestored(): void
    {
        $checkoutSessionId = 'cf1ba91c-1b10-41cf-827c-de3ae207bba4';

        $packed = LogRepository::packCheckoutSessionId($checkoutSessionId);

        $this->assertSame('cf1ba91c1b1041cf827cde3ae207bba4', $packed);
        $this->assertSame(32, strlen($packed));
        $this->assertSame($checkoutSessionId, LogRepository::unpackCheckoutSessionId($packed));
    }

    public function testShortIdIsKeptAsIs(): void
    {
        $this->assertSame('short-id', LogRepository::packCheckoutSessionId('short-id'));
        $this->assertSame('short-id', LogRepository::unpackCheckoutSessionId('short-id'));
    }

    public function testTooLongIdIsNotStored(): void
    {
        $this->assertSame('', LogRepository::packCheckoutSessionId(str_repeat('x', 33)));
    }
}
