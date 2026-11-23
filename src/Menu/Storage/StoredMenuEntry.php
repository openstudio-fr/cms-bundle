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
 * An entry of a menu as the storage keeps it: its row, and its label in each
 * language it was written in. The target is stored as it was given: a type
 * (a string the core does not check) and an id or an address.
 */
final readonly class StoredMenuEntry
{
    /**
     * @param array<string, ?string> $labels by locale, one entry per row of text
     */
    public function __construct(
        public int $id,
        public int $menuId,
        public int $parent,
        public int $position,
        public string $targetType,
        public ?int $targetId,
        public ?string $url,
        public bool $openNewTab,
        public bool $visible,
        public array $labels,
        public ?\DateTimeImmutable $createdAt,
        public ?\DateTimeImmutable $updatedAt,
    ) {
    }

    /** The label in the language, null when none was written in it: no other language answers for it. */
    public function labelIn(string $locale): ?string
    {
        return $this->labels[$locale] ?? null;
    }
}
