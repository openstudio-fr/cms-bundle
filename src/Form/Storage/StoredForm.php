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

namespace OpenStudio\CmsBundle\Form\Storage;

/**
 * A form as the storage keeps it. A form in the bin keeps its code: it has a date of deletion.
 * `created_by` and `updated_by` are not read: no code writes them.
 */
final readonly class StoredForm
{
    /**
     * @param array<string, FormTexts> $texts by locale, one entry per row of translation
     */
    public function __construct(
        public int $id,
        public string $code,
        public bool $active,
        public ?string $recipients,
        public bool $storeSubmissions,
        public int $retentionDays,
        public bool $sendReceipt,
        public ?int $privacyPolicyPageId,
        public bool $leadEvent,
        public ?\DateTimeImmutable $deletedAt,
        public array $texts,
        public ?\DateTimeImmutable $createdAt,
        public ?\DateTimeImmutable $updatedAt,
    ) {
    }

    public function isBinned(): bool
    {
        return null !== $this->deletedAt;
    }

    /** The texts in the language: every column null when none was written in it, no other language answers for it. */
    public function textIn(string $locale): FormTexts
    {
        return $this->texts[$locale] ?? new FormTexts();
    }
}
