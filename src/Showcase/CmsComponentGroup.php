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

namespace OpenStudio\CmsBundle\Showcase;

/**
 * The groups of the library, by origin of the component, in display order. The value is the text the showcase shows
 * (translated).
 */
enum CmsComponentGroup: string
{
    case Sections = 'Sections of the module';
    case Theme = 'Components of the theme';
    case Site = 'Components of the site';
    case Partials = 'Partials';
}
