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

use OpenStudio\CmsBundle\Page\Storage\PageReportRows;
use OpenStudio\CmsBundle\Partial\Catalogue\PickableItem;

/**
 * The contract of the reports over the pages (lot J3e), written once and run with each adapter: where a text is found
 * in the documents and the published HTML, the pages a visitor reaches, the translations with their source, the
 * counts of what is online, the pages written last and the pages a field offers.
 *
 * The tables hold the pages of other cases, so each case marks what it stores (a text of its own, a language of its
 * own) and reads its own rows only, or compares a count before and after. A text is found the way the column compares
 * it (no case, no accent), an order is the one of the collation of the column: a case where the order of the bytes is
 * not that order proves the database sorts it.
 */
trait PageReportRowsContract
{
    private const string ASKED = 'zz_ZZ';

    abstract protected function pageReportRows(): PageReportRows;

    /**
     * @param array<string, int|string|null> $columns
     */
    abstract protected function storePage(array $columns = []): int;

    /**
     * @param array<string, int|string|null> $columns
     */
    abstract protected function storeTexts(int $pageId, string $locale, array $columns): void;

    /**
     * Stores the content of a page in a language, by column name of `cms_page_content`, dates as `Y-m-d H:i:s`.
     *
     * @param array<string, int|string|null> $columns
     */
    abstract protected function storeContent(int $pageId, string $locale, array $columns): void;

    /** The language the host reads when nothing says which. */
    abstract protected function defaultLocale(): string;

    public function testTheDocumentsHoldingATextAreThoseOfThePagesOutOfTheBinByPageThenLanguage(): void
    {
        $mark = 'doc-'.uniqid();
        $draft = $this->storePage();
        $online = $this->storePage();
        $binned = $this->storePage(['deleted_at' => '2026-01-01 00:00:00']);
        $model = $this->storePage(['model' => 1]);
        $neither = $this->storePage();
        $this->storeContent($online, 'fr_FR', ['published_document' => '{"x":"'.$mark.'"}', 'draft_document' => '{"x":"other"}']);
        $this->storeContent($draft, 'fr_FR', ['draft_document' => '{"x":"'.$mark.'"}']);
        $this->storeContent($draft, 'en_US', ['draft_document' => '{"x":"'.$mark.'"}', 'published_document' => '{"x":"other"}']);
        $this->storeContent($binned, 'fr_FR', ['draft_document' => $mark]);
        $this->storeContent($model, 'fr_FR', ['draft_document' => $mark]);
        $this->storeContent($neither, 'fr_FR', ['draft_document' => '{"x":"nothing"}']);
        $this->storeContent($neither, 'en_US', []);

        $found = $this->pageReportRows()->documentsHolding($mark);

        self::assertSame([[$draft, 'en_US'], [$draft, 'fr_FR'], [$online, 'fr_FR'], [$model, 'fr_FR']], array_map(static fn ($row): array => [$row->pageId, $row->locale], $found), 'By page, then language; the bin is out, a model is in.');
        self::assertSame('{"x":"'.$mark.'"}', $found[0]->draftDocument);
        self::assertSame('{"x":"other"}', $found[0]->publishedDocument);
        self::assertNull($found[1]->publishedDocument, 'A side that holds none is null.');
        self::assertSame([], $this->pageReportRows()->documentsHolding('doc-'.uniqid('none')));
    }

