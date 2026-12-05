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

namespace App\Tests\Storage;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Page\Document\PageDocuments;
use OpenStudio\CmsBundle\Storage\Transactions;
use OpenStudio\CmsBundle\Symfony\Address\DbalPageAddresses;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageDocuments;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use OpenStudio\CmsBundle\Tests\Contract\Storage\TransactionsContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The unit of work on a Symfony application: the DBAL connection of the
 * application, which the documents and the addresses of the pages share.
 */
final class DbalTransactionsTest extends KernelTestCase
{
    use TransactionsContract;

    private ?Connection $other = null;

    protected function setUp(): void
    {
        // The documents go with their page, by the key.
        $this->connection()->executeStatement('DELETE FROM '.DbalPageRows::TABLE);
        $this->connection()->executeStatement('DELETE FROM '.DbalPageDocuments::TABLE);
        $this->connection()->executeStatement('DELETE FROM '.DbalPageAddresses::TABLE);
    }

    protected function tearDown(): void
    {
        $this->other?->close();
        $this->other = null;

        parent::tearDown();
    }

    protected function transactions(): Transactions
    {
        $transactions = self::getContainer()->get('test.'.Transactions::class);
        self::assertInstanceOf(Transactions::class, $transactions);

        return $transactions;
    }

    protected function documents(): PageDocuments
    {
        $documents = self::getContainer()->get('test.'.PageDocuments::class);
        self::assertInstanceOf(PageDocuments::class, $documents);

        return $documents;
    }

    protected function addresses(): PageAddresses
    {
        $addresses = self::getContainer()->get('test.'.PageAddresses::class);
        self::assertInstanceOf(PageAddresses::class, $addresses);

        return $addresses;
    }

    protected function aPage(): int
    {
        $this->connection()->insert(DbalPageRows::TABLE, ['page_type' => 'contract']);

        return (int) $this->connection()->lastInsertId();
    }

    protected function seenFromAnotherConnection(int $documentId): bool
    {
        $this->other ??= DriverManager::getConnection($this->connection()->getParams());

        return 1 === (int) $this->other->fetchOne('SELECT COUNT(*) FROM '.DbalPageDocuments::TABLE.' WHERE id = ?', [$documentId]);
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
