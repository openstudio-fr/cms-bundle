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

namespace OpenStudio\CmsBundle\Generation\Admin;

use OpenStudio\CmsBundle\Page\Field\FieldDefinitions;

/**
 * The fields of the template of a content, with the values it holds in the language being edited.
 */
final readonly class ContentFields
{
    /**
     * @param array<string, int|float|string|bool|null> $values by field code
     */
    public function __construct(
        public FieldDefinitions $definitions,
        public array $values,
        // False for a page, whose values are online as soon as they are saved.
        public bool $waitForPublication = false,
    ) {
    }

    /** Whether publishing has values to put online, sections or not. */
    public function areToPublish(): bool
    {
        return $this->waitForPublication && [] !== array_filter($this->values, static fn (mixed $value): bool => null !== $value);
    }

    /** The first field a publication would be refused for, null when there is none. */
    public function firstMissing(): ?string
    {
        return ($this->definitions->missingIn($this->values)[0] ?? null)?->code;
    }
}
