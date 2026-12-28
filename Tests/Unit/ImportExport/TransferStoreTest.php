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

namespace OpenStudio\CmsBundle\Tests\Unit\ImportExport;

use OpenStudio\CmsBundle\ImportExport\Admin\TransferStage;
use OpenStudio\CmsBundle\ImportExport\Admin\TransferStore;
use OpenStudio\CmsBundle\ImportExport\ImportOptions;
use OpenStudio\CmsBundle\ImportExport\ImportReport;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\File;

final class TransferStoreTest extends TestCase
{
    private const int ADMINISTRATOR = 7;

    private string $directory;

    private TransferStore $store;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/cms-transfers-'.bin2hex(random_bytes(4));
        $this->store = new TransferStore($this->directory);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testAFileWaitsPrivatelyWithItsOptionsAndItsReport(): void
    {
        $token = $this->checked('le fichier', new ImportOptions(true, false, true));

        self::assertSame('0700', substr(\sprintf('%o', fileperms($this->directory)), -4));

        foreach (glob($this->directory.'/*') ?: [] as $path) {
            self::assertSame('0600', substr(\sprintf('%o', fileperms($path)), -4));
        }

        $transfer = $this->store->find($token, self::ADMINISTRATOR);
        self::assertSame('site.json', $transfer?->name);
        self::assertEquals(new ImportOptions(true, false, true), $transfer->options);
        self::assertSame(TransferStage::Checked, $transfer->stage);
        self::assertSame(['pages' => 2], $transfer->report?->createdCounts());
        self::assertSame(['Une remarque'], $transfer->report->warnings());
        self::assertSame('le fichier', file_get_contents($transfer->path));
        self::assertNull($this->store->find($token, 8));
        self::assertNull($this->store->find($token, null));
        self::assertNull($this->store->find('../'.$token, self::ADMINISTRATOR));
    }

    public function testAFileIsTakenOnceAndLeavesItsReport(): void
    {
        $token = $this->checked('le fichier');

        $taken = $this->store->take($token, self::ADMINISTRATOR);
        self::assertSame('le fichier', file_get_contents((string) $taken?->path));
        self::assertNull($this->store->take($token, self::ADMINISTRATOR));
        self::assertSame(TransferStage::Running, $this->store->find($token, self::ADMINISTRATOR)?->stage);

        // Another file sent meanwhile leaves the import under way its own.
        $this->checked('un autre');
        self::assertFileExists((string) $taken?->path);

        $this->store->imported($token, new ImportReport());
        self::assertFileDoesNotExist((string) $taken?->path);
        self::assertSame(TransferStage::Imported, $this->store->find($token, self::ADMINISTRATOR)?->stage);
        self::assertNull($this->store->take($token, self::ADMINISTRATOR));
    }

    public function testAFileChangedSinceItsCheckOrWhoseCheckDidNotEndIsNotTaken(): void
    {
        $changed = $this->checked('le fichier');
        file_put_contents((string) $this->store->find($changed, self::ADMINISTRATOR)?->path, 'un autre fichier');
        self::assertNull($this->store->take($changed, self::ADMINISTRATOR));
        self::assertNull($this->store->find($changed, self::ADMINISTRATOR));

        $unchecked = $this->store->receive($this->file('le fichier'), 'site.json', new ImportOptions(), self::ADMINISTRATOR);
        self::assertNull($this->store->take($unchecked, self::ADMINISTRATOR));
    }

    public function testThePurgeDropsWhatIsOlderThanAnHour(): void
    {
        $this->checked('le fichier');
        file_put_contents($this->store->pathOfAnExport(), 'un export');
        self::assertSame(0, $this->store->purgeDue(true)->count);

        foreach (glob($this->directory.'/*') ?: [] as $path) {
            touch($path, time() - TransferStore::LIFETIME_IN_SECONDS - 1);
        }

        self::assertSame(3, $this->store->purgeDue(true)->count);
        self::assertCount(3, glob($this->directory.'/*') ?: []);
        self::assertSame(3, $this->store->purgeDue(false)->count);
        self::assertSame([], glob($this->directory.'/*') ?: []);
    }

    private function checked(string $content, ImportOptions $options = new ImportOptions()): string
    {
        $token = $this->store->receive($this->file($content), 'site.json', $options, self::ADMINISTRATOR);
        $report = new ImportReport();
        $report->created('pages', 2);
        $report->warn('Une remarque');
        $this->store->checked($token, $report);

        return $token;
    }

    private function file(string $content): File
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'cms-transfer-');
        file_put_contents($path, $content);

        return new File($path);
    }
}
