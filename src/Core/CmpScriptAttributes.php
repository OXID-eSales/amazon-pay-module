<?php

/**
 * Copyright © OXID eSales AG. All rights reserved.
 * See LICENSE file for license details.
 */

namespace OxidSolutionCatalysts\AmazonPay\Core;

/**
 * Script attributes a consent management platform (CMP) needs to block the Amazon Pay loader script until the
 * customer consents, e.g. type="text/plain" data-usercentrics="Amazon Pay" (module setting
 * amazonPayCmpScriptAttributes).
 *
 * The attributes are printed on every shop page, so the input is split into single attributes and printed escaped
 * again. src and event handler attributes (on...) are dropped: the loader script must not load anything else than the
 * module asks for. No dependency on the shop, so it can be tested in isolation. PHP 7.1 compatible.
 */
class CmpScriptAttributes
{
    /**
     * Script types a browser executes. With one of them (or without type) the loader runs without consent.
     */
    const EXECUTABLE_TYPES = [
        '',
        'module',
        'text/javascript',
        'application/javascript',
        'text/ecmascript',
        'application/ecmascript',
        'application/x-javascript',
        'application/x-ecmascript',
        'text/x-javascript',
        'text/x-ecmascript',
        'text/jscript',
        'text/livescript',
    ];

    /**
     * @var array<string, string|null> attribute name => value, null for an attribute without value
     */
    private $attributes = [];

    /**
     * @var string[] attributes (or unreadable parts of the input) that were dropped
     */
    private $dropped = [];

    public function __construct(string $input)
    {
        $this->parse($input);
    }

    /**
     * @return array<string, string|null>
     */
    public function getAttributes(): array
    {
        return $this->attributes;
    }

    /**
     * @return string[]
     */
    public function getDroppedAttributes(): array
    {
        return $this->dropped;
    }

    public function isEmpty(): bool
    {
        return $this->attributes === [];
    }

    /**
     * Attributes ready to be printed into a script tag, escaped, e.g. type="text/plain" data-usercentrics="Amazon Pay"
     *
     * @return string
     */
    public function toHtml(): string
    {
        $parts = [];
        foreach ($this->attributes as $name => $value) {
            $parts[] = $value === null
                ? $name
                : $name . '="' . htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
        }

        return implode(' ', $parts);
    }

    /**
     * Whether the attributes keep the browser from running the script by itself, i.e. a type is set that is not
     * JavaScript. Only then the CMP decides when the script runs.
     *
     * @return bool
     */
    public function blocksExecution(): bool
    {
        if (!array_key_exists('type', $this->attributes) || $this->attributes['type'] === null) {
            return false;
        }

        $type = strtolower(trim(explode(';', $this->attributes['type'])[0]));
        if (preg_match('/^(text|application)\/(x-)?javascript1\.[0-9]$/', $type)) {
            return false;
        }

        return !in_array($type, self::EXECUTABLE_TYPES, true);
    }

    private function parse(string $input)
    {
        // quotes as copied from word processors or web pages
        $input = str_replace(["\u{201C}", "\u{201D}", "\u{201E}", "\u{2033}"], '"', $input);
        $input = str_replace(["\u{2018}", "\u{2019}", "\u{201A}", "\u{2032}"], "'", $input);
        // a pasted tag instead of its attributes
        $input = (string)preg_replace('/^\s*<script\b|>\s*(<\/script>)?\s*$/i', '', $input);

        $pattern = '/\G\s*([^\s"\'<>\/=]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'=<>`]+)))?/';
        $offset = 0;
        $length = strlen($input);
        while ($offset < $length) {
            if (trim(substr($input, $offset)) === '') {
                break;
            }
            if (
                !preg_match($pattern, $input, $match, 0, $offset)
                || preg_match('/^\s*=/', substr($input, $offset + strlen($match[0])))
            ) {
                // unreadable rest, e.g. an unclosed quote
                $this->dropped[] = trim(substr($input, $offset));
                break;
            }
            $offset += strlen($match[0]);

            $name = strtolower($match[1]);
            $value = null;
            foreach ([2, 3, 4] as $group) {
                if (isset($match[$group]) && $match[$group] !== '') {
                    $value = $match[$group];
                    break;
                }
            }
            if ($value === null && preg_match('/=\s*(""|\'\')$/', $match[0])) {
                $value = '';
            }

            if (!$this->isAllowedName($name) || array_key_exists($name, $this->attributes)) {
                $this->dropped[] = trim($match[0]);
                continue;
            }
            $this->attributes[$name] = $value;
        }
    }

    private function isAllowedName(string $name): bool
    {
        if (!preg_match('/^[a-z_:][a-z0-9_:.\-]*$/', $name)) {
            return false;
        }

        return $name !== 'src' && strpos($name, 'on') !== 0;
    }
}
