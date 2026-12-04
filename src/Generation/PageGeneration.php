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

namespace OpenStudio\CmsBundle\Generation;

/**
 * The generator of the documents of a page, as GenerationRunner calls it: a brief, a translation, a revision or a
 * section in, a document the validator accepted out, each call written to the ledger. The Thelia adapter gives
 * `PageGenerator`; a Symfony host has none before the generator of pages comes to the core (lot 7B2).
 */
interface PageGeneration
{
    /**
     * @throws GenerationException when no document could be written, after it was logged
     */
    public function generate(GenerationRequest $request, ?GenerationObserverInterface $observer = null): GenerationResult;
}
