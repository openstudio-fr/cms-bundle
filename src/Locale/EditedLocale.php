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

namespace OpenStudio\CmsBundle\Locale;

/**
 * How a screen names the language being edited: the locale of the language, in this query parameter, on every host.
 * Thelia still reads its own `edit_language_id` for the links of screens that have not moved to it.
 */
final class EditedLocale
{
    public const string PARAMETER = 'edit_locale';
}
