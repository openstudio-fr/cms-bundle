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

namespace App\Tests\Page;

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Page\Admin\CmsPageWriter;
use OpenStudio\CmsBundle\Page\PageTagWriter;
use OpenStudio\CmsBundle\Page\PageTypeWriter;
use OpenStudio\CmsBundle\Page\PublishedPageRepository;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageContentRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageTagRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageTypeRows;
use OpenStudio\CmsBundle\Tests\Contract\Page\PublishedPagesContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * What the theme reads of the pages online, on a Symfony host: the contract of the core, played on the DBAL storage.
 */
final class PublishedPagesTest extends KernelTestCase
{
    use PublishedPagesContract;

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

    protected function pageTypeWriter(): PageTypeWriter
    {
        return $this->testService(PageTypeWriter::class);
    }

    protected function pageWriter(): CmsPageWriter
    {
        return $this->testService(CmsPageWriter::class);
    }

    protected function pageTags(): PageTagWriter
    {
        return $this->testService(PageTagWriter::class);
    }

    protected function publishedPages(): PublishedPageRepository
    {
        return $this->testService(PublishedPageRepository::class);
    }

    protected function locale(): string
    {
        return 'fr_FR';
    }

    protected function datePagePublication(int $page, string $at): void
    {
        $this->connection()->executeStatement('UPDATE '.DbalPageContentRows::TABLE.' SET published_at = ? WHERE page_id = ?', [$at, $page]);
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
        foreach (['cms_setting', DbalPageContentRows::TABLE, DbalPageRows::TEXTS, DbalPageRows::TABLE, DbalPageTagRows::TABLE, DbalPageTypeRows::TEXTS, DbalPageTypeRows::TABLE, 'cms_address'] as $table) {
            $this->connection()->executeStatement('DELETE FROM '.$table);
        }
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
