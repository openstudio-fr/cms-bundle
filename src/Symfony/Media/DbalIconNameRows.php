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

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use OpenStudio\CmsBundle\Media\Icon\IconNameRows;
use OpenStudio\CmsBundle\Media\Icon\IconNameTakenException;
use OpenStudio\CmsBundle\Storage\StoredTime;
use OpenStudio\CmsBundle\Symfony\Storage\CmsTables;

/**
 * The icon names in `cms_icon`, the table of `Config/TheliaMain.sql`.
 */
final readonly class DbalIconNameRows implements IconNameRows
{
    public const string TABLE = 'cms_icon';

    public function __construct(
        private Connection $connection,
    ) {
    }

    public function all(): array
    {
        $names = [];

        foreach ($this->connection->fetchAllNumeric('SELECT name, image_id FROM '.self::TABLE.' ORDER BY name') as [$name, $imageId]) {
            $names[(string) $name] = (int) $imageId;
        }

        return $names;
    }

    public function nameOf(int $imageId): ?string
    {
        $name = $this->connection->fetchOne('SELECT name FROM '.self::TABLE.' WHERE image_id = ?', [$imageId]);

        return false === $name ? null : (string) $name;
    }

    public function holderOf(string $name): ?int
    {
        $imageId = $this->connection->fetchOne('SELECT image_id FROM '.self::TABLE.' WHERE name = ?', [$name]);

        return false === $imageId ? null : (int) $imageId;
    }

    public function name(int $imageId, string $name): void
    {
        $now = StoredTime::now();

        try {
            $renamed = $this->connection->executeStatement(
                'UPDATE '.self::TABLE.' SET name = ?, updated_at = ? WHERE image_id = ? AND name <> ?',
                [$name, $now, $imageId, $name],
            );

            if (0 === $renamed && null === $this->nameOf($imageId)) {
                $this->connection->insert(self::TABLE, ['name' => $name, 'image_id' => $imageId, 'created_at' => $now, 'updated_at' => $now]);
            }
        } catch (UniqueConstraintViolationException $exception) {
            throw new IconNameTakenException(\sprintf('The icon name "%s" belongs to another image.', $name), 0, $exception);
        }
    }

    public function removeName(string $name): void
    {
        $this->connection->delete(self::TABLE, ['name' => $name]);
    }

    public function removeImage(int $imageId): void
    {
        $this->connection->delete(self::TABLE, ['image_id' => $imageId]);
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
                Column::editor()->setUnquotedName('name')->setTypeName(Types::STRING)->setLength(64)->create(),
                Column::editor()->setUnquotedName('image_id')->setTypeName(Types::INTEGER)->create(),
                CmsTables::timestamp('created_at'),
                CmsTables::timestamp('updated_at'),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName('unq_cms_icon_name')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('name')->create(),
                Index::editor()->setUnquotedName('unq_cms_icon_image')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('image_id')->create(),
            )
            ->setOptions(CmsTables::OPTIONS)
            ->create();

        return $schema->edit()->addTable($table)->create();
    }
}
