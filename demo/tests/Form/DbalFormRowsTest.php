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

namespace App\Tests\Form;

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Form\Storage\FormRows;
use OpenStudio\CmsBundle\Symfony\Form\DbalFormRows;
use OpenStudio\CmsBundle\Tests\Contract\Form\FormRowsContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class DbalFormRowsTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use FormRowsContract;

    protected function setUp(): void
    {
        $this->connection()->executeStatement('DELETE FROM '.DbalFormRows::TABLE);
    }

    protected function formRows(): FormRows
    {
        $rows = self::getContainer()->get('test.'.FormRows::class);
        self::assertInstanceOf(DbalFormRows::class, $rows);

        return $rows;
    }

    protected function storedFormDates(int $formId): array
    {
        return $this->dates(DbalFormRows::TABLE, $formId);
    }

    protected function storedFieldDates(int $fieldId): array
    {
        return $this->dates(DbalFormRows::FIELDS, $fieldId);
    }

    protected function storedFormTextRows(int $formId): int
    {
        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM '.DbalFormRows::TEXTS.' WHERE id = ?', [$formId]);
    }

    protected function storedFieldTextRows(int $fieldId): int
    {
        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM '.DbalFormRows::FIELD_TEXTS.' WHERE id = ?', [$fieldId]);
    }

    protected function storedFieldRows(int $formId): int
    {
        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM '.DbalFormRows::FIELDS.' WHERE form_id = ?', [$formId]);
    }

    protected function storedTotals(): array
    {
        return [(int) $this->connection()->fetchOne('SELECT COUNT(*) FROM '.DbalFormRows::TABLE), (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM '.DbalFormRows::FIELDS)];
    }

    protected function eraseFormRow(int $formId): void
    {
        $this->connection()->delete(DbalFormRows::TABLE, ['id' => $formId]);
    }

    /**
     * @return array{string, string}
     */
    private function dates(string $table, int $id): array
    {
        $row = $this->connection()->fetchNumeric('SELECT created_at, updated_at FROM '.$table.' WHERE id = ?', [$id]);
        self::assertIsArray($row);

        return [(string) $row[0], (string) $row[1]];
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
