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

namespace OpenStudio\CmsBundle\Tests\Support;

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Generation\GenerationObserverInterface;
use OpenStudio\CmsBundle\Generation\GenerationRequest;
use OpenStudio\CmsBundle\Generation\GenerationResult;
use OpenStudio\CmsBundle\Generation\PageGeneration;
use OpenStudio\CmsBundle\Generation\Usage;

/**
 * A generator of pages that answers what it is told: a document written under a line of the ledger, or a failure. It
 * tells its observer of one turn that searched the pages, as a generator does.
 */
final class ScriptedPageGeneration implements PageGeneration
{
    public ?GenerationObserverInterface $observer = null;

    public function __construct(
        private readonly ?int $logId = null,
        private readonly ?\Throwable $failure = null,
    ) {
    }

    public function generate(GenerationRequest $request, ?GenerationObserverInterface $observer = null): GenerationResult
    {
        $this->observer = $observer;
        $observer?->onTurn(1, ['search_pages']);

        if (null !== $this->failure) {
            throw $this->failure;
        }

        return new GenerationResult(Document::richText('<p>Written.</p>'), 'a-model', null, new Usage(10, 5), 0.0, 12, 1, $this->logId);
    }
}
