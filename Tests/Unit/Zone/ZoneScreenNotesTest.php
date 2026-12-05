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

namespace OpenStudio\CmsBundle\Tests\Unit\Zone;

use OpenStudio\CmsBundle\Http\Admin\AdminControllerSupport;
use OpenStudio\CmsBundle\Locale\Language;
use OpenStudio\CmsBundle\Page\PageAuthorship;
use OpenStudio\CmsBundle\Storage\TransactionBoundary;
use OpenStudio\CmsBundle\Storage\Transactions;
use OpenStudio\CmsBundle\Zone\Admin\CompetingHeaderNotice;
use OpenStudio\CmsBundle\Zone\Admin\ZoneScreenNotes;
use OpenStudio\CmsBundle\Zone\HeaderZone;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use OpenStudio\CmsBundle\Tests\Support\InMemoryAdministratorAccess;
use OpenStudio\CmsBundle\Tests\Support\InMemoryCompetingHeaderNotice;
use OpenStudio\CmsBundle\Tests\Support\InMemoryLanguages;
use OpenStudio\CmsBundle\Tests\Support\InMemoryPageContentRows;
use OpenStudio\CmsBundle\Tests\Support\InMemoryPageRows;

/**
 * What the content screen of the header zone says: where it is drawn, in which languages it is online, then what the
 * module of the host that draws in the same place has to say, last.
 */
final class ZoneScreenNotesTest extends TestCase
{
    private const string COMPETING = 'A module of the shop draws here too.';

    private InMemoryPageContentRows $contents;

    private HeaderZone $zone;

    private int $zoneId;

    /** @var list<Language> */
    private array $languages;

    protected function setUp(): void
    {
        $this->languages = [new Language('fr_FR', 'fr', 'Français'), new Language('en_US', 'en', 'English')];
        $pages = new InMemoryPageRows();
        $this->contents = new InMemoryPageContentRows($pages);
        $languages = new InMemoryLanguages($this->languages);
        $translator = new class implements TranslatorInterface {
            public function trans(string $id, array $parameters = [], ?string $domain = null, ?string $locale = null): string
            {
                return strtr($id, $parameters);
            }

            public function getLocale(): string
            {
                return 'en_US';
            }
        };
        $this->zone = new HeaderZone($languages, $translator, new PageAuthorship(new InMemoryAdministratorAccess(), $pages), $pages, $this->contents, new Transactions(new class implements TransactionBoundary {
            public function begin(): void
            {
            }

            public function commit(): void
            {
            }

            public function rollBack(): void
            {
            }
        }));
        $this->zoneId = $this->zone->ensure()->id;
        $this->support = new AdminControllerSupport($translator, new InMemoryAdministratorAccess(), $this->createStub(UrlGeneratorInterface::class));
        $this->languagesPort = $languages;
    }

    private AdminControllerSupport $support;

    private InMemoryLanguages $languagesPort;

    public function testTheZoneOnlineInNoLanguageSaysSoAndSaysWhereItIsDrawn(): void
    {
        $notes = $this->notes(new InMemoryCompetingHeaderNotice())->for($this->zoneId);

        self::assertCount(2, $notes);
        self::assertStringContainsString('drawn under the header of every page of the site', $notes[0]);
        self::assertSame('The zone is online in no language: nothing is drawn.', $notes[1]);
    }

    public function testTheLanguagesTheZoneIsOnlineInAreNamedAsTheShopNamesThem(): void
    {
        $this->publish('fr_FR');
        $this->publish('en_US');

        $notes = $this->notes(new InMemoryCompetingHeaderNotice())->for($this->zoneId);

        self::assertContains('The zone is online in: English, Français. A language without a published zone draws nothing.', $notes);
    }

    public function testTheNoteOfTheModuleOfTheHostComesLastAndOnlyWhenThereIsOne(): void
    {
        $this->publish('fr_FR');

        $with = $this->notes(new InMemoryCompetingHeaderNotice(self::COMPETING))->for($this->zoneId);
        $without = $this->notes(new InMemoryCompetingHeaderNotice())->for($this->zoneId);

        self::assertCount(3, $with);
        self::assertSame(self::COMPETING, $with[2], 'After the zone and the languages.');
        self::assertSame(\array_slice($with, 0, 2), $without, 'Nothing else changes.');
    }

    private function notes(CompetingHeaderNotice $competing): ZoneScreenNotes
    {
        return new ZoneScreenNotes($this->languagesPort, $this->support, $this->zone, $competing);
    }

    private function publish(string $locale): void
    {
        $this->contents->store($this->zoneId, $locale, ['published_html' => '<p>Un bandeau</p>', 'published_at' => '2026-01-02 10:00:00']);
    }
}
