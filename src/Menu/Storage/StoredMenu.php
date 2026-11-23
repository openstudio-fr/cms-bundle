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

namespace OpenStudio\CmsBundle\Menu\Storage;

/**
 * A menu as the storage keeps it: its row, and its title in each language it
 * was written in. `menuLocale` is the language that reads it alone, or
 * SHARED ('') for the menu every language reads unless it has its own.
 */
final readonly class StoredMenu
{
    /** `menu_locale` of the menu every language reads unless it has its own. */
    public const string SHARED = '';

    /**
     * @param array<string, ?string> $titles by locale, one entry per row of text
     */
    public function __construct(
        public int $id,
        public string $code,
        public string $menuLocale,
        public bool $visible,
        public array $titles,
        public ?\DateTimeImmutable $createdAt,
        public ?\DateTimeImmutable $updatedAt,
    ) {
    }

    public function isShared(): bool
    {
        return self::SHARED === $this->menuLocale;
    }

    /** The title in the language, null when none was written in it: no other language answers for it. */
    public function titleIn(string $locale): ?string
    {
        return $this->titles[$locale] ?? null;
    }
}