    public function testATextIsLookedForAsItIsWildcardsIncluded(): void
    {
        $mark = uniqid('wild');
        $page = $this->storePage();
        $this->storeContent($page, 'fr_FR', ['draft_document' => '{"x":"'.$mark.'100%_ and a\\b"}']);
        $this->storeContent($page, 'en_US', ['draft_document' => '{"x":"'.$mark.'100xx and aXb"}']);

        self::assertSame(['fr_FR'], $this->localesOf($this->pageReportRows()->documentsHolding($mark.'100%_'), $page), 'The percent and the underscore are characters, not wildcards.');
        self::assertSame(['fr_FR'], $this->localesOf($this->pageReportRows()->documentsHolding('and a\\b'), $page), 'The backslash too.');
        self::assertSame(['en_US', 'fr_FR'], $this->localesOf($this->pageReportRows()->documentsHolding(strtoupper($mark)), $page), 'No case, as the column compares.');
        self::assertSame(['en_US', 'fr_FR'], $this->localesOf($this->pageReportRows()->documentsHolding($mark.'100'), $page));

        $accented = $this->storePage();
        $this->storeContent($accented, 'fr_FR', ['draft_document' => '{"x":"'.$mark.' Écrit"}']);

        self::assertSame(['fr_FR'], $this->localesOf($this->pageReportRows()->documentsHolding($mark.' ecrit'), $accented), 'No accent either.');
    }

    public function testTheContentOfEveryPageOutOfTheBinIsReadWithItsColumnsByPageThenLanguage(): void
    {
        $first = $this->storePage();
        $second = $this->storePage();
        $binned = $this->storePage(['deleted_at' => '2026-01-01 00:00:00']);
        $model = $this->storePage(['model' => 1]);
        // Stored in the reverse of the order they must come in.
        $this->storeContent($second, 'en_US', ['draft_document' => 'doc-b-en']);
        $this->storeContent($first, 'fr_FR', [
            'draft_document' => 'doc-a-fr',
            'draft_html' => '<p>draft</p>',
            'published_document' => 'pub-a-fr',
            'published_html' => '<p>published</p>',
            'published_at' => '2026-03-04 10:20:30',
            'draft_updated_by' => 3,
            'draft_version' => 4,
            'draft_provenance' => '{"a":1}',
            'published_provenance' => '{"b":2}',
            'translated_from' => 'en_US',
            'source_fingerprint' => 'abc',
            'created_at' => '2026-01-02 03:04:05',
            'updated_at' => '2026-02-03 04:05:06',
        ]);
        $this->storeContent($first, 'en_US', ['draft_document' => 'doc-a-en']);
        $this->storeContent($binned, 'fr_FR', ['draft_document' => 'doc-binned']);
        $this->storeContent($model, 'fr_FR', ['draft_document' => 'doc-model']);

        $rows = array_values(array_filter($this->pageReportRows()->contentsOutOfTheBin(), static fn ($row): bool => \in_array($row->pageId, [$first, $second, $binned, $model], true)));

        self::assertSame([[$first, 'en_US'], [$first, 'fr_FR'], [$second, 'en_US'], [$model, 'fr_FR']], array_map(static fn ($row): array => [$row->pageId, $row->locale], $rows), 'By page, then language (not by language, then page); the bin is out, a model is in.');
        $content = $rows[1];
        self::assertSame('doc-a-fr', $content->draftDocument);
        self::assertSame('<p>draft</p>', $content->draftHtml);
        self::assertSame('pub-a-fr', $content->publishedDocument);
        self::assertSame('<p>published</p>', $content->publishedHtml);
        self::assertEquals(new \DateTimeImmutable('2026-03-04 10:20:30'), $content->publishedAt);
        self::assertSame(3, $content->draftUpdatedBy);
        self::assertSame(4, $content->draftVersion);
        self::assertSame('{"a":1}', $content->draftProvenance);
        self::assertSame('{"b":2}', $content->publishedProvenance);
        self::assertSame('en_US', $content->translatedFrom);
        self::assertSame('abc', $content->sourceFingerprint);
        self::assertEquals(new \DateTimeImmutable('2026-01-02 03:04:05'), $content->createdAt);
        self::assertEquals(new \DateTimeImmutable('2026-02-03 04:05:06'), $content->updatedAt);
        self::assertNull($rows[0]->draftHtml);
        self::assertNull($rows[0]->publishedAt);
        self::assertNull($rows[0]->draftUpdatedBy);
    }

