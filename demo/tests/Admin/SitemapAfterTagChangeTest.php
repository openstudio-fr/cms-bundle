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

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Page\Storage\NewPage;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Page\Storage\PageTagRows;
use OpenStudio\CmsBundle\Sitemap\SitemapCache;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageTagRows;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * Left open by lot 5E: the sitemap kept in the cache of a Symfony host is emptied when a page changes. The tag screen
 * writes through the invalidator of the core, so a tag renamed, recolored or deleted empties it, and the TTL is no
 * longer the only thing that holds until a page screen reaches this host.
 */
final class SitemapAfterTagChangeTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);
        $connection->executeStatement('DELETE FROM '.DbalPageRows::TEXTS);
        $connection->executeStatement('DELETE FROM '.DbalPageRows::TABLE);
        $connection->executeStatement('DELETE FROM '.DbalPageTagRows::TABLE);
        $cache = self::getContainer()->get('test.'.SitemapCache::class);
        self::assertInstanceOf(SitemapCache::class, $cache);
        $cache->invalidate();
        $this->client->loginUser(new InMemoryUser('admin', 'admin', ['ROLE_CMS_ADMIN']), 'main');
    }

    public function testRenamingATagCarriedByAPageEmptiesTheSitemapCache(): void
    {
        $tag = $this->tags()->add('Recette', null, null);
        $this->pages()->create(new NewPage(tagId: $tag->id));
        $this->sitemap('<old/>');

        $form = $this->client->request('GET', '/admin/cms/tags/'.$tag->id)->filterXPath('//*[@data-testid="cms-tag-rename"]')->form();
        $form['page_tag[name]'] = 'Recettes';
        $this->client->request('POST', $form->getUri(), $form->getPhpValues(), [], ['HTTP_SEC_FETCH_SITE' => 'same-origin']);

        self::assertResponseStatusCodeSame(302);
        self::assertSame('<new/>', $this->sitemap('<new/>'), 'The sitemap is drawn again.');
    }

    public function testDeletingATagCarriedByAPageEmptiesTheSitemapCache(): void
    {
        $tag = $this->tags()->add('Recette', null, null);
        $this->pages()->create(new NewPage(tagId: $tag->id));
        $this->sitemap('<old/>');

        $action = '/admin/cms/tags/'.$tag->id.'/delete';
        $token = (string) $this->client->request('GET', '/admin/cms/tags')->filterXPath(\sprintf('//form[@action="%s"]//input[@name="_token"]', $action))->attr('value');
        $this->client->request('POST', $action, ['_token' => $token], [], ['HTTP_SEC_FETCH_SITE' => 'same-origin']);

        self::assertResponseStatusCodeSame(302);
        self::assertSame('<new/>', $this->sitemap('<new/>'));
    }

    public function testRenamingATagNoPageCarriesLeavesTheSitemapAlone(): void
    {
        $tag = $this->tags()->add('Recette', null, null);
        $this->sitemap('<old/>');

        $form = $this->client->request('GET', '/admin/cms/tags/'.$tag->id)->filterXPath('//*[@data-testid="cms-tag-rename"]')->form();
        $form['page_tag[name]'] = 'Recettes';
        $this->client->request('POST', $form->getUri(), $form->getPhpValues(), [], ['HTTP_SEC_FETCH_SITE' => 'same-origin']);

        self::assertSame('<old/>', $this->sitemap('<new/>'), 'No page shows the tag: nothing to drop.');
    }

    private function sitemap(string $drawn): string
    {
        $cache = self::getContainer()->get('test.'.SitemapCache::class);
        self::assertInstanceOf(SitemapCache::class, $cache);

        return $cache->get('fr', 'localhost', static fn (): string => $drawn, static fn (): ?\DateTimeImmutable => null);
    }

    private function tags(): PageTagRows
    {
        $rows = self::getContainer()->get('test.'.PageTagRows::class);
        self::assertInstanceOf(PageTagRows::class, $rows);

        return $rows;
    }

    private function pages(): PageRows
    {
        $rows = self::getContainer()->get('test.'.PageRows::class);
        self::assertInstanceOf(PageRows::class, $rows);

        return $rows;
    }
}
