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

namespace OpenStudio\CmsBundle\Script\Storage;

/**
 * A snippet as the storage keeps it. Its place is the string stored: the code
 * that reads it maps it to a `ScriptPlacement`, and an unknown one is its business.
 */
final readonly class StoredScript
{
    public function __construct(
        public int $id,
        public string $title,
        public string $placement,
        public ?string $consentCategory,
        public bool $active,
        public ?string $content,
        public ?string $note,
        public ?int $createdBy,
        public ?int $updatedBy,
        public ?\DateTimeImmutable $createdAt,
        public ?\DateTimeImmutable $updatedAt,
    ) {
    }
}
