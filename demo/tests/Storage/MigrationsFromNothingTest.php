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

use App\Kernel;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\Migrations\Generator\Exception\NoChangesDetected;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Filesystem\Filesystem;

/**
 * A host with no entity creates the tables of the bundle by its Doctrine migrations: `doctrine:migrations:diff`, run on an
 * empty database as the host would run it, writes one migration that creates the tables the schema listeners declare and
 * nothing else; `doctrine:migrations:migrate` plays it; a second diff finds nothing to change; and the migrated database is
 * the one `SchemaTool` builds, table by table, so that what `StorageSchemaTest` proves against `Config/TheliaMain.sql` holds
 * for the migrated database too. The databases are the test's own, created and dropped here: `cms_demo_test` is the
 * bootstrap's.
 */
final class MigrationsFromNothingTest extends TestCase
{
    private const string MIGRATED = 'cms_demo_migrations';
    private const string REFERENCE = 'cms_demo_migrations_reference';

    /**
     * The tables the Symfony adapter holds that `Config/TheliaMain.sql` does not: the identifiers of the administrators, the
     * settings, the addresses, the media library and the usage log of the AI. With the tables of `StorageSchemaTest::COMPARED` they are
     * the 36 tables of a Symfony host.
     */
    private const array OF_THE_ADAPTER = [
        'cms_ai_usage_log',
        'cms_address',
        'cms_administrator',
        'cms_media',
        'cms_media_tag',
        'cms_media_tag_link',
        'cms_media_tag_title',
        'cms_media_text',
        'cms_setting',
    ];

    /**
     * The unique indexes of the tables of the adapter (they are in no `TheliaMain.sql`, so `StorageSchemaTest` does not read
     * them), by table: the migrated database holds each, unique, on its column.
     */
    private const array UNIQUE_INDEXES_OF_THE_ADAPTER = [
        'cms_administrator' => ['cms_administrator_user_identifier' => ['user_identifier']],
        'cms_media' => ['cms_media_file_name' => ['file_name']],
    ];

    /** @var array<string, string|false> */
    private array $environment = [];

    protected function setUp(): void
    {
        $this->environment = ['_ENV' => $_ENV['DATABASE_URL'] ?? false, '_SERVER' => $_SERVER['DATABASE_URL'] ?? false, 'getenv' => getenv('DATABASE_URL')];
        $this->dropDatabases();
        $this->emptyMigrationsDirectory();
    }

    protected function tearDown(): void
    {
        $this->dropDatabases();
        (new Filesystem())->remove(Kernel::migrationsDirectory());
        $this->setUrl($this->environment['_ENV'], $this->environment['_SERVER'], $this->environment['getenv']);
    }

    public function testADiffOnAnEmptyDatabaseCreatesTheTablesOfTheHostAndNothingElse(): void
    {
        $this->createDatabase(self::MIGRATED);

        $result = $this->console(self::MIGRATED, 'doctrine:migrations:diff');
        self::assertSame(0, $result['status'], $result['output']);

        $files = glob(Kernel::migrationsDirectory().'/*.php');
        self::assertIsArray($files);
        self::assertCount(1, $files, 'One migration is written.');

        $source = (string) file_get_contents($files[0]);
        $split = strpos($source, 'public function down(');
        self::assertIsInt($split);
        $up = $this->statements(substr($source, 0, $split));
        $down = $this->statements(substr($source, $split));

        $created = [];
        $keys = 0;

        foreach ($up as $statement) {
            if (1 === preg_match('/^CREATE TABLE (\w+) \(/', $statement, $matches)) {
                $created[] = $matches[1];
            } elseif (1 === preg_match('/^ALTER TABLE (\w+) ADD (?:CONSTRAINT \w+ )?FOREIGN KEY /', $statement, $matches)) {
                self::assertContains($matches[1], self::expectedTables(), 'A key is added to a table of the host: '.$statement);
                ++$keys;
            } else {
                self::fail('The migration holds a statement that creates no table and adds no key: '.$statement);
            }
        }

        sort($created);
        self::assertSame(self::expectedTables(), $created, 'The tables the migration creates.');
        self::assertSame($this->keysOfTheReference(), $keys, 'The keys the migration adds.');

        $dropped = [];

        foreach ($down as $statement) {
            if (1 === preg_match('/^DROP TABLE (\w+)$/', $statement, $matches)) {
                $dropped[] = $matches[1];
            } else {
                self::assertMatchesRegularExpression('/^ALTER TABLE \w+ DROP FOREIGN KEY \w+$/', $statement);
            }
        }

        sort($dropped);
        self::assertSame(self::expectedTables(), $dropped, 'The tables the migration drops when it is played back.');
    }

