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

namespace TheliaCMS\Tests\Unit\Address;

use OpenStudio\CmsBundle\Address\PublicPageUrls;
use OpenStudio\CmsBundle\Locale\Language;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use PHPUnit\Framework\TestCase;
use TheliaCMS\Tests\Support\InMemoryLanguages;
use TheliaCMS\Tests\Support\InMemoryPageAddresses;
use TheliaCMS\Tests\Support\InMemoryPageUrls;
use TheliaCMS\Tests\Support\InMemorySettingStore;

final class PublicPageUrlsTest extends TestCase
{
    public function testTheHomePageIsLinkedOnTheRootOfTheSiteInTheDomainOfItsLanguage(): void
    {
        $addresses = new InMemoryPageAddresses();
        $addresses->write(1, 'en_US', 'home');
        $addresses->write(2, 'en_US', 'about');
        $settings = new CmsSettings(new InMemorySettingStore([CmsSettings::HOME_PAGE => '1']));
        $languages = new InMemoryLanguages([new Language('fr_FR', 'fr', 'Français'), new Language('en_US', 'en', 'English', 'https://en.site.example')]);

        $urls = new PublicPageUrls(new InMemoryPageUrls($addresses, $languages), $settings);

        self::assertSame('https://en.site.example/', $urls->url(1, 'en_US'));
        self::assertSame([1 => 'https://en.site.example/', 2 => 'https://en.site.example/about'], $urls->urls([1, 2, 3], 'en_US'));
        self::assertNull($urls->url(1, 'fr_FR'), 'No address in the language, no link.');
    }
}
