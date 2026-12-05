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

use OpenStudio\CmsBundle\Page\Storage\ListedPage;
use OpenStudio\CmsBundle\Page\Storage\PageListingFilter;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Storage\StoredTime;

/**
 * The contract of the public lists of the pages (lot J1b), written once and run with each adapter: which pages a list
 * takes (out of the bin, visible, ordinary, published in the language), what comes with each, the filters, the
 * children of a level, the languages the sitemap lists and the next dates at which the pages online change.
 *
 * What is online at an instant is not the port's to say: it hands the dates over and StoredPage::isLive() decides, so
 * the cases that put a date at the boundary read the answer of that rule.
 */
trait PageListingContract
{
    abstract protected function pageRows(): PageRows;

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

    abstract protected function aTag(): int;

    public function testAPublishedPageIsListedWithItsRowItsTextsAndItsPublicationDate(): void
    {
        $tag = $this->aTag();
        $id = $this->aListedPage(['parent' => 4, 'position' => 2, 'page_type' => 'recipe-contract', 'tag_id' => $tag, 'image_id' => 8, 'fields' => '{"a":1}', 'publish_at' => '2026-01-01 00:00:00'], ['title' => 'Tarte', 'chapo' => 'Chapo', 'noindex' => 1, 'translated_fields' => '{"b":2}'], '2026-03-04 10:20:30');

        $listed = $this->listed('fr_FR', new PageListingFilter(pageType: 'recipe-contract'));

        self::assertCount(1, $listed);
        self::assertSame($id, $listed[0]->page->id);
        self::assertSame(4, $listed[0]->page->parent);
        self::assertSame(2, $listed[0]->page->position);
        self::assertSame('recipe-contract', $listed[0]->page->pageType);
        self::assertSame($tag, $listed[0]->page->tagId);
        self::assertSame(8, $listed[0]->page->imageId);
        self::assertSame('{"a":1}', $listed[0]->page->fields);
        self::assertSame('2026-01-01 00:00:00', $listed[0]->page->publishAt?->format(StoredTime::FORMAT));
        self::assertSame('fr_FR', $listed[0]->texts->locale);
        self::assertSame('Tarte', $listed[0]->texts->title);
        self::assertSame('Chapo', $listed[0]->texts->chapo);
        self::assertSame(1, $listed[0]->texts->noindex);
        self::assertSame('{"b":2}', $listed[0]->texts->translatedFields);
        self::assertSame('2026-03-04 10:20:30', $listed[0]->publishedAt?->format(StoredTime::FORMAT));
    }

