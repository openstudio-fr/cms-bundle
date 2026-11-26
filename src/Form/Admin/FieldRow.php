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

namespace OpenStudio\CmsBundle\Form\Admin;

use OpenStudio\CmsBundle\Form\FieldType;
use OpenStudio\CmsBundle\Form\Storage\StoredFormField;

/**
 * A line of the field list of a form.
 */
final readonly class FieldRow
{
    public function __construct(
        public StoredFormField $field,
        public ?string $label,
        public FieldType $type,
        public bool $canMoveUp,
        public bool $canMoveDown,
        public bool $isTranslated = true,
    ) {
    }
}
