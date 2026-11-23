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

namespace OpenStudio\CmsBundle\Content\Site\Storage;

/**
 * A component of the site as the storage keeps it. The JSON columns and the texts are the strings
 * the table holds, never decoded here.
 */
final readonly class StoredComponent
{
    public function __construct(
        public int $id,
        public string $code,
        public string $label,
        public string $description,
        public ?string $props,
        public ?string $sample,
        public ?string $template,
        public ?string $css,
        public ?string $provenance,
        public string $status,
        public ?int $generationId,
        public ?int $createdBy,
        public ?int $updatedBy,
        public ?\DateTimeImmutable $createdAt,
        public ?\DateTimeImmutable $updatedAt,
    ) {
    }
}
