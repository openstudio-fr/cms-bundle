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

use OpenStudio\CmsBundle\Form\Storage\StoredForm;

/**
 * A line of the form list: the form, and the two numbers that say whether the
 * form is finished and whether anyone is using it.
 */
final readonly class FormRow
{
    public function __construct(
        public StoredForm $form,
        public string $locale,
        public int $fieldCount,
        public int $submissionCount,
    ) {
    }

    /** The title in the language of the list, null when none was written in it. */
    public function title(): ?string
    {
        return $this->form->textIn($this->locale)->title;
    }
}
