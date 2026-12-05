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

use OpenStudio\CmsBundle\Page\Storage\PageSearchHits;
use OpenStudio\CmsBundle\Page\Storage\PageSearchRows;
use OpenStudio\CmsBundle\Page\Storage\StoredPage;

/**
 * The contract of the search of the site (`cms_page_search`), written once and run with each adapter: the pages a
 * boolean-mode expression finds, the language, the rules of what a visitor is served (bin, visibility, model, window
 * of publication, publication, `noindex`) applied in the query so that the total and the slices agree, the order,
 * and the texts back with their four-byte characters.
 *
 * An index row is searchable once the transaction that wrote it has committed: the tests that play this contract run
 * outside the transaction of their suite, and remove what they wrote. The words of the cases are made up so that no
 * page left on the host answers for them, and none depends on what the engines differ on (words under three letters,
 * stop words).
 */
trait PageSearchRowsContract
{
    abstract protected function searchRows(): PageSearchRows;

    /**
     * @param array<string, int|string|null> $columns
     */
    abstract protected function storePage(array $columns = []): int;

    /**
     * @param array<string, int|string|null> $columns
     */
    abstract protected function storeTexts(int $pageId, string $locale, array $columns): void;

    /**
     * @param array<string, int|string|null> $columns
     */
    abstract protected function storeContent(int $pageId, string $locale, array $columns): void;

    public function testTheTextOfAPageIsIndexedOncePerLanguageAndReplaced(): void
    {
        $page = $this->storePage();
        self::assertNull($this->searchRows()->textOf($page, 'fr_FR'));

        $this->searchRows()->index($page, 'fr_FR', 'premier texte');
        $this->searchRows()->index($page, 'en_US', 'first text');
        $this->searchRows()->index($page, 'fr_FR', 'second texte');

        self::assertSame('second texte', $this->searchRows()->textOf($page, 'fr_FR'));
        self::assertSame('first text', $this->searchRows()->textOf($page, 'en_US'));
        self::assertNull($this->searchRows()->textOf($page + 1000, 'fr_FR'));
    }

    public function testAReplacedTextIsFoundByItsNewWordsOnly(): void
    {
        $page = $this->aSearchablePage([], 'Remplacée', 'ancienix mot');

        self::assertSame(1, $this->find('+ancienix')->total);

        $this->searchRows()->index($page, 'fr_FR', 'nouvelix mot');

        self::assertSame(0, $this->find('+ancienix')->total);
        self::assertSame(1, $this->find('+nouvelix')->total);
    }

    public function testTheTextOfAPageThatDoesNotExistIsRefusedAndWritesNothing(): void
    {
        $missing = $this->storePage() + 1000;

        try {
            $this->searchRows()->index($missing, 'fr_FR', 'orphelinix');
            self::fail('The index of a page that does not exist is refused.');
        } catch (\Throwable) {
            // Refused by the key.
        }

        self::assertNull($this->searchRows()->textOf($missing, 'fr_FR'));
    }

    public function testAPageIsFoundByAWordOfItsText(): void
    {
        $page = $this->aSearchablePage([], 'Atelier de reliure', 'Nous restaurons les ouvrages zorglubix anciens.');

        $found = $this->find('+zorglubix');

        self::assertSame(1, $found->total);
        self::assertCount(1, $found->hits);
        self::assertSame($page, $found->hits[0]->pageId);
        self::assertSame('Atelier de reliure', $found->hits[0]->title);
        self::assertSame('Nous restaurons les ouvrages zorglubix anciens.', $found->hits[0]->content);
    }

    public function testNothingFoundReadsZero(): void
    {
        $this->aSearchablePage([], 'Titre', 'Un texte quelconque.');

        $found = $this->find('+introuvablissime');

        self::assertSame(0, $found->total);
        self::assertSame([], $found->hits);
    }

    public function testEveryWordRequiredMustBeInTheText(): void
    {
        $both = $this->aSearchablePage([], 'Les deux', 'wibblex et wobblex ensemble');
        $this->aSearchablePage([], 'Un seul', 'wibblex tout seul');

        $found = $this->find('+wibblex +wobblex');

        self::assertSame(1, $found->total);
        self::assertSame($both, $found->hits[0]->pageId);
    }

    public function testTheLastWordCanBeAPrefix(): void
    {
        $page = $this->aSearchablePage([], 'Préfixe', 'Une quincaillerie de quartier');

        self::assertSame($page, $this->find('+quincaill*')->hits[0]->pageId);
        self::assertSame(0, $this->find('+quincaill')->total, 'Without the star the word must be whole.');
    }

    public function testOnlyTheLanguageAskedIsSearched(): void
    {
        $page = $this->aSearchablePage([], 'Titre fr', 'texte frxlangue');
        $this->storeTexts($page, 'en_US', ['title' => 'Title en']);
        $this->storeContent($page, 'en_US', ['published_html' => '<p>en</p>', 'published_at' => '2026-03-04 10:20:30']);
        $this->storeSearch($page, 'en_US', 'text enxlangue');

        self::assertSame(1, $this->find('+frxlangue')->total);
        self::assertSame(0, $this->find('+enxlangue')->total);
        self::assertSame(1, $this->find('+enxlangue', 'en_US')->total);
        self::assertSame('Title en', $this->find('+enxlangue', 'en_US')->hits[0]->title);
        self::assertSame(0, $this->find('+frxlangue', 'en_US')->total);
    }

