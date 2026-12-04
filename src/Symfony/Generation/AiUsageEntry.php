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

namespace OpenStudio\CmsBundle\Symfony\Generation;

/**
 * One call to the model, as the usage log of the bundle keeps it.
 */
final readonly class AiUsageEntry
{
    public const string DONE = 'done';

    public const string FAILED = 'failed';

    /**
     * @param string      $status the call ended well (`done`) or not (`failed`)
     * @param string|null $prompt what was sent, as JSON; null once it has been purged or when nothing was sent
     * @param string|null $actor  the system actor the call was made for, when the request named one
     */
    public function __construct(
        public string $usage,
        public ?string $model,
        public ?string $correlationId,
        public int $inputTokens,
        public int $outputTokens,
        public int $cacheReadTokens,
        public int $cacheWriteTokens,
        public ?string $finish,
        public string $status,
        public ?string $prompt,
        public ?string $actor = null,
    ) {
    }
}
