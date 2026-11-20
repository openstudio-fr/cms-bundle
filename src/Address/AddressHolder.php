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

namespace OpenStudio\CmsBundle\Address;

/**
 * Who answers on an address, as PageAddresses::holder() reads it.
 */
final readonly class AddressHolder
{
    /**
     * @param int|null    $pageId      the page the address is or was the address of; null for another object, or a former address of one
     * @param string|null $locale      the locale of that page
     * @param string      $description what another object is, for a message (`product #12`)
     */
    private function __construct(
        public Holding $holding,
        public ?int $pageId = null,
        public ?string $locale = null,
        public string $description = '',
    ) {
    }

    public static function nobody(): self
    {
        return new self(Holding::Nobody);
    }

    public static function page(int $pageId, string $locale): self
    {
        return new self(Holding::Page, $pageId, $locale);
    }

    /**
     * @param int|null $pageId the page it was an address of, null for another object
     */
    public static function former(?int $pageId = null, ?string $locale = null): self
    {
        return new self(Holding::Former, $pageId, $locale);
    }

    public static function otherObject(string $description): self
    {
        return new self(Holding::OtherObject, description: $description);
    }

    /** Whether this is, or was, the address of this page in this locale. */
    public function isOf(int $pageId, string $locale): bool
    {
        return $this->pageId === $pageId && $this->locale === $locale;
    }

    /**
     * Whether a page may be given this address as a fixed one: nobody holds
     * it, it is a former address, or it is already the page's own.
     */
    public function lets(int $pageId, string $locale): bool
    {
        return match ($this->holding) {
            Holding::Nobody, Holding::Former => true,
            Holding::Page => $this->isOf($pageId, $locale),
            Holding::OtherObject => false,
        };
    }

    /**
     * Whether a built address may be given to this page, without the suffix
     * that keeps it unique: nobody holds it, or it is, or was, the page's own
     * in this locale. A former address of another object stays its 301.
     */
    public function leavesFree(int $pageId, string $locale): bool
    {
        return Holding::Nobody === $this->holding || $this->isOf($pageId, $locale);
    }

    /** What holds it, for a message: `page #3 (fr_FR)`, `product #12`. */
    public function describe(): string
    {
        return match ($this->holding) {
            Holding::Nobody => 'nobody',
            Holding::Page, Holding::Former => null === $this->pageId ? 'a former address' : \sprintf('page #%d (%s)', $this->pageId, (string) $this->locale),
            Holding::OtherObject => $this->description,
        };
    }
}
