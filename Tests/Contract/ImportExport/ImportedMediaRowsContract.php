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

namespace OpenStudio\CmsBundle\Tests\Contract\ImportExport;

use OpenStudio\CmsBundle\ImportExport\Storage\ImportedMediaRows;

/**
 * The contract of the storage of the images received by an import, written once and run with each adapter.
 *
 * The test case uses ClockSensitiveTrait of symfony/clock.
 */
trait ImportedMediaRowsContract
{
    abstract protected function importedMedia(): ImportedMediaRows;

    /**
     * The rows of this content, as the table holds them: `image_id`, `created_at`, `updated_at`.
     *
     * @return list<array{int, string, string}>
     */
    abstract protected function storedImportedMedia(string $sha256): array;

    public function testAContentReadsBackAsTheImageItBecame(): void
    {
        $this->importedMedia()->remember(hash('sha256', 'one'), 41);
        $this->importedMedia()->remember(hash('sha256', 'other'), 42);

        self::assertSame(41, $this->importedMedia()->imageOf(hash('sha256', 'one')));
        self::assertSame(42, $this->importedMedia()->imageOf(hash('sha256', 'other')));
        self::assertNull($this->importedMedia()->imageOf(hash('sha256', 'never came')));
    }

    public function testTheSameContentTakesItsNewImageInTheSameRow(): void
    {
        $content = hash('sha256', 'came twice');
        self::mockTime('2026-12-01 10:00:00');
        $this->importedMedia()->remember($content, 41);
        self::mockTime('2026-12-02 11:00:00');
        $this->importedMedia()->remember($content, 43);

        self::assertSame(43, $this->importedMedia()->imageOf($content));
        self::assertSame([[43, '2026-12-01 10:00:00', '2026-12-02 11:00:00']], $this->storedImportedMedia($content));
    }

    public function testTwoContentsMayBeTheSameImage(): void
    {
        $this->importedMedia()->remember(hash('sha256', 'one'), 41);
        $this->importedMedia()->remember(hash('sha256', 'other'), 41);

        self::assertSame([41, 41], [$this->importedMedia()->imageOf(hash('sha256', 'one')), $this->importedMedia()->imageOf(hash('sha256', 'other'))]);
    }
}
