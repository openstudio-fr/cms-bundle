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

namespace OpenStudio\CmsBundle\Tests\Contract\Partial;

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Admin\PageDraft;
use OpenStudio\CmsBundle\Page\Admin\PageForm;
use OpenStudio\CmsBundle\Partial\Catalogue\PickablePages;
use OpenStudio\CmsBundle\Security\CmsResources;

/**
 * The page source of the pickers (`admin.cms.partials.sources.pages`), requested over HTTP through the whole kernel:
 * what a search finds, what it leaves out, how a page is named, the total it announces and the rights that read it. Played
 * by Thelia (the guard of its back office) and by a Symfony application (the guard of the core).
 */
trait PageSourcesContract
{
    private const string PAGE_SOURCE = '/admin/cms/partials/sources/pages';

    /** The page writer of the host, which creates the pages the cases search. */
    abstract protected function writer(): CmsPageWriter;

    /**
     * GET the page source as the administrator signed in, as a script would.
     *
     * @param array<string, string|int> $query
     *
     * @return array{status: int, body: string, total: ?string, type: ?string}
     */
    abstract protected function fetchPageSource(array $query): array;

    /** The access of the administrator signed in is none at all. */
    abstract protected function signInHoldingNothing(): void;

    /** The access of the administrator signed in is the view of this one right (`CmsResources::PAGE`…). */
    abstract protected function signInHoldingOnlyTheView(string $resource): void;

    /**
     * A message of the core, translated by the translator of the host in this locale.
     *
     * @param array<string, string> $parameters
     */
    abstract protected function translated(string $message, array $parameters, string $locale): string;

    /** @return array{string, string} two locales the host serves */
    abstract protected function twoPageLocales(): array;

    public function testTheSourceLeavesOutAPageAndThePagesUnderItWhenAsked(): void
    {
        $top = $this->pageCalled('Source branch top');
        $middle = $this->pageCalled('Source branch middle', $top);
        $bottom = $this->pageCalled('Source branch bottom', $middle);
        $aside = $this->pageCalled('Source branch aside');

        self::assertSame([$aside, $top], $this->idsOf(['q' => 'Source branch', 'except' => $middle]), 'Neither the page nor any page under it can become its parent.');
        self::assertContains($bottom, $this->idsOf(['q' => 'Source branch']), 'Without the parameter, every page.');
        self::assertCount(4, $this->idsOf(['q' => 'Source branch']));
        self::assertSame([$aside, $top, $middle], $this->idsOf(['q' => 'Source branch', 'except' => $bottom]), 'The last of a branch leaves out itself only.');
    }

    public function testTheTotalDoesNotCountTheBranchLeftOut(): void
    {
        $top = $this->pageCalled('Source counted top');
        $middle = $this->pageCalled('Source counted middle', $top);
        $this->pageCalled('Source counted bottom', $middle);
        $this->pageCalled('Source counted aside');

        self::assertSame('4', $this->source(['q' => 'Source counted'])['total']);
        self::assertSame('2', $this->source(['q' => 'Source counted', 'except' => $middle])['total'], 'The total is the length of the list.');
    }

    public function testAPageInTheBinIsReadBackSayingSoButNeverOffered(): void
    {
        $page = $this->pageCalled('Source binned page');
        $this->writer()->moveToTrash($page);

        self::assertSame([], $this->idsOf(['q' => 'Source binned']));

        foreach ($this->twoPageLocales() as $locale) {
            $name = $this->items(['id' => $page, 'locale' => $locale])[0]['name'];

            // The title is read in the language asked, and a host may mark one that has no text there (`[en]`): the state is what leads.
            self::assertStringStartsWith($this->translated('In the bin: %name%', ['%name%' => 'Source binned page'], $locale), $name, 'The state is said in the language asked: '.$locale);
        }
    }

    public function testAPageNotPublishedYetIsOfferedLikeAnyOther(): void
    {
        $online = $this->pageCalled('Source shown page');
        $draft = $this->pageCalled('Source draft page', online: false);

        $found = $this->items(['q' => 'Source draft']);

        self::assertSame([$draft], array_column($found, 'id'));
        self::assertSame('Source draft page', $found[0]['name'], 'A page is chosen before it goes online: it is named alone.');
        self::assertSame('Source shown page', $this->items(['id' => $online])[0]['name']);
        self::assertSame('Source draft page', $this->items(['id' => $draft])[0]['name']);
    }

    public function testAPageIsReadBackByItsNumberAndAnUnknownOneIsNothing(): void
    {
        $first = $this->pageCalled('Source chosen first');
        $second = $this->pageCalled('Source chosen second');

        self::assertSame([$second], array_column($this->items(['id' => $second]), 'id'));
        self::assertSame([$first], array_column($this->items(['id' => $first]), 'id'));
        self::assertSame([], $this->items(['id' => 999999999]));
    }

    public function testASearchFindsTheTitleAndDoesNotObeyAWildcard(): void
    {
        $page = $this->pageCalled('Source needle page');
        $this->pageCalled('Source other haystack');

        self::assertSame([$page], $this->idsOf(['q' => 'needle']), 'A part of the title.');
        self::assertSame([$page], $this->idsOf(['q' => '  needle  ']), 'The spaces around the text are not part of it.');
        self::assertSame([], $this->idsOf(['q' => '%%']), 'A wildcard is searched for, not obeyed.');
        self::assertSame([], $this->idsOf(['q' => 'Source needle page that nobody wrote']));
    }

