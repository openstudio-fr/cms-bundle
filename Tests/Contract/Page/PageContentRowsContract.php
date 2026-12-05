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

namespace OpenStudio\CmsBundle\Tests\Contract\Page;

use OpenStudio\CmsBundle\Page\Storage\PageContentRows;
use OpenStudio\CmsBundle\Storage\StoredTime;

/**
 * The contract of the read of the content of the pages (`cms_page_content`), written once and run with each adapter:
 * every column read back as stored, dates as `DateTimeImmutable` in the time zone of PHP, what a visitor can be
 * served (a publication date and a published HTML), the languages a page is published in, the header zone.
 *
 * The rows come from the test, by the means of each adapter (models, SQL, memory). Texts are compared with
 * `assertSame`.
 */
trait PageContentRowsContract
{
    /** A kind no site uses, so that the header zone of a shop never answers for a case. */
    private const string KIND = 'contract-kind';

    abstract protected function contentRows(): PageContentRows;

    /**
     * Stores a page whose columns are given, by column name of `cms_page`; the columns left out take the defaults of
     * the table. Gives its id.
     *
     * @param array<string, int|string|null> $columns
     */
    abstract protected function storePage(array $columns = []): int;

    /**
     * Stores the content of a page in a language, by column name of `cms_page_content`, dates as `Y-m-d H:i:s`.
     *
     * @param array<string, int|string|null> $columns
     */
    abstract protected function storeContent(int $pageId, string $locale, array $columns): void;

    public function testAContentReadsBackWithEveryColumn(): void
    {
        $page = $this->storePage();
        $this->storeContent($page, 'fr_FR', [
            'draft_document' => '{"sections":[]}',
            'draft_html' => '<p>Brouillon</p>',
            'published_document' => '{"sections":[1]}',
            'published_html' => '<p>Publié</p>',
            'published_at' => '2026-03-04 10:20:30',
            'draft_updated_by' => 9,
            'draft_version' => 4,
            'draft_provenance' => '{"ai":false}',
            'published_provenance' => '{"ai":true}',
            'translated_from' => 'en_US',
            'source_fingerprint' => 'abc123',
            'created_at' => '2026-01-02 03:04:05',
            'updated_at' => '2026-02-03 04:05:06',
        ]);

        $content = $this->contentRows()->find($page, 'fr_FR');

        self::assertNotNull($content);
        self::assertGreaterThan(0, $content->id);
        self::assertSame($page, $content->pageId);
        self::assertSame('fr_FR', $content->locale);
        self::assertSame('{"sections":[]}', $content->draftDocument);
        self::assertSame('<p>Brouillon</p>', $content->draftHtml);
        self::assertSame('{"sections":[1]}', $content->publishedDocument);
        self::assertSame('<p>Publié</p>', $content->publishedHtml);
        self::assertSame('2026-03-04 10:20:30', $content->publishedAt?->format(StoredTime::FORMAT));
        self::assertSame(9, $content->draftUpdatedBy);
        self::assertSame(4, $content->draftVersion);
        self::assertSame('{"ai":false}', $content->draftProvenance);
        self::assertSame('{"ai":true}', $content->publishedProvenance);
        self::assertSame('en_US', $content->translatedFrom);
        self::assertSame('abc123', $content->sourceFingerprint);
        self::assertSame('2026-01-02 03:04:05', $content->createdAt?->format(StoredTime::FORMAT));
        self::assertSame('2026-02-03 04:05:06', $content->updatedAt?->format(StoredTime::FORMAT));
    }

    public function testTheColumnsLeftOutReadNullAndTheVersionAtZero(): void
    {
        $page = $this->storePage();
        $this->storeContent($page, 'fr_FR', []);

        $content = $this->contentRows()->find($page, 'fr_FR');

        self::assertNotNull($content);
        self::assertNull($content->draftDocument);
        self::assertNull($content->draftHtml);
        self::assertNull($content->publishedDocument);
        self::assertNull($content->publishedHtml);
        self::assertNull($content->publishedAt);
        self::assertNull($content->draftUpdatedBy);
        self::assertSame(0, $content->draftVersion);
        self::assertNull($content->draftProvenance);
        self::assertNull($content->publishedProvenance);
        self::assertNull($content->translatedFrom);
        self::assertNull($content->sourceFingerprint);
    }

