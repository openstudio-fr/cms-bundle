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

use App\Tests\Support\RecordingLogger;
use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\PageTagRows;
use OpenStudio\CmsBundle\Security\AccessLevel;
use OpenStudio\CmsBundle\Security\CmsResources;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageTagRows;
use OpenStudio\CmsBundle\Symfony\Security\CmsAttributes;
use OpenStudio\CmsBundle\Tests\Contract\Admin\TagScreenContract;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * The tags screen on a Symfony application, in the minimal layout of the bundle: the contract of the screen, and
 * what is this host's own (the sign-in, the editor, the token of a write, the activity log, the navigation).
 */
final class TagScreenTest extends WebTestCase
{
    use TagScreenContract;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $connection = $this->connection();
        $connection->executeStatement('DELETE FROM '.DbalPageRows::TEXTS);
        $connection->executeStatement('DELETE FROM '.DbalPageRows::TABLE);
        $connection->executeStatement('DELETE FROM '.DbalPageTagRows::TABLE);
        $this->client->loginUser(new InMemoryUser('admin', 'admin', ['ROLE_CMS_ADMIN']), 'main');
    }

    public function testAnAnonymousVisitorOpeningTheScreenIsSentToTheSignInScreen(): void
    {
        $this->client->getCookieJar()->clear();

        // What a browser asks for: a script gets the 403, a page the sign-in screen.
        $this->client->request('GET', '/admin/cms/tags', [], [], ['HTTP_ACCEPT' => 'text/html']);

        self::assertResponseRedirects('/login?_target_path=/admin/cms/tags');
    }

    public function testAnEditorMayAddATag(): void
    {
        $this->client->loginUser(new InMemoryUser('editor', 'editor', ['ROLE_CMS_EDITOR']), 'main');

        self::assertSame(302, $this->submitNameAsTheEditor('Recette'));

        self::assertNotNull($this->tagRows()->findByName('Recette'));
    }

    public function testAWriteWithoutTheTokenOfTheScreensIsRefused(): void
    {
        $form = $this->openScreen('/admin/cms/tags')->filterXPath('//*[@data-testid="cms-tag-add"]')->form();
        $form['page_tag[name]'] = 'Recette';
        $values = $form->getPhpValues();
        unset($values['_token']);

        self::assertSame(403, $this->sendRequest('POST', $form->getUri(), $values));

        self::assertNull($this->tagRows()->findByName('Recette'));
    }

    public function testEveryChangeIsLoggedWithWhatWasDoneAndWho(): void
    {
        RecordingLogger::$lines = [];
        $form = $this->openScreen('/admin/cms/tags')->filterXPath('//*[@data-testid="cms-tag-add"]')->form();
        $form['page_tag[name]'] = 'Recette';

        $this->sendRequest('POST', $form->getUri(), $form->getPhpValues());

        $tag = $this->tagRows()->findByName('Recette');
        self::assertNotNull($tag);
        $entries = array_values(array_filter(RecordingLogger::$lines, static fn (array $line): bool => ($line['context']['action'] ?? null) === 'CREATE'));
        self::assertCount(1, $entries);
        self::assertSame('Tag "Recette" added', $entries[0]['message']);
        self::assertSame(CmsResources::PAGE, $entries[0]['context']['resource']);
        self::assertSame($tag->id, $entries[0]['context']['object_id']);
        self::assertIsInt($entries[0]['context']['administrator_id']);
        self::assertSame('/admin/cms/tags', $entries[0]['context']['path']);
    }

    public function testRenamingThenDeletingATagIsLoggedUnderEachAction(): void
    {
        RecordingLogger::$lines = [];
        $this->submitNameAsTheEditor('Recette');
        $tag = $this->tagRows()->findByName('Recette');
        self::assertNotNull($tag);
        $form = $this->openScreen('/admin/cms/tags/'.$tag->id)->filterXPath('//*[@data-testid="cms-tag-rename"]')->form();
        $form['page_tag[name]'] = 'Recettes';
        $this->sendRequest('POST', $form->getUri(), $form->getPhpValues());
        $action = '/admin/cms/tags/'.$tag->id.'/delete';
        $token = (string) $this->openScreen('/admin/cms/tags')->filterXPath(\sprintf('//form[@action="%s"]//input[@name="_token"]', $action))->attr('value');
        $this->sendRequest('POST', $action, ['_token' => $token]);

        self::assertSame(
            [['CREATE', 'Tag "Recette" added'], ['UPDATE', 'Tag "Recette" renamed to "Recettes"'], ['DELETE', 'Tag "Recettes" deleted, 0 page(s) detached']],
            array_map(static fn (array $line): array => [$line['context']['action'], $line['message']], array_values(array_filter(RecordingLogger::$lines, static fn (array $line): bool => isset($line['context']['action'])))),
        );
    }

    public function testTheScreenIsDrawnInTheMinimalLayoutWithTheEntriesOfTheScreensThisHostHas(): void
    {
        $screen = $this->openScreen('/admin/cms/tags');

        self::assertSame('en', $screen->filterXPath('//html')->attr('lang'));
        self::assertSame('cms-tags', $screen->filterXPath('//body')->attr('data-testid'));
        self::assertSame(1, $screen->filterXPath('//h1')->count());
        $links = $screen->filterXPath('//*[@data-testid="bo-nav-cms"]//a');
        self::assertSame(
            ['/admin/cms/pages', '/admin/cms/settings/page-types', '/admin/cms/tags', '/admin/cms/zones/header', '/admin/cms/menus', '/admin/cms/forms', '/admin/cms/media', '/admin/cms/components', '/admin/cms/skills', '/admin/cms/styles', '/admin/cms/transfer', '/admin/cms/settings', '/admin/cms/documentation'],
            $links->each(static fn (Crawler $link): string => (string) parse_url((string) $link->attr('href'), \PHP_URL_PATH)),
            'The screens that exist on this host: pages, page templates, tags, header zone, menus, forms, media, components, skills, settings and the documentation, in the order of the section.',
        );
        self::assertStringNotContainsString('active', (string) $links->eq(0)->attr('class'));
        self::assertStringNotContainsString('active', (string) $links->eq(1)->attr('class'));
        self::assertStringContainsString('active', (string) $links->eq(2)->attr('class'), 'Tags, the screen on display.');
        self::assertSame(0, $screen->filterXPath('//*[@data-cms-linked-pages]')->count(), 'No tag with pages, no number to open the drawer of.');
    }

    public function testTheStylesheetOfTheLayoutIsLinkedAndServed(): void
    {
        $screen = $this->openScreen('/admin/cms/tags');
        $href = (string) $screen->filterXPath('//link[@rel="stylesheet"]')->attr('href');
        self::assertMatchesRegularExpression('#^/cms/admin-assets/cms-admin\.css\?v=[0-9a-f]{12}$#', $href);

        $this->client->request('GET', $href);

        self::assertResponseIsSuccessful();
        self::assertStringStartsWith('text/css', (string) $this->client->getResponse()->headers->get('Content-Type'));
    }

    protected function openScreen(string $url): Crawler
    {
        $crawler = $this->client->request('GET', $url);
        self::assertSame(200, $this->client->getResponse()->getStatusCode(), $url.' answers '.$this->client->getResponse()->getStatusCode().'.');

        return $crawler;
    }

    protected function sendRequest(string $method, string $url, array $parameters = [], array $server = []): int
    {
        $this->client->request($method, $url, $parameters, [], [] === $server ? ['HTTP_SEC_FETCH_SITE' => 'same-origin'] : $server);

        return $this->client->getResponse()->getStatusCode();
    }

    protected function lastScreen(): Crawler
    {
        return $this->client->getCrawler();
    }

    protected function followTheRedirect(): Crawler
    {
        return $this->client->followRedirect();
    }

    protected function signInAsViewerOfPages(): void
    {
        $this->client->loginUser(new InMemoryUser('viewer', 'viewer', [CmsAttributes::role(CmsAttributes::of(CmsResources::PAGE, AccessLevel::View))]), 'main');
    }

    protected function tagRows(): PageTagRows
    {
        $rows = self::getContainer()->get('test.'.PageTagRows::class);
        self::assertInstanceOf(PageTagRows::class, $rows);

        return $rows;
    }

    protected function pageRows(): PageRows
    {
        $rows = self::getContainer()->get('test.'.PageRows::class);
        self::assertInstanceOf(PageRows::class, $rows);

        return $rows;
    }

    private function submitNameAsTheEditor(string $name): int
    {
        $form = $this->openScreen('/admin/cms/tags')->filterXPath('//*[@data-testid="cms-tag-add"]')->form();
        $form['page_tag[name]'] = $name;

        return $this->sendRequest('POST', $form->getUri(), $form->getPhpValues());
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
