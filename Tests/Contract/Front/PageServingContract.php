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

namespace OpenStudio\CmsBundle\Tests\Contract\Front;

use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Settings\SettingStore;
use Symfony\Component\HttpFoundation\Response;

/**
 * The rows of "Status codes and cache" that a host serves, through the whole HTTP cycle: a visitor on
 * the address of a page, on the root, on an address that does not exist, with the site closed. Pages are
 * written through the ports of the host, two pages and two languages wherever a language or a set is read
 * (the site is `fr_FR`, then `en_US`).
 *
 * Rows a host cannot play are not here: they are written in its test with the reason.
 */
trait PageServingContract
{
    /** @var array<int, array<string, string>> the address of each page by locale */
    private array $addresses = [];

    /** @var array<int, array<string, string>> the text of each page by locale, with a token no source line holds (an error page prints the source of the test) */
    private array $texts = [];

    /**
     * One request through the whole cycle of the host, the visitor in French.
     *
     * @param array<string, string> $server
     */
    abstract protected function visit(string $method, string $uri, array $server = []): Response;

    /** A GET of the same address the way a visitor in English arrives (on Thelia the `lang` parameter, on Symfony the locale a host sets). */
    abstract protected function visitInEnglish(string $uri): Response;

    /**
     * Whether the host answers a visitor with no session in a cacheable way. Thelia opens a session on
     * every front request, so its whole cycle never does (`PageCachePolicy`; the row is played on the
     * listener by `PageCacheHeadersTest`).
     */
    abstract protected function sharesAVisitorWithNoSession(): bool;

    /** A cookie the host's session reads: a visitor who already has a session. */
    abstract protected function sessionCookie(): string;

    abstract protected function settingStore(): SettingStore;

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

    abstract protected function writeAddress(int $pageId, string $locale, string $address): void;

    public function testAPageIsServedOnItsAddressInItsLanguage(): void
    {
        $first = $this->aPage(['fr_FR' => 'Alpha en français', 'en_US' => 'Alpha in English']);
        $second = $this->aPage(['fr_FR' => 'Bravo en français', 'en_US' => 'Bravo in English']);

        $french = $this->visit('GET', '/'.$this->addresses[$first]['fr_FR']);
        self::assertSame(200, $french->getStatusCode());
        self::assertStringContainsString($this->text($first, 'fr_FR'), (string) $french->getContent());
        self::assertStringNotContainsString($this->text($first, 'en_US'), (string) $french->getContent());
        self::assertStringNotContainsString($this->text($second, 'fr_FR'), (string) $french->getContent());

        $english = $this->visit('GET', '/'.$this->addresses[$first]['en_US']);
        self::assertSame(200, $english->getStatusCode());
        self::assertStringContainsString($this->text($first, 'en_US'), (string) $english->getContent());
        self::assertStringNotContainsString($this->text($first, 'fr_FR'), (string) $english->getContent());

        self::assertStringContainsString($this->text($second, 'en_US'), (string) $this->visit('GET', '/'.$this->addresses[$second]['en_US'])->getContent());
    }

    public function testAPageNotLiveInALanguageIsNotFoundNeverServedInAnotherOne(): void
    {
        $page = $this->aPage(['fr_FR' => 'Seulement français', 'en_US' => 'Hidden English'], published: ['fr_FR']);
        $draft = $this->aPage(['fr_FR' => 'Brouillon', 'en_US' => 'Draft'], published: []);

        self::assertSame(200, $this->visit('GET', '/'.$this->addresses[$page]['fr_FR'])->getStatusCode());

        $english = $this->visit('GET', '/'.$this->addresses[$page]['en_US']);
        self::assertSame(404, $english->getStatusCode());
        self::assertStringNotContainsString($this->text($page, 'fr_FR'), (string) $english->getContent());
        self::assertStringNotContainsString($this->text($page, 'en_US'), (string) $english->getContent());

        self::assertSame(404, $this->visit('GET', '/'.$this->addresses[$draft]['fr_FR'])->getStatusCode());
        self::assertSame(404, $this->visit('GET', '/'.$this->addresses[$draft]['en_US'])->getStatusCode());
    }

