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

namespace App\Tests\Maintenance;

use Doctrine\DBAL\Connection;
use OpenStudio\CmsBundle\Address\PageAddresses;
use OpenStudio\CmsBundle\Page\Document\PageDocumentStorage;
use OpenStudio\CmsBundle\Symfony\Content\DbalContentStepRows;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageDocuments;
use OpenStudio\CmsBundle\Symfony\Page\DbalPageRows;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The bin of the pages on a Symfony host: `openstudio_cms:maintenance:purge` deletes for good the pages left in
 * the bin past the retention (their addresses, their steps of undo, their documents and the files of these after
 * the commit), keeps the others, and counts without deleting on a dry run. `thelia_cms:pages:purge-trash` does the
 * same on demand.
 */
final class TrashPurgeTest extends KernelTestCase
{
    private const string OLD_BIN = '2020-01-02 10:00:00';

    /** @var list<string> */
    private array $writtenFiles = [];

    private bool $createdDirectory = false;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();

        // The tests of the media library read the folder of the media as a flat list of files: leave it as it was found.
        array_map(static fn (string $file) => @unlink($file), $this->writtenFiles);
        $this->writtenFiles = [];

        if ($this->createdDirectory) {
            @rmdir($this->storage()->directory());
            $this->createdDirectory = false;
        }