    public function testAListedPageReadsBackWithEveryColumn(): void
    {
        $tag = $this->aTag();
        $id = $this->storePage([
            'parent' => 7,
            'position' => 3,
            'visible' => 1,
            'page_type' => 'columns-contract',
            'model' => 0,
            'content_kind' => 'kind-contract',
            'title_band' => 0,
            'fields' => '{"a":1}',
            'image_id' => 12,
            'tag_id' => $tag,
            'publish_at' => '2026-03-04 10:20:30',
            'unpublish_at' => '2036-04-05 11:21:31',
            'created_by' => 4,
            'updated_by' => 5,
            'created_at' => '2026-01-02 03:04:05',
            'updated_at' => '2026-02-03 04:05:06',
        ]);
        $this->storeTexts($id, 'fr_FR', [
            'title' => 'Titre',
            'slug' => 'slug-fr',
            'fixed_url' => 'fixe',
            'chapo' => 'Chapô',
            'description' => 'Description',
            'meta_title' => 'Méta titre',
            'meta_description' => 'Méta description',
            'og_title' => 'Titre social',
            'og_description' => 'Description sociale',
            'og_image_id' => 13,
            'twitter_card' => 'summary',
            'canonical' => 'https://example.test/fr',
            'noindex' => 1,
            'nofollow' => 0,
            'translated_fields' => '{"b":2}',
        ]);
        $this->storeContent($id, 'fr_FR', ['published_html' => '<p>x</p>', 'published_at' => '2026-05-06 12:22:32']);
        $other = $this->storePage(['page_type' => 'columns-contract', 'title_band' => 1, 'visible' => 1]);
        $this->storeTexts($other, 'fr_FR', ['noindex' => 0, 'nofollow' => 1]);
        $this->storeContent($other, 'fr_FR', ['published_html' => '<p>y</p>', 'published_at' => '2026-05-07 12:22:32']);

        $listed = $this->listed('fr_FR', new PageListingFilter(pageType: 'columns-contract'));

        self::assertCount(2, $listed);
        $page = $listed[0]->page;
        self::assertSame($id, $page->id);
        self::assertSame(7, $page->parent);
        self::assertSame(3, $page->position);
        self::assertSame(1, $page->visible);
        self::assertSame('columns-contract', $page->pageType);
        self::assertSame(0, $page->model);
        self::assertSame('kind-contract', $page->contentKind);
        self::assertSame(0, $page->titleBand);
        self::assertSame('{"a":1}', $page->fields);
        self::assertSame(12, $page->imageId);
        self::assertSame($tag, $page->tagId);
        self::assertSame(4, $page->createdBy);
        self::assertSame(5, $page->updatedBy);
        self::assertSame('2026-03-04 10:20:30', $page->publishAt?->format(StoredTime::FORMAT));
        self::assertSame('2036-04-05 11:21:31', $page->unpublishAt?->format(StoredTime::FORMAT));
        self::assertNull($page->deletedAt);
        self::assertSame('2026-01-02 03:04:05', $page->createdAt?->format(StoredTime::FORMAT));
        self::assertSame('2026-02-03 04:05:06', $page->updatedAt?->format(StoredTime::FORMAT));
        $texts = $listed[0]->texts;
        self::assertSame('Titre', $texts->title);
        self::assertSame('slug-fr', $texts->slug);
        self::assertSame('fixe', $texts->fixedUrl);
        self::assertSame('Chapô', $texts->chapo);
        self::assertSame('Description', $texts->description);
        self::assertSame('Méta titre', $texts->metaTitle);
        self::assertSame('Méta description', $texts->metaDescription);
        self::assertSame('Titre social', $texts->ogTitle);
        self::assertSame('Description sociale', $texts->ogDescription);
        self::assertSame(13, $texts->ogImageId);
        self::assertSame('summary', $texts->twitterCard);
        self::assertSame('https://example.test/fr', $texts->canonical);
        self::assertSame([1, 0], [$texts->noindex, $texts->nofollow]);
        self::assertSame('{"b":2}', $texts->translatedFields);
        self::assertSame('2026-05-06 12:22:32', $listed[0]->publishedAt?->format(StoredTime::FORMAT));
        self::assertSame([0, 1], [$listed[1]->texts->noindex, $listed[1]->texts->nofollow]);
        self::assertSame(1, $listed[1]->page->titleBand);
    }

    public function testThePublicationDateIsReadInTheTimeZoneOfPhp(): void
    {
        $zone = date_default_timezone_get();
        date_default_timezone_set('Asia/Tokyo');

        try {
            $this->aListedPage(['page_type' => 'zone-contract'], ['title' => 'T'], '2026-03-04 10:20:30');
            $listed = $this->listed('fr_FR', new PageListingFilter(pageType: 'zone-contract'));

            self::assertSame('Asia/Tokyo', $listed[0]->publishedAt?->getTimezone()->getName());
            self::assertSame('2026-03-04 10:20:30', $listed[0]->publishedAt->format(StoredTime::FORMAT));
        } finally {
            date_default_timezone_set($zone);
        }
    }

    public function testAPageInTheBinHiddenOrNotOrdinaryIsNotListed(): void
    {
        $type = 'excluded-contract';
        $kept = $this->aListedPage(['page_type' => $type], ['title' => 'Kept']);
        $this->aListedPage(['page_type' => $type, 'deleted_at' => '2026-05-06 12:22:32'], ['title' => 'Binned']);
        $this->aListedPage(['page_type' => $type, 'visible' => 0], ['title' => 'Hidden']);
        $this->aListedPage(['page_type' => $type, 'model' => 1], ['title' => 'Model']);
        $this->aListedPage(['page_type' => $type, 'model' => 2], ['title' => 'Zone']);

        self::assertSame([$kept], $this->idsOf($this->listed('fr_FR', new PageListingFilter(pageType: $type))));
    }

