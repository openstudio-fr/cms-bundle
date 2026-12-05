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

namespace OpenStudio\CmsBundle\Tests\Unit\Content\Theme;

use OpenStudio\CmsBundle\Content\Theme\ComponentPropsReader;
use OpenStudio\CmsBundle\Content\Theme\ThemeComponentSection;
use OpenStudio\CmsBundle\Content\Theme\ThemeComponentSections;
use OpenStudio\CmsBundle\Media\Library\MediaLibrary;
use OpenStudio\CmsBundle\Media\Library\MediaRecord;
use OpenStudio\CmsBundle\Media\Library\SiteMediaLibrary;
use OpenStudio\CmsBundle\Media\Video\VideoConversion;
use OpenStudio\CmsBundle\Media\Video\VideoConversionRows;
use OpenStudio\CmsBundle\Media\Video\VideoConversionStatus;
use OpenStudio\CmsBundle\Media\Video\VideoPoster;
use OpenStudio\CmsBundle\Tests\Support\InMemoryFrontTheme;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\UX\TwigComponent\ComponentRendererInterface;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/**
 * The catalogue of the theme hands the poster service to each section it
 * builds: a component with a `poster` picture left empty draws the poster of
 * its video, and with no service none is drawn.
 */
final class ThemeVideoPosterHandOverTest extends TestCase
{
    private const string TEMPLATE = <<<'TWIG'
        {# @prop clip video The video of the band #}
        {# @prop poster image|null A picture of the library over it #}
        {# @prop videos list<{title: string, video: video, poster: image|null}> The videos of the gallery #}
        {% props clip = null, poster = null, videos = [] %}
        <div></div>
        TWIG;

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/theliacms-poster-'.bin2hex(random_bytes(4));
        mkdir($this->directory.'/config', 0o777, true);
        file_put_contents($this->directory.'/config/theliacms.yaml', "sections:\n    components:\n        - Layouts:Band:Base\n");

        $library = $this->createStub(MediaLibrary::class);
        $library->method('find')->willReturn(new MediaRecord(70, 'poster.png', 'image/png', 800, 600, 1000, false, []));
        SiteMediaLibrary::from(static fn (): MediaLibrary => $library);
    }

    protected function tearDown(): void
    {
        @unlink($this->directory.'/config/theliacms.yaml');
        @rmdir($this->directory.'/config');
        @rmdir($this->directory);
    }

    public function testASectionOfTheCatalogueDrawsThePosterOfItsVideo(): void
    {
        $rows = $this->createStub(VideoConversionRows::class);
        $rows->method('ofVideos')->willReturn([5 => new VideoConversion(1, 5, VideoConversionStatus::Ready, 70)]);

        $received = $this->drawn(new VideoPoster($rows));

        self::assertSame('/image-library/70/full/max/0/default.png', $received['poster']);
    }

    public function testEachRowOfAListTakesThePosterOfItsOwnVideo(): void
    {
        $rows = $this->createStub(VideoConversionRows::class);
        $rows->method('ofVideos')->willReturnCallback(static fn (array $ids): array => [5 => new VideoConversion(1, 5, VideoConversionStatus::Ready, 70)] + [6 => new VideoConversion(2, 6, VideoConversionStatus::Ready)]);

        $received = $this->drawn(new VideoPoster($rows), [
            ['title' => 'One', 'video' => 5],
            ['title' => 'Two', 'video' => 6],
        ]);

        self::assertSame('/image-library/70/full/max/0/default.png', $received['videos'][0]['poster']);
        self::assertNull($received['videos'][1]['poster'] ?? null);
    }

    public function testWithoutThePosterServiceNoPosterIsDrawn(): void
    {
        self::assertArrayNotHasKey('poster', $this->drawn(null));
        self::assertNull($this->drawn(null, [['title' => 'One', 'video' => 5]])['videos'][0]['poster'] ?? null);
    }

    public function testWithoutAComponentRendererTheThemeOpensNoComponent(): void
    {
        $theme = new InMemoryFrontTheme([$this->directory]);
        $reader = new ComponentPropsReader(new Environment(new ArrayLoader(['@Flexy/Layouts/Band/Base.html.twig' => self::TEMPLATE])), $this->createStub(UrlGeneratorInterface::class), $theme);

        self::assertCount(1, iterator_to_array((new ThemeComponentSections($theme, $reader, new NullLogger(), $this->createStub(ComponentRendererInterface::class)))->sections(), false), 'The control: with a renderer the theme opens its component.');
        self::assertSame([], iterator_to_array((new ThemeComponentSections($theme, $reader, new NullLogger()))->sections(), false));
    }

    /**
     * @param list<array<string, mixed>> $videos the rows of the list prop
     *
     * @return array<string, mixed> what the component was given
     */
    private function drawn(?VideoPoster $posters, array $videos = []): array
    {
        $theme = new InMemoryFrontTheme([$this->directory]);
        $urls = $this->createStub(UrlGeneratorInterface::class);
        $reader = new ComponentPropsReader(new Environment(new ArrayLoader(['@Flexy/Layouts/Band/Base.html.twig' => self::TEMPLATE])), $urls, $theme);
        $received = [];
        $renderer = $this->createStub(ComponentRendererInterface::class);
        $renderer->method('createAndRender')->willReturnCallback(static function (string $name, array $props) use (&$received): string {
            $received = $props;

            return '<div></div>';
        });

        $sections = iterator_to_array((new ThemeComponentSections($theme, $reader, new NullLogger(), $renderer, posters: $posters))->sections(), false);
        self::assertCount(1, $sections);
        self::assertInstanceOf(ThemeComponentSection::class, $sections[0]);

        $sections[0]->render($sections[0]->normalizeProps(['clip' => 5, 'videos' => $videos]), 'en_US');

        return $received;
    }
}
