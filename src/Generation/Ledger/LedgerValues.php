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

namespace OpenStudio\CmsBundle\Generation\Ledger;

/**
 * What the ledger keeps of one call to the model, or of one change made by
 * hand: the columns of `cms_page_generation` but its id and its dates. The
 * JSON columns (brief, web pages, what was left out, tools) and the cost, a
 * DECIMAL(12,6), travel as the strings the table holds. The reply is what the
 * model told the editor for a turn of the thread of a page (ADR 23), null when
 * it said nothing; the changed sections, a JSON list of the ids of the sections
 * the turn changed, worked out by the server when it wrote the row.
 */
final readonly class LedgerValues
{
    public function __construct(
        public string $targetType,
        public int $targetId,
        public string $locale,
        public string $kind,
        public string $status,
        public ?string $prompt = null,
        public ?string $brief = null,
        public ?string $model = null,
        public ?string $requestId = null,
        public ?int $logId = null,
        public ?string $stopReason = null,
        public ?string $stopCategory = null,
        public int $inputTokens = 0,
        public int $outputTokens = 0,
        public int $cacheReadTokens = 0,
        public int $cacheWriteTokens = 0,
        public int $turns = 0,
        public ?string $costUsd = null,
        public int $durationMs = 0,
        public ?string $error = null,
        public ?string $document = null,
        public ?string $provenance = null,
        public ?string $webPages = null,
        public ?string $leftOut = null,
        public ?string $effort = null,
        public int $corrections = 0,
        public int $retries = 0,
        public ?string $tools = null,
        public ?int $createdBy = null,
        public ?string $reply = null,
        public ?string $changedSections = null,
    ) {
    }
}
