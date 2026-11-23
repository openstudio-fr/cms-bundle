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

namespace OpenStudio\CmsBundle\Skill\Storage;

/**
 * A skill as the storage keeps it, the nullable columns included: `Skill` is what the generator reads.
 */
final readonly class StoredSkill
{
    public function __construct(
        public int $id,
        public string $code,
        public string $name,
        public ?string $description,
        public ?string $body,
        public ?string $shippedBody,
        public string $origin,
        public int $position,
        public bool $enabled,
        public bool $always,
        public ?int $updatedBy,
        public ?\DateTimeImmutable $createdAt,
        public ?\DateTimeImmutable $updatedAt,
    ) {
    }
}
