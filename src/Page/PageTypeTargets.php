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

namespace OpenStudio\CmsBundle\Page;

use OpenStudio\CmsBundle\Catalogue\CatalogueItemType;

/**
 * What a page template applies to: pages, and the types of catalogue items it was opened to. A template nobody opened
 * applies to pages only, which is how every template stored before the choice existed reads (`applies_to` null).
 */
final readonly class PageTypeTargets
{
    public const string PAGE = 'page';

    /**
     * @param list<string> $kinds PAGE and values of CatalogueItemType, in the order of known(), never empty
     */
    private function __construct(
        private array $kinds,
    ) {
    }

    public static function pagesOnly(): self
    {
        return new self([self::PAGE]);
    }

    /**
     * The kinds nobody knows are left out; with none left, the template applies to pages only: one that applies to
     * nothing could never be used.
     *
     * @param array<mixed> $kinds
     */
    public static function fromArray(array $kinds): self
    {
        $known = array_values(array_filter(self::known(), static fn (string $kind): bool => \in_array($kind, $kinds, true)));

        return [] === $known ? self::pagesOnly() : new self($known);
    }

    public static function fromJson(?string $json): self
    {
        $kinds = null === $json ? null : json_decode($json, true);

        return self::fromArray(\is_array($kinds) ? $kinds : []);
    }

    public function toPages(): bool
    {
        return \in_array(self::PAGE, $this->kinds, true);
    }

    public function toItems(CatalogueItemType $type): bool
    {
        return \in_array($type->value, $this->kinds, true);
    }

    public function isPagesOnly(): bool
    {
        return [self::PAGE] === $this->kinds;
    }

    /**
     * @return list<string>
     */
    public function toArray(): array
    {
        return $this->kinds;
    }

    /** What the storage keeps: null for pages only, so a template nobody opened stays as it was. */
    public function toJson(): ?string
    {
        return $this->isPagesOnly() ? null : json_encode($this->kinds, \JSON_THROW_ON_ERROR);
    }

    /**
     * @return list<string>
     */
    private static function known(): array
    {
        return [self::PAGE, ...array_map(static fn (CatalogueItemType $type): string => $type->value, CatalogueItemType::cases())];
    }
}
