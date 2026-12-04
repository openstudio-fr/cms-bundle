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
 * Whether the usage log of the host still keeps the prompt of a call: the ledger of the generator keeps the prompt
 * of its own row as long as the log keeps its own (PromptPurger), never a duration of its own.
 */
interface KeptPrompts
{
    /**
     * Of the lines of the usage log given, the ones that still keep their prompt; a line that is gone keeps none.
     *
     * @param list<int> $logIds
     *
     * @return list<int>
     */
    public function keptAmong(array $logIds): array;

    /**
     * How many days the host keeps a prompt: the life of the prompt of a row of the ledger that names no line of
     * the log (a call refused before it reached the host).
     */
    public function retentionDays(): int;

    /**
     * What the host calls the usage log that holds the prompts, in English, as a noun phrase: the line the maintenance
     * prints for the prompts of the ledger reads "CMS generator prompts (as <this>)".
     */
    public function logName(): string;
}