    public function testTheDocumentsOfEveryPageOutOfTheBinAreReadByPageThenLanguage(): void
    {
        $first = $this->storePage();
        $second = $this->storePage();
        $binned = $this->storePage(['deleted_at' => '2026-01-01 00:00:00']);
        $model = $this->storePage(['model' => 1]);
        $this->storeContent($model, 'fr_FR', ['draft_document' => 'Dmodel']);
        $this->storeContent($second, 'fr_FR', ['draft_document' => 'D2fr']);
        $this->storeContent($first, 'fr_FR', ['draft_document' => 'D1fr', 'published_document' => 'P1fr']);
        $this->storeContent($first, 'en_US', ['published_document' => 'P1en']);
        $this->storeContent($binned, 'fr_FR', ['draft_document' => 'Dbin']);

        $mine = array_values(array_filter($this->pageReportRows()->documents(), static fn ($row): bool => \in_array($row->pageId, [$first, $second, $binned, $model], true)));

        self::assertSame([[$first, 'en_US', null, 'P1en'], [$first, 'fr_FR', 'D1fr', 'P1fr'], [$second, 'fr_FR', 'D2fr', null], [$model, 'fr_FR', 'Dmodel', null]], array_map(static fn ($row): array => [$row->pageId, $row->locale, $row->draftDocument, $row->publishedDocument], $mine));
    }

    public function testThePublishedHtmlHoldingAWordIsThatOfThePagesOutOfTheBinWithAPublicationDate(): void
    {
        $mark = 'Word'.bin2hex(random_bytes(4));
        $live = $this->storePage();
        $binned = $this->storePage(['deleted_at' => '2026-01-01 00:00:00']);
        $this->storeContent($live, 'fr_FR', ['published_html' => '<p>'.$mark.'</p>', 'published_at' => '2026-03-04 10:20:30']);
        $this->storeContent($live, 'en_US', ['published_html' => '<p>Other'.strtolower($mark).'</p>', 'published_at' => '2026-03-04 10:20:30']);
        $this->storeContent($live, 'es_ES', ['published_html' => '<p>'.$mark.'</p>']);
        $this->storeContent($binned, 'fr_FR', ['published_html' => '<p>'.$mark.'</p>', 'published_at' => '2026-03-04 10:20:30']);
        $later = $this->storePage();
        $this->storeContent($later, 'fr_FR', ['published_html' => '<p>'.$mark.'</p>', 'published_at' => '2026-03-04 10:20:30']);

        $found = $this->pageReportRows()->publishedHtmlHolding([$mark, 'AnotherWord'.$mark, substr($mark, 0, 10)]);

        self::assertSame([[$live, 'en_US'], [$live, 'fr_FR'], [$later, 'fr_FR']], array_map(static fn ($row): array => [$row->pageId, $row->locale], $found), 'By page, then language; not the language with no date, not the bin; no case; a row once whatever the number of words it holds.');
        self::assertSame('<p>'.$mark.'</p>', $found[1]->html);
        self::assertSame([], $this->pageReportRows()->publishedHtmlHolding([]));
    }