    public function testEachContentHasItsOwnId(): void
    {
        $page = $this->storePage();
        $this->storeContent($page, 'fr_FR', []);
        $this->storeContent($page, 'en_US', []);
        $this->storeContent($page, 'de_DE', []);

        $ids = array_map(fn (string $locale): ?int => $this->contentRows()->find($page, $locale)?->id, ['fr_FR', 'en_US', 'de_DE']);

        self::assertCount(3, array_unique($ids));
        self::assertNotContains(null, $ids);
    }

    public function testAContentIsFoundByItsPageAndItsLanguageAlone(): void
    {
        $first = $this->storePage();
        $second = $this->storePage();
        $this->storeContent($first, 'fr_FR', ['draft_html' => '<p>first fr</p>']);
        $this->storeContent($first, 'en_US', ['draft_html' => '<p>first en</p>']);
        $this->storeContent($second, 'fr_FR', ['draft_html' => '<p>second fr</p>']);

        self::assertSame('<p>first fr</p>', $this->contentRows()->find($first, 'fr_FR')?->draftHtml);
        self::assertSame('<p>first en</p>', $this->contentRows()->find($first, 'en_US')?->draftHtml);
        self::assertSame('<p>second fr</p>', $this->contentRows()->find($second, 'fr_FR')?->draftHtml);
        self::assertNull($this->contentRows()->find($second, 'en_US'));
        self::assertNull($this->contentRows()->find($second + 1000, 'fr_FR'));
    }

    public function testTheDatesAreReadInTheTimeZoneOfPhp(): void
    {
        $zone = date_default_timezone_get();
        date_default_timezone_set('Asia/Tokyo');

        try {
            $page = $this->storePage();
            $this->storeContent($page, 'fr_FR', ['published_at' => '2026-03-04 10:20:30', 'updated_at' => '2026-03-04 10:20:31']);
            $content = $this->contentRows()->find($page, 'fr_FR');

            self::assertNotNull($content?->publishedAt);
            self::assertSame('Asia/Tokyo', $content->publishedAt->getTimezone()->getName());
            self::assertSame('2026-03-04 10:20:30', $content->publishedAt->format(StoredTime::FORMAT));
            self::assertSame('Asia/Tokyo', $content->updatedAt?->getTimezone()->getName());
        } finally {
            date_default_timezone_set($zone);
        }
    }

    public function testATextWrittenNullIsNotReadEmptyAndAnEmptyOneIsNotReadNull(): void
    {
        $page = $this->storePage();
        $this->storeContent($page, 'fr_FR', ['draft_html' => '', 'draft_document' => null, 'published_html' => '', 'published_at' => '2026-03-04 10:20:30']);

        $content = $this->contentRows()->find($page, 'fr_FR');

        self::assertSame('', $content?->draftHtml);
        self::assertNull($content->draftDocument);
        self::assertSame('', $content->publishedHtml);
    }

    public function testALongDocumentIsReadWhole(): void
    {
        $long = str_repeat('Texte long. ', 9000);
        $page = $this->storePage();
        $this->storeContent($page, 'fr_FR', ['draft_document' => $long, 'published_html' => $long, 'published_at' => '2026-03-04 10:20:30']);

        self::assertSame($long, $this->contentRows()->find($page, 'fr_FR')?->draftDocument);
        self::assertSame($long, $this->contentRows()->find($page, 'fr_FR')->publishedHtml);
    }

    public function testAnAccentedContentIsReadAsItWasStored(): void
    {
        $page = $this->storePage();
        $this->storeContent($page, 'fr_FR', ['draft_html' => '<p>Été à Noël</p>']);

        self::assertSame('<p>Été à Noël</p>', $this->contentRows()->find($page, 'fr_FR')?->draftHtml);
    }

    public function testALanguageIsPublishedWithADateAndAHtml(): void
    {
        $page = $this->storePage();
        $this->storeContent($page, 'fr_FR', ['published_at' => '2026-03-04 10:20:30', 'published_html' => '<p>fr</p>']);
        $this->storeContent($page, 'en_US', ['published_at' => '2026-03-04 10:20:30']);
        $this->storeContent($page, 'de_DE', ['published_html' => '<p>de</p>']);
        $this->storeContent($page, 'es_ES', ['draft_html' => '<p>es</p>']);

        self::assertTrue($this->contentRows()->isPublished($page, 'fr_FR'));
        self::assertFalse($this->contentRows()->isPublished($page, 'en_US'), 'A date without a HTML is not served.');
        self::assertFalse($this->contentRows()->isPublished($page, 'de_DE'), 'A HTML without a date is not served.');
        self::assertFalse($this->contentRows()->isPublished($page, 'es_ES'));
        self::assertFalse($this->contentRows()->isPublished($page, 'it_IT'), 'A language without a row is not served.');
    }

