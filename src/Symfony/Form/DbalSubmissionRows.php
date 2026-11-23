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

namespace OpenStudio\CmsBundle\Symfony\Form;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use Doctrine\DBAL\Schema\ForeignKeyConstraint\ReferentialAction;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use OpenStudio\CmsBundle\Form\Storage\StoredSubmission;
use OpenStudio\CmsBundle\Form\Storage\SubmissionCriteria;
use OpenStudio\CmsBundle\Form\Storage\SubmissionRows;
use OpenStudio\CmsBundle\Form\Storage\SubmissionValues;
use OpenStudio\CmsBundle\Storage\StoredTime;
use OpenStudio\CmsBundle\Symfony\Storage\CmsTables;

/**
 * The answers to the forms in `cms_form_submission`, the table of `Config/TheliaMain.sql`.
 */
final readonly class DbalSubmissionRows implements SubmissionRows
{
    public const string TABLE = 'cms_form_submission';

    private const string COLUMNS = 'id, form_id, locale, email, data, ip_hash, status, created_at, updated_at';

    public function __construct(
        private Connection $connection,
    ) {
    }

    public function add(int $formId, SubmissionValues $values): int
    {
        $now = StoredTime::now();
        $this->connection->insert(self::TABLE, [
            'form_id' => $formId,
            'locale' => $values->locale,
            'email' => $values->email,
            'data' => $values->data,
            'ip_hash' => $values->ipHash,
            'status' => 'new',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int) $this->connection->lastInsertId();
    }

    public function find(int $formId, int $id): ?StoredSubmission
    {
        $row = $this->connection->fetchAssociative('SELECT '.self::COLUMNS.' FROM '.self::TABLE.' WHERE form_id = ? AND id = ?', [$formId, $id]);

        return false === $row ? null : $this->stored($row);
    }

    public function selected(int $formId, array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        return array_map($this->stored(...), $this->connection->fetchAllAssociative(
            'SELECT '.self::COLUMNS.' FROM '.self::TABLE.' WHERE form_id = ? AND id IN (?) ORDER BY id',
            [$formId, array_values(array_unique($ids))],
            [1 => ArrayParameterType::INTEGER],
        ));
    }

    public function page(int $formId, SubmissionCriteria $criteria, int $page, int $perPage): array
    {
        [$where, $params, $types] = $this->where($formId, $criteria);

        return array_map($this->stored(...), $this->connection->fetchAllAssociative(
            'SELECT '.self::COLUMNS.' FROM '.self::TABLE.' WHERE '.$where.' ORDER BY created_at DESC, id DESC LIMIT '.max(0, $perPage).' OFFSET '.(max(0, $page - 1) * max(0, $perPage)),
            $params,
            $types,
        ));
    }

    public function count(int $formId, SubmissionCriteria $criteria = new SubmissionCriteria()): int
    {
        [$where, $params, $types] = $this->where($formId, $criteria);

        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM '.self::TABLE.' WHERE '.$where, $params, $types);
    }

    public function each(int $formId, SubmissionCriteria $criteria): \Generator
    {
        [$where, $params, $types] = $this->where($formId, $criteria);
        $ids = array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM '.self::TABLE.' WHERE '.$where.' ORDER BY created_at DESC, id DESC', $params, $types));

        foreach (array_chunk($ids, self::BATCH) as $batch) {
            $rows = [];

            foreach ($this->connection->fetchAllAssociative(
                'SELECT '.self::COLUMNS.' FROM '.self::TABLE.' WHERE id IN (?)',
                [$batch],
                [ArrayParameterType::INTEGER],
            ) as $row) {
                $rows[(int) $row['id']] = $this->stored($row);
            }

            foreach ($batch as $id) {
                if (isset($rows[$id])) {
                    yield $rows[$id];
                }
            }
        }
    }

    public function countsByDay(int $formId, SubmissionCriteria $criteria): array
    {
        [$where, $params, $types] = $this->where($formId, $criteria);
        $counts = [];

        foreach ($this->connection->fetchAllAssociative('SELECT DATE(created_at) AS day, COUNT(*) AS total FROM '.self::TABLE.' WHERE '.$where.' GROUP BY day ORDER BY day', $params, $types) as $row) {
            $counts[(string) $row['day']] = (int) $row['total'];
        }

        return $counts;
    }

    public function dataOf(int $formId, SubmissionCriteria $criteria): \Generator
    {
        [$where, $params, $types] = $this->where($formId, $criteria);
        $after = 0;

        do {
            $rows = $this->connection->fetchAllAssociative(
                'SELECT id, data FROM '.self::TABLE.' WHERE '.$where.' AND id > '.$after.' ORDER BY id LIMIT '.self::BATCH,
                $params,
                $types,
            );

            foreach ($rows as $row) {
                $after = (int) $row['id'];

                yield $after => null === $row['data'] ? null : (string) $row['data'];
            }
        } while (self::BATCH === \count($rows));
    }

    public function changeStatus(int $formId, array $ids, string $status): int
    {
        if ([] === $ids) {
            return 0;
        }

        return (int) $this->connection->executeStatement(
            'UPDATE '.self::TABLE.' SET status = ?, updated_at = ? WHERE form_id = ? AND id IN (?) AND status <> ?',
            [$status, StoredTime::now(), $formId, array_values(array_unique($ids)), $status],
            [3 => ArrayParameterType::INTEGER],
        );
    }

    public function remove(int $formId, array $ids): int
    {
        if ([] === $ids) {
            return 0;
        }

        return (int) $this->connection->executeStatement(
            'DELETE FROM '.self::TABLE.' WHERE form_id = ? AND id IN (?)',
            [$formId, array_values(array_unique($ids))],
            [1 => ArrayParameterType::INTEGER],
        );
    }

    public function countCreatedBefore(int $formId, \DateTimeImmutable $cutoff): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM '.self::TABLE.' WHERE form_id = ? AND created_at < ?', [$formId, StoredTime::of($cutoff)]);
    }

    public function removeCreatedBefore(int $formId, \DateTimeImmutable $cutoff): int
    {
        return (int) $this->connection->executeStatement('DELETE FROM '.self::TABLE.' WHERE form_id = ? AND created_at < ?', [$formId, StoredTime::of($cutoff)]);
    }

    public function countAll(): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM '.self::TABLE);
    }

    public function countSince(\DateTimeImmutable $since): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM '.self::TABLE.' WHERE created_at >= ?', [StoredTime::of($since)]);
    }

    /**
     * The table, as `Config/TheliaMain.sql` makes it: after the table of the forms, whose key it holds.
     */
    public static function withTable(Schema $schema): Schema
    {
        if ($schema->hasTable(self::TABLE)) {
            return $schema;
        }

        $string = static fn (string $name, int $length): Column => Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length)->create();
        $nullableString = static fn (string $name, int $length): Column => Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length)->setNotNull(false)->create();

        $table = Table::editor()
            ->setUnquotedName(self::TABLE)
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->setAutoincrement(true)->create(),
                Column::editor()->setUnquotedName('form_id')->setTypeName(Types::INTEGER)->create(),
                $string('locale', 5),
                $nullableString('email', 255),
                Column::editor()->setUnquotedName('data')->setTypeName(Types::TEXT)->setNotNull(false)->create(),
                $nullableString('ip_hash', 64),
                Column::editor()->setUnquotedName('status')->setTypeName(Types::STRING)->setLength(16)->setDefaultValue('new')->create(),
                CmsTables::timestamp('created_at'),
                CmsTables::timestamp('updated_at'),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName('idx_cms_form_submission_form_created')->setUnquotedColumnNames('form_id', 'created_at')->create(),
                Index::editor()->setUnquotedName('idx_cms_form_submission_email')->setUnquotedColumnNames('email')->create(),
            )
            ->setForeignKeyConstraints(
                ForeignKeyConstraint::editor()
                    ->setUnquotedName('fk_cms_form_submission_form')
                    ->setUnquotedReferencingColumnNames('form_id')
                    ->setUnquotedReferencedTableName(DbalFormRows::TABLE)
                    ->setUnquotedReferencedColumnNames('id')
                    ->setOnUpdateAction(ReferentialAction::RESTRICT)
                    ->setOnDeleteAction(ReferentialAction::CASCADE)
                    ->create(),
            )
            ->setOptions(CmsTables::OPTIONS)
            ->create();

        return $schema->edit()->addTable($table)->create();
    }

    /**
     * @return array{string, list<mixed>, array<int, ArrayParameterType>}
     */
    private function where(int $formId, SubmissionCriteria $criteria): array
    {
        $where = 'form_id = ?';
        $params = [$formId];
        $types = [];

        if (null !== $criteria->statuses) {
            if ([] === $criteria->statuses) {
                $where .= ' AND 1 = 0';
            } else {
                $where .= ' AND status IN (?)';
                $types[\count($params)] = ArrayParameterType::STRING;
                $params[] = $criteria->statuses;
            }
        }

        if ('' !== $criteria->email) {
            $where .= ' AND email LIKE ?';
            $params[] = '%'.$criteria->email.'%';
        }

        // Both days included: up to the midnight that follows the last one.
        if (null !== $criteria->from) {
            $where .= ' AND created_at >= ?';
            $params[] = $criteria->from->format('Y-m-d 00:00:00');
        }

        if (null !== $criteria->to) {
            $where .= ' AND created_at < ?';
            $params[] = $criteria->to->modify('+1 day')->format('Y-m-d 00:00:00');
        }

        if (null !== $criteria->ids) {
            if ([] === $criteria->ids) {
                $where .= ' AND 1 = 0';
            } else {
                $where .= ' AND id IN (?)';
                $types[\count($params)] = ArrayParameterType::INTEGER;
                $params[] = $criteria->ids;
            }
        }

        return [$where, $params, $types];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function stored(array $row): StoredSubmission
    {
        return new StoredSubmission(
            (int) $row['id'],
            (int) $row['form_id'],
            (string) $row['locale'],
            null === $row['email'] ? null : (string) $row['email'],
            null === $row['data'] ? null : (string) $row['data'],
            null === $row['ip_hash'] ? null : (string) $row['ip_hash'],
            (string) $row['status'],
            null === $row['created_at'] ? null : StoredTime::read((string) $row['created_at']),
            null === $row['updated_at'] ? null : StoredTime::read((string) $row['updated_at']),
        );
    }
}
