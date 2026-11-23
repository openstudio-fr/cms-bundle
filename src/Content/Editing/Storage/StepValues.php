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

namespace OpenStudio\CmsBundle\Content\Editing\Storage;

/**
 * What a step of Undo is written with: the draft before and after a change and the mark of provenance each had.
 * The documents and the marks are the strings given, never decoded; the section is stored as given.
 */
final readonly class StepValues
{
    public function __construct(
        public string $action,
        public ?string $section,
        public ?string $documentBefore,
        public ?string $provenanceBefore,
        public ?string $documentAfter,
        public ?string $provenanceAfter,
        public ?int $createdBy,
    ) {
    }
}
