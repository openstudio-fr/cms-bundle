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
 * An answer as the table holds it. The status is the string stored, whatever it is: reading it
 * as a status of the product is the business of the code that shows it.
 */
final readonly class StoredSubmission
{
    public function __construct(
        public int $id,
        public int $formId,
        public string $locale,
        public ?string $email,
        public ?string $data,
        public ?string $ipHash,
        public string $status,
        public ?\DateTimeImmutable $createdAt,
        public ?\DateTimeImmutable $updatedAt,
    ) {
    }
}
