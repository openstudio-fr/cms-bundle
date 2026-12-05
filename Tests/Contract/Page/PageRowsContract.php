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

use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\StoredPageTexts;
use OpenStudio\CmsBundle\Storage\StoredTime;

/**
 * The contract of the read of the pages (`cms_page`, `cms_page_i18n`), written once and run with each adapter: every
 * column read back as stored, dates as `DateTimeImmutable` in the time zone of PHP, the texts of a language alone,
 * a language without a row read as nulls, a text null never read as an empty one.
 *
 * The rows come from the test, by the means of each adapter (models, SQL, memory): the gestures of the port read.
 * Texts are compared with `assertSame`.
 */
trait PageRowsContract
{
    abstract protected function pageRows(): PageRows;

    /**
     * Stores a page whose columns are given, by column name, dates as `Y-m-d H:i:s`; the columns left out take the
     * defaults of the table. Gives its id.
     *
     * @param array<string, int|string|null> $columns
     */
    abstract protected function storePage(array $columns = []): int;

    /**
     * Stores the texts of a page in a language, by column name of `cms_page_i18n`.
     *
     * @param array<string, int|string|null> $columns
     */
    abstract protected function storeTexts(int $pageId, string $locale, array $columns): void;

    /** The id of a tag that exists. */
    abstract protected function aTag(): int;

    public function testAPageReadsBackWithEveryColumn(): void
    {
        $tag = $this->aTag();
        $id = $this->storePage([
            'parent' => 7,
            'position' => 3,
            'visible' => 0,
            'page_type' => 'article',
            'model' => 1,
            'content_kind' => 'zone',
            'title_band' => 1,
            'fields' => '{"a":1}',
            'image_id' => 12,
            'tag_id' => $tag,
            'publish_at' => '2026-03-04 10:20:30',
            'unpublish_at' => '2026-04-05 11:21:31',
            'deleted_at' => '2026-05-06 12:22:32',
            'created_by' => 4,
            'updated_by' => 5,
            'created_at' => '2026-01-02 03:04:05',
            'updated_at' => '2026-02-03 04:05:06',
        ]);

        $page = $this->pageRows()->find($id);

        self::assertNotNull($page);
        self::assertSame($id, $page->id);
        self::assertSame(7, $page->parent);
        self::assertSame(3, $page->position);
        self::assertSame(0, $page->visible);
        self::assertSame('article', $page->pageType);
        self::assertSame(1, $page->model);
        self::assertSame('zone', $page->contentKind);
        self::assertSame(1, $page->titleBand);
        self::assertSame('{"a":1}', $page->fields);
        self::assertSame(12, $page->imageId);
        self::assertSame($tag, $page->tagId);
        self::assertSame(4, $page->createdBy);
        self::assertSame(5, $page->updatedBy);
        self::assertSame('2026-03-04 10:20:30', $page->publishAt?->format(StoredTime::FORMAT));
        self::assertSame('2026-04-05 11:21:31', $page->unpublishAt?->format(StoredTime::FORMAT));
        self::assertSame('2026-05-06 12:22:32', $page->deletedAt?->format(StoredTime::FORMAT));
        self::assertSame('2026-01-02 03:04:05', $page->createdAt?->format(StoredTime::FORMAT));
        self::assertSame('2026-02-03 04:05:06', $page->updatedAt?->format(StoredTime::FORMAT));
    }

    public function testTheColumnsLeftOutTakeTheDefaultsOfTheTable(): void
    {
        $page = $this->pageRows()->find($this->storePage());

        self::assertNotNull($page);
        self::assertSame(0, $page->parent);
        self::assertSame(0, $page->position);
        self::assertSame(1, $page->visible);
        self::assertSame('default', $page->pageType);
        self::assertSame(0, $page->model);
        self::assertNull($page->contentKind);
        self::assertSame(1, $page->titleBand);
        self::assertNull($page->fields);
        self::assertNull($page->imageId);
        self::assertNull($page->tagId);
        self::assertNull($page->publishAt);
        self::assertNull($page->unpublishAt);
        self::assertNull($page->deletedAt);
        self::assertNull($page->createdBy);
        self::assertNull($page->updatedBy);
    }

    public function testTheFlagsOfAPageAreReadEachInItsOwnColumn(): void
    {
        $first = $this->storePage(['visible' => 0, 'model' => 0, 'title_band' => 1]);
        $second = $this->storePage(['visible' => 1, 'model' => 1, 'title_band' => 0]);

        self::assertSame([0, 0, 1], [$this->pageRows()->find($first)?->visible, $this->pageRows()->find($first)->model, $this->pageRows()->find($first)->titleBand]);
        self::assertSame([1, 1, 0], [$this->pageRows()->find($second)?->visible, $this->pageRows()->find($second)->model, $this->pageRows()->find($second)->titleBand]);
    }

