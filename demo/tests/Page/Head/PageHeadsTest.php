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

namespace App\Tests\Page\Head;

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Address\PageUrls;
use OpenStudio\CmsBundle\Locale\Languages;
use OpenStudio\CmsBundle\Page\PublishedPageRepository;
use OpenStudio\CmsBundle\Page\Storage\PageRows;
use OpenStudio\CmsBundle\Settings\HostValues;
use OpenStudio\CmsBundle\Settings\SettingStore;
use OpenStudio\CmsBundle\Symfony\Address\ConfiguredPageUrls;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use OpenStudio\CmsBundle\Tests\Contract\Page\PageHeadContract;

/**
 * The head of a page over the tables of a Symfony application, through DBAL.
 */
final class PageHeadsTest extends KernelTestCase
{
    use PageHeadContract;

    protected function setUp(): void
    {
        $connection = $this->connection();
        $connection->executeStatement('DELETE FROM '.DbalPageContentRows::TABLE);
        $connection->executeStatement('DELETE FROM '.DbalPageRows::TEXTS);
        $connection->executeStatement('DELETE FROM '.DbalPageRows::TABLE);
        $connection->executeStatement('DELETE FROM cms_address');
        $connection->executeStatement('DELETE FROM cms_setting');
    }

    protected function pageRows(): PageRows
    {
        return $this->service(PageRows::class);
    }

    protected function settingStore(): SettingStore
    {
        return $this->service(SettingStore::class);
    }

    protected function publishedPages(): PublishedPageRepository
    {
        return $this->service(PublishedPageRepository::class);
    }

    protected function pageUrlsFor(Languages $languages, HostValues $host): PageUrls
    {
        return new ConfiguredPageUrls($this->service(PageAddresses::class), $languages, $host);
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

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
