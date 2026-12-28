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

namespace OpenStudio\CmsBundle\Symfony\ImportExport;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use OpenStudio\CmsBundle\ImportExport\Storage\ImportedMediaRows;
use OpenStudio\CmsBundle\Storage\StoredTime;
use OpenStudio\CmsBundle\Symfony\Storage\CmsTables;

/**
 * The images received by an import in `cms_imported_media`, the table of `Config/TheliaMain.sql`.
 */
final readonly class DbalImportedMediaRows implements ImportedMediaRows
{
    public const string TABLE = 'cms_imported_media';

    public function __construct(
        private Connection $connection,
    ) {
    }

    public function imageOf(string $sha256): ?int
    {
        $imageId = $this->connection->fetchOne('SELECT image_id FROM '.self::TABLE.' WHERE sha256 = ?', [$sha256]);

        return false === $imageId ? null : (int) $imageId;
    }

    public function remember(string $sha256, int $imageId): void
    {
        $now = StoredTime::now();

        if (null === $this->imageOf($sha256)) {
            $this->connection->insert(self::TABLE, ['sha256' => $sha256, 'image_id' => $imageId, 'created_at' => $now, 'updated_at' => $now]);

            return;
        }

        $this->connection->update(self::TABLE, ['image_id' => $imageId, 'updated_at' => $now], ['sha256' => $sha256]);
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
                Column::editor()->setUnquotedName('sha256')->setTypeName(Types::STRING)->setLength(64)->create(),
                Column::editor()->setUnquotedName('image_id')->setTypeName(Types::INTEGER)->create(),
                CmsTables::timestamp('created_at'),
                CmsTables::timestamp('updated_at'),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName('unq_cms_imported_media_sha256')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('sha256')->create(),
            )
            ->setOptions(CmsTables::OPTIONS)
            ->create();

        return $schema->edit()->addTable($table)->create();
    }
}