    public function testAPageIsListedOnlyInTheLanguagesItIsPublishedIn(): void
    {
        $type = 'languages-contract';
        $page = $this->storePage(['page_type' => $type]);
        $this->storeTexts($page, 'fr_FR', ['title' => 'Fr']);
        $this->storeTexts($page, 'en_US', ['title' => 'En']);
        $this->storeContent($page, 'fr_FR', ['published_html' => '<p>fr</p>', 'published_at' => '2026-03-04 10:20:30']);
        $this->storeContent($page, 'en_US', ['draft_html' => '<p>draft</p>']);
        $this->storeContent($page, 'de_DE', ['published_at' => '2026-03-04 10:20:30']);
        $this->storeContent($page, 'es_ES', ['published_html' => '<p>no date</p>']);

        self::assertSame([$page], $this->idsOf($this->listed('fr_FR', new PageListingFilter(pageType: $type))));
        self::assertSame([], $this->listed('en_US', new PageListingFilter(pageType: $type)), 'A draft only is not published.');
        self::assertSame([], $this->listed('de_DE', new PageListingFilter(pageType: $type)), 'A date without a HTML is not served.');
        self::assertSame([], $this->listed('es_ES', new PageListingFilter(pageType: $type)), 'A HTML without a date is not published.');
        self::assertSame([], $this->listed('it_IT', new PageListingFilter(pageType: $type)));
    }

    public function testAPageWithoutTextsInTheLanguageIsListedWithNullTexts(): void
    {
        $type = 'bare-contract';
        $page = $this->storePage(['page_type' => $type]);
        $this->storeContent($page, 'fr_FR', ['published_html' => '<p>x</p>', 'published_at' => '2026-03-04 10:20:30']);
        $this->storeTexts($page, 'en_US', ['title' => 'Only English']);

        $listed = $this->listed('fr_FR', new PageListingFilter(pageType: $type));

        self::assertCount(1, $listed);
        self::assertSame('fr_FR', $listed[0]->texts->locale);
        self::assertNull($listed[0]->texts->title);
        self::assertSame(0, $listed[0]->texts->noindex);
    }

    public function testTheTextsAreThoseOfTheLanguageAsked(): void
    {
        $type = 'texts-contract';
        $page = $this->aListedPage(['page_type' => $type], ['title' => 'Titre', 'chapo' => 'Chapô fr']);
        $this->storeTexts($page, 'en_US', ['title' => 'Title', 'chapo' => 'Lead en']);
        $this->storeContent($page, 'en_US', ['published_html' => '<p>en</p>', 'published_at' => '2026-04-05 10:20:30']);

        $fr = $this->listed('fr_FR', new PageListingFilter(pageType: $type));
        $en = $this->listed('en_US', new PageListingFilter(pageType: $type));

        self::assertSame('Titre', $fr[0]->texts->title);
        self::assertSame('Chapô fr', $fr[0]->texts->chapo);
        self::assertSame('Title', $en[0]->texts->title);
        self::assertSame('Lead en', $en[0]->texts->chapo);
        self::assertSame('2026-04-05 10:20:30', $en[0]->publishedAt?->format(StoredTime::FORMAT));
    }

    public function testThePagesComeByIdWhateverTheirPositionOrDate(): void
    {
        $type = 'order-contract';
        $first = $this->aListedPage(['page_type' => $type, 'position' => 9], ['title' => 'Z'], '2026-01-01 00:00:00');
        $second = $this->aListedPage(['page_type' => $type, 'position' => 1], ['title' => 'A'], '2026-09-01 00:00:00');
        $third = $this->aListedPage(['page_type' => $type, 'position' => 5], ['title' => 'M'], '2026-05-01 00:00:00');

        self::assertSame([$first, $second, $third], $this->idsOf($this->listed('fr_FR', new PageListingFilter(pageType: $type))));
    }

