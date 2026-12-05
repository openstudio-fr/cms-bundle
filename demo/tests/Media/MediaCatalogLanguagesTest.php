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

use OpenStudio\CmsBundle\Media\Admin\MediaCatalog;
use OpenStudio\CmsBundle\Media\Library\MediaLibrary;
use OpenStudio\CmsBundle\Media\Library\MediaTexts;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use OpenStudio\CmsBundle\Tests\Support\MediaFiles;

/**
 * Where an image stands in each language on a Symfony host: the active
 * languages of its configuration, in their order, an inactive one left out.
 */
final class MediaCatalogLanguagesTest extends KernelTestCase
{
    public function testTheLanguagesAreTheActiveOnesOfTheSiteInItsOrderAndEachSaysWhereTheImageStands(): void
    {
        self::bootKernel();
        $library = self::getContainer()->get('test.'.MediaLibrary::class);
        self::assertInstanceOf(MediaLibrary::class, $library);
        $image = $library->store(MediaFiles::raster('png'), 'Hero', 'en_US');
        $library->describe($image->id, 'en_US', new MediaTexts(alt: 'A hero'));
        $described = $library->find($image->id);
        self::assertNotNull($described);
        $catalog = self::getContainer()->get('test.'.MediaCatalog::class);
        self::assertInstanceOf(MediaCatalog::class, $catalog);

        $descriptions = $catalog->descriptionsOf($described);

        self::assertSame([
            ['locale' => 'fr_FR', 'code' => 'FR', 'state' => 'missing'],
            ['locale' => 'en_US', 'code' => 'EN', 'state' => 'described'],
        ], $descriptions, 'The German of the configuration is inactive: not listed.');
    }

    public function testADecorativeImageIsDecorativeInEveryLanguage(): void
    {
        self::bootKernel();
        $library = self::getContainer()->get('test.'.MediaLibrary::class);
        self::assertInstanceOf(MediaLibrary::class, $library);
        $image = $library->store(MediaFiles::raster('png'), 'Frieze', 'en_US');
        $library->describe($image->id, 'en_US', new MediaTexts(alt: 'A frieze'));
        $library->markDecorative($image->id, true);
        $decorative = $library->find($image->id);
        self::assertNotNull($decorative);
        $catalog = self::getContainer()->get('test.'.MediaCatalog::class);
        self::assertInstanceOf(MediaCatalog::class, $catalog);

        self::assertSame(['decorative', 'decorative'], array_column($catalog->descriptionsOf($decorative), 'state'));
    }
}
