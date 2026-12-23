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

namespace OpenStudio\CmsBundle\Page\Storage;

/**
 * A page type as the storage keeps it: its row, and its title and description in each language they were written in.
 * Texts are the strings stored, never trimmed nor decoded.
 */
final readonly class StoredPageType
{
    /**
     * @param array<string, ?string> $titles       by locale, one entry per row of text
     * @param array<string, ?string> $descriptions by locale, one entry per row of text
     */
    public function __construct(
        public int $id,
        public string $code,
        public ?string $brief,
        public ?string $briefTone,
        public ?string $briefAudience,
        public ?string $instructions,
        public ?string $fields,
        public array $titles,
        public array $descriptions,
        public ?\DateTimeImmutable $createdAt,
        public ?\DateTimeImmutable $updatedAt,
        /** The JSON list of what the template applies to, null for pages only (PageTypeTargets). */
        public ?string $appliesTo = null,
    ) {
    }

    /** The title in the language, null when none was written in it: no other language answers for it. */
    public function titleIn(string $locale): ?string
    {
        return $this->titles[$locale] ?? null;
    }

    public function descriptionIn(string $locale): ?string
    {
        return $this->descriptions[$locale] ?? null;
    }
}
