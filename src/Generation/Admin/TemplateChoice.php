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

namespace OpenStudio\CmsBundle\Generation\Admin;

/**
 * The page templates the content on the screen may follow, for a content that picks its own there: a catalogue item. A
 * page picks its own in its settings.
 */
final readonly class TemplateChoice
{
    /**
     * @param array<string, string> $offered    the title of each template that can be picked, by code
     * @param string|null           $followed   the code of the one the content follows
     * @param bool                  $hasModel   whether that one has a model page
     * @param bool                  $modelReady whether the model holds sections in the language being edited
     */
    public function __construct(
        public array $offered,
        public ?string $followed = null,
        public bool $hasModel = false,
        public bool $modelReady = false,
    ) {
    }
}
