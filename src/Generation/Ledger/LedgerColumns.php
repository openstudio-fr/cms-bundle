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
 * The columns of `cms_page_generation` for each value of the ledger, written
 * once for both adapters: the Propel models take them by field name, DBAL
 * writes them as they are.
 */
final class LedgerColumns
{
    /**
     * The columns a write sets, its id and its dates left out.
     *
     * @return array<string, int|string|null> value by column
     */
    public static function of(LedgerValues $values): array
    {
        return [
            'target_type' => $values->targetType,
            'target_id' => $values->targetId,
            'locale' => $values->locale,
            'kind' => $values->kind,
            'status' => $values->status,
            'prompt' => $values->prompt,
            'brief' => $values->brief,
            'model' => $values->model,
            'request_id' => $values->requestId,
            'log_id' => $values->logId,
            'stop_reason' => $values->stopReason,
            'stop_category' => $values->stopCategory,
            'input_tokens' => $values->inputTokens,
            'output_tokens' => $values->outputTokens,
            'cache_read_tokens' => $values->cacheReadTokens,
            'cache_write_tokens' => $values->cacheWriteTokens,
            'turns' => $values->turns,
            'cost_usd' => $values->costUsd,
            'duration_ms' => $values->durationMs,
            'error' => $values->error,
            'document' => $values->document,
            'provenance' => $values->provenance,
            'web_pages' => $values->webPages,
            'left_out' => $values->leftOut,
            'effort' => $values->effort,
            'corrections' => $values->corrections,
            'retries' => $values->retries,
            'tools' => $values->tools,
            'created_by' => $values->createdBy,
            'reply' => $values->reply,
            'changed_sections' => $values->changedSections,
        ];
    }

    /**
     * @param array<string, mixed> $row value by column, as a table gives them
     */
    public static function values(array $row): LedgerValues
    {
        return new LedgerValues(
            targetType: (string) $row['target_type'],
            targetId: (int) $row['target_id'],
            locale: (string) $row['locale'],
            kind: (string) $row['kind'],
            status: (string) $row['status'],
            prompt: null === $row['prompt'] ? null : (string) $row['prompt'],
            brief: null === $row['brief'] ? null : (string) $row['brief'],
            model: null === $row['model'] ? null : (string) $row['model'],
            requestId: null === $row['request_id'] ? null : (string) $row['request_id'],
            logId: null === $row['log_id'] ? null : (int) $row['log_id'],
            stopReason: null === $row['stop_reason'] ? null : (string) $row['stop_reason'],
            stopCategory: null === $row['stop_category'] ? null : (string) $row['stop_category'],
            inputTokens: (int) $row['input_tokens'],
            outputTokens: (int) $row['output_tokens'],
            cacheReadTokens: (int) $row['cache_read_tokens'],
            cacheWriteTokens: (int) $row['cache_write_tokens'],
            turns: (int) $row['turns'],
            costUsd: null === $row['cost_usd'] ? null : (string) $row['cost_usd'],
            durationMs: (int) $row['duration_ms'],
            error: null === $row['error'] ? null : (string) $row['error'],
            document: null === $row['document'] ? null : (string) $row['document'],
            provenance: null === $row['provenance'] ? null : (string) $row['provenance'],
            webPages: null === $row['web_pages'] ? null : (string) $row['web_pages'],
            leftOut: null === $row['left_out'] ? null : (string) $row['left_out'],
            effort: null === $row['effort'] ? null : (string) $row['effort'],
            corrections: (int) $row['corrections'],
            retries: (int) $row['retries'],
            tools: null === $row['tools'] ? null : (string) $row['tools'],
            createdBy: null === $row['created_by'] ? null : (int) $row['created_by'],
            reply: null === $row['reply'] ? null : (string) $row['reply'],
            changedSections: null === $row['changed_sections'] ? null : (string) $row['changed_sections'],
        );
    }
}
