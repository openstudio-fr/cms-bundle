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

namespace OpenStudio\CmsBundle\Symfony\Media;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use OpenStudio\CmsBundle\Media\Video\VideoConversion;
use OpenStudio\CmsBundle\Media\Video\VideoConversionRows;
use OpenStudio\CmsBundle\Media\Video\VideoConversionStatus;
use OpenStudio\CmsBundle\Media\Video\VideoFailure;
use OpenStudio\CmsBundle\Storage\StoredTime;
use OpenStudio\CmsBundle\Symfony\Storage\CmsTables;

/**
 * The conversions of the videos in `cms_video_conversion`, the table of
 * `Config/TheliaMain.sql`.
 */
final readonly class DbalVideoConversionRows implements VideoConversionRows
{
    public const string TABLE = 'cms_video_conversion';

    private const string COLUMNS = 'id, library_image_id, status, poster_image_id, failure, detail';

    public function __construct(
        private Connection $connection,
    ) {
    }

    public function queue(int $videoId): int
    {
        $now = StoredTime::now();
        $this->connection->executeStatement(
            'INSERT INTO '.self::TABLE.' (library_image_id, status, created_at, updated_at) VALUES (?, ?, ?, ?)'
            .' ON DUPLICATE KEY UPDATE status = VALUES(status), failure = NULL, detail = NULL, updated_at = VALUES(updated_at)',
            [$videoId, VideoConversionStatus::Processing->value, $now, $now],
        );

        return (int) $this->connection->fetchOne('SELECT id FROM '.self::TABLE.' WHERE library_image_id = ?', [$videoId]);
    }

    public function find(int $conversionId): ?VideoConversion
    {
        $row = $this->connection->fetchAssociative('SELECT '.self::COLUMNS.' FROM '.self::TABLE.' WHERE id = ?', [$conversionId]);

        return false === $row ? null : $this->conversion($row);
    }

    public function ofVideos(array $videoIds): array
    {
        if ([] === $videoIds) {
            return [];
        }

        $conversions = [];
        $rows = $this->connection->fetchAllAssociative(
            'SELECT '.self::COLUMNS.' FROM '.self::TABLE.' WHERE library_image_id IN (?)',
            [$videoIds],
            [ArrayParameterType::INTEGER],
        );

        foreach ($rows as $row) {
            $conversions[(int) $row['library_image_id']] = $this->conversion($row);
        }

        return $conversions;
    }

    public function finish(int $conversionId, ?int $posterId): void
    {
        $this->connection->update(self::TABLE, [
            'status' => VideoConversionStatus::Ready->value,
            'poster_image_id' => $posterId,
            'failure' => null,
            'detail' => null,
            'updated_at' => StoredTime::now(),
        ], ['id' => $conversionId]);
    }

    public function fail(int $conversionId, VideoFailure $failure, ?string $detail): void
    {
        $this->connection->update(self::TABLE, [
            'status' => VideoConversionStatus::Failed->value,
            'failure' => $failure->value,
            'detail' => $detail,
            'updated_at' => StoredTime::now(),
        ], ['id' => $conversionId]);
    }

    public function forgetVideo(int $videoId): void
    {
        $this->connection->delete(self::TABLE, ['library_image_id' => $videoId]);
    }

    /** The table, added to the schema the application generates or migrates. */
    public static function withTable(Schema $schema): Schema
    {
        if ($schema->hasTable(self::TABLE)) {
            return $schema;
        }

        $table = Table::editor()
            ->setUnquotedName(self::TABLE)
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->setAutoincrement(true)->create(),
                Column::editor()->setUnquotedName('library_image_id')->setTypeName(Types::INTEGER)->create(),
                Column::editor()->setUnquotedName('status')->setTypeName(Types::STRING)->setLength(16)->setDefaultValue(VideoConversionStatus::Processing->value)->create(),
                Column::editor()->setUnquotedName('poster_image_id')->setTypeName(Types::INTEGER)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('failure')->setTypeName(Types::STRING)->setLength(32)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('detail')->setTypeName(Types::STRING)->setLength(255)->setNotNull(false)->create(),
                CmsTables::timestamp('created_at'),
                CmsTables::timestamp('updated_at'),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName('unq_cms_video_conversion_image')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('library_image_id')->create(),
            )
            ->setOptions(CmsTables::OPTIONS)
            ->create();

        return $schema->edit()->addTable($table)->create();
    }

    /**
     * @param array<string, mixed> $row
     */
    private function conversion(array $row): VideoConversion
    {
        return VideoConversion::stored(
            (int) $row['id'],
            (int) $row['library_image_id'],
            (string) $row['status'],
            null === $row['poster_image_id'] ? null : (int) $row['poster_image_id'],
            null === $row['failure'] ? null : (string) $row['failure'],
            null === $row['detail'] ? null : (string) $row['detail'],
        );
    }
}
