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

namespace App\Tests\Generation;

use OpenStudio\CmsBundle\Generation\Tool\GeneratorTools;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The tools of the generator moved to the core are tagged on this host too: the ones that read the site, none of a
 * shop. Only the generator of the texts offers them here, and only `read_skill` and `search_pages`.
 */
final class GeneratorToolsTest extends KernelTestCase
{
    public function testTheToolsOfTheCoreAreTheOnesThatReadTheSite(): void
    {
        $tools = self::getContainer()->get('test.'.GeneratorTools::class);
        self::assertInstanceOf(GeneratorTools::class, $tools);

        self::assertSame(['read_section', 'read_skill', 'search_forms', 'search_media', 'search_pages'], array_column($tools->definitions(), 'name'));
    }
}
