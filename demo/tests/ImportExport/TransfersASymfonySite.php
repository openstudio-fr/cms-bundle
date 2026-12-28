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

namespace App\Tests\ImportExport;

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Symfony\Media\DbalMediaLibrary;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The application the contracts of the export and of the import are played on: emptied before each test, and after it
 * of what the other suites do not expect to find.
 */
trait TransfersASymfonySite
{
    #[Before]
    protected function openAnEmptySite(): void
    {
        self::bootKernel();
        $this->emptyTheTables();
        $requests = self::getContainer()->get('request_stack');
        self::assertInstanceOf(RequestStack::class, $requests);
        $requests->push(Request::create('/admin/cms/pages'));
    }

    #[After]
    protected function emptyTheTables(): void
    {
        $this->emptyTheSite();

        foreach (['cms_menu', 'cms_form', 'cms_component', 'cms_page_type', 'cms_tag', 'cms_setting', DbalMediaLibrary::TABLE] as $table) {
            $this->writeOnTheSite('DELETE FROM '.$table);
        }
    }

    protected function serviceOfTheSite(string $class): object
    {
        $service = self::getContainer()->get('test.'.$class);
        self::assertInstanceOf($class, $service);

        return $service;
    }

    protected function localeOfTheSite(): string
    {
        return 'fr_FR';
    }

    protected function rowsOfTheSite(string $sql): array
    {
        return $this->connection()->fetchAllAssociative($sql);
    }

    protected function writeOnTheSite(string $sql): void
    {
        $this->connection()->executeStatement($sql);
    }

    protected function forgetTheAddresses(): void
    {
        $this->writeOnTheSite('DELETE FROM cms_address');
    }

    protected function addressOf(int $pageId, string $locale): ?string
    {
        return $this->serviceOfTheSite(PageAddresses::class)->current($pageId, $locale);
    }

    protected function anImageNamed(string $fileName): int
    {
        $this->connection()->insert(DbalMediaLibrary::TABLE, ['file_name' => $fileName, 'mime_type' => 'image/jpeg', 'width' => 4, 'height' => 3, 'weight' => 1, 'decorative' => 0, 'created_at' => '2026-10-01 00:00:00']);

        return (int) $this->connection()->lastInsertId();
    }

    /** Nothing: a row is read again from the table each time. */
    protected function forgetWhatIsInMemory(): void
    {
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