    public function testThePagesAVisitorReachesAreThoseVisibleOutOfTheBinInsideTheirWindow(): void
    {
        $mark = 'reach'.bin2hex(random_bytes(3));
        $html = '<p>'.$mark.'</p><img src="/a.jpg" alt="">';
        $at = ['published_html' => $html, 'published_at' => '2026-03-04 10:20:30'];
        $open = $this->storePage();
        $inWindow = $this->storePage(['publish_at' => '2026-06-15 11:59:59', 'unpublish_at' => '2026-06-15 12:00:01']);
        $notYet = $this->storePage(['publish_at' => '2026-06-15 12:00:01']);
        $gone = $this->storePage(['unpublish_at' => '2026-06-15 12:00:00']);
        $onTheStart = $this->storePage(['publish_at' => '2026-06-15 12:00:00']);
        $hidden = $this->storePage(['visible' => 0]);
        $binned = $this->storePage(['deleted_at' => '2026-01-01 00:00:00']);
        $model = $this->storePage(['model' => 1]);
        $link = $this->storePage();
        $plain = $this->storePage();
        $unpublished = $this->storePage();
        $nullHtml = $this->storePage();

        foreach ([$open, $inWindow, $notYet, $gone, $onTheStart, $hidden, $binned, $model] as $id) {
            $this->storeContent($id, 'fr_FR', $at);
        }

        $this->storeContent($open, 'en_US', $at);
        $this->storeContent($link, 'fr_FR', ['published_html' => '<A href="/x">'.$mark.'</A>', 'published_at' => '2026-03-04 10:20:30']);
        $this->storeContent($plain, 'fr_FR', ['published_html' => '<p>'.$mark.'</p>', 'published_at' => '2026-03-04 10:20:30']);
        $this->storeContent($unpublished, 'fr_FR', ['published_html' => $html]);
        $this->storeContent($nullHtml, 'fr_FR', ['published_at' => '2026-03-04 10:20:30']);

        $now = new \DateTimeImmutable('2026-06-15 12:00:00');
        $all = $this->pageReportRows()->publishedHtmlWithImagesOrLinks($now, 0, 100000);
        $mine = [$open, $inWindow, $notYet, $gone, $onTheStart, $hidden, $binned, $model, $link, $plain, $unpublished, $nullHtml];
        $found = array_values(array_filter($all, static fn ($row): bool => \in_array($row->pageId, $mine, true)));

        self::assertSame([[$open, 'en_US'], [$open, 'fr_FR'], [$inWindow, 'fr_FR'], [$onTheStart, 'fr_FR'], [$link, 'fr_FR']], array_map(static fn ($row): array => [$row->pageId, $row->locale], $found), 'The window opens at its start and closes at its end; a link counts as an image; the A of a tag is any case.');
        self::assertSame($html, $found[0]->html);

        $page = $this->pageReportRows()->publishedHtmlWithImagesOrLinks($now, 1, 2);

        self::assertEquals(\array_slice($all, 1, 2), $page, 'Rows from the offset, as many as the limit.');
        self::assertSame([], $this->pageReportRows()->publishedHtmlWithImagesOrLinks($now, \count($all), 5));

        $later = array_map(static fn ($row): int => $row->pageId, $this->pageReportRows()->publishedHtmlWithImagesOrLinks(new \DateTimeImmutable('2026-06-15 12:00:01'), 0, 100000));

        self::assertContains($notYet, $later, 'Another instant, another window: the page that opens now is reached,');
        self::assertNotContains($inWindow, $later, 'and the one that closes now is not.');
    }

