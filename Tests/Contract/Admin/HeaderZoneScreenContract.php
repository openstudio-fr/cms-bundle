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

namespace OpenStudio\CmsBundle\Tests\Contract\Admin;

use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Zone\HeaderZone;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The way into the header zone, requested over HTTP through the whole kernel: looking writes nothing, the button makes the
 * zone once and opens its content screen, a reader can look and not make, the content screen says where the zone is drawn
 * and in which languages, the screens of the pages can neither bin it nor show it, and once published it is drawn on a page
 * of the CMS. What only a shop has (the notice of the module HeaderHighlights, the page `/` of the shop, the navigation
 * and the settings of Thelia, the address of the zone) stays in the test of its host.
 */
trait HeaderZoneScreenContract
{
    private const string ENTRY = '/admin/cms/zones/header';

    abstract protected function openScreen(string $url): Crawler;

    /**
     * @param array<string, mixed>  $parameters
     * @param array<string, string> $server
     */
    abstract protected function sendRequest(string $method, string $url, array $parameters = [], array $server = []): int;

    abstract protected function lastLocation(): string;

    /** The access of the administrator signed in is cut down to the view of the pages. */
    abstract protected function signInAsViewerOfPages(): void;

    /** The access of the administrator signed in is cut down to a right that is not on the pages (the settings, to look). */
    abstract protected function signInWithNoRightOnPages(): void;

    abstract protected function headerZone(): HeaderZone;

    abstract protected function pageWriter(): CmsPageWriter;

    abstract protected function languages(): Languages;

    /** The language of the screens: the first of the site. */
    abstract protected function locale(): string;

    /** A language of the site that is not `locale()`. */
    abstract protected function anotherLocale(): string;

    /** A page of the CMS, published in `locale()`: its id. */
    abstract protected function aPublishedPage(string $title): int;

    /** The path the page of that id answers at, in `locale()`. */
    abstract protected function pathOf(int $pageId): string;

    /** The body of the page at that path, which must answer 200. */
    abstract protected function visit(string $path): string;

    /**
     * Whether the page is in the bin and whether it is visible, read in the store of the host.
     *
     * @return array{binned: bool, visible: bool}
     */
    abstract protected function binAndVisibility(int $pageId): array;

    public function testLookingAtTheEntryWritesNothingAndTheButtonMakesTheZoneOnceAndOpensItsContentScreen(): void
    {
        $screen = $this->openScreen(self::ENTRY);
        self::assertNull($this->headerZone()->find(), 'Looking at the entry writes nothing.');
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-header-zone-create"]')->count());
        $token = $this->tokenOfTheEntry($screen);

        self::assertSame(302, $this->sendRequest('POST', self::ENTRY, ['_token' => $token]));
        $zone = $this->headerZone()->find();
        self::assertNotNull($zone, 'The button makes the zone.');
        self::assertStringContainsString(\sprintf('/admin/cms/pages/%d/content', $zone->id), $this->lastLocation());
        self::assertStringContainsString('edit_locale='.$this->locale(), $this->lastLocation(), 'The content screen opens in the language being edited.');
        self::assertSame(200, $this->sendRequest('GET', $this->lastLocation()));
    }

    public function testASecondPostReusesTheZoneAndTheEntryThenGoesStraightToIt(): void
    {
        $token = $this->tokenOfTheEntry($this->openScreen(self::ENTRY));
        self::assertSame(302, $this->sendRequest('POST', self::ENTRY, ['_token' => $token]));
        $zone = $this->headerZone()->find();
        self::assertNotNull($zone);

        self::assertSame(302, $this->sendRequest('POST', self::ENTRY, ['_token' => $token]));
        self::assertSame($zone->id, $this->headerZone()->find()?->id, 'A second post reuses the zone.');
        self::assertStringContainsString(\sprintf('/admin/cms/pages/%d/content', $zone->id), $this->lastLocation());

        self::assertSame(302, $this->sendRequest('GET', self::ENTRY));
        self::assertStringContainsString(\sprintf('/admin/cms/pages/%d/content', $zone->id), $this->lastLocation(), 'Once the zone exists the link opens its screen.');
    }