    public function testTheFilterKeepsTheTypeTheTagAndTheIdsGiven(): void
    {
        $tag = $this->aTag();
        $otherTag = $this->aTag();
        $a = $this->aListedPage(['page_type' => 'filter-a-contract', 'tag_id' => $tag], ['title' => 'A']);
        $b = $this->aListedPage(['page_type' => 'filter-b-contract', 'tag_id' => $tag], ['title' => 'B']);
        $c = $this->aListedPage(['page_type' => 'filter-a-contract', 'tag_id' => $otherTag], ['title' => 'C']);
        $d = $this->aListedPage(['page_type' => 'filter-a-contract'], ['title' => 'D']);

        self::assertSame([$a, $c, $d], $this->idsOf($this->listed('fr_FR', new PageListingFilter(pageType: 'filter-a-contract'))));
        self::assertSame([$a, $b], $this->idsOf($this->listed('fr_FR', new PageListingFilter(tagId: $tag))));
        self::assertSame([$a], $this->idsOf($this->listed('fr_FR', new PageListingFilter(pageType: 'filter-a-contract', tagId: $tag))));
        self::assertSame([$b, $d], $this->idsOf($this->listed('fr_FR', new PageListingFilter(ids: [$d, $b, $d + 1000]))));
        self::assertSame([$d], $this->idsOf($this->listed('fr_FR', new PageListingFilter(pageType: 'filter-a-contract', ids: [$b, $d]))));
        self::assertSame([], $this->listed('fr_FR', new PageListingFilter(ids: [])), 'An empty list of ids reads no page.');
    }

    public function testAPartOfTheTitleIsTakenLiterally(): void
    {
        $type = 'title-contract';
        $percent = $this->aListedPage(['page_type' => $type], ['title' => 'Promo 100% bio']);
        $this->aListedPage(['page_type' => $type], ['title' => 'Promo 100 bio']);
        $underscore = $this->aListedPage(['page_type' => $type], ['title' => 'a_b']);
        $this->aListedPage(['page_type' => $type], ['title' => 'axb']);
        $slash = $this->aListedPage(['page_type' => $type], ['title' => 'C:\\dir']);
        $plain = $this->aListedPage(['page_type' => $type], ['title' => 'Tarte aux pommes']);

        $found = fn (string $part): array => $this->idsOf($this->listed('fr_FR', new PageListingFilter(pageType: $type, titleContains: $part)));

        self::assertSame([$percent], $found('100%'));
        self::assertSame([$underscore], $found('a_b'));
        self::assertSame([$slash], $found('\\dir'));
        self::assertSame([$plain], $found('aux pom'));
        self::assertSame([], $found('absent'));
    }

    public function testAPartOfTheTitleIsLookedForInTheLanguageAskedAndNeverInANullTitle(): void
    {
        $type = 'title-language-contract';
        $page = $this->aListedPage(['page_type' => $type], ['title' => 'Bonjour']);
        $this->storeTexts($page, 'en_US', ['title' => 'Hello']);
        $this->storeContent($page, 'en_US', ['published_html' => '<p>en</p>', 'published_at' => '2026-04-05 10:20:30']);
        $untitled = $this->storePage(['page_type' => $type]);
        $this->storeContent($untitled, 'fr_FR', ['published_html' => '<p>x</p>', 'published_at' => '2026-04-05 10:20:30']);

        self::assertSame([$page], $this->idsOf($this->listed('fr_FR', new PageListingFilter(pageType: $type, titleContains: 'jour'))));
        self::assertSame([], $this->listed('fr_FR', new PageListingFilter(pageType: $type, titleContains: 'Hello')));
        self::assertSame([$page], $this->idsOf($this->listed('en_US', new PageListingFilter(pageType: $type, titleContains: 'ell'))));
        self::assertSame([$page, $untitled], $this->idsOf($this->listed('fr_FR', new PageListingFilter(pageType: $type))));
    }