    public function testAPageUnderAnotherSaysWhereItSits(): void
    {
        $parent = $this->pageCalled('Source section');
        $child = $this->pageCalled('Source leaf', $parent);

        $found = $this->items(['q' => 'Source leaf']);

        self::assertSame([$child], array_column($found, 'id'));
        self::assertSame('Source leaf', $found[0]['label']);
        self::assertSame('Source section', $found[0]['path']);
        self::assertSame('Source leaf (Source section)', $found[0]['name']);
    }

    public function testWithoutATextTheFirstPagesAreAnsweredAndTheTotalSaysHowManyMatch(): void
    {
        for ($number = 1; $number <= PickablePages::LIMIT + 2; ++$number) {
            $this->pageCalled(\sprintf('Numerous source page %02d', $number), online: false);
        }

        $found = $this->items(['q' => 'Numerous source page']);

        self::assertCount(PickablePages::LIMIT, $found, 'The first ones only.');
        self::assertSame('Numerous source page 01', $found[0]['name']);
        self::assertSame((string) (PickablePages::LIMIT + 2), $this->source(['q' => 'Numerous source page'])['total'], 'The total tells there are more.');
        self::assertSame('1', $this->source(['q' => 'Numerous source page 07'])['total']);
        self::assertCount(PickablePages::LIMIT, $this->items([]), 'The list an editor opens before typing.');
        self::assertGreaterThanOrEqual(PickablePages::LIMIT + 2, (int) $this->source([])['total']);
    }

    public function testThePagesAreNamedInTheLanguageAsked(): void
    {
        [$first, $second] = $this->twoPageLocales();
        $page = $this->pageCalled('Source premier titre', locale: $first);
        $this->writer()->saveDraft($page, $second, new PageDraft(title: 'Source second title'));

        self::assertSame('Source premier titre', $this->items(['id' => $page, 'locale' => $first])[0]['name']);
        self::assertSame('Source second title', $this->items(['id' => $page, 'locale' => $second])[0]['name']);
        self::assertSame([$page], $this->idsOf(['q' => 'second title', 'locale' => $second]));
        self::assertSame([], $this->idsOf(['q' => 'second title', 'locale' => $first]), 'Searched in the language asked only.');
    }

    public function testTheAnswerIsAJsonList(): void
    {
        $answer = $this->source(['q' => 'Source']);

        self::assertSame(200, $answer['status']);
        self::assertStringContainsString('application/json', (string) $answer['type']);
        self::assertIsArray(json_decode($answer['body'], true, flags: \JSON_THROW_ON_ERROR));
        self::assertNotNull($answer['total'], 'A search says how many pages it matched.');
        self::assertNull($this->source(['id' => 999999999])['total'], 'A page named by its number is no search.');
    }

    public function testWhoeverMayOpenAScreenThatPicksMayReadTheSource(): void
    {
        foreach ([CmsResources::PAGE, CmsResources::MENU, CmsResources::FORM, CmsResources::SETTINGS] as $resource) {
            $this->signInHoldingOnlyTheView($resource);

            self::assertSame(200, $this->fetchPageSource(['q' => 'ab'])['status'], $resource.' reads the pages.');
        }
    }

    public function testAnAdministratorWithoutTheRightsIsRefused(): void
    {
        $this->signInHoldingNothing();

        self::assertSame(403, $this->fetchPageSource(['q' => 'ab'])['status']);
        self::assertSame(403, $this->fetchPageSource(['id' => 1])['status']);
    }

    private function pageCalled(string $title, int $parent = 0, bool $online = true, ?string $locale = null): int
    {
        $locale ??= $this->twoPageLocales()[0];
        $writer = $this->writer();
        $page = $writer->saveDraft(null, $locale, new PageDraft(title: $title), new PageForm(parent: $parent));
        $writer->saveContent($page, $locale, Document::richText(\sprintf('<h2>%s</h2><p>Written for the test.</p>', htmlspecialchars($title))));

        if ($online) {
            $writer->publish($page, $locale);
        }

        return $page;
    }

    /**
     * @param array<string, string|int> $query
     *
     * @return list<array{id: int, name: string, label?: string, path?: string}>
     */
    private function items(array $query): array
    {
        $answer = $this->source($query);
        self::assertSame(200, $answer['status']);

        return json_decode($answer['body'], true, flags: \JSON_THROW_ON_ERROR);
    }

    /**
     * The source asked in the first language of the host unless the case names one: the language of the request is the
     * host's own business.
     *
     * @param array<string, string|int> $query
     *
     * @return array{status: int, body: string, total: ?string, type: ?string}
     */
    private function source(array $query): array
    {
        return $this->fetchPageSource(['locale' => $this->twoPageLocales()[0], ...$query]);
    }

    /**
     * @param array<string, string|int> $query
     *
     * @return list<int>
     */
    private function idsOf(array $query): array
    {
        return array_column($this->items($query), 'id');
    }
}
