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

namespace OpenStudio\CmsBundle\Script\Storage;

/**
 * What is written of a snippet, stored as given: the storage checks nothing.
 */
final readonly class ScriptValues
{
    public function __construct(
        public string $title,
        public string $placement,
        public ?string $consentCategory,
        public bool $active,
        public ?string $content,
        public ?string $note,
    ) {
    }
}
