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
 * The translation domain of every text the core shows: the catalogues `translations/openstudio_cms.<locale>.php` of the
 * bundle. A Symfony host reads them from the bundle; the Thelia adapter hands them to the translator of Thelia
 * (`TheliaCMS\Locale\CoreTranslationsCompiler`). The adapter keeps its own domain, `TheliaCMS::DOMAIN_NAME`
 * (`I18n/`), for the few texts only it writes (`TranslationDomainTest`).
 */
final readonly class TranslationDomain
{
    public const string NAME = 'openstudio_cms';
}
