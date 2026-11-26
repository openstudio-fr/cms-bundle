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
 * The translation domain of every text the module shows.
 *
 * Thelia reads the same value as `TheliaCMS::DOMAIN_NAME` to find the module's
 * translation files, so the two stay equal (`TranslationDomainTest`).
 */
final readonly class TranslationDomain
{
    public const string NAME = 'theliacms';
}
