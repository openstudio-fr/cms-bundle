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

namespace OpenStudio\CmsBundle\Content\Editing\Storage;

/**
 * A step of Undo as the table holds it.
 */
final readonly class StoredStep
{
    public function __construct(
        public int $id,
        public string $action,
        public ?string $section,
        public ?string $documentBefore,
        public ?string $provenanceBefore,
        public ?string $documentAfter,
        public ?string $provenanceAfter,
        public bool $undone,
        public ?int $createdBy,
        public ?\DateTimeImmutable $createdAt,
        public ?\DateTimeImmutable $updatedAt,
    ) {
    }
}
