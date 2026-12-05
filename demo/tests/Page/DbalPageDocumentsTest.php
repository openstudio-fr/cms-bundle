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
use OpenStudio\CmsBundle\Page\Document\PageDocuments;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageDocuments;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use OpenStudio\CmsBundle\Tests\Contract\Page\PageDocumentsContract;

/**
 * The files of the pages on a Symfony application: rows of `cms_page_document`
 * and `cms_page_document_i18n` through DBAL, four-byte characters stored as
 * they are.
 */
final class DbalPageDocumentsTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use PageDocumentsContract;

    protected function setUp(): void
    {
        // The pages go with what holds a key to them.
        $this->connection()->executeStatement('DELETE FROM '.DbalPageRows::TABLE);
        $this->connection()->executeStatement('DELETE FROM '.DbalPageDocuments::TABLE);
    }

    protected function documents(): PageDocuments
    {
        $documents = self::getContainer()->get('test.'.PageDocuments::class);
        self::assertInstanceOf(DbalPageDocuments::class, $documents);

        return $documents;
    }

    protected function aPage(): int
    {
        $this->connection()->insert(DbalPageRows::TABLE, ['page_type' => 'contract']);

        return (int) $this->connection()->lastInsertId();
    }

    protected function storedDates(int $documentId): array
    {
        $row = $this->connection()->fetchNumeric('SELECT created_at, updated_at FROM '.DbalPageDocuments::TABLE.' WHERE id = ?', [$documentId]);
        self::assertIsArray($row);

        return [(string) $row[0], (string) $row[1]];
    }

    protected function storedTextRows(int $documentId): int
    {
        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM '.DbalPageDocuments::TEXTS.' WHERE id = ?', [$documentId]);
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
