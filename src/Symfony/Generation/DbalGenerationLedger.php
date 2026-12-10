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

namespace OpenStudio\CmsBundle\Symfony\Generation;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Query\QueryBuilder;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use OpenStudio\CmsBundle\Generation\Ledger\GenerationLedger;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerColumns;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerEntry;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerProgress;
use OpenStudio\CmsBundle\Generation\Ledger\LedgerValues;
use OpenStudio\CmsBundle\Storage\StoredTime;
use OpenStudio\CmsBundle\Symfony\Storage\CmsTables;

/**
 * The ledger in `cms_page_generation`, the table of `Config/TheliaMain.sql`.
 */
final readonly class DbalGenerationLedger implements GenerationLedger
{
    public const string TABLE = 'cms_page_generation';

    private const string RUNNING = 'running';

    private const string INTERRUPTED = 'interrupted';

    /** How many ids one statement that empties prompts names. */
    private const int IDS_PER_STATEMENT = 500;

    public function __construct(
        private Connection $connection,
    ) {
    }

    public function add(LedgerValues $values): int
    {
        $now = StoredTime::now();
        $this->connection->insert(self::TABLE, LedgerColumns::of($values) + ['created_at' => $now, 'updated_at' => $now]);

        return (int) $this->connection->lastInsertId();
    }

    public function claim(LedgerValues $values): ?int
    {
        $now = StoredTime::now();

        try {
            $this->connection->insert(self::TABLE, LedgerColumns::of($values) + ['running_claim' => 1, 'created_at' => $now, 'updated_at' => $now]);
        } catch (UniqueConstraintViolationException $exception) {
            // The index of the claim, and no other: a key gives its own exception.
            if (!str_contains($exception->getMessage(), self::CLAIM_INDEX)) {
                throw $exception;
            }

            return null;
        }

        return (int) $this->connection->lastInsertId();
    }

    public function overwrite(int $id, LedgerValues $values): void
    {
        $this->connection->update(self::TABLE, LedgerColumns::of($values) + ['running_claim' => null, 'updated_at' => StoredTime::now()], ['id' => $id]);
    }

    public function touch(int $id, LedgerProgress $progress): void
    {
        $this->connection->update(self::TABLE, [
            'model' => $progress->model,
            'input_tokens' => $progress->inputTokens,
            'output_tokens' => $progress->outputTokens,
            'cache_read_tokens' => $progress->cacheReadTokens,
            'cache_write_tokens' => $progress->cacheWriteTokens,
            'turns' => $progress->turns,
            'duration_ms' => $progress->durationMs,
            'cost_usd' => $progress->costUsd,
            'log_id' => $progress->logId,
            'updated_at' => StoredTime::now(),
        ], ['id' => $id, 'status' => self::RUNNING]);
    }

    public function find(int $id): ?LedgerEntry
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM '.self::TABLE.' WHERE id = ?', [$id]);

        return false === $row ? null : $this->entry($row);
    }

    public function latestRunning(string $targetType, int $targetId, string $locale): ?LedgerEntry
    {
        $row = $this->ofTarget($targetType, $targetId, $locale)
            ->andWhere('status = :status')->setParameter('status', self::RUNNING)
            ->orderBy('id', 'DESC')
            ->setMaxResults(1)
            ->fetchAssociative();

        return false === $row ? null : $this->entry($row);
    }

    public function interruptSilentSince(\DateTimeInterface $since, string $targetType, ?int $targetId = null, ?string $locale = null): void
    {
        $query = $this->connection->createQueryBuilder()
            ->update(self::TABLE)
            ->set('status', ':interrupted')->setParameter('interrupted', self::INTERRUPTED)
            ->set('running_claim', 'NULL')
            ->where('target_type = :type')->setParameter('type', $targetType)
            ->andWhere('status = :running')->setParameter('running', self::RUNNING)
            ->andWhere('updated_at < :since')->setParameter('since', StoredTime::of($since));

        if (null !== $targetId) {
            $query->andWhere('target_id = :id')->setParameter('id', $targetId);
        }

        if (null !== $locale) {
            $query->andWhere('locale = :locale')->setParameter('locale', $locale);
        }

        $query->executeStatement();
    }

    public function latestOfKind(string $targetType, int $targetId, string $locale, string $kind): ?LedgerEntry
    {
        $row = $this->ofTarget($targetType, $targetId, $locale)
            ->andWhere('kind = :kind')->setParameter('kind', $kind)
            ->orderBy('created_at', 'DESC')->addOrderBy('id', 'DESC')
            ->setMaxResults(1)
            ->fetchAssociative();

        return false === $row ? null : $this->entry($row);
    }

    public function history(string $targetType, int $targetId, ?string $locale, int $limit): array
    {
        $rows = $this->ofTarget($targetType, $targetId, $locale)
            ->orderBy('created_at', 'DESC')->addOrderBy('id', 'DESC')
            ->setMaxResults($limit)
            ->fetchAllAssociative();

        return array_map($this->entry(...), $rows);
    }

    public function withKindsAndStatus(array $kinds, string $status): array
    {
        if ([] === $kinds) {
            return [];
        }

        $rows = $this->connection->fetchAllAssociative(
            'SELECT * FROM '.self::TABLE.' WHERE kind IN (?) AND status = ? ORDER BY id',
            [$kinds, $status],
            [ArrayParameterType::STRING],
        );

        return array_map($this->entry(...), $rows);
    }

    public function retarget(array $ids, string $targetType, int $fromTargetId, int $toTargetId): void
    {
        if ([] === $ids) {
            return;
        }

        $this->connection->executeStatement(
            'UPDATE '.self::TABLE.' SET target_id = ? WHERE target_type = ? AND target_id = ? AND id IN (?)',
            [$toTargetId, $targetType, $fromTargetId, $ids],
            [3 => ArrayParameterType::INTEGER],
        );
    }

    public function spentSince(\DateTimeInterface $since): float
    {
        return (float) $this->connection->fetchOne('SELECT SUM(cost_usd) FROM '.self::TABLE.' WHERE created_at >= ?', [StoredTime::of($since)]);
    }

    public function keptPrompts(\DateTimeInterface $before): array
    {
        $rows = [];

        foreach ($this->connection->fetchAllAssociative('SELECT id, log_id FROM '.self::TABLE.' WHERE prompt IS NOT NULL AND (log_id IS NOT NULL OR created_at < ?)', [StoredTime::of($before)]) as $row) {
            $rows[(int) $row['id']] = null === $row['log_id'] ? null : (int) $row['log_id'];
        }

        return $rows;
    }

    public function emptyPrompts(array $ids): int
    {
        $emptied = 0;

        foreach (array_chunk(array_map(intval(...), $ids), self::IDS_PER_STATEMENT) as $chunk) {
            $emptied += (int) $this->connection->executeStatement('UPDATE '.self::TABLE.' SET prompt = NULL WHERE prompt IS NOT NULL AND id IN (?)', [$chunk], [ArrayParameterType::INTEGER]);
        }

        return $emptied;
    }

    /** The table, added to the schema the application generates or migrates. */
    public static function withTable(Schema $schema): Schema
    {
        if ($schema->hasTable(self::TABLE)) {
            return $schema;
        }

        $int = static fn (string $name, bool $zero = true): Column => $zero
            ? Column::editor()->setUnquotedName($name)->setTypeName(Types::INTEGER)->setDefaultValue(0)->create()
            : Column::editor()->setUnquotedName($name)->setTypeName(Types::INTEGER)->create();
        $nullableInt = static fn (string $name): Column => Column::editor()->setUnquotedName($name)->setTypeName(Types::INTEGER)->setNotNull(false)->create();
        $string = static fn (string $name, int $length, ?string $default = null): Column => null === $default
            ? Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length)->create()
            : Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length)->setDefaultValue($default)->create();
        $nullableString = static fn (string $name, int $length): Column => Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length)->setNotNull(false)->create();
        $longText = static fn (string $name): Column => Column::editor()->setUnquotedName($name)->setTypeName(Types::TEXT)->setNotNull(false)->create();

        $table = Table::editor()
            ->setUnquotedName(self::TABLE)
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->setAutoincrement(true)->create(),
                $string('target_type', 20, 'page'),
                $int('target_id', false),
                $string('locale', 5),
                $string('kind', 20, 'brief'),
                $longText('prompt'),
                $longText('brief'),
                $nullableString('model', 60),
                $nullableString('request_id', 80),
                $nullableInt('log_id'),
                $string('status', 20, 'done'),
                $nullableString('stop_reason', 30),
                $nullableString('stop_category', 60),
                $int('input_tokens'),
                $int('output_tokens'),
                $int('cache_read_tokens'),
                $int('cache_write_tokens'),
                $int('turns'),
                Column::editor()->setUnquotedName('cost_usd')->setTypeName(Types::DECIMAL)->setPrecision(12)->setScale(6)->setNotNull(false)->create(),
                $int('duration_ms'),
                Column::editor()->setUnquotedName('error')->setTypeName(Types::TEXT)->setLength(65535)->setNotNull(false)->create(),
                $longText('document'),
                $longText('provenance'),
                $longText('web_pages'),
                $longText('left_out'),
                $nullableString('effort', 20),
                $int('corrections'),
                $int('retries'),
                $longText('tools'),
                $nullableInt('created_by'),
                // The hold of the target: 1 on the row that holds it, NULL on every other (NULLs never collide in a unique index).
                Column::editor()->setUnquotedName('running_claim')->setTypeName(Types::BOOLEAN)->setColumnDefinition('TINYINT(4) DEFAULT NULL')->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('reply')->setTypeName(Types::TEXT)->setLength(65535)->setNotNull(false)->create(),
                $longText('changed_sections'),
                CmsTables::timestamp('created_at'),
                CmsTables::timestamp('updated_at'),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName(self::CLAIM_INDEX)->setType(IndexType::UNIQUE)->setUnquotedColumnNames('target_type', 'target_id', 'locale', 'running_claim')->create(),
                Index::editor()->setUnquotedName('idx_cms_page_generation_target')->setUnquotedColumnNames('target_type', 'target_id', 'locale')->create(),
                Index::editor()->setUnquotedName('idx_cms_page_generation_log')->setUnquotedColumnNames('log_id')->create(),
            )
            ->setOptions(CmsTables::OPTIONS)
            ->create();

        return $schema->edit()->addTable($table)->create();
    }

    private function ofTarget(string $targetType, int $targetId, ?string $locale): QueryBuilder
    {
        $query = $this->connection->createQueryBuilder()
            ->select('*')
            ->from(self::TABLE)
            ->where('target_type = :type')->setParameter('type', $targetType)
            ->andWhere('target_id = :id')->setParameter('id', $targetId);

        return null === $locale ? $query : $query->andWhere('locale = :locale')->setParameter('locale', $locale);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function entry(array $row): LedgerEntry
    {
        return new LedgerEntry(
            (int) $row['id'],
            LedgerColumns::values($row),
            null === $row['created_at'] ? null : StoredTime::read((string) $row['created_at']),
            null === $row['updated_at'] ? null : StoredTime::read((string) $row['updated_at']),
        );
    }
}