    public function testTheTranslatedRowsComeWithTheDraftAndTheHeaderOfTheirSource(): void
    {
        $translated = $this->storePage();
        $second = $this->storePage();
        $binned = $this->storePage(['deleted_at' => '2026-01-01 00:00:00']);
        $model = $this->storePage(['model' => 1]);
        $noDraft = $this->storePage();
        $noSource = $this->storePage();
        $this->storeTexts($translated, 'fr_FR', ['title' => 'Titre', 'chapo' => 'Chapô', 'description' => null, 'og_title' => 'OG', 'og_description' => 'OGD']);
        $this->storeTexts($translated, 'en_US', ['title' => 'Other title']);

        foreach ([$translated, $second, $binned, $model] as $id) {
            $this->storeContent($id, 'fr_FR', ['draft_document' => '{"sections":[],"id":'.$id.'}']);
            $this->storeContent($id, 'en_US', ['translated_from' => 'fr_FR', 'source_fingerprint' => 'fp'.$id]);
        }

        $this->storeContent($translated, 'es_ES', ['translated_from' => 'fr_FR', 'source_fingerprint' => 'fpes']);
        $this->storeContent($noDraft, 'fr_FR', []);
        $this->storeContent($noDraft, 'en_US', ['translated_from' => 'fr_FR', 'source_fingerprint' => 'fp']);
        $this->storeContent($noSource, 'en_US', ['translated_from' => 'fr_FR', 'source_fingerprint' => 'fp']);
        $this->storeContent($second, 'es_ES', ['translated_from' => 'fr_FR']);
        $ids = [$translated, $second, $binned, $model, $noDraft, $noSource];

        $rows = $this->pageReportRows()->translatedWithSource(null, $ids);

        self::assertSame([[$translated, 'en_US'], [$translated, 'es_ES'], [$second, 'en_US']], array_map(static fn ($row): array => [$row->pageId, $row->locale], $rows), 'Live ordinary pages, a source with a draft, a fingerprint; by page then language.');
        self::assertSame('fr_FR', $rows[0]->translatedFrom);
        self::assertSame('fp'.$translated, $rows[0]->sourceFingerprint);
        self::assertSame('{"sections":[],"id":'.$translated.'}', $rows[0]->sourceDraft);
        self::assertSame(['title' => 'Titre', 'chapo' => 'Chapô', 'description' => null, 'og_title' => 'OG', 'og_description' => 'OGD'], $rows[0]->sourceHeader, 'The header of the language it was written from.');
        self::assertSame(['title' => null, 'chapo' => null, 'description' => null, 'og_title' => null, 'og_description' => null], $rows[2]->sourceHeader, 'A source with no texts has a header of nulls.');
        self::assertSame([[$translated, 'es_ES']], array_map(static fn ($row): array => [$row->pageId, $row->locale], $this->pageReportRows()->translatedWithSource('es_ES', $ids)));
        self::assertSame([], $this->pageReportRows()->translatedWithSource(null, []));
        self::assertContains($second, array_map(static fn ($row): int => $row->pageId, $this->pageReportRows()->translatedWithSource('en_US', null)));
        self::assertSame([[$second, 'en_US']], array_map(static fn ($row): array => [$row->pageId, $row->locale], $this->pageReportRows()->translatedWithSource('en_US', [$second, $binned])));
    }

    public function testThePublishedCountsAreThoseOfTheLivePagesWithAPublicationDate(): void
    {
        $locale = 'zq_ZQ';
        $pagesBefore = $this->pageReportRows()->publishedPageCount();
        $both = $this->storePage();
        $one = $this->storePage();
        $model = $this->storePage(['model' => 1]);
        $binned = $this->storePage(['deleted_at' => '2026-01-01 00:00:00']);
        $draft = $this->storePage();
        $published = ['published_at' => '2026-03-04 10:20:30'];
        $this->storeContent($both, $locale, $published);
        $this->storeContent($both, 'fr_FR', $published);
        $this->storeContent($one, $locale, $published);
        $this->storeContent($model, $locale, $published);
        $this->storeContent($binned, $locale, $published);
        $this->storeContent($draft, $locale, ['draft_document' => 'x']);

        self::assertSame($pagesBefore + 2, $this->pageReportRows()->publishedPageCount(), 'A page counts once, whatever its languages.');
        self::assertSame(2, $this->pageReportRows()->publishedCountsByLocale()[$locale] ?? 0);
        self::assertArrayNotHasKey('qz_QZ', $this->pageReportRows()->publishedCountsByLocale(), 'A language with none is absent.');
    }

    public function testThePagesWrittenLastAreTheLiveOrdinaryOnesByTheDateOfTheirRow(): void
    {
        $older = $this->storePage(['updated_at' => '2037-01-03 10:00:00']);
        $tiedLow = $this->storePage(['updated_at' => '2037-01-05 10:00:00']);
        $tiedHigh = $this->storePage(['updated_at' => '2037-01-05 10:00:00']);
        $this->storePage(['updated_at' => '2037-02-01 10:00:00', 'deleted_at' => '2026-01-01 00:00:00']);
        $this->storePage(['updated_at' => '2037-02-02 10:00:00', 'model' => 1]);
        $this->storeTexts($tiedHigh, self::ASKED, ['title' => 'Dernière']);
        $this->storeTexts($older, 'fr_FR', ['title' => 'Only French']);

        $last = $this->pageReportRows()->lastChanged(self::ASKED, 3);

        self::assertSame([$tiedHigh, $tiedLow, $older], array_map(static fn ($page): int => $page->id, $last), 'The last first, then the highest id; neither the bin nor the models.');
        self::assertSame(['Dernière', null, null], array_map(static fn ($page): ?string => $page->title, $last), 'The title in the language, nothing else.');
        self::assertSame('2037-01-05 10:00:00', $last[0]->updatedAt?->format('Y-m-d H:i:s'));
        self::assertCount(1, $this->pageReportRows()->lastChanged(self::ASKED, 1));
    }

