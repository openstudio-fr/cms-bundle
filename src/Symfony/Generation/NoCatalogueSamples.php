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

namespace OpenStudio\CmsBundle\Symfony\Generation;

use OpenStudio\CmsBundle\Content\PickedRecord;
use OpenStudio\CmsBundle\Generation\Component\CatalogueSamples;

/**
 * A Symfony host sells nothing: no product, category or folder for the sample of a component.
 */
final readonly class NoCatalogueSamples implements CatalogueSamples
{
    public function offered(PickedRecord $kind, int $limit, array $locales): array
    {
        return [];
    }

    public function shown(PickedRecord $kind, array $ids): array
    {
        return [];
    }
}
