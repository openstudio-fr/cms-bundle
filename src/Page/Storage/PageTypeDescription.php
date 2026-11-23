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

namespace OpenStudio\CmsBundle\Page\Storage;

/**
 * What describing a page type writes besides the texts of one language: the brief of its pages, the instructions they
 * are written by and its fields. A null brief, tone, audience or instruction is stored as null; null fields keep the
 * ones the type has.
 */
final readonly class PageTypeDescription
{
    public function __construct(
        public ?string $brief,
        public ?string $briefTone,
        public ?string $briefAudience,
        public ?string $instructions,
        public ?string $fields = null,
    ) {
    }
}
