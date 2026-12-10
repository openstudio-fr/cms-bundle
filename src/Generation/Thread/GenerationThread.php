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

/**
 * The thread of a page in a language (ADR 23): its turns since the latest brief that wrote a draft, oldest first.
 * A brief that wrote nothing (refused, failed, still running) opens no thread: it is a turn of the thread it was
 * asked in. Translations and texts of a field are not turns.
 */
final readonly class GenerationThread
{
    /**
     * @param list<ThreadTurn> $turns         oldest first
     * @param bool             $startsEarlier true when older turns of the thread were not read (the bound of the read)
     */
    public function __construct(
        public array $turns,
        public bool $startsEarlier,
    ) {
    }

    public function isEmpty(): bool
    {
        return [] === $this->turns;
    }
}
