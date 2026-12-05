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

namespace App\Tests\ReadApi;

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Generation\ProvenanceMarks;
use OpenStudio\CmsBundle\Locale\LanguageAlternates;
use OpenStudio\CmsBundle\Menu\CmsMenuProvider;
use OpenStudio\CmsBundle\Menu\MenuCache;
use OpenStudio\CmsBundle\Menu\Storage\MenuRows;
use OpenStudio\CmsBundle\Page\CmsPageRenderer;
use OpenStudio\CmsBundle\Page\Document\PageDocuments;
use OpenStudio\CmsBundle\Page\Head\PageHeadNormalizer;
use OpenStudio\CmsBundle\Page\Head\PageHeads;
use OpenStudio\CmsBundle\Page\PublishedPageRepository;
use OpenStudio\CmsBundle\Page\ServedPage;
use OpenStudio\CmsBundle\Page\Storage\PageTypeRows;
use OpenStudio\CmsBundle\ReadApi\MenuPayload;
use OpenStudio\CmsBundle\ReadApi\PagePayload;
use OpenStudio\CmsBundle\Settings\SettingStore;
use OpenStudio\CmsBundle\Settings\SiteStylesheets;
use OpenStudio\CmsBundle\Settings\SiteStylesPlaceWriter;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageTypeRows;
use OpenStudio\CmsBundle\Twig\AiLabelExtension;
use OpenStudio\CmsBundle\Twig\CmsExtension;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use OpenStudio\CmsBundle\Tests\Contract\ReadApi\MenuPayloadContract;
use OpenStudio\CmsBundle\Tests\Contract\ReadApi\PagePayloadContract;
use Twig\Environment;

/**
 * What the read API says of a page and of a menu, over the tables of the bundle.
 */
final class ReadPayloadTest extends KernelTestCase
{
    use MenuPayloadContract;
    use PagePayloadContract;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();

        parent::tearDown();
    }

    protected function payload(): PagePayload
    {
        return new PagePayload(
            $this->service(CmsPageRenderer::class),
            $this->twig()->getExtension(CmsExtension::class),
            $this->twig()->getExtension(AiLabelExtension::class),
            $this->service(ProvenanceMarks::class),
            $this->stylesheets(),
            $this->normalizer(),
            $this->service(LanguageAlternates::class),
        );
    }

    protected function pages(): PublishedPageRepository
    {
        return $this->service(PublishedPageRepository::class);
    }

    protected function heads(): PageHeads
    {
        return $this->service(PageHeads::class);
    }

    protected function normalizer(): PageHeadNormalizer
    {
        return new PageHeadNormalizer();
    }

    protected function stylesheets(): SiteStylesheets
    {
        // Single use: the container wired it into the writer of the stylesheets, which is where it is read.
        $stylesheets = (new \ReflectionProperty(SiteStylesPlaceWriter::class, 'stylesheets'))->getValue($this->service(SiteStylesPlaceWriter::class));
        self::assertInstanceOf(SiteStylesheets::class, $stylesheets);

        return $stylesheets;
    }

    protected function settings(): SettingStore
    {
        return $this->service(SettingStore::class);
    }

    protected function pageTypes(): PageTypeRows
    {
        return $this->service(PageTypeRows::class);
    }

    protected function documents(): PageDocuments
    {
        return $this->service(PageDocuments::class);
    }

    protected function menuPayload(): MenuPayload
    {
        return new MenuPayload($this->service(CmsMenuProvider::class));
    }

    protected function menus(): MenuRows
    {
        return $this->service(MenuRows::class);
    }

    protected function menuCache(): MenuCache
    {
        return $this->service(MenuCache::class);
    }

    protected function storePage(array $columns = []): int
    {
        $this->connection()->insert(DbalPageRows::TABLE, $columns);

        return (int) $this->connection()->lastInsertId();
    }

    protected function storeTexts(int $pageId, string $locale, array $columns): void
    {
        $this->connection()->insert(DbalPageRows::TEXTS, ['id' => $pageId, 'locale' => $locale] + $columns);
    }

    protected function storeContent(int $pageId, string $locale, array $columns): void
    {
        $this->connection()->insert(DbalPageContentRows::TABLE, ['page_id' => $pageId, 'locale' => $locale] + $columns);
    }

    protected function writeAddress(int $pageId, string $locale, string $address): void
    {
        $this->service(PageAddresses::class)->write($pageId, $locale, $address);
    }

    protected function inRequestOf(?int $pageId, string $visitor, \Closure $then): mixed
    {
        $stack = self::getContainer()->get('request_stack');
        self::assertInstanceOf(RequestStack::class, $stack);
        $request = Request::create(null === $pageId ? '/an-application-route' : '/page');
        $request->attributes->set('_cms_locale', $visitor);

        if (null !== $pageId) {
            $request->attributes->set(ServedPage::PAGE, $pageId);
        }

        $stack->push($request);

        try {
            return $then();
        } finally {
            $stack->pop();
        }
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(string $class): object
    {
        $service = self::getContainer()->get('test.'.$class);
        self::assertInstanceOf($class, $service);

        return $service;
    }

    private function twig(): Environment
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        return $twig;
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }

    private function clean(): void
    {
        foreach (['cms_page_document_i18n', 'cms_page_document', DbalPageContentRows::TABLE, DbalPageRows::TEXTS, DbalPageRows::TABLE, 'cms_address', 'cms_setting', DbalPageTypeRows::TABLE, 'cms_menu_item_i18n', 'cms_menu_item', 'cms_menu_i18n', 'cms_menu'] as $table) {
            $this->connection()->executeStatement('DELETE FROM '.$table);
        }
    }
}
