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

namespace App\Tests\Content;

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Content\ColumnsSection;
use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Content\DocumentRenderer;
use OpenStudio\CmsBundle\Content\HeadingSection;
use OpenStudio\CmsBundle\Content\ImageSection;
use OpenStudio\CmsBundle\Content\RichTextSection;
use OpenStudio\CmsBundle\Content\Section;
use OpenStudio\CmsBundle\Content\SectionCatalog;
use OpenStudio\CmsBundle\Media\Library\MediaAddresses;
use OpenStudio\CmsBundle\Media\Library\MediaLibrary;
use OpenStudio\CmsBundle\Media\Library\SiteMediaLibrary;
use OpenStudio\CmsBundle\Symfony\Media\DbalMediaLibrary;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use OpenStudio\CmsBundle\Tests\Support\MediaFiles;

/**
 * The first page body drawn outside Thelia: a stored document holding a rich
 * text, a heading, an image of the media library and columns, drawn by the
 * renderer of the core taken from the container of a Symfony application.
 */
final class DocumentDrawingTest extends WebTestCase
{
    protected function setUp(): void
    {
        self::ensureKernelShutdown();
    }

    public function testADocumentOfFourSectionsIsDrawnFromTheContainer(): void
    {
        $client = static::createClient();
        self::getContainer()->get(Connection::class)->executeStatement('DELETE FROM '.DbalMediaLibrary::TABLE);
        // Nothing of an earlier test is left in the bridge: only the kernel, at the request below, can fill it.
        SiteMediaLibrary::from(static fn (): MediaLibrary => throw new \LogicException('The kernel did not fill the bridge.'));
        $library = self::getContainer()->get('test.'.MediaLibrary::class);
        self::assertInstanceOf(MediaLibrary::class, $library);
        $hero = $library->store(MediaFiles::raster('png'), 'Hero', 'en_US')->id;
        $first = $library->store(MediaFiles::raster('png'), 'First', 'en_US')->id;
        $second = $library->store(MediaFiles::raster('jpeg', name: 'second.jpg'), 'Second', 'en_US')->id;

        $client->request('GET', '/login');

        $catalog = self::getContainer()->get(SectionCatalog::class);
        $drawn = self::getContainer()->get('test.'.DocumentRenderer::class)->render(new Document([
            $this->section($catalog, 'intro', RichTextSection::NAME, ['html' => '<p>Hello <strong>rich</strong> world</p>']),
            $this->section($catalog, 'title', HeadingSection::NAME, ['text' => 'Welcome home']),
            $this->section($catalog, 'photo', ImageSection::NAME, ['image' => $hero, 'alt' => 'A hero']),
            $this->section($catalog, 'pair', ColumnsSection::NAME, ['title' => 'Two columns', 'columns' => [
                ['image' => $first, 'title' => 'Left', 'text' => 'The left one'],
                ['image' => $second, 'title' => 'Right', 'text' => 'The right one'],
            ]]),
        ]), 'en_US');

        self::assertStringStartsWith('<div class="cms-page-content">', $drawn);
        self::assertStringContainsString('<p>Hello <strong>rich</strong> world</p>', $drawn);
        self::assertMatchesRegularExpression('#<h[1-6][^>]*>Welcome home</h[1-6]>#', $drawn);
        self::assertStringContainsString('src="'.MediaAddresses::image($hero, 'png', 'full').'"', $drawn);
        self::assertStringContainsString('data-cms-section="photo"', $drawn);
        self::assertStringContainsString('Two columns', $drawn);
        self::assertStringContainsString(MediaAddresses::image($first, 'png', 'full'), $drawn);
        self::assertStringContainsString(MediaAddresses::image($second, 'jpg', 'full'), $drawn);
        self::assertStringContainsString('The right one', $drawn);
        self::assertLessThan(strpos($drawn, 'Welcome home'), strpos($drawn, 'Hello'), 'The sections come in their order.');
    }

    /**
     * @param array<string, mixed> $props
     */
    private function section(SectionCatalog $catalog, string $id, string $component, array $props): Section
    {
        $definition = $catalog->find($component);
        self::assertNotNull($definition, $component);

        return new Section($id, $component, $definition->normalizeProps($props));
    }
}