    public function testTheEntryOpensTheContentScreenInTheLanguageGivenToIt(): void
    {
        $other = $this->anotherLocale();
        $token = $this->tokenOfTheEntry($this->openScreen(self::ENTRY.'?edit_locale='.$other));

        self::assertSame(302, $this->sendRequest('POST', self::ENTRY.'?edit_locale='.$other, ['_token' => $token]));
        self::assertStringContainsString('edit_locale='.$other, $this->lastLocation());

        self::assertSame(302, $this->sendRequest('GET', self::ENTRY.'?edit_locale='.$this->locale()));
        self::assertStringContainsString('edit_locale='.$this->locale(), $this->lastLocation());
    }

    public function testTheEntryBeforeTheZoneExistsLinksBackToThePagesAndPostsInTheLanguageBeingEdited(): void
    {
        $other = $this->anotherLocale();
        $screen = $this->openScreen(self::ENTRY.'?edit_locale='.$other);

        self::assertStringContainsString('edit_locale='.$other, (string) $screen->filterXPath('//a[normalize-space()="Back to pages"]')->attr('href'), 'The link back to the pages carries the language.');
        self::assertStringContainsString('edit_locale='.$other, (string) $screen->filterXPath('//*[@data-testid="cms-header-zone-create"]')->attr('action'), 'So does the form that makes the zone.');
    }

    public function testAPostWithoutTheTokenMakesNothing(): void
    {
        $this->openScreen(self::ENTRY);

        self::assertSame(403, $this->sendRequest('POST', self::ENTRY, []));
        self::assertSame(403, $this->sendRequest('POST', self::ENTRY, ['_token' => 'forged']));
        self::assertNull($this->headerZone()->find());
    }

    public function testAProfileThatOnlyReadsSeesTheEntryWithNoButtonAndCannotMakeTheZone(): void
    {
        $this->signInAsViewerOfPages();
        $screen = $this->openScreen(self::ENTRY);

        self::assertSame(0, $screen->filterXPath('//*[@data-testid="cms-header-zone-create"]')->count(), 'No button for a profile that cannot change pages.');
        self::assertSame(403, $this->sendRequest('POST', self::ENTRY, ['_token' => $this->scriptToken($screen)]));
        self::assertNull($this->headerZone()->find(), 'Nothing was made.');
    }

    public function testWithoutTheRightToSeePagesTheEntryIsRefusedToReadAndToPost(): void
    {
        $this->signInWithNoRightOnPages();

        self::assertSame(403, $this->sendRequest('GET', self::ENTRY));
        self::assertSame(403, $this->sendRequest('POST', self::ENTRY, ['_token' => 'forged']));
        self::assertNull($this->headerZone()->find());
    }

    public function testTheContentScreenOfTheZoneTellsWhereItIsDrawnAndInWhichLanguagesByTheirName(): void
    {
        $zone = $this->theZone();
        $url = \sprintf('/admin/cms/pages/%d/content', $zone);

        $notes = $this->openScreen($url)->filterXPath('//*[@data-testid="cms-content-notes"]')->text('');
        self::assertStringContainsString('under the header of every page of the site', $notes, 'It says where the zone is drawn.');
        self::assertStringContainsString('online in no language', $notes);

        $this->publishTheZone($zone, 'Soldes', $this->locale());
        $name = $this->languages()->find($this->locale())->title ?? '';
        self::assertNotSame('', $name);

        $notes = $this->openScreen($url)->filterXPath('//*[@data-testid="cms-content-notes"]')->text('');
        self::assertStringContainsString('online in: '.$name.'.', $notes, 'The languages are named as the editor reads them.');
        self::assertStringNotContainsString($this->locale(), $notes, 'Never by their locale.');
    }