    public function testThePickablePagesAreFoundByTheirTitleOrTheOnesAboveInTheOrderOfTheTree(): void
    {
        $mark = 'Pick'.bin2hex(random_bytes(3));
        $root = $this->storePage(['position' => 5]);
        $child = $this->storePage(['parent' => $root, 'position' => 2, 'visible' => 0]);
        $first = $this->storePage(['parent' => $root, 'position' => 1]);
        $grandChild = $this->storePage(['parent' => $child]);
        $binned = $this->storePage(['parent' => $root, 'deleted_at' => '2026-01-01 00:00:00']);
        $model = $this->storePage(['parent' => $root, 'model' => 1]);
        $this->storeTexts($root, self::ASKED, ['title' => $mark.' Root']);
        $this->storeTexts($child, self::ASKED, ['title' => 'Second']);
        $this->storeTexts($first, self::ASKED, ['title' => '  First  ']);
        $this->storeTexts($grandChild, self::ASKED, ['title' => 'Leaf']);
        $this->storeTexts($binned, self::ASKED, ['title' => 'Binned']);
        $this->storeTexts($model, self::ASKED, ['title' => 'Model']);

        $found = $this->pageReportRows()->pickable($mark, self::ASKED, [], 20);

        self::assertSame([$root, $first, $child, $grandChild], array_map(static fn (PickableItem $item): int => $item->id, $found), 'Each page under its parent, by position; neither the bin nor the models.');
        self::assertSame($mark.' Root', $found[0]->name);
        self::assertSame('First ('.$mark.' Root)', $found[1]->name);
        self::assertSame('First', $found[1]->label);
        self::assertSame($mark.' Root', $found[1]->path);
        self::assertTrue($found[1]->online);
        self::assertFalse($found[2]->online, 'A page that is not visible is offline.');
        self::assertFalse($found[2]->binned);
        self::assertSame('Leaf ('.$mark.' Root › Second)', $found[3]->name);
        self::assertNull($found[0]->path, 'A page of the root has no path.');
        self::assertSame(4, $this->pageReportRows()->countPickable($mark, self::ASKED, []));
        self::assertSame([$root, $first], array_map(static fn (PickableItem $item): int => $item->id, $this->pageReportRows()->pickable($mark, self::ASKED, [$child, $grandChild], 20)), 'The pages left out are not offered.');
        self::assertSame(2, $this->pageReportRows()->countPickable($mark, self::ASKED, [$child, $grandChild]));
        self::assertSame([$root, $first], array_map(static fn (PickableItem $item): int => $item->id, $this->pageReportRows()->pickable($mark, self::ASKED, [], 2)), 'The first ones only.');
        self::assertSame(4, $this->pageReportRows()->countPickable($mark, self::ASKED, []), 'The count is the one before the cut.');
        self::assertSame([$root, $first, $child, $grandChild], array_map(static fn (PickableItem $item): int => $item->id, $this->pageReportRows()->pickable(strtolower($mark), self::ASKED, [], 20)), 'No case, as the column compares.');
        self::assertSame([], $this->pageReportRows()->pickable($mark.'%', self::ASKED, [], 20), 'The percent is a character.');
        self::assertSame([], $this->pageReportRows()->pickable($mark.' Roo_', self::ASKED, [], 20), 'The underscore too.');
    }

