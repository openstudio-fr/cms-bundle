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

namespace OpenStudio\CmsBundle\Generation\Ai\Gateway;

/**
 * The mark of a call that wrote generated content, in the stored shape the module keeps next to the content
 * (`ai_generated`, `usage`, `model`, `generated_at`, `log_id`). The core does not interpret it: reading a stored mark
 * back for an import is `ProvenanceNormalizer`.
 */
final readonly class Provenance
{
    /**
     * @param array<string, mixed> $stored
     */
    private function __construct(private array $stored)
    {
    }

    /**
     * @param array<string, mixed> $stored
     */
    public static function fromStored(array $stored): self
    {
        return new self($stored);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->stored;
    }
}