    public function testAPageInTheBinHiddenOrNotOrdinaryLeavesTheResults(): void
    {
        $kept = $this->aSearchablePage([], 'Gardée', 'mot partagé exclusix');
        $this->aSearchablePage(['deleted_at' => '2026-05-06 12:22:32'], 'Corbeille', 'mot partagé exclusix');
        $this->aSearchablePage(['visible' => 0], 'Masquée', 'mot partagé exclusix');
        $this->aSearchablePage(['model' => 1], 'Modèle', 'mot partagé exclusix');
        $this->aSearchablePage(['model' => 2], 'Zone', 'mot partagé exclusix');

        $found = $this->find('+exclusix');

        self::assertSame(1, $found->total);
        self::assertSame([$kept], array_map(static fn ($hit): int => $hit->pageId, $found->hits));
    }

    public function testAPageNotPublishedInTheLanguageLeavesTheResults(): void
    {
        $kept = $this->aSearchablePage([], 'Publiée', 'mot partagé brouillonix');
        $draft = $this->storePage();
        $this->storeTexts($draft, 'fr_FR', ['title' => 'Brouillon']);
        $this->storeContent($draft, 'fr_FR', ['draft_html' => '<p>d</p>']);
        $this->storeSearch($draft, 'fr_FR', 'mot partagé brouillonix');
        $noHtml = $this->storePage();
        $this->storeTexts($noHtml, 'fr_FR', ['title' => 'Sans HTML']);
        $this->storeContent($noHtml, 'fr_FR', ['published_at' => '2026-03-04 10:20:30']);
        $this->storeSearch($noHtml, 'fr_FR', 'mot partagé brouillonix');
        $noDate = $this->storePage();
        $this->storeTexts($noDate, 'fr_FR', ['title' => 'Sans date']);
        $this->storeContent($noDate, 'fr_FR', ['published_html' => '<p>h</p>']);
        $this->storeSearch($noDate, 'fr_FR', 'mot partagé brouillonix');
        $noContent = $this->storePage();
        $this->storeTexts($noContent, 'fr_FR', ['title' => 'Sans contenu']);
        $this->storeSearch($noContent, 'fr_FR', 'mot partagé brouillonix');

        $found = $this->find('+brouillonix');

        self::assertSame(1, $found->total);
        self::assertSame($kept, $found->hits[0]->pageId);
    }

    public function testAPageMarkedNoindexInTheLanguageLeavesTheResultsOfThatLanguageOnly(): void
    {
        $kept = $this->aSearchablePage([], 'Indexée', 'mot partagé noindexix');
        $hidden = $this->aSearchablePage([], 'Non indexée', 'mot partagé noindexix', ['noindex' => 1]);
        $this->storeTexts($hidden, 'en_US', ['title' => 'Indexed in English', 'noindex' => 0]);
        $this->storeContent($hidden, 'en_US', ['published_html' => '<p>en</p>', 'published_at' => '2026-03-04 10:20:30']);
        $this->storeSearch($hidden, 'en_US', 'shared word noindexix');

        self::assertSame([$kept], array_map(static fn ($hit): int => $hit->pageId, $this->find('+noindexix')->hits));
        self::assertSame([$hidden], array_map(static fn ($hit): int => $hit->pageId, $this->find('+noindexix', 'en_US')->hits));
    }

    public function testAPageWithoutTextsInTheLanguageIsFoundWithAnEmptyTitle(): void
    {
        $page = $this->storePage();
        $this->storeContent($page, 'fr_FR', ['published_html' => '<p>x</p>', 'published_at' => '2026-03-04 10:20:30']);
        $this->storeSearch($page, 'fr_FR', 'texte sanstitrix');

        $found = $this->find('+sanstitrix');

        self::assertSame(1, $found->total);
        self::assertSame('', $found->hits[0]->title);
    }

    public function testTheWindowOfPublicationIsTheRuleOfWhatIsOnline(): void
    {
        $now = new \DateTimeImmutable('2026-06-01 12:00:00');
        $cases = [
            'inside' => ['2026-05-01 00:00:00', '2026-07-01 00:00:00'],
            'none' => [null, null],
            'early' => ['2026-06-01 12:00:01', null],
            'fromNow' => ['2026-06-01 12:00:00', null],
            'untilNow' => [null, '2026-06-01 12:00:00'],
            'beforeTheEnd' => [null, '2026-06-01 12:00:01'],
            'late' => [null, '2026-05-31 23:59:59'],
        ];
        $ids = [];
        $online = [];

        foreach ($cases as $name => [$from, $until]) {
            $id = $this->aSearchablePage(['publish_at' => $from, 'unpublish_at' => $until], 'Fenêtre '.$name, 'mot partagé fenetrix');
            $ids[$id] = $name;

            if (StoredPage::liveAt(null, 1, 0, null === $from ? null : new \DateTimeImmutable($from), null === $until ? null : new \DateTimeImmutable($until), $now)) {
                $online[] = $name;
            }
        }

        $found = $this->find('+fenetrix', 'fr_FR', $now);
        $names = array_map(static fn ($hit): string => $ids[$hit->pageId], $found->hits);
        sort($names);
        sort($online);

        self::assertSame(['beforeTheEnd', 'fromNow', 'inside', 'none'], $online, 'The rule itself.');
        self::assertSame($online, $names, 'The query says what the rule says, at the two edges.');
        self::assertSame(\count($online), $found->total);
    }