    public function testSiblingsAreOrderedAsTheColumnSortsTheirTitles(): void
    {
        $mark = 'Sort'.bin2hex(random_bytes(3));
        $root = $this->storePage();
        $zebra = $this->storePage(['parent' => $root]);
        $star = $this->storePage(['parent' => $root]);
        $bee = $this->storePage(['parent' => $root]);
        $untitled = $this->storePage(['parent' => $root]);
        $this->storeTexts($root, self::ASKED, ['title' => $mark]);
        $this->storeTexts($zebra, self::ASKED, ['title' => 'zèbre']);
        $this->storeTexts($star, self::ASKED, ['title' => 'Étoile']);
        $this->storeTexts($bee, self::ASKED, ['title' => 'Abeille']);

        $ids = array_map(static fn (PickableItem $item): int => $item->id, $this->pageReportRows()->pickable($mark, self::ASKED, [], 20));

        self::assertSame([$root, $bee, $star, $zebra, $untitled], $ids, 'Abeille, Étoile, zèbre: not the order of the bytes; the page with no title last.');
    }

    public function testAPageWithNoTitleInTheLanguageIsNamedByAnotherOneOrByItsNumber(): void
    {
        $mark = 'Name'.bin2hex(random_bytes(3));
        $default = $this->defaultLocale();
        $root = $this->storePage();
        $other = $this->storePage(['parent' => $root]);
        $both = $this->storePage(['parent' => $root]);
        $none = $this->storePage(['parent' => $root]);
        $this->storeTexts($root, self::ASKED, ['title' => $mark]);
        $this->storeTexts($other, 'es_ES', ['title' => 'Solo español']);
        $this->storeTexts($both, 'aa_AA', ['title' => 'Alphabetically first']);
        $this->storeTexts($both, $default, ['title' => 'Default language']);
        $this->storeTexts($none, self::ASKED, ['title' => '   ']);

        $byId = [];

        foreach ($this->pageReportRows()->pickable($mark, self::ASKED, [], 20) as $item) {
            $byId[$item->id] = $item;
        }

        self::assertSame('Solo español ['.substr('es_ES', 0, 2).'] ('.$mark.')', $byId[$other]->name, 'The title of another language, with its code after it.');
        self::assertSame('Default language ['.substr($default, 0, 2).'] ('.$mark.')', $byId[$both]->name, 'The default language before the others.');
        self::assertSame('#'.$none.' ('.$mark.')', $byId[$none]->name, 'A page with no title anywhere is named by its number.');
        self::assertSame($other, $this->pageReportRows()->pickable('Solo español', self::ASKED, [], 20)[0]->id, 'A page written in one language only is found by its title.');
    }

    public function testAPageIsFoundByItsNumberOnlyWhenItIsNotAModel(): void
    {
        $mark = 'One'.bin2hex(random_bytes(3));
        $root = $this->storePage();
        $binned = $this->storePage(['parent' => $root, 'deleted_at' => '2026-01-01 00:00:00', 'visible' => 0]);
        $model = $this->storePage(['model' => 1]);
        $this->storeTexts($root, self::ASKED, ['title' => $mark]);
        $this->storeTexts($binned, self::ASKED, ['title' => 'Gone']);
        $this->storeTexts($model, self::ASKED, ['title' => 'A model']);

        $item = $this->pageReportRows()->pickablePage($binned, self::ASKED);

        self::assertSame($binned, $item?->id);
        self::assertTrue($item->binned, 'A page in the bin is found, said to be in it.');
        self::assertFalse($item->online);
        self::assertSame('Gone ('.$mark.')', $item->name);
        self::assertNull($this->pageReportRows()->pickablePage($model, self::ASKED));
        self::assertNull($this->pageReportRows()->pickablePage(2147483000, self::ASKED));
    }

    /**
     * @param list<\OpenStudio\CmsBundle\Page\Storage\PageContentDocuments> $rows
     *
     * @return list<string>
     */
    private function localesOf(array $rows, int $pageId): array
    {
        return array_values(array_map(static fn ($row): string => $row->locale, array_filter($rows, static fn ($row): bool => $row->pageId === $pageId)));
    }
}
