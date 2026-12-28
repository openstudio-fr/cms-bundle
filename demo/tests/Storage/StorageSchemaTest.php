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
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The tables of the module in a Symfony application are those of
 * `Config/TheliaMain.sql`, the file a Thelia site is installed from: the file
 * is played into a database of reference on the same server, then both are
 * read from `information_schema` (columns, indexes, keys, options of the
 * table). Each lot of step 4 adds its tables to COMPARED.
 *
 * The file read is the copy the bundle keeps (`Tests/Fixtures/storage/TheliaMain.sql`): the bundle is tested without
 * the module. `SchemaReferenceTest` of the module holds the copy equal, byte for byte, to the file of the module.
 */
final class StorageSchemaTest extends KernelTestCase
{
    /** The tables of TheliaMain.sql the Symfony adapter holds so far. */
    public const array COMPARED = [
        'cms_component',
        'cms_content_step',
        'cms_form',
        'cms_form_field',
        'cms_form_field_i18n',
        'cms_form_i18n',
        'cms_form_submission',
        'cms_form_throttle',
        'cms_icon',
        'cms_imported_media',
        'cms_menu',
        'cms_menu_i18n',
        'cms_menu_item',
        'cms_menu_item_i18n',
        'cms_page',
        'cms_page_content',
        'cms_page_document',
        'cms_page_document_i18n',
        'cms_page_generation',
        'cms_page_i18n',
        'cms_page_revision',
        'cms_page_search',
        'cms_page_type',
        'cms_page_type_i18n',
        'cms_script',
        'cms_skill',
        'cms_tag',
        'cms_video_conversion',
    ];

    /**
     * Keys of TheliaMain.sql to a table the Symfony adapter does not hold yet,
     * by table: they come with the table they point to. None now that the pages
     * are held, the search table included.
     */
    private const array KEYS_TO_COME = [];

    /**
     * Indexes DBAL adds behind a key, on its columns alone, by table: it never
     * counts a wider index (the primary key `id, locale`) as one, where MySQL
     * does. Redundant, never read; listed so that no other index slips in.
     */
    private const array KEY_INDEXES_OF_DBAL = [
        'cms_form_field' => ['IDX_EB729A1E5FF69B7D' => ['form_id']],
        'cms_form_field_i18n' => ['IDX_45A1D6B7BF396750' => ['id']],
        'cms_form_i18n' => ['IDX_A8117CECBF396750' => ['id']],
        'cms_form_submission' => ['IDX_723EFD685FF69B7D' => ['form_id']],
        'cms_menu_i18n' => ['IDX_F47F88B5BF396750' => ['id']],
        'cms_menu_item' => ['IDX_1432B53DCCD7E912' => ['menu_id']],
        'cms_menu_item_i18n' => ['IDX_D82F4CB9BF396750' => ['id']],
        'cms_page_content' => ['IDX_85862C46C4663E4' => ['page_id']],
        'cms_page_document' => ['IDX_E8A73683C4663E4' => ['page_id']],
        'cms_page_i18n' => ['IDX_BBF46421BF396750' => ['id']],
        'cms_page_revision' => ['IDX_5DADA939C4663E4' => ['page_id']],
        'cms_page_search' => ['IDX_46C79A6DC4663E4' => ['page_id']],
        'cms_page_document_i18n' => ['IDX_CBE537B3BF396750' => ['id']],
        'cms_page_type_i18n' => ['IDX_E5BE15B1BF396750' => ['id']],
    ];

    /**
     * Indexes the application has and `Config/TheliaMain.sql` has not, by table and name: Thelia makes the FULLTEXT index of
     * the search when the module is activated (`TheliaCMS::createSearchIndex()`), because Propel has no portable
     * declaration of one, so the file never holds it. The search (`MATCH ... AGAINST`) needs it: the application
     * declares it, and the test below asks for it by name, on its column, of the FULLTEXT type.
     */
    private const array INDEXES_OF_ACTIVATION = [
        'cms_page_search' => ['ft_cms_page_search_content' => ['content']],
    ];

    private static ?string $reference = null;

    public static function tearDownAfterClass(): void
    {
        if (null !== self::$reference) {
            self::server()->executeStatement(\sprintf('DROP DATABASE IF EXISTS `%s`', self::$reference));
            self::$reference = null;
        }

        parent::tearDownAfterClass();
    }

    public function testEveryTableOfTheModuleTheApplicationHoldsIsCompared(): void
    {
        $reference = $this->tables($this->reference());
        $held = array_values(array_intersect($reference, $this->tables($this->application())));

        sort($held);
        $compared = self::COMPARED;
        sort($compared);

        self::assertSame($compared, $held);
    }

    public function testTheTablesHaveTheOptionsOfTheModule(): void
    {
        foreach (self::COMPARED as $table) {
            self::assertSame($this->options($this->reference(), $table), $this->options($this->application(), $table), $table);
        }
    }

    public function testTheColumnsAreThoseOfTheModule(): void
    {
        foreach (self::COMPARED as $table) {
            self::assertSame($this->columns($this->reference(), $table), $this->columns($this->application(), $table), $table);
        }
    }

