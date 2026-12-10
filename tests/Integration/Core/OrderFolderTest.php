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

class OrderFolderTest extends TestCase
{
    private const SHOP_FOLDERS = [
        'ORDERFOLDER_NEW',
        'ORDERFOLDER_FINISHED',
        'ORDERFOLDER_PROBLEMS',
        'ORDERFOLDER_AMAZON',
    ];

    /**
     * @dataProvider folderProvider
     * @param mixed $value
     */
    public function testSanitizeOrderFolder($value, array $shopFolders, string $expected): void
    {
        $this->assertSame(
            $expected,
            Config::sanitizeOrderFolder($value, Constants::ORDER_FOLDER_PROBLEMS_DEFAULT, $shopFolders)
        );
    }

    public function folderProvider(): array
    {
        return [
            'not set' => [null, self::SHOP_FOLDERS, Constants::ORDER_FOLDER_PROBLEMS_DEFAULT],
            'empty' => ['', self::SHOP_FOLDERS, Constants::ORDER_FOLDER_PROBLEMS_DEFAULT],
            'blank' => ['  ', self::SHOP_FOLDERS, Constants::ORDER_FOLDER_PROBLEMS_DEFAULT],
            'no string' => [['ORDERFOLDER_NEW'], self::SHOP_FOLDERS, Constants::ORDER_FOLDER_PROBLEMS_DEFAULT],
            'shop folder' => ['ORDERFOLDER_FINISHED', self::SHOP_FOLDERS, 'ORDERFOLDER_FINISHED'],
            'custom shop folder' => ['ORDERFOLDER_AMAZON', self::SHOP_FOLDERS, 'ORDERFOLDER_AMAZON'],
            'trimmed' => [' ORDERFOLDER_NEW ', self::SHOP_FOLDERS, 'ORDERFOLDER_NEW'],
            'folder removed from the shop' => [
                'ORDERFOLDER_OLD',
                self::SHOP_FOLDERS,
                Constants::ORDER_FOLDER_PROBLEMS_DEFAULT,
            ],
            'no folder list' => ['ORDERFOLDER_AMAZON', [], 'ORDERFOLDER_AMAZON'],
        ];
    }

    public function testDefaultsAreShopFolders(): void
    {
        $config = new Config();
        $folders = $config->getShopOrderFolders();

        $this->assertContains(Constants::ORDER_FOLDER_NEW_DEFAULT, $folders);
        $this->assertContains(Constants::ORDER_FOLDER_PROBLEMS_DEFAULT, $folders);
        $this->assertSame(Constants::ORDER_FOLDER_NEW_DEFAULT, $config->getOrderFolderNew());
        $this->assertSame(Constants::ORDER_FOLDER_PROBLEMS_DEFAULT, $config->getOrderFolderProblems());
    }
}
