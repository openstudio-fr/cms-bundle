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

namespace OpenStudio\CmsBundle\Catalogue;

use OpenStudio\CmsBundle\Page\Field\FieldDefinition;
use OpenStudio\CmsBundle\Page\Field\FieldDefinitions;

/**
 * What an item holds for the fields of its page template in one language: the values of its draft and the ones of its
 * last publication, each field by code. No field for an item that follows no template.
 */
final readonly class ItemFieldValues
{
    /**
     * @param array<string, int|float|string|bool|null> $draft
     * @param array<string, int|float|string|bool|null> $published what the last publication of a language wrote, whether this one is online or not
     */
    public function __construct(
        public FieldDefinitions $definitions,
        public array $draft = [],
        public array $published = [],
    ) {
    }

    public static function none(): self
    {
        return new self(FieldDefinitions::none());
    }

    /** Whether the draft holds one value at least. */
    public function isFilled(): bool
    {
        return [] !== array_filter($this->draft, static fn (mixed $value): bool => null !== $value);
    }

    /** Whether a publication would change the values that are online. */
    public function isModified(): bool
    {
        return $this->draft !== $this->published;
    }

    /**
     * @return list<FieldDefinition> the required fields the draft leaves empty
     */
    public function missing(): array
    {
        return $this->definitions->missingIn($this->draft);
    }
}
