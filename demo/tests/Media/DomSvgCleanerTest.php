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

namespace App\Tests\Media;

use OpenStudio\CmsBundle\Media\Library\SvgCleaner;
use OpenStudio\CmsBundle\Symfony\Media\DomSvgCleaner;
use PHPUnit\Framework\TestCase;
use OpenStudio\CmsBundle\Tests\Contract\Media\SvgCleanerContract;

final class DomSvgCleanerTest extends TestCase
{
    use SvgCleanerContract;

    protected function cleaner(): SvgCleaner
    {
        return new DomSvgCleaner();
    }
}