    public function testTheMigrationIsPlayedAndAnotherDiffFindsNoChange(): void
    {
        $this->createDatabase(self::MIGRATED);
        self::assertSame(0, $this->console(self::MIGRATED, 'doctrine:migrations:diff')['status']);

        $played = $this->console(self::MIGRATED, 'doctrine:migrations:migrate');
        self::assertSame(0, $played['status'], $played['output']);
        self::assertSame(
            [...self::expectedTables(), 'doctrine_migration_versions'],
            $this->tables($this->connection(self::MIGRATED)),
            'The tables of the migrated database.',
        );

        try {
            $second = $this->console(self::MIGRATED, 'doctrine:migrations:diff');
            self::fail('A second diff found something to change: '.$second['output']);
        } catch (NoChangesDetected) {
            // What a host reads as "No changes detected in your mapping information".
        }

        self::assertCount(1, glob(Kernel::migrationsDirectory().'/*.php') ?: [], 'No second migration is written.');
    }

    public function testTheMigratedDatabaseIsTheOneSchemaToolBuilds(): void
    {
        $this->createDatabase(self::MIGRATED);
        $this->createDatabase(self::REFERENCE);
        $this->console(self::MIGRATED, 'doctrine:migrations:diff');
        $this->console(self::MIGRATED, 'doctrine:migrations:migrate');
        $this->buildWithSchemaTool(self::REFERENCE);

        $migrated = $this->connection(self::MIGRATED);
        $reference = $this->connection(self::REFERENCE);

        self::assertSame(self::expectedTables(), $this->tables($reference), 'The tables SchemaTool builds.');

        foreach (self::expectedTables() as $table) {
            self::assertSame($this->definition($reference, $table), $this->definition($migrated, $table), $table);
        }
    }

    public function testTheUniqueIndexesOfTheAdapterTablesAreInTheMigratedDatabase(): void
    {
        $this->createDatabase(self::MIGRATED);
        $this->console(self::MIGRATED, 'doctrine:migrations:diff');
        $this->console(self::MIGRATED, 'doctrine:migrations:migrate');
        $connection = $this->connection(self::MIGRATED);

        foreach (self::UNIQUE_INDEXES_OF_THE_ADAPTER as $table => $indexes) {
            $found = [];

            foreach ($connection->fetchAllAssociative(
                'SELECT INDEX_NAME, COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND NON_UNIQUE = 0 AND INDEX_NAME <> ? ORDER BY INDEX_NAME, SEQ_IN_INDEX',
                [self::MIGRATED, $table, 'PRIMARY'],
            ) as $row) {
                $found[(string) $row['INDEX_NAME']][] = (string) $row['COLUMN_NAME'];
            }

            self::assertSame($indexes, $found, $table);
        }
    }

    /**
     * @return list<string>
     */
    private static function expectedTables(): array
    {
        $tables = [...StorageSchemaTest::COMPARED, ...self::OF_THE_ADAPTER];
        sort($tables);

        return $tables;
    }

    /**
     * The statements of the `addSql()` calls of a migration, as the SQL they hold.
     *
     * @return list<string>
     */
    private function statements(string $source): array
    {
        preg_match_all('/\$this->addSql\(\'((?:[^\'\\\\]|\\\\.)*)\'\);/s', $source, $matches);

        return array_map(static fn (string $statement): string => stripslashes($statement), $matches[1]);
    }

    private function keysOfTheReference(): int
    {
        $this->createDatabase(self::REFERENCE);
        $this->buildWithSchemaTool(self::REFERENCE);

        return (int) $this->connection(self::REFERENCE)->fetchOne(
            'SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = ? AND CONSTRAINT_TYPE = ?',
            [self::REFERENCE, 'FOREIGN KEY'],
        );
    }