    public function testAPartOfTheTitleWithAFourByteCharacterIsFoundAndTheTextsComeBackWithIt(): void
    {
        $type = 'emoji-contract';
        $page = $this->aListedPage(['page_type' => $type, 'fields' => "{\"a\":\"\u{1F600}\"}"], ['title' => "Fête \u{1F600} d'été", 'chapo' => "Chapô \u{1F600}", 'translated_fields' => "{\"b\":\"\u{1F600}\"}"]);
        $this->aListedPage(['page_type' => $type], ['title' => 'Fête sans emoji']);

        $found = $this->listed('fr_FR', new PageListingFilter(pageType: $type, titleContains: "\u{1F600} d'"));

        self::assertSame([$page], $this->idsOf($found));
        self::assertSame("Fête \u{1F600} d'été", $found[0]->texts->title);
        self::assertSame("Chapô \u{1F600}", $found[0]->texts->chapo);
        self::assertSame("{\"b\":\"\u{1F600}\"}", $found[0]->texts->translatedFields);
        self::assertSame("{\"a\":\"\u{1F600}\"}", $found[0]->page->fields);
    }

    public function testAPageCanBeLeftOut(): void
    {
        $type = 'excluding-contract';
        $first = $this->aListedPage(['page_type' => $type], ['title' => 'First']);
        $second = $this->aListedPage(['page_type' => $type], ['title' => 'Second']);

        self::assertSame([$second], $this->idsOf($this->listed('fr_FR', new PageListingFilter(pageType: $type, excludingId: $first))));
        self::assertSame([$first, $second], $this->idsOf($this->listed('fr_FR', new PageListingFilter(pageType: $type, excludingId: $second + 1000))));
    }

    public function testTheWindowOfPublicationIsLeftToTheRuleOfWhatIsOnline(): void
    {
        $type = 'window-contract';
        $now = new \DateTimeImmutable('2026-06-01 12:00:00');
        $inside = $this->aListedPage(['page_type' => $type, 'publish_at' => '2026-05-01 00:00:00', 'unpublish_at' => '2026-07-01 00:00:00'], ['title' => 'Inside']);
        $early = $this->aListedPage(['page_type' => $type, 'publish_at' => '2026-06-01 12:00:01'], ['title' => 'Early']);
        $fromNow = $this->aListedPage(['page_type' => $type, 'publish_at' => '2026-06-01 12:00:00'], ['title' => 'FromNow']);
        $untilNow = $this->aListedPage(['page_type' => $type, 'unpublish_at' => '2026-06-01 12:00:00'], ['title' => 'UntilNow']);
        $late = $this->aListedPage(['page_type' => $type, 'unpublish_at' => '2026-05-31 23:59:59'], ['title' => 'Late']);

        $listed = $this->listed('fr_FR', new PageListingFilter(pageType: $type));

        self::assertSame([$inside, $early, $fromNow, $untilNow, $late], $this->idsOf($listed), 'The port lists the pages whatever their dates.');
        self::assertSame(
            [$inside, $fromNow],
            $this->idsOf(array_values(array_filter($listed, static fn (ListedPage $row): bool => $row->page->isLive($now)))),
        );
    }

    public function testTheChildrenOfALevelComeByIdTheBinIncluded(): void
    {
        $parent = $this->storePage();
        $other = $this->storePage();
        $second = $this->storePage(['parent' => $parent]);
        $first = $this->storePage(['parent' => $parent, 'deleted_at' => '2026-05-06 12:22:32', 'position' => 9]);
        $this->storePage(['parent' => $other]);
        $grandchild = $this->storePage(['parent' => $second]);

        self::assertSame([$second, $first], $this->pageRows()->childrenOf([$parent]));
        self::assertSame([$grandchild], $this->pageRows()->childrenOf([$second]));
        self::assertSame([], $this->pageRows()->childrenOf([$grandchild]));
    }

    public function testTheChildrenOfSeveralPagesAreReadTogetherAndNoneForNone(): void
    {
        $one = $this->storePage();
        $two = $this->storePage();
        $three = $this->storePage();
        $childOfTwo = $this->storePage(['parent' => $two]);
        $childOfOne = $this->storePage(['parent' => $one]);
        $this->storePage(['parent' => $three]);

        self::assertSame([$childOfTwo, $childOfOne], $this->pageRows()->childrenOf([$two, $one]));
        self::assertSame([], $this->pageRows()->childrenOf([]));
    }