    public function testTheRobotsFlagsOfALanguageAreReadEachInItsOwnColumn(): void
    {
        $id = $this->storePage();
        $this->storeTexts($id, 'fr_FR', ['noindex' => 1, 'nofollow' => 0]);
        $this->storeTexts($id, 'en_US', ['noindex' => 0, 'nofollow' => 1]);

        self::assertSame([1, 0], [$this->pageRows()->textsIn($id, 'fr_FR')->noindex, $this->pageRows()->textsIn($id, 'fr_FR')->nofollow]);
        self::assertSame([0, 1], [$this->pageRows()->textsIn($id, 'en_US')->noindex, $this->pageRows()->textsIn($id, 'en_US')->nofollow]);
    }

    public function testAPageThatDoesNotExistIsNotFound(): void
    {
        $id = $this->storePage();

        self::assertNull($this->pageRows()->find($id + 1000));
    }

    public function testEachPageReadsItsOwnRow(): void
    {
        $first = $this->storePage(['position' => 1, 'page_type' => 'first']);
        $second = $this->storePage(['position' => 2, 'page_type' => 'second']);

        self::assertSame('first', $this->pageRows()->find($first)?->pageType);
        self::assertSame('second', $this->pageRows()->find($second)?->pageType);
    }

    public function testSeveralPagesAreReadTogetherByTheirIdInTheOrderOfTheIds(): void
    {
        $first = $this->storePage(['position' => 1, 'page_type' => 'first']);
        $second = $this->storePage(['position' => 2, 'page_type' => 'second', 'visible' => 0]);
        $third = $this->storePage(['position' => 3, 'page_type' => 'third', 'model' => 1]);

        $pages = $this->pageRows()->findMany([$third, $first, $second]);

        self::assertSame([$first, $second, $third], array_keys($pages));
        self::assertEquals($this->pageRows()->find($first), $pages[$first]);
        self::assertEquals($this->pageRows()->find($second), $pages[$second]);
        self::assertEquals($this->pageRows()->find($third), $pages[$third]);
        self::assertSame('second', $pages[$second]->pageType);
        self::assertSame(0, $pages[$second]->visible);
        self::assertSame(1, $pages[$third]->model);
    }

    public function testAnIdTheTableDoesNotHoldIsLeftOutOfTheManyAndNoIdReadsNothing(): void
    {
        $id = $this->storePage();

        self::assertSame([$id], array_keys($this->pageRows()->findMany([$id + 1000, $id])));
        self::assertSame([], $this->pageRows()->findMany([$id + 1000]));
        self::assertSame([], $this->pageRows()->findMany([]));
    }

    public function testAPageInTheBinAndAnIdGivenTwiceAreReadOnceByTheMany(): void
    {
        $live = $this->storePage();
        $binned = $this->storePage(['deleted_at' => '2026-05-06 12:22:32']);

        $pages = $this->pageRows()->findMany([$binned, $live, $binned]);

        self::assertSame([$live, $binned], array_keys($pages));
        self::assertNull($pages[$live]->deletedAt);
        self::assertSame('2026-05-06 12:22:32', $pages[$binned]->deletedAt?->format(StoredTime::FORMAT));
    }

    public function testTheManyAreOrderedByTheTitleInTheLanguageAsTheColumnCollatesThenById(): void
    {
        $titles = ['zèbre', 'École', 'alpha', 'Beta', 'ecole', 'Fable ', null, 'fable'];
        $ids = [];

        foreach ($titles as $title) {
            $ids[] = $id = $this->storePage();
            $this->storeTexts($id, 'fr_FR', ['title' => $title]);
        }

        $noRow = $this->storePage();
        $this->storeTexts($noRow, 'en_US', ['title' => 'Only English']);
        [$zebra, $ecoleCapital, $alpha, $beta, $ecole, $fable, $untitled, $fableAgain] = $ids;

        $ordered = array_keys($this->pageRows()->findMany([...array_reverse($ids), $noRow], 'fr_FR'));

        // No case, no accent, no trailing space: a byte order would put "École" after "zèbre" and "Beta" before "alpha".
        // Two spellings of one word, and the pages with no title (first), by id.
        self::assertSame([$untitled, $noRow, $alpha, $beta, $ecoleCapital, $ecole, $fable, $fableAgain, $zebra], $ordered, 'No trailing space either: "Fable " and "fable" are one word.');
        self::assertSame([...$ids, $noRow], array_keys($this->pageRows()->findMany([$noRow, ...array_reverse($ids)])), 'Without a language, by id.');
    }

