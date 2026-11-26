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
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use Doctrine\DBAL\Schema\ForeignKeyConstraint\ReferentialAction;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use OpenStudio\CmsBundle\Media\Library\MediaCriteria;
use OpenStudio\CmsBundle\Media\Library\MediaLibrary;
use OpenStudio\CmsBundle\Media\Library\MediaNotFoundException;
use OpenStudio\CmsBundle\Media\Library\MediaRecord;
use OpenStudio\CmsBundle\Media\Library\MediaTexts;
use OpenStudio\CmsBundle\Media\Library\SvgCleaner;
use OpenStudio\CmsBundle\Media\Library\UnsupportedMediaException;
use OpenStudio\CmsBundle\Media\MediaOrder;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * The records and the files of the media library: a row of `cms_media` per
 * file, its texts in `cms_media_text` (a row per language), the file itself in
 * the one directory the host sets (`openstudio_cms.media_directory`), under a
 * random name and the extension of its type.
 *
 * The type is read from the content (MediaFileType). A raster must decode and
 * gives its dimensions; a video is stored as sent, never decoded; a drawing is
 * stored as the SvgCleaner returns it, with the dimensions it reports. Texts
 * are compared lower-cased in the query, never by the collation.
 */
final readonly class DbalMediaLibrary implements MediaLibrary
{
    public const string TABLE = 'cms_media';
    public const string TEXT_TABLE = 'cms_media_text';

    public function __construct(
        private Connection $connection,
        private MediaFileType $types,
        private SvgCleaner $svgCleaner,
        private VariantStore $variants,
        #[Autowire('%openstudio_cms.media_directory%')]
        private string $directory,
    ) {
    }

    public function store(File $file, ?string $title, string $locale): MediaRecord
    {
        $submittedName = $this->submittedName($file);
        $intake = $this->read($file);
        $fileName = $this->place($file, $intake);

        try {
            $id = $this->connection->transactional(function (Connection $connection) use ($intake, $fileName, $title, $locale, $submittedName): int {
                $connection->insert(
                    self::TABLE,
                    [
                        'file_name' => $fileName,
                        'mime_type' => $intake['type'],
                        'width' => $intake['width'],
                        'height' => $intake['height'],
                        'weight' => $intake['weight'],
                        'decorative' => 0,
                        'created_at' => new \DateTimeImmutable(),
                    ],
                    ['created_at' => Types::DATETIME_IMMUTABLE],
                );
                $id = (int) $connection->lastInsertId();
                $connection->insert(self::TEXT_TABLE, ['media_id' => $id, 'locale' => $locale, 'title' => $this->truncated($title ?? $submittedName)]);

                return $id;
            });
        } catch (\Throwable $exception) {
            $this->removeFile($fileName);

            throw $exception;
        }

        return $this->find($id) ?? throw new MediaNotFoundException($id);
    }

    public function replace(int $id, File $file, string $locale): MediaRecord
    {
        $oldName = $this->connection->fetchOne('SELECT file_name FROM '.self::TABLE.' WHERE id = ?', [$id]);

        if (false === $oldName) {
            throw new MediaNotFoundException($id);
        }

        $submittedName = $this->submittedName($file);
        $intake = $this->read($file);
        $fileName = $this->place($file, $intake);

        try {
            $this->connection->transactional(function (Connection $connection) use ($id, $intake, $fileName, $locale, $submittedName): void {
                $connection->update(
                    self::TABLE,
                    ['file_name' => $fileName, 'mime_type' => $intake['type'], 'width' => $intake['width'], 'height' => $intake['height'], 'weight' => $intake['weight']],
                    ['id' => $id],
                );

                $title = $connection->fetchOne('SELECT title FROM '.self::TEXT_TABLE.' WHERE media_id = ? AND locale = ?', [$id, $locale]);

                if (false === $title) {
                    $connection->insert(self::TEXT_TABLE, ['media_id' => $id, 'locale' => $locale, 'title' => $this->truncated($submittedName)]);
                } elseif ('' === trim((string) $title)) {
                    $connection->update(self::TEXT_TABLE, ['title' => $this->truncated($submittedName)], ['media_id' => $id, 'locale' => $locale]);
                }
            });
        } catch (\Throwable $exception) {
            $this->removeFile($fileName);

            throw $exception;
        }

        $this->removeFile((string) $oldName);
        $this->variants->forget($id);

        return $this->find($id) ?? throw new MediaNotFoundException($id);
    }

    public function describe(int $id, string $locale, MediaTexts $texts): void
    {
        $this->connection->transactional(static function (Connection $connection) use ($id, $locale, $texts): void {
            // Locks the record, and refuses an unknown one.
            if (false === $connection->fetchOne('SELECT id FROM '.self::TABLE.' WHERE id = ? FOR UPDATE', [$id])) {
                throw new MediaNotFoundException($id);
            }

            $connection->executeStatement('DELETE FROM '.self::TEXT_TABLE.' WHERE media_id = ? AND locale = ?', [$id, $locale]);

            if (null === $texts->title && null === $texts->alt && null === $texts->caption) {
                return;
            }

            $connection->insert(self::TEXT_TABLE, ['media_id' => $id, 'locale' => $locale, 'title' => $texts->title, 'alt' => $texts->alt, 'caption' => $texts->caption]);
        });
    }

    public function markDecorative(int $id, bool $decorative): void
    {
        if (false === $this->connection->fetchOne('SELECT id FROM '.self::TABLE.' WHERE id = ?', [$id])) {
            throw new MediaNotFoundException($id);
        }

        $this->connection->update(self::TABLE, ['decorative' => (int) $decorative], ['id' => $id]);
    }

    public function delete(int $id): bool
    {
        $fileName = $this->connection->fetchOne('SELECT file_name FROM '.self::TABLE.' WHERE id = ?', [$id]);

        if (false === $fileName) {
            return false;
        }

        // The texts and the tag links go with the row, by the foreign keys.
        $deleted = (int) $this->connection->executeStatement('DELETE FROM '.self::TABLE.' WHERE id = ?', [$id]);

        $this->removeFile((string) $fileName);
        $this->variants->forget($id);

        return $deleted > 0;
    }

    public function find(int $id): ?MediaRecord
    {
        return $this->findMany([$id])[$id] ?? null;
    }

    public function findMany(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        $texts = [];

        foreach ($this->connection->fetchAllAssociative(
            'SELECT media_id, locale, title, alt, caption FROM '.self::TEXT_TABLE.' WHERE media_id IN (?) ORDER BY locale',
            [$ids],
            [ArrayParameterType::INTEGER],
        ) as $row) {
            $texts[(int) $row['media_id']][(string) $row['locale']] = new MediaTexts(
                null === $row['title'] ? null : (string) $row['title'],
                null === $row['alt'] ? null : (string) $row['alt'],
                null === $row['caption'] ? null : (string) $row['caption'],
            );
        }

        $records = [];

        foreach ($this->rows('id IN (?)', [$ids], [ArrayParameterType::INTEGER]) as $row) {
            $records[(int) $row['id']] = $this->record($row, $texts[(int) $row['id']] ?? []);
        }

        $ordered = [];

        foreach ($ids as $id) {
            if (isset($records[$id])) {
                $ordered[$id] = $records[$id];
            }
        }

        return $ordered;
    }

    public function findByFileName(string $fileName): ?MediaRecord
    {
        $id = $this->connection->fetchOne('SELECT id FROM '.self::TABLE.' WHERE file_name = ?', [$fileName]);

        return false === $id ? null : $this->find((int) $id);
    }

    public function pathOf(MediaRecord $record): ?string
    {
        return null === $record->fileName ? null : $this->directory.'/'.$record->fileName;
    }

    public function matching(array $ids, MediaCriteria $criteria): array
    {
        if ([] === $ids) {
            return [];
        }

        $conditions = ['m.id IN (?)'];
        $parameters = [$ids];
        $types = [ArrayParameterType::INTEGER];

        if (null !== $criteria->video) {
            $conditions[] = ($criteria->video ? 'm.mime_type IN (?)' : '(m.mime_type IS NULL OR m.mime_type NOT IN (?))');
            $parameters[] = MediaRecord::VIDEO_TYPES;
            $types[] = ArrayParameterType::STRING;
        }

        if (null !== $criteria->decorative) {
            $conditions[] = 'm.decorative = ?';
            $parameters[] = (int) $criteria->decorative;
            $types[] = ParameterType::INTEGER;
        }

        if (null !== $criteria->text) {
            $conditions[] = 'EXISTS (SELECT 1 FROM '.self::TEXT_TABLE.' t WHERE t.media_id = m.id AND (LOWER(t.title) LIKE ? OR LOWER(t.alt) LIKE ? OR LOWER(t.caption) LIKE ?))';
            $pattern = LikePattern::containing($criteria->text);
            array_push($parameters, $pattern, $pattern, $pattern);
            array_push($types, ParameterType::STRING, ParameterType::STRING, ParameterType::STRING);
        }

        if (null !== $criteria->undescribedIn) {
            $conditions[] = '(m.mime_type IS NULL OR m.mime_type NOT IN (?)) AND m.decorative = 0'
                .' AND NOT EXISTS (SELECT 1 FROM '.self::TEXT_TABLE.' d WHERE d.media_id = m.id AND d.locale = ? AND TRIM(d.alt) <> \'\')';
            $parameters[] = MediaRecord::VIDEO_TYPES;
            $types[] = ArrayParameterType::STRING;
            $parameters[] = $criteria->undescribedIn;
            $types[] = ParameterType::STRING;
        }

        $matching = array_flip(array_map(
            intval(...),
            $this->connection->fetchFirstColumn('SELECT m.id FROM '.self::TABLE.' m WHERE '.implode(' AND ', $conditions), $parameters, $types),
        ));

        return array_values(array_filter($ids, static fn (int $id): bool => isset($matching[$id])));
    }

    public function ordered(array $ids, MediaOrder $order, string $locale, string $fallbackLocale, int $offset, int $limit): array
    {
        if ([] === $ids || $limit <= 0) {
            return [];
        }

        $title = 'LOWER(COALESCE(NULLIF(TRIM(l.title), \'\'), NULLIF(TRIM(f.title), \'\'), m.file_name))';
        $by = match ($order) {
            MediaOrder::Newest => 'm.created_at DESC, m.id DESC',
            MediaOrder::Oldest => 'm.created_at, m.id',
            MediaOrder::Weight => 'm.weight DESC, m.created_at DESC, m.id DESC',
            MediaOrder::Title => $title.', m.id',
        };

        return array_map(
            intval(...),
            $this->connection->fetchFirstColumn(
                'SELECT m.id FROM '.self::TABLE.' m'
                .' LEFT JOIN '.self::TEXT_TABLE.' l ON l.media_id = m.id AND l.locale = ?'
                .' LEFT JOIN '.self::TEXT_TABLE.' f ON f.media_id = m.id AND f.locale = ?'
                .' WHERE m.id IN (?) ORDER BY '.$by.' LIMIT '.$limit.' OFFSET '.max(0, $offset),
                [$locale, $fallbackLocale, $ids],
                [ParameterType::STRING, ParameterType::STRING, ArrayParameterType::INTEGER],
            ),
        );
    }

    /** The tables, added to the schema the application generates or migrates. */
    public static function withTables(Schema $schema): Schema
    {
        if ($schema->hasTable(self::TABLE)) {
            return $schema;
        }

        $media = Table::editor()
            ->setUnquotedName(self::TABLE)
            ->setColumns(
                Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->setAutoincrement(true)->create(),
                Column::editor()->setUnquotedName('file_name')->setTypeName(Types::STRING)->setLength(255)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('mime_type')->setTypeName(Types::STRING)->setLength(127)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('width')->setTypeName(Types::INTEGER)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('height')->setTypeName(Types::INTEGER)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('weight')->setTypeName(Types::BIGINT)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('decorative')->setTypeName(Types::BOOLEAN)->create(),
                Column::editor()->setUnquotedName('created_at')->setTypeName(Types::DATETIME_IMMUTABLE)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('id')->create())
            ->setIndexes(
                Index::editor()->setUnquotedName('cms_media_file_name')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('file_name')->create(),
            )
            ->create();

        $text = Table::editor()
            ->setUnquotedName(self::TEXT_TABLE)
            ->setColumns(
                Column::editor()->setUnquotedName('media_id')->setTypeName(Types::INTEGER)->create(),
                Column::editor()->setUnquotedName('locale')->setTypeName(Types::STRING)->setLength(16)->create(),
                Column::editor()->setUnquotedName('title')->setTypeName(Types::STRING)->setLength(255)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('alt')->setTypeName(Types::TEXT)->setNotNull(false)->create(),
                Column::editor()->setUnquotedName('caption')->setTypeName(Types::TEXT)->setNotNull(false)->create(),
            )
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames('media_id', 'locale')->create())
            ->setForeignKeyConstraints(
                ForeignKeyConstraint::editor()
                    ->setUnquotedName('fk_cms_media_text_media')
                    ->setUnquotedReferencingColumnNames('media_id')
                    ->setUnquotedReferencedTableName(self::TABLE)
                    ->setUnquotedReferencedColumnNames('id')
                    ->setOnDeleteAction(ReferentialAction::CASCADE)
                    ->create(),
            )
            ->create();

        return $schema->edit()->addTable($media)->addTable($text)->create();
    }

    /**
     * What is read from the file, before anything is written.
     *
     * @return array{type: string, width: ?int, height: ?int, weight: int, path: string, content: ?string}
     *
     * @throws UnsupportedMediaException
     */
    private function read(File $file): array
    {
        $path = $file->getPathname();
        $type = $this->types->of($path);

        if (\in_array($type, MediaRecord::VIDEO_TYPES, true)) {
            return ['type' => $type, 'width' => null, 'height' => null, 'weight' => (int) filesize($path), 'path' => $path, 'content' => null];
        }

        if ('image/svg+xml' === $type) {
            $cleaned = $this->svgCleaner->clean((string) file_get_contents($path));

            return [
                'type' => $type,
                'width' => max(1, (int) round($cleaned->width)),
                'height' => max(1, (int) round($cleaned->height)),
                'weight' => \strlen($cleaned->content),
                'path' => $path,
                'content' => $cleaned->content,
            ];
        }

        $size = @getimagesize($path);

        if (false === $size) {
            throw new UnsupportedMediaException(\sprintf('The file does not decode as "%s".', $type));
        }

        return ['type' => $type, 'width' => $size[0], 'height' => $size[1], 'weight' => (int) filesize($path), 'path' => $path, 'content' => null];
    }

    /**
     * Moves the file into the directory of the library under a new name, which
     * it returns. A drawing is written as cleaned, and the submitted file goes.
     *
     * @param array{type: string, path: string, content: ?string} $intake
     */
    private function place(File $file, array $intake): string
    {
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0o775, true) && !is_dir($this->directory)) {
            throw new \RuntimeException(\sprintf('The directory "%s" of the media library cannot be created.', $this->directory));
        }

        $fileName = bin2hex(random_bytes(10)).'.'.$this->types->extensionOf($intake['type']);

        if (null === $intake['content']) {
            $file->move($this->directory, $fileName);

            return $fileName;
        }

        file_put_contents($this->directory.'/'.$fileName, $intake['content']);
        @unlink($intake['path']);

        return $fileName;
    }

    private function removeFile(string $fileName): void
    {
        @unlink($this->directory.'/'.$fileName);
    }

    private function submittedName(File $file): string
    {
        return $file instanceof UploadedFile ? $file->getClientOriginalName() : $file->getFilename();
    }

    private function truncated(?string $title): ?string
    {
        return null === $title ? null : mb_substr($title, 0, 255, 'UTF-8');
    }

    /**
     * @param array<int, mixed>                                   $parameters
     * @param array<int, ArrayParameterType|ParameterType|string> $types
     *
     * @return list<array<string, mixed>>
     */
    private function rows(string $condition, array $parameters, array $types): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT id, file_name, mime_type, width, height, weight, decorative FROM '.self::TABLE.' WHERE '.$condition,
            $parameters,
            $types,
        );
    }

    /**
     * @param array<string, mixed>      $row
     * @param array<string, MediaTexts> $texts
     */
    private function record(array $row, array $texts): MediaRecord
    {
        return new MediaRecord(
            (int) $row['id'],
            null === $row['file_name'] ? null : (string) $row['file_name'],
            null === $row['mime_type'] ? null : (string) $row['mime_type'],
            null === $row['width'] ? null : (int) $row['width'],
            null === $row['height'] ? null : (int) $row['height'],
            null === $row['weight'] ? null : (int) $row['weight'],
            (bool) $row['decorative'],
            $texts,
        );
    }
}
