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

namespace OpenStudio\CmsBundle\Form\Storage;

/**
 * What a field holds apart from its texts, written as given: the type is the string stored, the
 * options the JSON string the table keeps, never decoded here.
 */
final readonly class FieldValues
{
    public function __construct(
        public string $type,
        public string $name,
        public bool $required = false,
        public ?string $options = null,
    ) {
    }
}
