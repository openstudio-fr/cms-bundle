<?php

declare(strict_types=1);

/*
 * This file is part of the Thelia package.
 * http://www.thelia.net
 *
 * (c) OpenStudio <info@thelia.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Tests\Support;

/**
 * A page read by XPath: the demonstration host has no CSS selector component.
 */
final class Html
{
    private \DOMXPath $xpath;

    public function __construct(string $html)
    {
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?>'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $this->xpath = new \DOMXPath($document);
    }

    /** The XPath of the elements that carry a class: `Html::with('cms-page__title')`, `Html::with('x', 'li')`. */
    public static function with(string $class, string $tag = '*'): string
    {
        return '//'.$tag.'[contains(concat(" ", normalize-space(@class), " "), " '.$class.' ")]';
    }

    /**
     * @return list<\DOMElement>
     */
    public function all(string $path): array
    {
        $found = [];

        foreach ($this->xpath->query($path) ?: [] as $node) {
            if ($node instanceof \DOMElement) {
                $found[] = $node;
            }
        }

        return $found;
    }

    public function count(string $path): int
    {
        return \count($this->all($path));
    }

    public function text(string $path): string
    {
        return trim(preg_replace('/\s+/u', ' ', $this->all($path)[0]->textContent ?? '') ?? '');
    }

    /**
     * @return list<string>
     */
    public function texts(string $path): array
    {
        return array_map(static fn (\DOMElement $node): string => trim(preg_replace('/\s+/u', ' ', $node->textContent) ?? ''), $this->all($path));
    }

    public function attribute(string $path, string $name): ?string
    {
        $node = $this->all($path)[0] ?? null;

        return $node?->hasAttribute($name) ? $node->getAttribute($name) : null;
    }
}
