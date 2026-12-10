<?php

/**
 * Copyright © OXID eSales AG. All rights reserved.
 * See LICENSE file for license details.
 */

declare(strict_types=1);

namespace OxidSolutionCatalysts\AmazonPay\Tests\Integration\Controller;

use OxidEsales\Eshop\Application\Model\Basket;
use OxidEsales\Eshop\Application\Model\BasketItem;
use OxidSolutionCatalysts\AmazonPay\Controller\DispatchController;
use OxidSolutionCatalysts\AmazonPay\Core\Config;
use PHPUnit\Framework\TestCase;

class ExpressBasketTest extends TestCase
{
    public function testArticleInBasketIsFound(): void
    {
        $basket = $this->getBasketWith(['article1', 'article2']);

        $this->assertTrue($this->isArticleInBasket($basket, 'article2'));
    }

    public function testArticleNotInBasketIsNotFound(): void
    {
        $basket = $this->getBasketWith(['article1']);

        $this->assertFalse($this->isArticleInBasket($basket, 'article2'));
        $this->assertFalse($this->isArticleInBasket($this->getBasketWith([]), 'article1'));
    }

    public function testShipSetChangeNoticeIsShownByDefault(): void
    {
        $this->assertTrue((new Config())->showShipSetChangeNotice());
    }

    private function isArticleInBasket(Basket $basket, string $articleId): bool
    {
        $method = new \ReflectionMethod(DispatchController::class, 'isArticleInAmazonBasket');
        $method->setAccessible(true);

        return $method->invoke(oxNew(DispatchController::class), $basket, $articleId);
    }

    private function getBasketWith(array $articleIds): Basket
    {
        $items = [];
        foreach ($articleIds as $articleId) {
            $item = $this->createMock(BasketItem::class);
            $item->method('getProductId')->willReturn($articleId);
            $items[] = $item;
        }

        $basket = $this->createMock(Basket::class);
        $basket->method('getContents')->willReturn($items);

        return $basket;
    }
}