    public function testTheIndexableLanguagesAreTheOnesPublishedAndNotNoindexOnPagesOnline(): void
    {
        $first = $this->storePage(['publish_at' => '2026-05-01 00:00:00', 'unpublish_at' => '2026-07-01 00:00:00']);
        $this->storeTexts($first, 'fr_FR', ['title' => 'Fr']);
        $this->storeTexts($first, 'en_US', ['title' => 'En', 'noindex' => 1]);
        $this->storeContent($first, 'fr_FR', ['published_html' => '<p>fr</p>', 'published_at' => '2026-03-04 10:20:30']);
        $this->storeContent($first, 'en_US', ['published_html' => '<p>en</p>', 'published_at' => '2026-03-05 10:20:30']);
        $this->storeContent($first, 'de_DE', ['published_html' => '<p>de</p>', 'published_at' => '2026-03-06 10:20:30']);
        $this->storeContent($first, 'es_ES', ['draft_html' => '<p>draft</p>']);
        $this->storeContent($first, 'it_IT', ['published_at' => '2026-03-07 10:20:30']);
        $this->storeContent($first, 'pt_PT', ['published_html' => '<p>pt</p>']);
        $second = $this->aListedPage([], ['title' => 'Second'], '2026-04-01 08:00:00');
        $this->storeContent($second, 'de_DE', ['published_html' => '<p>de</p>', 'published_at' => '2026-04-02 08:00:00']);
        $binned = $this->aListedPage(['deleted_at' => '2026-05-06 12:22:32'], ['title' => 'Binned']);
        $hidden = $this->aListedPage(['visible' => 0], ['title' => 'Hidden']);
        $model = $this->aListedPage(['model' => 1], ['title' => 'Model']);

        $rows = array_values(array_filter(
            $this->pageRows()->indexableLocales(['fr_FR', 'de_DE', 'en_US', 'es_ES', 'it_IT', 'pt_PT']),
            static fn ($row): bool => \in_array($row->pageId, [$first, $second, $binned, $hidden, $model], true),
        ));

        self::assertSame([[$first, 'de_DE'], [$first, 'fr_FR'], [$second, 'de_DE'], [$second, 'fr_FR']], array_map(static fn ($row): array => [$row->pageId, $row->locale], $rows));
        self::assertSame('2026-03-06 10:20:30', $rows[0]->publishedAt->format(StoredTime::FORMAT));
        self::assertSame('2026-03-04 10:20:30', $rows[1]->publishedAt->format(StoredTime::FORMAT));
        self::assertSame('2026-05-01 00:00:00', $rows[0]->publishAt?->format(StoredTime::FORMAT));
        self::assertSame('2026-07-01 00:00:00', $rows[0]->unpublishAt?->format(StoredTime::FORMAT));
        self::assertNull($rows[2]->publishAt);
        self::assertNull($rows[2]->unpublishAt);
        self::assertSame([], array_values(array_filter($this->pageRows()->indexableLocales(['xx_XX']), static fn ($row): bool => \in_array($row->pageId, [$first, $second], true))), 'Only the languages asked for.');
        self::assertSame([], $this->pageRows()->indexableLocales([]));
    }

    public function testAnIndexableLanguageIsOnlineByTheRuleOfTheWindow(): void
    {
        $now = new \DateTimeImmutable('2026-06-01 12:00:00');
        $ids = [];

        foreach (['inside' => ['2026-05-01 00:00:00', '2026-07-01 00:00:00'], 'early' => ['2026-06-01 12:00:01', null], 'fromNow' => ['2026-06-01 12:00:00', null], 'untilNow' => [null, '2026-06-01 12:00:00'], 'late' => [null, '2026-05-31 23:59:59']] as $name => [$from, $until]) {
            $page = $this->storePage(['publish_at' => $from, 'unpublish_at' => $until]);
            $this->storeContent($page, 'fr_FR', ['published_html' => '<p>x</p>', 'published_at' => '2026-03-04 10:20:30']);
            $ids[$page] = $name;
        }

        $online = [];

        foreach ($this->pageRows()->indexableLocales(['fr_FR']) as $row) {
            if (isset($ids[$row->pageId]) && $row->isOnline($now)) {
                $online[] = $ids[$row->pageId];
            }
        }

        self::assertSame(['inside', 'fromNow'], $online);
    }