    public function testTheContentScreenNamesEveryLanguageTheZoneIsOnlineIn(): void
    {
        $zone = $this->theZone();
        $this->publishTheZone($zone, 'Soldes', $this->locale());
        $this->publishTheZone($zone, 'Sales', $this->anotherLocale());

        $notes = $this->openScreen(\sprintf('/admin/cms/pages/%d/content', $zone))->filterXPath('//*[@data-testid="cms-content-notes"]')->text('');

        foreach ([$this->locale(), $this->anotherLocale()] as $locale) {
            self::assertStringContainsString($this->languages()->find($locale)->title ?? '?', $notes, $locale);
        }
    }

    public function testTheBackLinkOfTheContentScreenOpensThePagesInTheLanguageBeingEdited(): void
    {
        $zone = $this->theZone();
        $other = $this->anotherLocale();

        $screen = $this->openScreen(\sprintf('/admin/cms/pages/%d/content?edit_locale=%s', $zone, $other));
        $link = $screen->filterXPath('//*[@data-testid="cms-content-back"]');

        self::assertSame('Back to pages', $link->text(''));
        self::assertStringContainsString('/admin/cms/pages', (string) $link->attr('href'));
        self::assertStringContainsString('edit_locale='.$other, (string) $link->attr('href'));
    }

    public function testTheZoneIsNeitherInTheListOfThePagesNorToBeBinnedNorSetVisibleFromTheScreensOfThePages(): void
    {
        $zone = $this->theZone();
        $ordinary = $this->aPublishedPage('Une page comme les autres');

        $list = $this->openScreen('/admin/cms/pages');
        self::assertSame(1, $list->filterXPath(\sprintf('//*[@data-testid="cms-page-row-%d"]', $ordinary))->count(), 'The list shows an ordinary page.');
        self::assertSame(0, $list->filterXPath(\sprintf('//*[@data-testid="cms-page-row-%d"]', $zone))->count(), 'The zone is no page of the list.');
        $token = $this->scriptToken($list);

        self::assertSame(302, $this->sendRequest('POST', \sprintf('/admin/cms/pages/%d/delete', $zone), ['_token' => $token]));
        self::assertSame(302, $this->sendRequest('POST', \sprintf('/admin/cms/pages/%d/visibility', $zone), ['_token' => $token]));

        self::assertSame(['binned' => false, 'visible' => false], $this->binAndVisibility($zone), 'The zone is neither in the bin nor visible.');
    }

    public function testThePublishedZoneIsDrawnOnAPageOfTheCmsAndADraftIsDrawnNowhere(): void
    {
        $zone = $this->theZone();
        $this->pageWriter()->saveContent($zone, $this->locale(), Document::richText('<h2>Soldes</h2><p>Bandeau cyanotype de la zone.</p>'));
        $path = $this->pathOf($this->aPublishedPage('Page qui porte la zone'));

        self::assertStringNotContainsString('cms-zone--header', $this->visit($path), 'A draft only is drawn nowhere.');

        $this->pageWriter()->publish($zone, $this->locale());
        $body = $this->visit($path);

        self::assertStringContainsString('Bandeau cyanotype de la zone.', $body, 'A page of the CMS carries the zone.');
        self::assertStringContainsString('cms-zone cms-zone--header', $body);
    }

    /** The id of the header zone, made. */
    private function theZone(): int
    {
        return $this->headerZone()->ensure()->id;
    }

    private function publishTheZone(int $zone, string $title, string $locale): void
    {
        $this->pageWriter()->saveContent($zone, $locale, Document::richText('<h2>'.$title.'</h2><p>Un bandeau.</p>'));
        $this->pageWriter()->publish($zone, $locale);
    }

    private function tokenOfTheEntry(Crawler $screen): string
    {
        $token = $screen->filterXPath('//*[@data-testid="cms-header-zone-create"]//input[@name="_token"]');
        self::assertSame(1, $token->count(), 'The form that makes the zone carries a token.');

        return (string) $token->attr('value');
    }

    /** The token the layout gives the scripts of the screen. */
    private function scriptToken(Crawler $screen): string
    {
        $meta = $screen->filterXPath('//meta[@name="bo-token"]');
        self::assertSame(1, $meta->count(), 'The layout renders no token for the scripts.');

        return (string) $meta->attr('content');
    }
}
