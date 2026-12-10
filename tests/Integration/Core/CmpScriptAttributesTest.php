<?php

/**
 * Copyright © OXID eSales AG. All rights reserved.
 * See LICENSE file for license details.
 */

declare(strict_types=1);

namespace OxidSolutionCatalysts\AmazonPay\Tests\Integration\Core;

use OxidSolutionCatalysts\AmazonPay\Core\CmpScriptAttributes;
use PHPUnit\Framework\TestCase;

class CmpScriptAttributesTest extends TestCase
{
    /**
     * @dataProvider cmpProvider
     */
    public function testCommonCmpAttributesAreKept(string $input, string $expected): void
    {
        $attributes = new CmpScriptAttributes($input);

        $this->assertSame($expected, $attributes->toHtml());
        $this->assertSame([], $attributes->getDroppedAttributes());
        $this->assertTrue($attributes->blocksExecution());
    }

    public function cmpProvider(): array
    {
        return [
            'Usercentrics' => [
                'type="text/plain" data-usercentrics="Amazon Pay"',
                'type="text/plain" data-usercentrics="Amazon Pay"',
            ],
            'Cookiebot' => [
                "type='text/plain' data-cookieconsent='marketing'",
                'type="text/plain" data-cookieconsent="marketing"',
            ],
            'OneTrust' => [
                'type="text/plain" class="optanon-category-C0004"',
                'type="text/plain" class="optanon-category-C0004"',
            ],
            'consentmanager' => [
                'type="text/plain" class="cmplazyload" data-cmp-vendor="s123"',
                'type="text/plain" class="cmplazyload" data-cmp-vendor="s123"',
            ],
            'Klaro' => [
                'type="text/plain" data-type="application/javascript" data-name="amazonpay"',
                'type="text/plain" data-type="application/javascript" data-name="amazonpay"',
            ],
            'Didomi' => [
                'type="didomi/javascript" data-vendor="c:amazon-pay"',
                'type="didomi/javascript" data-vendor="c:amazon-pay"',
            ],
            'iubenda' => [
                'type="text/plain" class="_iub_cs_activate" data-iub-purposes="5"',
                'type="text/plain" class="_iub_cs_activate" data-iub-purposes="5"',
            ],
            'unquoted, extra blanks, upper case' => [
                '  TYPE = text/plain   data-usercentrics="Amazon Pay" ',
                'type="text/plain" data-usercentrics="Amazon Pay"',
            ],
            'typographic quotes' => [
                "type=\u{201E}text/plain\u{201C} data-usercentrics=\u{201C}Amazon Pay\u{201D}",
                'type="text/plain" data-usercentrics="Amazon Pay"',
            ],
            'pasted tag' => [
                '<script type="text/plain" data-usercentrics="Amazon Pay"></script>',
                'type="text/plain" data-usercentrics="Amazon Pay"',
            ],
            'attribute without value' => [
                'type="text/plain" data-cmp-ab',
                'type="text/plain" data-cmp-ab',
            ],
        ];
    }

    public function testEmptyInput(): void
    {
        $attributes = new CmpScriptAttributes('   ');

        $this->assertTrue($attributes->isEmpty());
        $this->assertSame('', $attributes->toHtml());
        $this->assertFalse($attributes->blocksExecution());
    }

    public function testSrcAndEventHandlersAreDropped(): void
    {
        $attributes = new CmpScriptAttributes(
            'type="text/plain" src="https://evil.example/x.js" onload="alert(1)" ONERROR=alert(2) data-x="1"'
        );

        $this->assertSame('type="text/plain" data-x="1"', $attributes->toHtml());
        $this->assertSame(
            ['src="https://evil.example/x.js"', 'onload="alert(1)"', 'ONERROR=alert(2)'],
            $attributes->getDroppedAttributes()
        );
    }

    public function testValuesAreEscaped(): void
    {
        $attributes = new CmpScriptAttributes("type=\"text/plain\" data-name='a\"><script>alert(1)</script>'");

        $this->assertSame(
            'type="text/plain" data-name="a&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;"',
            $attributes->toHtml()
        );
    }

    public function testDuplicateAndInvalidNamesAreDropped(): void
    {
        $attributes = new CmpScriptAttributes('type="text/plain" type="text/javascript" 1abc="x"');

        $this->assertSame('type="text/plain"', $attributes->toHtml());
        $this->assertSame(['type="text/javascript"', '1abc="x"'], $attributes->getDroppedAttributes());
    }

    public function testUnreadableRestIsDropped(): void
    {
        $attributes = new CmpScriptAttributes('type="text/plain" data-usercentrics="Amazon Pay');

        $this->assertSame('type="text/plain"', $attributes->toHtml());
        $this->assertSame(['data-usercentrics="Amazon Pay'], $attributes->getDroppedAttributes());
    }

    /**
     * @dataProvider executableProvider
     */
    public function testExecutableTypesDoNotBlock(string $input): void
    {
        $this->assertFalse((new CmpScriptAttributes($input))->blocksExecution());
    }

    public function executableProvider(): array
    {
        return [
            'no type' => ['data-usercentrics="Amazon Pay"'],
            'empty type' => ['type="" data-usercentrics="Amazon Pay"'],
            'type without value' => ['type data-usercentrics="Amazon Pay"'],
            'text/javascript' => ['type="text/javascript" data-usercentrics="Amazon Pay"'],
            'with parameter' => ['type="text/javascript; charset=utf-8"'],
            'module' => ['type="module"'],
            'application/javascript' => ['type="Application/JavaScript"'],
            'javascript1.5' => ['type="text/javascript1.5"'],
        ];
    }
}