    public function testTheNextScheduledDatesAreTheNearestOnesStrictlyAfterTheMoment(): void
    {
        $this->storePage(['publish_at' => '2031-03-01 00:00:00', 'unpublish_at' => '2031-09-01 00:00:00']);
        $this->storePage(['publish_at' => '2031-02-01 00:00:00']);
        $this->storePage(['unpublish_at' => '2031-08-01 00:00:00']);
        $this->storePage(['publish_at' => '2030-01-01 00:00:00', 'unpublish_at' => '2030-02-01 00:00:00']);

        $dates = $this->pageRows()->nextScheduledDates(new \DateTimeImmutable('2030-12-31 00:00:00'));

        self::assertSame('2031-02-01 00:00:00', $dates->publication?->format(StoredTime::FORMAT));
        self::assertSame('2031-08-01 00:00:00', $dates->removal?->format(StoredTime::FORMAT));

        $later = $this->pageRows()->nextScheduledDates(new \DateTimeImmutable('2031-02-01 00:00:00'));
        self::assertSame('2031-03-01 00:00:00', $later->publication?->format(StoredTime::FORMAT), 'A date reached is no longer to come.');
        self::assertSame('2031-08-01 00:00:00', $later->removal?->format(StoredTime::FORMAT));

        $afterTheRemoval = $this->pageRows()->nextScheduledDates(new \DateTimeImmutable('2031-08-01 00:00:00'));
        self::assertSame('2031-09-01 00:00:00', $afterTheRemoval->removal?->format(StoredTime::FORMAT), 'A removal reached is no longer to come.');
    }

    public function testTheNextScheduledDatesIgnoreAPageNotShownAndAreNullWhenNothingIsPlanned(): void
    {
        $this->storePage(['publish_at' => '2032-01-01 00:00:00', 'unpublish_at' => '2032-02-01 00:00:00', 'visible' => 0]);
        $this->storePage(['publish_at' => '2032-01-02 00:00:00', 'unpublish_at' => '2032-02-02 00:00:00', 'deleted_at' => '2026-05-06 12:22:32']);
        $this->storePage(['publish_at' => '2032-01-03 00:00:00', 'unpublish_at' => '2032-02-03 00:00:00', 'model' => 1]);
        $this->storePage(['publish_at' => '2032-01-04 00:00:00', 'unpublish_at' => '2032-02-04 00:00:00', 'model' => 2]);

        $dates = $this->pageRows()->nextScheduledDates(new \DateTimeImmutable('2031-12-31 00:00:00'));
        self::assertNull($dates->publication);
        self::assertNull($dates->removal);

        $this->storePage(['publish_at' => '2032-01-05 00:00:00']);
        $one = $this->pageRows()->nextScheduledDates(new \DateTimeImmutable('2031-12-31 00:00:00'));
        self::assertSame('2032-01-05 00:00:00', $one->publication?->format(StoredTime::FORMAT));
        self::assertNull($one->removal);
    }

    /**
     * A page, its texts and its content published in French.
     *
     * @param array<string, int|string|null> $page
     * @param array<string, int|string|null> $texts
     */
    private function aListedPage(array $page, array $texts, string $publishedAt = '2026-03-04 10:20:30'): int
    {
        $id = $this->storePage($page);
        $this->storeTexts($id, 'fr_FR', $texts);
        $this->storeContent($id, 'fr_FR', ['published_html' => '<p>'.$id.'</p>', 'published_at' => $publishedAt]);

        return $id;
    }

    /**
     * @return list<ListedPage>
     */
    private function listed(string $locale, PageListingFilter $filter): array
    {
        return $this->pageRows()->publishedListing($locale, $filter);
    }

    /**
     * @param list<ListedPage> $listed
     *
     * @return list<int>
     */
    private function idsOf(array $listed): array
    {
        return array_map(static fn (ListedPage $row): int => $row->page->id, $listed);
    }
}
