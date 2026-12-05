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
use OpenStudio\CmsBundle\Form\Storage\FormValues;
use OpenStudio\CmsBundle\Form\Storage\SubmissionRows;
use OpenStudio\CmsBundle\Symfony\Form\DbalFormRows;
use OpenStudio\CmsBundle\Symfony\Form\DbalSubmissionRows;
use OpenStudio\CmsBundle\Tests\Contract\Form\SubmissionRowsContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class DbalSubmissionRowsTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use SubmissionRowsContract;

    private int $codes = 0;

    protected function setUp(): void
    {
        $this->connection()->executeStatement('DELETE FROM '.DbalFormRows::TABLE);
    }

    protected function submissionRows(): SubmissionRows
    {
        $rows = self::getContainer()->get('test.'.SubmissionRows::class);
        self::assertInstanceOf(DbalSubmissionRows::class, $rows);

        return $rows;
    }

    protected function aFormId(): int
    {
        $forms = self::getContainer()->get('test.'.FormRows::class);
        self::assertInstanceOf(FormRows::class, $forms);

        return $forms->addForm(new FormValues('rows-'.++$this->codes));
    }

    protected function eraseFormRow(int $formId): void
    {
        $this->connection()->delete(DbalFormRows::TABLE, ['id' => $formId]);
    }

    protected function storedSubmissionDates(int $id): array
    {
        $row = $this->connection()->fetchNumeric('SELECT created_at, updated_at FROM '.DbalSubmissionRows::TABLE.' WHERE id = ?', [$id]);
        self::assertIsArray($row);

        return [(string) $row[0], (string) $row[1]];
    }

    protected function storedSubmissionRows(int $formId): int
    {
        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM '.DbalSubmissionRows::TABLE.' WHERE form_id = ?', [$formId]);
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