    public function testAnEmptyPublishedHtmlIsAHtml(): void
    {
        $page = $this->storePage();
        $this->storeContent($page, 'fr_FR', ['published_at' => '2026-03-04 10:20:30', 'published_html' => '']);

        self::assertTrue($this->contentRows()->isPublished($page, 'fr_FR'));
    }

    public function testAPublicationIsThatOfItsPageAndItsLanguage(): void
    {
        $first = $this->storePage();
        $second = $this->storePage();
        $this->storeContent($first, 'fr_FR', ['published_at' => '2026-03-04 10:20:30', 'published_html' => '<p>fr</p>']);

        self::assertFalse($this->contentRows()->isPublished($first, 'en_US'));
        self::assertFalse($this->contentRows()->isPublished($second, 'fr_FR'));
        self::assertFalse($this->contentRows()->isPublished($second + 1000, 'fr_FR'));
    }

    public function testThePublishedLanguagesAreThoseWithADateInTheOrderOfTheColumn(): void
    {
        $page = $this->storePage();
        $other = $this->storePage();
        $this->storeContent($page, 'fr_FR', ['published_at' => '2026-03-04 10:20:30', 'published_html' => '<p>fr</p>']);
        $this->storeContent($page, 'de_DE', ['published_at' => '2026-03-04 10:20:30']);
        $this->storeContent($page, 'en_US', ['published_at' => '2026-03-04 10:20:30', 'published_html' => '<p>en</p>']);
        $this->storeContent($page, 'es_ES', ['draft_html' => '<p>es</p>']);
        $this->storeContent($other, 'it_IT', ['published_at' => '2026-03-04 10:20:30', 'published_html' => '<p>it</p>']);

        self::assertSame(['de_DE', 'en_US', 'fr_FR'], $this->contentRows()->publishedLocales($page));
        self::assertSame(['it_IT'], $this->contentRows()->publishedLocales($other));
        self::assertSame([], $this->contentRows()->publishedLocales($other + 1000));
    }

    public function testTheHeaderZoneIsThePublishedHtmlOfThePageOfThisModelAndKind(): void
    {
        $zone = $this->storePage(['model' => 2, 'content_kind' => self::KIND]);
        $this->storeContent($zone, 'fr_FR', ['published_at' => '2026-03-04 10:20:30', 'published_html' => '<p>zone fr</p>']);
        $this->storeContent($zone, 'en_US', ['draft_html' => '<p>draft only</p>']);

        self::assertSame('<p>zone fr</p>', $this->contentRows()->publishedHtmlOfKind('fr_FR', 2, self::KIND));
        self::assertNull($this->contentRows()->publishedHtmlOfKind('en_US', 2, self::KIND), 'A language not published has no zone.');
        self::assertNull($this->contentRows()->publishedHtmlOfKind('de_DE', 2, self::KIND));
    }

    public function testAnotherModelOrAnotherKindIsNotTheZone(): void
    {
        $page = $this->storePage(['model' => 0, 'content_kind' => self::KIND]);
        $other = $this->storePage(['model' => 2, 'content_kind' => 'contract-other']);
        $this->storeContent($page, 'fr_FR', ['published_at' => '2026-03-04 10:20:30', 'published_html' => '<p>a page</p>']);
        $this->storeContent($other, 'fr_FR', ['published_at' => '2026-03-04 10:20:30', 'published_html' => '<p>another kind</p>']);

        self::assertNull($this->contentRows()->publishedHtmlOfKind('fr_FR', 2, self::KIND));
        self::assertNull($this->contentRows()->publishedHtmlOfKind('fr_FR', 1, self::KIND));
        self::assertSame('<p>another kind</p>', $this->contentRows()->publishedHtmlOfKind('fr_FR', 2, 'contract-other'));
    }

