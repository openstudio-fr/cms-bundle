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
 * What the answers of a form are narrowed to. Every part is optional and they add up.
 *
 * - `statuses`: the statuses kept, as stored; null for every status, an empty list for none.
 * - `email`: a part of the address, matched anywhere in it, as the screen of the answers always did
 *   (the characters `%` and `_` keep their meaning of the engine).
 * - `from`, `to`: the first and the last day kept, both included, the time of day of the dates given ignored.
 * - `ids`: only these answers; an empty list keeps none.
 */
final readonly class SubmissionCriteria
{
    /**
     * @param list<string>|null $statuses
     * @param list<int>|null    $ids
     */
    public function __construct(
        public ?array $statuses = null,
        public string $email = '',
        public ?\DateTimeImmutable $from = null,
        public ?\DateTimeImmutable $to = null,
        public ?array $ids = null,
    ) {
    }

    /**
     * @param list<string>|null $statuses
     */
    public function withStatuses(?array $statuses): self
    {
        return new self($statuses, $this->email, $this->from, $this->to, $this->ids);
    }

    /**
     * @param list<int>|null $ids
     */
    public function withIds(?array $ids): self
    {
        return new self($this->statuses, $this->email, $this->from, $this->to, $ids);
    }
}
