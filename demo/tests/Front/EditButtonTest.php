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

namespace App\Tests\Front;

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Content\Document;
use OpenStudio\CmsBundle\Http\PageCacheListener;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\Admin\PageDraft;
use OpenStudio\CmsBundle\Page\Admin\PageForm;
use OpenStudio\CmsBundle\Preview\PreviewLink;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Settings\CmsSettings;
use OpenStudio\CmsBundle\Settings\SettingStore;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use OpenStudio\CmsBundle\Symfony\Security\CmsAttributes;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * The button that takes an administrator from a page of the site to its content screen, through the whole kernel of
 * a Symfony host: the served page, the home page, the page shown on a missing address, who sees it, the headers of
 * the answer that carries it, and the preview that does not.
 */
final class EditButtonTest extends WebTestCase
{
    private const string BUTTON = '//a[contains(concat(" ", normalize-space(@class), " "), " cms-edit-button ")]';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();

        parent::tearDown();
    }

    public function testAnAdministratorWhoMayChangePagesIsTakenToTheContentScreenInTheLanguageServed(): void
    {
        $page = $this->aPage();
        $this->signInAsAdministrator();

        $button = $this->buttonAt('/atelier-'.$page);
        self::assertCount(1, $button, 'One button on the page.');
        self::assertSame(\sprintf('/admin/cms/pages/%d/content?edit_locale=fr_FR', $page), $button->attr('href'));
        self::assertSame('Modifier cette page', trim($button->text()));

        $english = $this->buttonAt('/workshop-'.$page);
        self::assertSame(\sprintf('/admin/cms/pages/%d/content?edit_locale=en_US', $page), $english->attr('href'), 'The language of the page served is the one the screen opens on.');
        self::assertSame('Edit this page', trim($english->text()));
    }

    public function testTheLinkOpensTheContentScreenOfThePage(): void
    {
        $page = $this->aPage();
        $this->signInAsAdministrator();

        $href = (string) $this->buttonAt('/workshop-'.$page)->attr('href');
        $screen = $this->client->request('GET', $href);

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertGreaterThan(0, $screen->filterXPath('//*[@data-testid]')->count(), 'The screen of the content is drawn.');
    }

    public function testTheHomePageOnTheRootLeadsToItsOwnScreen(): void
    {
        $home = $this->aPage();
        $this->settings()->set(CmsSettings::HOME_PAGE, (string) $home);
        $this->signInAsAdministrator();

        self::assertSame(\sprintf('/admin/cms/pages/%d/content?edit_locale=fr_FR', $home), $this->buttonAt('/')->attr('href'));
    }

    public function testThePageShownOnAMissingAddressLeadsToItsOwnScreenAndStaysAMissingAddress(): void
    {
        $standIn = $this->aPage();
        $this->settings()->set(CmsSettings::NOT_FOUND_PAGE, (string) $standIn);
        $this->signInAsAdministrator();

        $crawler = $this->client->request('GET', '/une-adresse-qui-n-existe-pas');

        self::assertSame(404, $this->client->getResponse()->getStatusCode(), 'Still a missing address.');
        self::assertSame(\sprintf('/admin/cms/pages/%d/content?edit_locale=fr_FR', $standIn), $crawler->filterXPath(self::BUTTON)->attr('href'));
    }

    public function testAPageWithTheButtonIsNobodyElses(): void
    {
        $page = $this->aPage();
        // A site that shares its pages: the same page, asked for by a visitor, is public.
        $this->settings()->set(CmsSettings::HTTP_CACHE_TTL, '300');
        $this->buttonAt('/atelier-'.$page);
        self::assertStringContainsString('public', (string) $this->client->getResponse()->headers->get('Cache-Control'), 'The page of a visitor is shared: the test can tell it from a page kept private.');

        self::assertNull($this->client->getRequest()->attributes->get(PageCacheListener::PERSONAL_ATTRIBUTE), 'Nothing personal on the page of a visitor.');

        $this->signInAsAdministrator();
        self::assertCount(1, $this->buttonAt('/atelier-'.$page));
        $cacheControl = (string) $this->client->getResponse()->headers->get('Cache-Control');

        // The session of the administrator already keeps the answer from a shared cache on this host: the mark
        // of the button is what says it, whatever carries the session, and is read on the request.
        self::assertTrue($this->client->getRequest()->attributes->get(PageCacheListener::PERSONAL_ATTRIBUTE));
        self::assertStringContainsString('private', $cacheControl);
        self::assertStringContainsString('no-store', $cacheControl);
        self::assertStringNotContainsString('public', $cacheControl);
    }

    public function testAVisitorSeesNoButton(): void
    {
        $page = $this->aPage();

        self::assertCount(0, $this->buttonAt('/atelier-'.$page));
    }

    public function testAnAccountWhoMayOnlyReadThePagesSeesNoButton(): void
    {
        $page = $this->aPage();
        // A user of the provider of the kernel (the access a request reads is the provider's): the view of the pages and nothing more.
        $this->client->loginUser(new InMemoryUser('viewer', 'viewer', [CmsAttributes::role(CmsAttributes::of(CmsResources::PAGE, AccessLevel::View))]), 'main');

        self::assertCount(0, $this->buttonAt('/atelier-'.$page));
    }

    public function testAnAccountWhoMayChangePagesWithoutBeingAnAdministratorOfEverythingSeesTheButton(): void
    {
        $page = $this->aPage();
        $this->client->loginUser(new InMemoryUser('editor-pages', 'editor', [
            CmsAttributes::role(CmsAttributes::of(CmsResources::PAGE, AccessLevel::View)),
            CmsAttributes::role(CmsAttributes::of(CmsResources::PAGE, AccessLevel::Update)),
        ]), 'main');

        self::assertCount(1, $this->buttonAt('/atelier-'.$page));
    }

    public function testASignedInAccountWithARightOnAnotherSectionOnlySeesNoButton(): void
    {
        $page = $this->aPage();
        $this->client->loginUser(new InMemoryUser('viewer-forms', 'viewer', [CmsAttributes::role(CmsAttributes::of(CmsResources::FORM, AccessLevel::View))]), 'main');

        self::assertCount(0, $this->buttonAt('/atelier-'.$page));
    }

    public function testThePreviewOfADraftShowsNoButton(): void
    {
        $writer = self::getContainer()->get('test.'.CmsPageWriter::class);
        self::assertInstanceOf(CmsPageWriter::class, $writer);
        $draft = $writer->saveDraft(null, 'fr_FR', new PageDraft(title: 'Brouillon de test'), new PageForm());
        $writer->saveContent($draft, 'fr_FR', Document::richText('<p>Texte du brouillon</p>'));
        $links = self::getContainer()->get('test.'.PreviewLink::class);
        self::assertInstanceOf(PreviewLink::class, $links);
        $this->signInAsAdministrator();

        $preview = $links->urlFor($draft, 'fr_FR');
        $crawler = $this->client->request('GET', (string) parse_url($preview, \PHP_URL_PATH).'?'.parse_url($preview, \PHP_URL_QUERY));

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertStringContainsString('Texte du brouillon', (string) $this->client->getResponse()->getContent());
        self::assertCount(0, $crawler->filterXPath(self::BUTTON), 'The preview of a page never marks the page served.');
    }

    private function buttonAt(string $address): Crawler
    {
        $crawler = $this->client->request('GET', $address);

        self::assertSame(200, $this->client->getResponse()->getStatusCode(), $address.' answers '.$this->client->getResponse()->getStatusCode());

        return $crawler->filterXPath(self::BUTTON);
    }

    private function signInAsAdministrator(): void
    {
        $this->client->loginUser(new InMemoryUser('admin', 'admin', ['ROLE_CMS_ADMIN']), 'main');
    }

    private function aPage(): int
    {
        $connection = $this->connection();
        $connection->insert(DbalPageRows::TABLE, ['parent' => 0, 'visible' => 1]);
        $page = (int) $connection->lastInsertId();
        $addresses = self::getContainer()->get('test.'.PageAddresses::class);
        self::assertInstanceOf(PageAddresses::class, $addresses);

        foreach (['fr_FR' => ['Atelier', 'atelier'], 'en_US' => ['Workshop', 'workshop']] as $locale => [$title, $slug]) {
            $connection->insert(DbalPageRows::TEXTS, ['id' => $page, 'locale' => $locale, 'title' => $title]);
            $connection->insert(DbalPageContentRows::TABLE, ['page_id' => $page, 'locale' => $locale, 'published_html' => '<p>Corps '.$title.'</p>', 'published_at' => '2026-01-02 10:00:00']);
            $addresses->write($page, $locale, $slug.'-'.$page);
        }

        return $page;
    }

    private function settings(): SettingStore
    {
        $store = self::getContainer()->get('test.'.SettingStore::class);
        self::assertInstanceOf(SettingStore::class, $store);

        return $store;
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }

    private function clean(): void
    {
        foreach (['cms_page_revision', 'cms_content_step', 'cms_setting', DbalPageContentRows::TABLE, DbalPageRows::TEXTS, DbalPageRows::TABLE, 'cms_address'] as $table) {
            $this->connection()->executeStatement('DELETE FROM '.$table);
        }
    }
}
