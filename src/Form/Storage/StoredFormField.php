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
 * A field of a form as the storage keeps it. The options and the choices are the strings the
 * table holds, never decoded here.
 */
final readonly class StoredFormField
{
    /**
     * @param array<string, FieldTexts> $texts by locale, one entry per row of translation
     */
    public function __construct(
        public int $id,
        public int $formId,
        public int $position,
        public string $type,
        public string $name,
        public bool $required,
        public ?string $options,
        public array $texts,
        public ?\DateTimeImmutable $createdAt,
        public ?\DateTimeImmutable $updatedAt,
    ) {
    }

    /** The texts in the language: every column null when none was written in it, no other language answers for it. */
    public function textIn(string $locale): FieldTexts
    {
        return $this->texts[$locale] ?? new FieldTexts();
    }
}
