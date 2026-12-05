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

namespace App\Tests\Admin;

use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use OpenStudio\CmsBundle\Zone\HeaderZone;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Security\Core\User\InMemoryUser;
use OpenStudio\CmsBundle\Tests\Contract\Admin\HeaderZoneScreenContract;

/**
 * The way into the header zone on a Symfony application, in the minimal layout of the bundle: the contract of the
 * screen, and what is this host's own: the sign-in, who may open it, the entry of the navigation, no notice of a module
 * of the host that draws in the same place.
 */
final class HeaderZoneScreenTest extends WebTestCase
{
    use HeaderZoneScreenContract;
    use ScreenHost;

    protected function setUp(): void
    {
        $this->startScreenHost();
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();

        parent::tearDown();
    }

    public function testTheContentScreenOfTheZoneWarnsOfNoModuleOfTheHost(): void
    {
        $zone = $this->headerZone()->ensure()->id;

        $notes = $this->openScreen(\sprintf('/admin/cms/pages/%d/content', $zone))->filterXPath('//*[@data-testid="cms-content-notes"]');

        self::assertStringContainsString('under the header of every page of the site', $notes->text(''));
        self::assertSame(2, $notes->filterXPath('.//p')->count(), 'Where the zone is drawn and where it is online: no note of a module of the host.');
    }

    public function testTheEntryIsInTheNavigationAndTheSettingsLeadToIt(): void
    {
        $screen = $this->openScreen('/admin/cms/pages');
        $entry = $screen->filterXPath('//*[@data-testid="bo-nav-cms-header-zone"]');

        self::assertSame(1, $entry->count(), 'The navigation offers the header zone.');
        self::assertSame('/admin/cms/zones/header', parse_url((string) ($entry->attr('href') ?? $entry->filterXPath('.//a')->attr('href')), \PHP_URL_PATH));
        self::assertSame(1, $this->openScreen('/admin/cms/settings')->filterXPath('//*[@data-testid="cms-settings-header-zone"]')->count(), 'The settings link to it.');
    }

    public function testAnAnonymousVisitorIsSentToTheSignIn(): void
    {
        $this->client->getCookieJar()->clear();

        $this->client->request('GET', self::ENTRY, [], [], ['HTTP_ACCEPT' => 'text/html']);

        self::assertResponseRedirects('/login?_target_path=/admin/cms/zones/header');
    }

    public function testAnAccountOfTheHostThatIsNoAdministratorOfTheCmsIsRefused(): void
    {
        $this->client->loginUser(new InMemoryUser('customer', 'customer', ['ROLE_USER']), 'main');

        $this->client->request('GET', self::ENTRY);
        self::assertResponseStatusCodeSame(403);

        $this->client->request('POST', self::ENTRY, [], [], ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
        self::assertResponseStatusCodeSame(403);
        self::assertNull($this->headerZone()->find());
    }

    public function testAnEditorOfThePagesMakesTheZone(): void
    {
        $this->client->loginUser(new InMemoryUser('editor-pages', 'editor', ['ROLE_CMS_PAGE_VIEW', 'ROLE_CMS_PAGE_UPDATE']), 'main');
        $token = $this->tokenOfTheEntry($this->openScreen(self::ENTRY));

        self::assertSame(302, $this->sendRequest('POST', self::ENTRY, ['_token' => $token]));
        self::assertNotNull($this->headerZone()->find());
    }

    /**
     * Left over from the list of the pages (6C2b): the layout has no icon font, so the icon of the search button is
     * hidden (`.bi`) and its words sit in a visually hidden span: the button was an empty pill. The sheet of the layout
     * shows the words of such a button.
     */
    public function testTheSearchButtonOfTheFilterBarOfThePagesShowsItsWordsWhereTheIconIsHidden(): void
    {
        $this->aPublishedPage('Une page');
        $screen = $this->openScreen('/admin/cms/pages');
        $button = $screen->filterXPath('//*[@data-testid="cms-pages-search-submit"]');

        self::assertSame(1, $button->count());
        self::assertSame(1, $screen->filterXPath('//*[@data-testid="cms-pages-search-submit"]/i[contains(@class, "bi")]/following-sibling::span[contains(@class, "visually-hidden")]')->count(), 'An icon, then its words: what the sheet has to show.');

        $href = (string) $screen->filterXPath('//link[contains(@href, "cms-admin.css")]')->attr('href');
        $this->client->request('GET', $href);
        $sheet = $this->client->getResponse() instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse ? (string) file_get_contents($this->client->getResponse()->getFile()->getPathname()) : $this->lastBody();

        self::assertStringContainsString('.btn > i.bi:first-child + .visually-hidden:last-child { position: static;', $sheet);
    }

    protected function signInAsViewerOfPages(): void
    {
        $this->client->loginUser(new InMemoryUser('viewer', 'viewer', ['ROLE_CMS_PAGE_VIEW']), 'main');
    }

    protected function signInWithNoRightOnPages(): void
    {
        $this->client->loginUser(new InMemoryUser('viewer-settings', 'viewer', ['ROLE_CMS_SETTINGS_VIEW']), 'main');
    }

    protected function headerZone(): HeaderZone
    {
        return $this->testService(HeaderZone::class);
    }

    protected function pageWriter(): CmsPageWriter
    {
        return $this->testService(CmsPageWriter::class);
    }

    protected function languages(): Languages
    {
        return $this->testService(Languages::class);
    }

    protected function locale(): string
    {
        return 'fr_FR';
    }

    protected function anotherLocale(): string
    {
        return 'en_US';
    }

    protected function aPublishedPage(string $title): int
    {
        $connection = $this->connection();
        $connection->insert(DbalPageRows::TABLE, ['parent' => 0, 'visible' => 1, 'page_type' => 'default', 'title_band' => 1]);
        $id = (int) $connection->lastInsertId();
        $connection->insert(DbalPageRows::TEXTS, ['id' => $id, 'locale' => $this->locale(), 'title' => $title]);
        $connection->insert(DbalPageContentRows::TABLE, ['page_id' => $id, 'locale' => $this->locale(), 'published_html' => '<p>Corps '.$title.'</p>', 'published_at' => '2026-01-02 10:00:00']);
        $this->testService(PageAddresses::class)->write($id, $this->locale(), 'page-'.$id);

        return $id;
    }

    protected function pathOf(int $pageId): string
    {
        return '/page-'.$pageId;
    }

    protected function visit(string $path): string
    {
        $this->client->request('GET', $path);
        self::assertSame(200, $this->client->getResponse()->getStatusCode(), $path);

        return (string) $this->client->getResponse()->getContent();
    }

    protected function binAndVisibility(int $pageId): array
    {
        $row = $this->connection()->fetchAssociative('SELECT visible, deleted_at FROM '.DbalPageRows::TABLE.' WHERE id = ?', [$pageId]);
        self::assertIsArray($row);

        return ['binned' => null !== $row['deleted_at'], 'visible' => 1 === (int) $row['visible']];
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function testService(string $class): object
    {
        $service = self::getContainer()->get('test.'.$class);
        self::assertInstanceOf($class, $service);

        return $service;
    }

    private function clean(): void
    {
        foreach (['cms_content_step', 'cms_page_revision', DbalPageContentRows::TABLE, DbalPageRows::TEXTS, DbalPageRows::TABLE, 'cms_address', 'cms_setting'] as $table) {
            $this->connection()->executeStatement('DELETE FROM '.$table);
        }
    }
}
