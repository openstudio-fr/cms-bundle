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

namespace OpenStudio\CmsBundle\Page;

use OpenStudio\CmsBundle\Content\Document;

/**
 * What the model page of a type holds in one language, with the mark that says who wrote it.
 */
final readonly class ModelDraft
{
    /**
     * @param array<string, int|float|string|bool|null> $fields the values of the fields of the type, by code
     */
    public function __construct(
        public Document $document,
        public ?string $provenance,
        public array $fields = [],
    ) {
    }
}