    public function testTheIndexesAreThoseOfTheModuleButForTheKeyIndexesOfDbalAndTheFulltextOfActivation(): void
    {
        foreach (self::COMPARED as $table) {
            $ofDbal = self::KEY_INDEXES_OF_DBAL[$table] ?? [];
            $ofActivation = self::INDEXES_OF_ACTIVATION[$table] ?? [];
            $application = [];
            $seenOfDbal = [];
            $seenOfActivation = [];

            foreach ($this->indexes($this->application(), $table) as $index) {
                if (isset($ofDbal[$index['INDEX_NAME']])) {
                    $seenOfDbal[$index['INDEX_NAME']][] = $index['COLUMN_NAME'];
                } elseif (isset($ofActivation[$index['INDEX_NAME']])) {
                    $seenOfActivation[$index['INDEX_NAME']][] = $index['COLUMN_NAME'];
                    self::assertSame('FULLTEXT', $index['INDEX_TYPE'], $table.': the index made at activation.');
                } else {
                    $application[] = $index;
                }
            }

            self::assertSame($this->indexes($this->reference(), $table), $application, $table);
            self::assertSame($ofDbal, $seenOfDbal, $table.': the indexes DBAL adds behind a key, on its columns.');
            self::assertSame($ofActivation, $seenOfActivation, $table.': the indexes Thelia makes at activation, on their columns.');
        }
    }

    public function testTheKeysAreThoseOfTheModuleButForTheTablesToCome(): void
    {
        $held = $this->tables($this->application());

        foreach (self::COMPARED as $table) {
            $expected = [];
            $toCome = [];

            foreach ($this->keys($this->reference(), $table) as $name => $key) {
                if (\in_array($key['REFERENCED_TABLE_NAME'], $held, true)) {
                    $expected[$name] = $key;
                } else {
                    $toCome[] = $name;
                }
            }

            self::assertSame($expected, $this->keys($this->application(), $table), $table);
            self::assertSame(self::KEYS_TO_COME[$table] ?? [], $toCome, $table);
        }
    }

    private function application(): string
    {
        $database = $this->connection()->getDatabase();
        self::assertIsString($database);

        return $database;
    }

    private function reference(): string
    {
        if (null !== self::$reference) {
            return self::$reference;
        }

        $reference = $this->application().'_reference';
        $server = self::server();
        $server->executeStatement(\sprintf('DROP DATABASE IF EXISTS `%s`', $reference));
        $server->executeStatement(\sprintf('CREATE DATABASE `%s`', $reference));

        $params = $this->connection()->getParams();
        $params['dbname'] = $reference;
        $connection = DriverManager::getConnection($params);

        foreach ($this->statements(\dirname(__DIR__, 3).'/Tests/Fixtures/storage/TheliaMain.sql') as $statement) {
            $connection->executeStatement($statement);
        }

        $connection->close();

        return self::$reference = $reference;
    }

    /**
     * @return list<string>
     */
    private function statements(string $file): array
    {
        $sql = (string) file_get_contents($file);
        $lines = array_filter(
            explode("\n", $sql),
            static fn (string $line): bool => !str_starts_with(ltrim($line), '#') && !str_starts_with(ltrim($line), '--'),
        );

        return array_values(array_filter(array_map('trim', explode(";\n", implode("\n", $lines).\PHP_EOL))));
    }

    /**
     * @return list<string>
     */
    private function tables(string $schema): array
    {
        return array_map('strval', $this->connection()->fetchFirstColumn(
            'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME',
            [$schema],
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function options(string $schema, string $table): array
    {
        $row = $this->connection()->fetchAssociative(
            'SELECT ENGINE, ROW_FORMAT, TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?',
            [$schema, $table],
        );
        self::assertIsArray($row, $schema.'.'.$table);

        return $row;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function columns(string $schema, string $table): array
    {
        return $this->connection()->fetchAllAssociative(
            'SELECT COLUMN_NAME, ORDINAL_POSITION, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA, CHARACTER_SET_NAME, COLLATION_NAME'
            .' FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION',
            [$schema, $table],
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function indexes(string $schema, string $table): array
    {
        return $this->connection()->fetchAllAssociative(
            'SELECT INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME, INDEX_TYPE'
            .' FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY INDEX_NAME, SEQ_IN_INDEX',
            [$schema, $table],
        );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function keys(string $schema, string $table): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT k.CONSTRAINT_NAME, k.COLUMN_NAME, k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME, r.UPDATE_RULE, r.DELETE_RULE'
            .' FROM information_schema.KEY_COLUMN_USAGE k'
            .' JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME'
            .' WHERE k.TABLE_SCHEMA = ? AND k.TABLE_NAME = ? AND k.REFERENCED_TABLE_NAME IS NOT NULL ORDER BY k.CONSTRAINT_NAME, k.ORDINAL_POSITION',
            [$schema, $table],
        );

        $keys = [];

        foreach ($rows as $row) {
            $keys[(string) $row['CONSTRAINT_NAME']] = $row;
        }

        return $keys;
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }

    private static function server(): Connection
    {
        $connection = static::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return DriverManager::getConnection(array_diff_key($connection->getParams(), ['dbname' => true, 'url' => true]));
    }
}