    public function testAZoneInTheBinIsNotTheZone(): void
    {
        $zone = $this->storePage(['model' => 2, 'content_kind' => self::KIND, 'deleted_at' => '2026-05-06 12:22:32']);
        $this->storeContent($zone, 'fr_FR', ['published_at' => '2026-03-04 10:20:30', 'published_html' => '<p>binned</p>']);

        self::assertNull($this->contentRows()->publishedHtmlOfKind('fr_FR', 2, self::KIND));
    }

    public function testAZoneWithAnEmptyHtmlReadsAnEmptyString(): void
    {
        $zone = $this->storePage(['model' => 2, 'content_kind' => self::KIND]);
        $this->storeContent($zone, 'fr_FR', ['published_at' => '2026-03-04 10:20:30', 'published_html' => '']);

        self::assertSame('', $this->contentRows()->publishedHtmlOfKind('fr_FR', 2, self::KIND));
    }

    public function testTheFirstZoneByIdAnswersAndASkippedOneDoesNotHideTheNext(): void
    {
        $first = $this->storePage(['model' => 2, 'content_kind' => self::KIND]);
        $second = $this->storePage(['model' => 2, 'content_kind' => self::KIND]);
        $third = $this->storePage(['model' => 2, 'content_kind' => self::KIND]);
        // Stored out of order of the ids: neither the order of storing nor of the languages decides.
        $this->storeContent($third, 'fr_FR', ['published_at' => '2026-03-04 10:20:30', 'published_html' => '<p>third</p>']);
        $this->storeContent($second, 'fr_FR', ['published_at' => '2026-03-04 10:20:30', 'published_html' => '<p>second</p>']);
        $this->storeContent($first, 'fr_FR', ['draft_html' => '<p>first, not published</p>']);

        self::assertSame('<p>second</p>', $this->contentRows()->publishedHtmlOfKind('fr_FR', 2, self::KIND));

        $this->storeContent($first, 'en_US', ['published_at' => '2026-03-04 10:20:30', 'published_html' => '<p>first en</p>']);

        self::assertSame('<p>first en</p>', $this->contentRows()->publishedHtmlOfKind('en_US', 2, self::KIND));

        $this->storeContent($third, 'de_DE', ['published_at' => '2026-03-04 10:20:30', 'published_html' => '<p>third de</p>']);
        $this->storeContent($second, 'de_DE', ['published_at' => '2026-03-04 10:20:30', 'published_html' => '<p>second de</p>']);
        $this->storeContent($first, 'de_DE', ['published_at' => '2026-03-04 10:20:30', 'published_html' => '<p>first de</p>']);

        self::assertSame('<p>first de</p>', $this->contentRows()->publishedHtmlOfKind('de_DE', 2, self::KIND), 'The lowest id answers.');
    }

    public function testAZoneWithADateButNoHtmlReadsNull(): void
    {
        $zone = $this->storePage(['model' => 2, 'content_kind' => self::KIND]);
        $this->storeContent($zone, 'fr_FR', ['published_at' => '2026-03-04 10:20:30']);

        self::assertNull($this->contentRows()->publishedHtmlOfKind('fr_FR', 2, self::KIND));
    }

    public function testThePagesWithAPublicationDateInALanguageAreReadTogether(): void
    {
        $online = $this->storePage();
        $draft = $this->storePage();
        $otherLanguage = $this->storePage();
        $noRow = $this->storePage();
        $noHtml = $this->storePage();
        $this->storeContent($online, 'fr_FR', ['published_at' => '2026-03-04 10:20:30', 'published_html' => '<p>x</p>']);
        $this->storeContent($draft, 'fr_FR', ['draft_html' => '<p>y</p>']);
        $this->storeContent($otherLanguage, 'en_US', ['published_at' => '2026-03-04 10:20:30', 'published_html' => '<p>z</p>']);
        $this->storeContent($noHtml, 'fr_FR', ['published_at' => '2026-03-04 10:20:30']);

        self::assertSame([$online, $noHtml], $this->contentRows()->publishedAmong([$noRow, $noHtml, $otherLanguage, $draft, $online, $online], 'fr_FR'), 'A date, whatever the HTML, ascending, once.');
        self::assertSame([$otherLanguage], $this->contentRows()->publishedAmong([$online, $otherLanguage], 'en_US'));
        self::assertSame([], $this->contentRows()->publishedAmong([], 'fr_FR'));
        self::assertSame([], $this->contentRows()->publishedAmong([$draft, $noRow], 'fr_FR'));
    }
}
