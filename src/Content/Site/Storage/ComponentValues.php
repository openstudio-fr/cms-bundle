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

namespace OpenStudio\CmsBundle\Content\Site\Storage;

/**
 * What is written of a component, stored as given: the storage checks nothing, neither the JSON, the
 * status, nor that the call of `generationId` is in the ledger (the database sets it null when the
 * row of the ledger goes).
 */
final readonly class ComponentValues
{
    public function __construct(
        public string $code,
        public string $label,
        public string $description,
        public ?string $props,
        public ?string $sample,
        public ?string $template,
        public ?string $css,
        public ?string $provenance,
        public string $status,
        public ?int $generationId,
    ) {
    }
}