    public function testTheConfiguredNotFoundPageAnswersWithTheNotFoundStatusAndNoindex(): void
    {
        $standIn = $this->aPage(['fr_FR' => 'Introuvable en français', 'en_US' => 'Not found in English']);
        $this->settingStore()->set(CmsSettings::NOT_FOUND_PAGE, (string) $standIn);

        $response = $this->visit('GET', '/une-adresse-qui-nexiste-pas');

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('noindex', $response->headers->get('X-Robots-Tag'));
        self::assertStringContainsString($this->text($standIn, 'fr_FR'), (string) $response->getContent());
        self::assertStringNotContainsString($this->text($standIn, 'en_US'), (string) $response->getContent());
    }

    public function testThereIsNoStandInWhenNoneIsConfiguredWhenItIsNotPublishedInTheLanguageOrOnAReservedPath(): void
    {
        $standIn = $this->aPage(['fr_FR' => 'Introuvable en français', 'en_US' => 'Not found in English'], published: ['fr_FR']);

        $none = $this->visit('GET', '/une-adresse-qui-nexiste-pas');
        self::assertSame(404, $none->getStatusCode());
        self::assertStringNotContainsString($this->text($standIn, 'fr_FR'), (string) $none->getContent(), 'None is configured yet.');

        $this->settingStore()->set(CmsSettings::NOT_FOUND_PAGE, (string) $standIn);

        $gone = $this->aPage(['fr_FR' => 'Disparue', 'en_US' => 'Gone'], published: []);
        $notPublished = $this->visit('GET', '/'.$this->addresses[$gone]['en_US']);
        self::assertSame(404, $notPublished->getStatusCode());
        self::assertStringNotContainsString($this->text($standIn, 'fr_FR'), (string) $notPublished->getContent(), 'The stand-in is not published in English: no stand-in, and never in French.');

        $reserved = $this->visit('GET', '/admin/rien-du-tout');
        self::assertStringNotContainsString($this->text($standIn, 'fr_FR'), (string) $reserved->getContent());
    }

    public function testTheHomePageLeavesItsOwnAddressForTheRootAndTheQueryIsDropped(): void
    {
        $home = $this->aPage(['fr_FR' => 'Accueil', 'en_US' => 'Welcome']);
        $other = $this->aPage(['fr_FR' => 'Autre', 'en_US' => 'Other']);
        $this->settingStore()->set(CmsSettings::HOME_PAGE, (string) $home);

        $response = $this->visit('GET', '/'.$this->addresses[$home]['fr_FR'].'?utm_source=news');

        self::assertSame(301, $response->getStatusCode());
        self::assertSame('/', $this->pathOf($response), 'The root, the query dropped.');
        self::assertSame(200, $this->visit('GET', '/'.$this->addresses[$other]['fr_FR'])->getStatusCode());
    }

    public function testTheHomePageIsOnTheRootInTheLanguageOfTheVisitor(): void
    {
        $home = $this->aPage(['fr_FR' => 'Accueil', 'en_US' => 'Welcome']);
        $this->aPage(['fr_FR' => 'Autre', 'en_US' => 'Other']);
        $this->settingStore()->set(CmsSettings::HOME_PAGE, (string) $home);

        $french = $this->visit('GET', '/');
        self::assertSame(200, $french->getStatusCode());
        self::assertStringContainsString($this->text($home, 'fr_FR'), (string) $french->getContent());
        self::assertStringNotContainsString($this->text($home, 'en_US'), (string) $french->getContent());

        $english = $this->visitInEnglish('/');
        self::assertSame(200, $english->getStatusCode());
        self::assertStringContainsString($this->text($home, 'en_US'), (string) $english->getContent());
    }

