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

namespace OpenStudio\CmsBundle\Tests\Unit\Address;

use OpenStudio\CmsBundle\Address\PageUrls;
use OpenStudio\CmsBundle\Address\PublicPageUrls;
use OpenStudio\CmsBundle\Locale\Language;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Tests\Support\InMemoryLanguages;
use OpenStudio\CmsBundle\Tests\Support\InMemoryPageAddresses;
use OpenStudio\CmsBundle\Tests\Support\InMemoryPageUrls;
use OpenStudio\CmsBundle\Tests\Support\InMemorySettingStore;
use PHPUnit\Framework\TestCase;

final class PublicPageUrlsTest extends TestCase
{
    public function testTheHomePageIsLinkedOnTheRootOfTheSiteInTheDomainOfItsLanguage(): void
    {
        $addresses = new InMemoryPageAddresses();
        $addresses->write(1, 'en_US', 'home');
        $addresses->write(2, 'en_US', 'about');
        $settings = new CmsSettings(new InMemorySettingStore([CmsSettings::HOME_PAGE => '1']));
        $languages = new InMemoryLanguages([new Language('fr_FR', 'fr', 'Français'), new Language('en_US', 'en', 'English', 'https://en.site.example')]);

        $urls = new PublicPageUrls(new InMemoryPageUrls($addresses, $languages), $settings, $languages);

        self::assertSame('https://en.site.example/', $urls->url(1, 'en_US'));
        self::assertSame([1 => 'https://en.site.example/', 2 => 'https://en.site.example/about'], $urls->urls([1, 2, 3], 'en_US'));
        self::assertNull($urls->url(1, 'fr_FR'), 'No address in the language, no link.');
    }

    public function testTheHomePageOfALanguageTheRootDoesNotServeIsLinkedOnItsOwnAddress(): void
    {
        $urls = $this->urlsOf(offRoot: ['en_US']);

        self::assertSame('https://site.example/', $urls->url(1, 'fr_FR'), 'The root serves French.');
        self::assertSame('https://site.example/home-en', $urls->url(1, 'en_US'), 'The root would serve another language.');
        self::assertSame('https://site.example/about-en', $urls->url(2, 'en_US'));
        self::assertSame([1 => 'https://site.example/home-en', 2 => 'https://site.example/about-en'], $urls->urls([1, 2], 'en_US'), 'The batch applies the same rule.');
        self::assertSame([1 => 'https://site.example/', 2 => 'https://site.example/about-fr'], $urls->urls([1, 2], 'fr_FR'));
        self::assertFalse($urls->homeIsOnRoot('en_US'));
        self::assertTrue($urls->homeIsOnRoot('fr_FR'));
    }

    public function testTheHomePageOfALanguageOnADomainOfItsOwnIsLinkedOnThatRootWhateverTheRootServes(): void
    {
        $urls = $this->urlsOf(offRoot: ['en_US'], englishDomain: 'https://en.site.example');

        self::assertSame('https://en.site.example/', $urls->url(1, 'en_US'));
        self::assertSame('https://en.site.example/', $urls->urls([1, 2], 'en_US')[1]);
        self::assertTrue($urls->homeIsOnRoot('en_US'));
    }

    public function testManyPagesAreAskedOfTheAddressesInOneBatch(): void
    {
        $addresses = new InMemoryPageAddresses();

        foreach ([1, 2, 3] as $id) {
            $addresses->write($id, 'fr_FR', 'page-'.$id);
        }

        $languages = new InMemoryLanguages([new Language('fr_FR', 'fr', 'Français')]);
        $inner = new InMemoryPageUrls($addresses, $languages);
        $batches = new class($inner) implements PageUrls {
            public int $calls = 0;

            public function __construct(private readonly PageUrls $inner)
            {
            }

            public function url(int $pageId, string $locale): ?string
            {
                ++$this->calls;

                return $this->inner->url($pageId, $locale);
            }

            public function path(int $pageId, string $locale): string
            {
                return $this->inner->path($pageId, $locale);
            }

            public function urls(array $pageIds, string $locale): array
            {
                ++$this->calls;

                return $this->inner->urls($pageIds, $locale);
            }
        };
        $urls = new PublicPageUrls($batches, new CmsSettings(new InMemorySettingStore([CmsSettings::HOME_PAGE => '1'])), $languages);

        self::assertCount(3, $urls->urls([1, 2, 3], 'fr_FR'));
        self::assertSame(1, $batches->calls, 'One read for the whole batch, not one per page.');
    }

    /**
     * @param list<string> $offRoot
     */
    private function urlsOf(array $offRoot, ?string $englishDomain = null): PublicPageUrls
    {
        $addresses = new InMemoryPageAddresses();

        foreach (['fr_FR' => 'fr', 'en_US' => 'en'] as $locale => $code) {
            $addresses->write(1, $locale, 'home-'.$code);
            $addresses->write(2, $locale, 'about-'.$code);
        }

        $settings = new CmsSettings(new InMemorySettingStore([CmsSettings::HOME_PAGE => '1']));
        $languages = new InMemoryLanguages([new Language('fr_FR', 'fr', 'Français'), new Language('en_US', 'en', 'English', $englishDomain)], offRoot: $offRoot);

        return new PublicPageUrls(new InMemoryPageUrls($addresses, $languages, 'https://site.example'), $settings, $languages);
    }
}
