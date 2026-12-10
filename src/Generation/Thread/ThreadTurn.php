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

namespace OpenStudio\CmsBundle\Generation\Thread;

use OpenStudio\CmsBundle\Generation\GenerationHistory;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerEntry;

/**
 * One turn of the thread of a page (ADR 23): a request to the model and what came of it, or a change made by hand,
 * read from its row of the ledger. The row stays in reach for what the screen shows besides (status, author, date,
 * cost, error).
 */
final readonly class ThreadTurn
{
    /**
     * @param string|null  $request         what the editor asked, as typed; null for a change by hand
     * @param string|null  $askedSection    the section a section request was about, when the row names it
     * @param list<string> $changedSections the ids of the sections the turn changed, worked out by the server
     * @param list<string> $leftOut         what the model said it left out of the request
     */
    public function __construct(
        public LedgerEntry $entry,
        public ?string $request,
        public ?string $askedSection,
        public array $changedSections,
        public array $leftOut,
    ) {
    }

    public function isByHand(): bool
    {
        return GenerationHistory::KIND_MANUAL === $this->entry->values->kind;
    }

    /** What the model told the editor; null when it said nothing or the call wrote nothing. */
    public function reply(): ?string
    {
        return $this->entry->values->reply;
    }

    /** What a change by hand did, as it was noted; null once the prompts of the ledger are purged. */
    public function note(): ?string
    {
        return $this->isByHand() ? $this->entry->values->prompt : null;
    }
}