    public function testATrailingSlashGoesToTheAddressWithoutOneForGetAndHeadWithTheQueryKeptInOneHop(): void
    {
        $page = $this->aPage(['fr_FR' => 'Atelier', 'en_US' => 'Workshop']);
        $address = $this->addresses[$page]['fr_FR'];

        foreach (['GET', 'HEAD'] as $method) {
            $response = $this->visit($method, '/'.$address.'/');
            self::assertSame(301, $response->getStatusCode(), $method);
            self::assertSame('http://localhost/'.$address, $response->headers->get('Location'), $method.': the host asked for, no query mark.');
        }

        $several = $this->visit('GET', '/'.$address.'///?b=deux&a=1');
        self::assertSame(301, $several->getStatusCode());
        self::assertSame('/'.$address, $this->pathOf($several), 'One hop.');
        self::assertSame('b=deux&a=1', $this->queryOf($several), 'The query as it came, not sorted.');

        self::assertNotSame(301, $this->visit('POST', '/'.$address.'/')->getStatusCode(), 'A posted form is not redirected.');
        self::assertSame(404, $this->visit('GET', '/rien-du-tout/')->getStatusCode());
    }

    /**
     * Measured on Thelia first (lot 5E), then done the same on Symfony: a POST on the address of a page
     * renders the page, 200, as a GET does. Nothing in the module refuses a method.
     */
    public function testAPostOnTheAddressOfAPageRendersThePageAsAGetDoes(): void
    {
        $page = $this->aPage(['fr_FR' => 'Atelier', 'en_US' => 'Workshop']);

        $response = $this->visit('POST', '/'.$this->addresses[$page]['fr_FR']);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString($this->text($page, 'fr_FR'), (string) $response->getContent());
    }

    public function testAFormerAddressAnswersWithARedirectionToTheCurrentOne(): void
    {
        $page = $this->aPage(['fr_FR' => 'Atelier', 'en_US' => 'Workshop']);
        $former = $this->addresses[$page]['fr_FR'];
        $this->writeAddress($page, 'fr_FR', 'nouvelle-adresse-'.$page);

        $response = $this->visit('GET', '/'.$former);

        self::assertSame(301, $response->getStatusCode());
        self::assertSame('/nouvelle-adresse-'.$page, $this->pathOf($response));
    }

    public function testTheRobotsHeaderOfANoindexPageAndNoneOtherwise(): void
    {
        $hidden = $this->aPage(['fr_FR' => 'Cachée', 'en_US' => 'Hidden'], columns: ['fr_FR' => ['noindex' => 1]]);
        $shown = $this->aPage(['fr_FR' => 'Visible', 'en_US' => 'Shown']);
        $nofollowOnly = $this->aPage(['fr_FR' => 'Sans suivi', 'en_US' => 'No follow'], columns: ['fr_FR' => ['nofollow' => 1]]);

        self::assertSame('noindex', $this->visit('GET', '/'.$this->addresses[$hidden]['fr_FR'])->headers->get('X-Robots-Tag'));
        self::assertNull($this->visit('GET', '/'.$this->addresses[$hidden]['en_US'])->headers->get('X-Robots-Tag'), 'The other language of the page is not noindex.');
        self::assertNull($this->visit('GET', '/'.$this->addresses[$shown]['fr_FR'])->headers->get('X-Robots-Tag'));
        self::assertNull($this->visit('GET', '/'.$this->addresses[$nofollowOnly]['fr_FR'])->headers->get('X-Robots-Tag'), 'A nofollow alone sends no header.');
    }