    /**
     * The kernel, pointed at the database, runs the command the way `bin/console` does.
     *
     * @return array{status: int, output: string}
     */
    private function console(string $database, string $command): array
    {
        $this->point($database);
        $kernel = new Kernel('test', true);
        $kernel->boot();

        try {
            $application = new Application($kernel);
            $application->setAutoExit(false);
            $application->setCatchExceptions(false);
            $input = new ArrayInput(['command' => $command]);
            $input->setInteractive(false);
            $output = new BufferedOutput();
            $status = $application->run($input, $output);
        } finally {
            $kernel->shutdown();
        }

        return ['status' => $status, 'output' => $output->fetch()];
    }

    private function buildWithSchemaTool(string $database): void
    {
        $this->point($database);
        $kernel = new Kernel('test', true);
        $kernel->boot();

        try {
            $entityManager = $kernel->getContainer()->get('doctrine')->getManager();
            self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
            (new SchemaTool($entityManager))->createSchema([]);
        } finally {
            $kernel->shutdown();
        }
    }

    /**
     * The table as the server describes it, without the counter of its rows.
     */
    private function definition(Connection $connection, string $table): string
    {
        $row = $connection->fetchAssociative('SHOW CREATE TABLE `'.$table.'`');
        self::assertIsArray($row);

        return (string) preg_replace('/ AUTO_INCREMENT=\d+/', '', (string) $row['Create Table']);
    }

    /**
     * @return list<string>
     */
    private function tables(Connection $connection): array
    {
        $tables = array_map('strval', $connection->fetchFirstColumn('SHOW TABLES'));
        sort($tables);

        return $tables;
    }

    private function point(string $database): void
    {
        $url = $this->url();
        $pointed = preg_replace('#^([^:]+://[^/]*/)[^?]*#', '${1}'.$database, $url);
        self::assertIsString($pointed);
        $this->setUrl($pointed, $pointed, $pointed);
    }

    private function setUrl(string|false $env, string|false $server, string|false $getenv): void
    {
        foreach (['_ENV' => &$_ENV, '_SERVER' => &$_SERVER] as $name => &$bag) {
            $value = '_ENV' === $name ? $env : $server;
            if (false === $value) {
                unset($bag['DATABASE_URL']);
            } else {
                $bag['DATABASE_URL'] = $value;
            }
        }

        false === $getenv ? putenv('DATABASE_URL') : putenv('DATABASE_URL='.$getenv);
    }

    private function url(): string
    {
        $url = $this->environment['_SERVER'] ?: $this->environment['_ENV'] ?: $this->environment['getenv'];
        self::assertIsString($url, 'DATABASE_URL names the server of the tests.');

        return $url;
    }

    private function server(): Connection
    {
        $parameters = (new DsnParser(['mysql' => 'pdo_mysql']))->parse($this->url());

        return DriverManager::getConnection(array_diff_key($parameters, ['dbname' => true]));
    }

    private function connection(string $database): Connection
    {
        $parameters = (new DsnParser(['mysql' => 'pdo_mysql']))->parse($this->url());
        $parameters['dbname'] = $database;

        return DriverManager::getConnection($parameters);
    }

    private function createDatabase(string $database): void
    {
        $server = $this->server();
        $server->executeStatement(\sprintf('DROP DATABASE IF EXISTS `%s`', $database));
        $server->executeStatement(\sprintf('CREATE DATABASE `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci', $database));
        $server->close();
    }

    private function dropDatabases(): void
    {
        $server = $this->server();

        foreach ([self::MIGRATED, self::REFERENCE] as $database) {
            $server->executeStatement(\sprintf('DROP DATABASE IF EXISTS `%s`', $database));
        }

        $server->close();
    }

    private function emptyMigrationsDirectory(): void
    {
        $filesystem = new Filesystem();
        $filesystem->remove(Kernel::migrationsDirectory());
        $filesystem->mkdir(Kernel::migrationsDirectory());
    }
}