    public function testTheTitlesOfSeveralPagesAreReadInOneLanguageAlone(): void
    {
        $first = $this->storePage();
        $second = $this->storePage();
        $this->storeTexts($first, 'fr_FR', ['title' => 'Premier']);
        $this->storeTexts($first, 'en_US', ['title' => 'First']);
        $this->storeTexts($second, 'fr_FR', ['title' => 'Second']);

        self::assertSame([$first => 'Premier', $second => 'Second'], $this->pageRows()->titlesIn([$second, $first], 'fr_FR'));
        self::assertSame([$first => 'First', $second => null], $this->pageRows()->titlesIn([$first, $second], 'en_US'));
    }

    public function testATitleWrittenNullIsNotReadEmptyAndAnEmptyOneIsNotReadNullByTheMany(): void
    {
        $none = $this->storePage();
        $nullTitle = $this->storePage();
        $emptyTitle = $this->storePage();
        $this->storeTexts($nullTitle, 'fr_FR', ['title' => null, 'chapo' => 'Chapeau']);
        $this->storeTexts($emptyTitle, 'fr_FR', ['title' => '']);

        self::assertSame([$none => null, $nullTitle => null, $emptyTitle => ''], $this->pageRows()->titlesIn([$emptyTitle, $none, $nullTitle], 'fr_FR'));
    }

    public function testAnIdTheTableDoesNotHoldHasNoTitleAndNoIdReadsNothing(): void
    {
        $id = $this->storePage();
        $this->storeTexts($id, 'fr_FR', ['title' => 'Titre']);

        self::assertSame([$id => 'Titre'], $this->pageRows()->titlesIn([$id + 1000, $id, $id], 'fr_FR'));
        self::assertSame([], $this->pageRows()->titlesIn([], 'fr_FR'));
    }

    public function testTheTextsOfSeveralPagesAreReadInEveryLanguageByPageThenLanguage(): void
    {
        $first = $this->storePage();
        $second = $this->storePage();
        // The second page holds the language that sorts first, the first page two languages stored the other way round.
        $this->storeTexts($second, 'en_US', ['title' => 'Second']);
        $this->storeTexts($first, 'fr_FR', ['title' => 'Premier', 'slug' => 'premier', 'fixed_url' => '/p', 'chapo' => 'Chapo', 'noindex' => 1, 'og_image_id' => 5, 'translated_fields' => '{"a":1}']);
        $this->storeTexts($first, 'es_ES', ['title' => 'Primero', 'nofollow' => 1]);

        $texts = $this->pageRows()->textsOfPages([$second, $first, $first, $first + 100000]);

        self::assertSame([$first, $second], array_keys($texts), 'By page id (not by the first language met); an id the table does not hold is left out.');
        self::assertSame(['es_ES', 'fr_FR'], array_keys($texts[$first]), 'By language, whatever the order they were stored in.');
        self::assertSame(['en_US'], array_keys($texts[$second]), 'A language with no row is absent.');
        self::assertEquals(new StoredPageTexts('fr_FR', 'Premier', 'premier', '/p', 'Chapo', null, null, null, null, null, 5, null, null, 1, 0, '{"a":1}'), $texts[$first]['fr_FR']);
        self::assertEquals(new StoredPageTexts('es_ES', 'Primero', nofollow: 1), $texts[$first]['es_ES']);
        self::assertSame([], $this->pageRows()->textsOfPages([]));
    }

    public function testThePagesOutOfTheBinComeInTheOrderOfTheTree(): void
    {
        $a = $this->storePage(['position' => 5]);
        $b = $this->storePage(['position' => 1]);
        $c = $this->storePage(['position' => 1]);
        $binned = $this->storePage(['position' => 0, 'deleted_at' => '2026-05-06 12:22:32']);
        $underB = $this->storePage(['parent' => $b, 'position' => 7]);
        $underA = $this->storePage(['parent' => $a, 'position' => 9]);
        $own = [$a, $b, $c, $binned, $underB, $underA];

        $ids = array_values(array_filter(array_map(static fn ($page): int => $page->id, $this->pageRows()->inTreeOrder()), static fn (int $id): bool => \in_array($id, $own, true)));

        // By parent, then position, then id: a position alone would put the child of b (7) before the child of a (9).
        self::assertSame([$b, $c, $a, $underA, $underB], $ids, 'The bin is out.');
    }

