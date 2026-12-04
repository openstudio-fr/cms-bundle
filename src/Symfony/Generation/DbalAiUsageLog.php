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
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use OpenStudio\CmsBundle\Storage\StoredTime;
use OpenStudio\CmsBundle\Symfony\Storage\CmsTables;

/**
 * The usage log of the bundle in `cms_ai_usage_log`, a table of the Symfony adapter (`Config/TheliaMain.sql` has none: a
 * Thelia shop keeps its log in the table of its AI layer). One line per call to the model, whether it ended or failed:
 * the usage, the model, the correlation id, the four counts of tokens, how it ended, and the prompt, which the purge
 * empties after the days the application keeps it. No price: the log keeps tokens and the cost of a call is unknown.
 */
final readonly class DbalAiUsageLog
{
    public const string TABLE = 'cms_ai_usage_log';

    /** How many ids one statement names. */
    private const int IDS_PER_STATEMENT = 500;

    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * @return int the id of the line
     */
    public function record(AiUsageEntry $entry): int
    {
        $this->connection->insert(self::TABLE, [
            // A word MariaDB reserves: quoted.
            '`usage`' => $entry->usage,
            'model' => $entry->model,
            'correlation_id' => $entry->correlationId,
            'input_tokens' => $entry->inputTokens,
            'output_tokens' => $entry->outputTokens,
            'cache_read_tokens' => $entry->cacheReadTokens,
            'cache_write_tokens' => $entry->cacheWriteTokens,
            'finish' => $entry->finish,
            'status' => $entry->status,
            'prompt' => $entry->prompt,
            'actor' => $entry->actor,
            'created_at' => StoredTime::now(),
        ]);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * How many lines still keep a prompt written before the date.
     */
    public function countPromptsBefore(\DateTimeImmutable $limit): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM `cms_ai_usage_log` WHERE `prompt` IS NOT NULL AND `created_at` < ?', [StoredTime::of($limit)]);
    }

    /**
     * Empties the prompt of every line written before the date; the line stays.
     *
     * @return int how many prompts were emptied
     */
    public function emptyPromptsBefore(\DateTimeImmutable $limit): int
    {
        return (int) $this->connection->executeStatement('UPDATE `cms_ai_usage_log` SET `prompt` = NULL WHERE `prompt` IS NOT NULL AND `created_at` < ?', [StoredTime::of($limit)]);
    }

    /**
     * Of the lines given, the ones that still keep their prompt.
     *
     * @param list<int> $ids
     *
     * @return list<int>
     */
    public function keepingPrompts(array $ids): array
    {
        $kept = [];

        foreach (array_chunk(array_values(array_unique(array_map(intval(...), $ids))), self::IDS_PER_STATEMENT) as $chunk) {
            foreach ($this->connection->fetchFirstColumn('SELECT `id` FROM `cms_ai_usage_log` WHERE `prompt` IS NOT NULL AND `id` IN (?)', [$chunk], [ArrayParameterType::INTEGER]) as $id) {
                $kept[] = (int) $id;
            }
        }

        return $kept;
    }

    /**
     * The table, as the Symfony adapter makes it.
     */
    public static function withTable(Schema $schema): Schema
    {
        if ($schema->hasTable(self::TABLE)) {
            return $schema;
        }

        $count = static fn (string $name): Column => Column::editor()->setUnquotedName($name)->setTypeName(Types::INTEGER)->setDefaultValue(0)->create();
        $nullableString = static fn (string $name, int $length): Column => Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length)->setNotNull(false)->create();

        $table = Table::editor()
            ->setUnquotedName(self::TABLE)
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->setAutoincrement(true)->create(),
                Column::editor()->setUnquotedName('usage')->setTypeName(Types::STRING)->setLength(128)->create(),
                $nullableString('model', 128),
                $nullableString('correlation_id', 191),
                $count('input_tokens'),
                $count('output_tokens'),
                $count('cache_read_tokens'),
                $count('cache_write_tokens'),
                $nullableString('finish', 32),
                Column::editor()->setUnquotedName('status')->setTypeName(Types::STRING)->setLength(16)->create(),
                Column::editor()->setUnquotedName('prompt')->setTypeName(Types::TEXT)->setLength(16777215)->setNotNull(false)->create(),
                $nullableString('actor', 191),
                Column::editor()->setUnquotedName('created_at')->setTypeName(Types::DATETIME_IMMUTABLE)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName('idx_cms_ai_usage_log_created_at')->setUnquotedColumnNames('created_at')->create(),
                Index::editor()->setUnquotedName('idx_cms_ai_usage_log_usage')->setUnquotedColumnNames('usage')->create(),
            )
            ->setOptions(CmsTables::OPTIONS)
            ->create();

        return $schema->edit()->addTable($table)->create();
    }
}
