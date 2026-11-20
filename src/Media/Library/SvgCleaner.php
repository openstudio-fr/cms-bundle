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

namespace OpenStudio\CmsBundle\Media\Library;

/**
 * The cleaning of a drawing, before it is stored or shown: what a page may not
 * run is taken out and listed.
 */
interface SvgCleaner
{
    /**
     * @throws UnreadableSvgException when the document cannot be kept at all
     */
    public function clean(string $document): CleanedSvg;
}
