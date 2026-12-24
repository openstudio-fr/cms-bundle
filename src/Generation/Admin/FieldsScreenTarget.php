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

use OpenStudio\CmsBundle\Page\Field\InvalidFieldsException;

/**
 * A content whose screen saves the fields of its template, which `ContentSubject::$fields` draws.
 */
interface FieldsScreenTarget extends ContentScreenTarget
{
    /**
     * Sets these values in the language being edited, the others kept. Online at once or with the next publication:
     * `ContentFields::$waitForPublication` says it to the editor.
     *
     * @param array<string, mixed> $values by field code
     *
     * @throws InvalidFieldsException when a value is not one its field takes
     */
    public function saveFields(array $values): void;
}