    public function testThePagesShowingAnImageAreThoseOutOfTheBinByPageId(): void
    {
        $image = random_int(1000000, 8000000);
        $first = $this->storePage(['image_id' => $image]);
        $second = $this->storePage(['image_id' => $image + 1]);
        $third = $this->storePage(['image_id' => $image]);
        $binned = $this->storePage(['image_id' => $image, 'deleted_at' => '2026-05-06 12:22:32']);
        $this->storePage(['image_id' => $image + 2]);
        $this->storePage();

        $showing = $this->pageRows()->showing([$image + 1, $image, $image]);

        self::assertSame([$first, $second, $third], array_keys($showing), 'By page id, the bin is out.');
        self::assertSame([$first => $image, $second => $image + 1, $third => $image], $showing);
        self::assertArrayNotHasKey($binned, $showing);
        self::assertSame([], $this->pageRows()->showing([]));
    }

    public function testAPageInTheBinIsReadAsAnyOtherAndItsDateTellsIt(): void
    {
        $id = $this->storePage(['deleted_at' => '2026-05-06 12:22:32']);

        self::assertNotNull($this->pageRows()->find($id));
        self::assertNotNull($this->pageRows()->find($id)->deletedAt);
    }

    public function testTheDatesAreReadInTheTimeZoneOfPhp(): void
    {
        $zone = date_default_timezone_get();
        date_default_timezone_set('Asia/Tokyo');

        try {
            $id = $this->storePage(['publish_at' => '2026-03-04 10:20:30']);
            $date = $this->pageRows()->find($id)?->publishAt;

            self::assertNotNull($date);
            self::assertSame('Asia/Tokyo', $date->getTimezone()->getName());
            self::assertSame('2026-03-04 10:20:30', $date->format(StoredTime::FORMAT));
        } finally {
            date_default_timezone_set($zone);
        }
    }

    public function testTheTextsAreReadByLanguage(): void
    {
        $id = $this->storePage();
        $this->storeTexts($id, 'fr_FR', [
            'title' => 'Titre',
            'slug' => 'titre',
            'fixed_url' => 'adresse-fixe',
            'chapo' => 'Chapeau',
            'description' => 'Description',
            'meta_title' => 'Titre meta',
            'meta_description' => 'Description meta',
            'og_title' => 'Titre social',
            'og_description' => 'Description sociale',
            'og_image_id' => 21,
            'twitter_card' => 'summary',
            'canonical' => 'https://example.test/titre',
            'noindex' => 1,
            'nofollow' => 1,
            'translated_fields' => '{"b":"c"}',
        ]);
        $this->storeTexts($id, 'en_US', ['title' => 'Title', 'chapo' => 'Summary']);

        $texts = $this->pageRows()->textsIn($id, 'fr_FR');

        self::assertSame('fr_FR', $texts->locale);
        self::assertSame('Titre', $texts->title);
        self::assertSame('titre', $texts->slug);
        self::assertSame('adresse-fixe', $texts->fixedUrl);
        self::assertSame('Chapeau', $texts->chapo);
        self::assertSame('Description', $texts->description);
        self::assertSame('Titre meta', $texts->metaTitle);
        self::assertSame('Description meta', $texts->metaDescription);
        self::assertSame('Titre social', $texts->ogTitle);
        self::assertSame('Description sociale', $texts->ogDescription);
        self::assertSame(21, $texts->ogImageId);
        self::assertSame('summary', $texts->twitterCard);
        self::assertSame('https://example.test/titre', $texts->canonical);
        self::assertSame(1, $texts->noindex);
        self::assertSame(1, $texts->nofollow);
        self::assertSame('{"b":"c"}', $texts->translatedFields);

        $english = $this->pageRows()->textsIn($id, 'en_US');

        self::assertSame('Title', $english->title);
        self::assertSame('Summary', $english->chapo);
        self::assertNull($english->slug);
        self::assertNull($english->description);
        self::assertNull($english->ogImageId);
        self::assertSame(0, $english->noindex);
        self::assertSame(0, $english->nofollow);
    }

    public function testALanguageWithoutARowReadsAsNullsWhateverTheOthersHold(): void
    {
        $id = $this->storePage();
        $this->storeTexts($id, 'fr_FR', ['title' => 'Titre', 'chapo' => 'Chapeau', 'noindex' => 1, 'nofollow' => 1]);

        self::assertEquals(new StoredPageTexts('de_DE'), $this->pageRows()->textsIn($id, 'de_DE'));
        self::assertSame('de_DE', $this->pageRows()->textsIn($id, 'de_DE')->locale);
        self::assertNull($this->pageRows()->textsIn($id, 'de_DE')->title);
        self::assertSame(0, $this->pageRows()->textsIn($id, 'de_DE')->noindex);
    }