        parent::tearDown();
    }

    public function testTheMaintenanceDeletesThePagesLeftInTheBinPastTheRetention(): void
    {
        $old = $this->aPage(self::OLD_BIN);
        $recent = $this->aPage(date('Y-m-d H:i:s', strtotime('-1 day')));
        $live = $this->aPage(null);
        $file = $this->aDocumentOf($old);

        $tester = $this->execute('openstudio_cms:maintenance:purge', []);

        self::assertStringContainsString('CMS pages past their time in the bin: 1 deleted', $tester->getDisplay());
        self::assertSame(0, $this->rowsOf(DbalPageRows::TABLE, 'id', $old), 'The page is gone.');
        self::assertSame(0, $this->rowsOf(DbalPageRows::TEXTS, 'id', $old), 'Its texts go with it.');
        self::assertSame(0, $this->rowsOf(DbalPageDocuments::TABLE, 'page_id', $old), 'Its documents go with it.');
        self::assertFalse(is_file($this->storage()->path($file)), 'The file of its document is removed once the deletion is committed.');
        self::assertSame(0, $this->rowsOf(DbalContentStepRows::TABLE, 'content_id', $old), 'Its steps of undo go with it.');
        self::assertSame(0, $this->rowsOf('cms_address', 'page_id', $old), 'No address is left to route a visitor to a page that no longer resolves.');

        foreach ([$recent, $live] as $page) {
            self::assertSame(1, $this->rowsOf(DbalPageRows::TABLE, 'id', $page), 'A page the bin keeps, or that is not in it, stays.');
            self::assertSame(1, $this->rowsOf('cms_address', 'page_id', $page));
        }
    }

    public function testADryRunCountsAndDeletesNothing(): void
    {
        $old = $this->aPage(self::OLD_BIN);
        $file = $this->aDocumentOf($old);

        $tester = $this->execute('openstudio_cms:maintenance:purge', ['--dry-run' => true]);

        self::assertStringContainsString('CMS pages past their time in the bin: 1 to delete', $tester->getDisplay());
        self::assertSame(1, $this->rowsOf(DbalPageRows::TABLE, 'id', $old));
        self::assertSame(1, $this->rowsOf(DbalPageDocuments::TABLE, 'page_id', $old));
        self::assertSame(1, $this->rowsOf(DbalContentStepRows::TABLE, 'content_id', $old));
        self::assertSame(1, $this->rowsOf('cms_address', 'page_id', $old));
        self::assertTrue(is_file($this->storage()->path($file)), 'The file stays.');
    }

    public function testTheCommandOfThePurgeOnDemandListsThenDeletes(): void
    {
        $old = $this->aPage(self::OLD_BIN);

        $dryRun = $this->execute('thelia_cms:pages:purge-trash', ['--dry-run' => true]);
        self::assertStringContainsString(\sprintf('#%d, binned on 2020-01-02', $old), $dryRun->getDisplay());
        self::assertStringContainsString('1 page(s) would be deleted. Nothing was.', $dryRun->getDisplay());
        self::assertSame(1, $this->rowsOf(DbalPageRows::TABLE, 'id', $old));

        $deletion = $this->execute('thelia_cms:pages:purge-trash', []);
        self::assertStringContainsString('1 page(s) deleted for good.', $deletion->getDisplay());
        self::assertSame(0, $this->rowsOf(DbalPageRows::TABLE, 'id', $old));

        $again = $this->execute('thelia_cms:pages:purge-trash', []);
        self::assertStringContainsString('Nothing in the bin is old enough to be deleted.', $again->getDisplay());
    }

    /**
     * @param array<string, mixed> $input
     */
    private function execute(string $name, array $input): CommandTester
    {
        $tester = new CommandTester((new Application(self::bootKernel()))->find($name));

        self::assertSame(0, $tester->execute($input));

        return $tester;
    }

    private function aPage(?string $deletedAt): int
    {
        $connection = $this->connection();
        $connection->insert(DbalPageRows::TABLE, ['parent' => 0, 'visible' => 1, 'deleted_at' => $deletedAt]);
        $page = (int) $connection->lastInsertId();
        $connection->insert(DbalPageRows::TEXTS, ['id' => $page, 'locale' => 'fr_FR', 'title' => 'Page '.$page]);
        $connection->insert(DbalContentStepRows::TABLE, [
            'content_kind' => 'page',
            'content_id' => $page,
            'locale' => 'fr_FR',
            'action' => 'save',
            'document_before' => '{}',
            'document_after' => '{}',
            'undone' => 0,
            'created_at' => '2026-01-02 10:00:00',
            'updated_at' => '2026-01-02 10:00:00',
        ]);

        $addresses = self::getContainer()->get('test.'.PageAddresses::class);
        self::assertInstanceOf(PageAddresses::class, $addresses);
        $addresses->write($page, 'fr_FR', 'purge-'.$page);

        return $page;
    }

    /**
     * @return string the stored name of the file of a document of the page
     */
    private function aDocumentOf(int $page): string
    {
        $file = 'purge-'.$page.'-abcdef12.pdf';
        $storage = $this->storage();

        if (!is_dir($storage->directory())) {
            mkdir($storage->directory(), 0o775, true);
            $this->createdDirectory = true;
        }

        file_put_contents($storage->path($file), '%PDF-1.4');
        $this->writtenFiles[] = $storage->path($file);
        $this->connection()->insert(DbalPageDocuments::TABLE, [
            'page_id' => $page,
            'file' => $file,
            'original_name' => 'purge.pdf',
            'mime_type' => 'application/pdf',
            'size' => 8,
            'position' => 1,
            'created_at' => '2026-01-02 10:00:00',
            'updated_at' => '2026-01-02 10:00:00',
        ]);

        return $file;
    }

    private function rowsOf(string $table, string $column, int $id): int
    {
        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM '.$table.' WHERE '.$column.' = ?', [$id]);
    }

    private function storage(): PageDocumentStorage
    {
        $storage = self::getContainer()->get('test.'.PageDocumentStorage::class);
        self::assertInstanceOf(PageDocumentStorage::class, $storage);

        return $storage;
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }

    private function clean(): void
    {
        foreach (['cms_page_document_i18n', DbalPageDocuments::TABLE, DbalContentStepRows::TABLE, 'cms_page_revision', DbalPageRows::TEXTS, DbalPageRows::TABLE, 'cms_address'] as $table) {
            $this->connection()->executeStatement('DELETE FROM '.$table);
        }
    }
}