    public function testTheSliceAndTheTotalAgree(): void
    {
        foreach (['Echo', 'Alpha', 'Delta', 'Bravo', 'Charlie'] as $title) {
            $this->aSearchablePage([], $title, 'mot partagé tranchix');
        }

        $first = $this->find('+tranchix', 'fr_FR', null, 2, 0);
        $second = $this->find('+tranchix', 'fr_FR', null, 2, 2);
        $last = $this->find('+tranchix', 'fr_FR', null, 2, 4);
        $beyond = $this->find('+tranchix', 'fr_FR', null, 2, 10);

        self::assertSame(5, $first->total);
        self::assertSame(['Alpha', 'Bravo'], array_map(static fn ($hit): string => $hit->title, $first->hits));
        self::assertSame(5, $second->total);
        self::assertSame(['Charlie', 'Delta'], array_map(static fn ($hit): string => $hit->title, $second->hits));
        self::assertSame(['Echo'], array_map(static fn ($hit): string => $hit->title, $last->hits));
        self::assertSame(5, $beyond->total);
        self::assertSame([], $beyond->hits);
    }

    public function testTheBestScoreComesFirstThenTheTitle(): void
    {
        $once = $this->aSearchablePage([], 'Alpha', 'une fois scorix et du texte autour pour allonger');
        $often = $this->aSearchablePage([], 'Zeta', 'scorix scorix scorix scorix scorix scorix');

        $found = $this->find('+scorix');

        self::assertSame([$often, $once], array_map(static fn ($hit): int => $hit->pageId, $found->hits), 'A better score beats the title.');
    }

    public function testPagesOfTheSameScoreAndTheSameTitleComeByPageId(): void
    {
        $first = $this->aSearchablePage([], 'Jumeau', 'texte jumelix');
        $second = $this->aSearchablePage([], 'Jumeau', 'texte jumelix');
        $third = $this->aSearchablePage([], 'Jumeau', 'texte jumelix');

        self::assertSame([$first, $second, $third], array_map(static fn ($hit): int => $hit->pageId, $this->find('+jumelix')->hits));
    }

    public function testTheTextAndTheTitleComeBackWithTheirFourByteCharacters(): void
    {
        $this->aSearchablePage([], "Café \u{1F600}", "texte \u{1F600} avec emojix");

        $found = $this->find('+emojix');

        self::assertSame(1, $found->total);
        self::assertSame("Café \u{1F600}", $found->hits[0]->title);
        self::assertSame("texte \u{1F600} avec emojix", $found->hits[0]->content);
    }

    private function storeSearch(int $pageId, string $locale, string $content): void
    {
        $this->searchRows()->index($pageId, $locale, $content);
    }

    /**
     * A page published in French, its texts and its row in the index.
     *
     * @param array<string, int|string|null> $page
     * @param array<string, int|string|null> $texts
     */
    private function aSearchablePage(array $page, string $title, string $content, array $texts = []): int
    {
        $id = $this->storePage($page);
        $this->storeTexts($id, 'fr_FR', ['title' => $title] + $texts);
        $this->storeContent($id, 'fr_FR', ['published_html' => '<p>'.$id.'</p>', 'published_at' => '2026-03-04 10:20:30']);
        $this->storeSearch($id, 'fr_FR', $content);

        return $id;
    }

    private function find(string $expression, string $locale = 'fr_FR', ?\DateTimeInterface $now = null, int $limit = 10, int $offset = 0): PageSearchHits
    {
        return $this->searchRows()->search($expression, $locale, $now ?? new \DateTimeImmutable(), $limit, $offset);
    }

    public function testRemovingAPageFromTheSearchTakesItsRowsInEveryLanguageAndNoOtherPage(): void
    {
        $page = $this->storePage();
        $other = $this->storePage();
        $this->searchRows()->index($page, 'fr_FR', 'premier texte');
        $this->searchRows()->index($page, 'en_US', 'first text');
        $this->searchRows()->index($other, 'fr_FR', 'texte voisin');

        $this->searchRows()->remove($page);

        self::assertNull($this->searchRows()->textOf($page, 'fr_FR'));
        self::assertNull($this->searchRows()->textOf($page, 'en_US'));
        self::assertSame('texte voisin', $this->searchRows()->textOf($other, 'fr_FR'));

        $this->searchRows()->remove($page);
        $this->searchRows()->remove($page + 1000);

        self::assertSame('texte voisin', $this->searchRows()->textOf($other, 'fr_FR'), 'Nothing to remove removes nothing.');
    }
}