    public function testThePageThatDoesNotExistHasNoTexts(): void
    {
        $id = $this->storePage();

        self::assertEquals(new StoredPageTexts('fr_FR'), $this->pageRows()->textsIn($id + 1000, 'fr_FR'));
    }

    public function testTheTextsOfAPageAreNeverThoseOfAnother(): void
    {
        $first = $this->storePage();
        $second = $this->storePage();
        $this->storeTexts($first, 'fr_FR', ['title' => 'Premier']);
        $this->storeTexts($second, 'fr_FR', ['title' => 'Second']);

        self::assertSame('Premier', $this->pageRows()->textsIn($first, 'fr_FR')->title);
        self::assertSame('Second', $this->pageRows()->textsIn($second, 'fr_FR')->title);
    }

    public function testATextWrittenNullIsNotReadEmptyAndAnEmptyOneIsNotReadNull(): void
    {
        $id = $this->storePage(['fields' => '']);
        $this->storeTexts($id, 'fr_FR', ['title' => null, 'chapo' => '', 'description' => '', 'slug' => null]);

        $texts = $this->pageRows()->textsIn($id, 'fr_FR');

        self::assertNull($texts->title);
        self::assertNull($texts->slug);
        self::assertSame('', $texts->chapo);
        self::assertSame('', $texts->description);
        self::assertSame('', $this->pageRows()->find($id)?->fields);
    }

    public function testALongTextIsReadWhole(): void
    {
        $long = str_repeat('Texte long. ', 9000);
        $id = $this->storePage(['fields' => $long]);
        $this->storeTexts($id, 'fr_FR', ['description' => $long, 'translated_fields' => $long]);

        self::assertSame($long, $this->pageRows()->find($id)?->fields);
        self::assertSame($long, $this->pageRows()->textsIn($id, 'fr_FR')->description);
        self::assertSame($long, $this->pageRows()->textsIn($id, 'fr_FR')->translatedFields);
    }

    public function testAnAccentedTextIsReadAsItWasStored(): void
    {
        $id = $this->storePage(['content_kind' => 'éé']);
        $this->storeTexts($id, 'fr_FR', ['title' => 'Été à Noël', 'canonical' => 'https://example.test/é']);

        self::assertSame('éé', $this->pageRows()->find($id)?->contentKind);
        self::assertSame('Été à Noël', $this->pageRows()->textsIn($id, 'fr_FR')->title);
        self::assertSame('https://example.test/é', $this->pageRows()->textsIn($id, 'fr_FR')->canonical);
    }

    public function testThePageIsLiveOnlyWhenVisibleOrdinaryAndInsideItsWindow(): void
    {
        $now = new \DateTimeImmutable('2026-06-01 12:00:00');
        $live = $this->storePage(['publish_at' => '2026-05-01 00:00:00', 'unpublish_at' => '2026-07-01 00:00:00']);
        $hidden = $this->storePage(['visible' => 0]);
        $model = $this->storePage(['model' => 1]);
        $zone = $this->storePage(['model' => 2]);
        $binned = $this->storePage(['deleted_at' => '2026-05-06 12:22:32']);
        $early = $this->storePage(['publish_at' => '2026-06-02 00:00:00']);
        $late = $this->storePage(['unpublish_at' => '2026-05-31 23:59:59']);
        $untilNow = $this->storePage(['unpublish_at' => '2026-06-01 12:00:00']);
        $fromNow = $this->storePage(['publish_at' => '2026-06-01 12:00:00']);

        self::assertTrue($this->pageRows()->find($live)?->isLive($now));
        self::assertFalse($this->pageRows()->find($hidden)?->isLive($now));
        self::assertFalse($this->pageRows()->find($model)?->isLive($now));
        self::assertFalse($this->pageRows()->find($zone)?->isLive($now));
        self::assertFalse($this->pageRows()->find($binned)?->isLive($now));
        self::assertFalse($this->pageRows()->find($early)?->isLive($now));
        self::assertFalse($this->pageRows()->find($late)?->isLive($now));
        self::assertFalse($this->pageRows()->find($untilNow)?->isLive($now), 'The page leaves at its removal date.');
        self::assertTrue($this->pageRows()->find($fromNow)?->isLive($now), 'The page comes at its publication date.');
    }
}
