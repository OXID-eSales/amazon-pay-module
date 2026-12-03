<?php

/**
 * Copyright © OXID eSales AG. All rights reserved.
 * See LICENSE file for license details.
 */

declare(strict_types=1);

namespace OxidSolutionCatalysts\AmazonPay\Tests\Integration\Core;

use OxidSolutionCatalysts\AmazonPay\Core\Config;
use OxidSolutionCatalysts\AmazonPay\Core\Constants;
use PHPUnit\Framework\TestCase;

class PendingCheckoutMinutesTest extends TestCase
{
    /**
     * @dataProvider minutesProvider
     * @param mixed $value
     */
    public function testSanitizePendingCheckoutMinutes($value, int $expected): void
    {
        $this->assertSame($expected, Config::sanitizePendingCheckoutMinutes($value));
    }

    public function minutesProvider(): array
    {
        return [
            'not set' => [null, Constants::PENDING_CHECKOUT_MINUTES_DEFAULT],
            'empty' => ['', Constants::PENDING_CHECKOUT_MINUTES_DEFAULT],
            'text' => ['abc', Constants::PENDING_CHECKOUT_MINUTES_DEFAULT],
            'zero' => ['0', Constants::PENDING_CHECKOUT_MINUTES_DEFAULT],
            'negative' => ['-5', Constants::PENDING_CHECKOUT_MINUTES_DEFAULT],
            'valid' => ['30', 30],
            'one' => ['1', 1],
            'beyond the lifetime of a Checkout Session' => ['5000', Constants::PENDING_CHECKOUT_MAX_MINUTES],
        ];
    }
}