    public function testAPageCarriesItsCacheTagsAndIsSharedOnlyWithATtlAndNoSession(): void
    {
        $page = $this->aPage(['fr_FR' => 'Atelier', 'en_US' => 'Workshop']);
        $other = $this->aPage(['fr_FR' => 'Autre', 'en_US' => 'Other']);
        $uri = '/'.$this->addresses[$page]['fr_FR'];

        $this->settingStore()->set(CmsSettings::HTTP_CACHE_TTL, '0');
        $off = $this->visit('GET', $uri);
        self::assertStringContainsString('cms-page-'.$page, (string) $off->headers->get('Cache-Tag'));
        self::assertStringNotContainsString('cms-page-'.$other, (string) $off->headers->get('Cache-Tag'));
        self::assertStringContainsString('cms-page-'.$page, (string) $off->headers->get('Surrogate-Key'));
        self::assertStringContainsString('no-store', (string) $off->headers->get('Cache-Control'));
        self::assertStringContainsString('private', (string) $off->headers->get('Cache-Control'));

        $this->settingStore()->set(CmsSettings::HTTP_CACHE_TTL, '600');
        $shared = $this->visit('GET', $uri);
        if ($this->sharesAVisitorWithNoSession()) {
            self::assertSame('600', (string) $shared->headers->getCacheControlDirective('s-maxage'));
            self::assertTrue($shared->headers->getCacheControlDirective('public'));
        } else {
            self::assertStringContainsString('no-store', (string) $shared->headers->get('Cache-Control'), 'The host opens a session for every visitor, so nothing is shared.');
        }

        self::assertStringContainsString('cms-page-'.$page, (string) $shared->headers->get('Cache-Tag'));

        $withCookie = $this->visit('GET', $uri, ['HTTP_COOKIE' => $this->sessionCookie()]);
        self::assertStringContainsString('no-store', (string) $withCookie->headers->get('Cache-Control'), 'A visitor with a session is never given a shared page.');
    }

    public function testAClosedSiteAnswers503WithRetryAfterNoStoreAndNoindexExceptTheBackOffice(): void
    {
        $page = $this->aPage(['fr_FR' => 'Atelier', 'en_US' => 'Workshop']);
        $this->settingStore()->set(CmsSettings::MAINTENANCE_ACTIVE, '1');

        $closed = $this->visit('GET', '/'.$this->addresses[$page]['fr_FR']);

        self::assertSame(503, $closed->getStatusCode());
        self::assertSame((string) CmsSettings::RETRY_AFTER, $closed->headers->get('Retry-After'));
        self::assertStringContainsString('no-store', (string) $closed->headers->get('Cache-Control'));
        self::assertMatchesRegularExpression('/<meta[^>]+name="robots"[^>]+noindex/i', (string) $closed->getContent());
        self::assertNull($closed->headers->get('X-Robots-Tag'));
        self::assertStringNotContainsString($this->text($page, 'fr_FR'), (string) $closed->getContent());

        self::assertSame(503, $this->visit('GET', '/')->getStatusCode(), 'The root is closed too.');
        self::assertNotSame(503, $this->visit('GET', '/admin')->getStatusCode(), 'The back office stays open.');
    }

    /**
     * A page stored with its texts, published and addressed in each language it has texts in.
     *
     * @param array<string, string>                         $titles    by locale, also the text of the page
     * @param list<string>|null                             $published the locales the page is published in; null for all of them
     * @param array<string, array<string, int|string|null>> $columns   more columns of the texts, by locale
     */
    private function aPage(array $titles, ?array $published = null, array $columns = []): int
    {
        $page = $this->storePage(['parent' => 0, 'visible' => 1]);

        foreach ($titles as $locale => $title) {
            $text = $title.' '.bin2hex(random_bytes(4));
            $this->texts[$page][$locale] = $text;
            $this->storeTexts($page, $locale, ['title' => $text] + ($columns[$locale] ?? []));

            if (null === $published || \in_array($locale, $published, true)) {
                $this->storeContent($page, $locale, ['published_html' => '<p>'.$text.'</p>', 'published_at' => '2026-01-02 10:00:00']);
            }

            $address = 'p'.$page.'-'.strtolower(substr($locale, 0, 2));
            $this->writeAddress($page, $locale, $address);
            $this->addresses[$page][$locale] = $address;
        }

        return $page;
    }

    private function text(int $pageId, string $locale): string
    {
        return $this->texts[$pageId][$locale];
    }

    private function pathOf(Response $response): string
    {
        return (string) parse_url((string) $response->headers->get('Location'), \PHP_URL_PATH);
    }

    private function queryOf(Response $response): string
    {
        return (string) parse_url((string) $response->headers->get('Location'), \PHP_URL_QUERY);
    }
}
