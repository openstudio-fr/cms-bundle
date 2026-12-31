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

namespace OpenStudio\CmsBundle\Tests\Unit\Page;

use OpenStudio\CmsBundle\Locale\Language;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Page\AdvertisedLanguages;
use OpenStudio\CmsBundle\Tests\Contract\Page\AdvertisedLanguagesContract;
use OpenStudio\CmsBundle\Tests\Support\InMemoryLanguages;
use OpenStudio\CmsBundle\Tests\Support\InMemoryPageRows;
use PHPUnit\Framework\TestCase;

/**
 * The rule of what a crawler is told of, on the doubles of the languages and of the pages.
 */
final class AdvertisedLanguagesTest extends TestCase
{
    use AdvertisedLanguagesContract;

    private InMemoryPageRows $rows;

    protected function setUp(): void
    {
        $this->rows = new InMemoryPageRows();
    }

    public function testASharedAddressGoesToTheDefaultLanguageEvenWhenItIsNotTheFirstOfTheSite(): void
    {
        $french = new Language('fr_FR', 'fr', 'Français');
        $english = new Language('en_US', 'en', 'English');
        $spanish = new Language('es_ES', 'es', 'Español');
        $languages = $this->createStub(Languages::class);
        $languages->method('active')->willReturn([$french, $english, $spanish]);
        $languages->method('default')->willReturn($english);

        self::assertSame(
            ['en_US' => 'https://site.example/', 'es_ES' => 'https://site.example/inicio'],
            (new AdvertisedLanguages($languages, $this->rows))->oneLanguagePerAddress(['fr_FR' => 'https://site.example/', 'en_US' => 'https://site.example/', 'es_ES' => 'https://site.example/inicio']),
        );
    }

    protected function ruleFor(array $languages): AdvertisedLanguages
    {
        return new AdvertisedLanguages(new InMemoryLanguages($languages), $this->rows);
    }

    protected function storePage(): int
    {
        return $this->rows->store();
    }

    protected function storeTexts(int $pageId, string $locale, array $columns): void
    {
        $this->rows->storeTexts($pageId, $locale, $columns);
    }
}
