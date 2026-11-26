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

namespace OpenStudio\CmsBundle\Page\Field;

/**
 * The two JSON strings a write of the fields leaves on a page: the values shared by the languages (`cms_page.fields`)
 * and the ones of the language written (`cms_page_i18n.translated_fields`), null when empty.
 */
final readonly class WrittenFields
{
    public function __construct(
        public ?string $fields,
        public ?string $translatedFields,
    ) {
    }
}
