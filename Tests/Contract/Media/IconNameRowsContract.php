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

namespace OpenStudio\CmsBundle\Tests\Contract\Media;

use OpenStudio\CmsBundle\Media\Icon\IconNameRows;
use OpenStudio\CmsBundle\Media\Icon\IconNameTakenException;

/**
 * The contract of the storage of the icon names, written once and run with
 * each adapter: one name per image, one image per name, dates from the clock
 * of the core.
 *
 * The test case uses ClockSensitiveTrait of symfony/clock.
 */
trait IconNameRowsContract
{
    abstract protected function iconNames(): IconNameRows;

    /**
     * `created_at` and `updated_at` of the row of the image, as the table holds them.
     *
     * @return array{string, string}
     */
    abstract protected function storedIconDates(int $imageId): array;

    /** The last image id anImage() gave. */
    private int $lastImage = 0;

    public function testANameReadsBackByItsImageAndItsImageByTheName(): void
    {
        $image = $this->anImage();
        $this->iconNames()->name($image, 'arrow-right');

        self::assertSame('arrow-right', $this->iconNames()->nameOf($image));
        self::assertSame($image, $this->iconNames()->holderOf('arrow-right'));
    }

    public function testAnImageWithoutANameAndANameWithoutAnImageReadAsNone(): void
    {
        $this->iconNames()->name($this->anImage(), 'taken-one');

        self::assertNull($this->iconNames()->nameOf($this->anImage()));
        self::assertNull($this->iconNames()->holderOf('nobody-has-it'));
    }

    public function testEveryNameComesWithItsImageInTheOrderOfTheNames(): void
    {
        $zebra = $this->anImage();
        $apple = $this->anImage();
        $mango = $this->anImage();
        $this->iconNames()->name($zebra, 'zebra');
        $this->iconNames()->name($apple, 'apple');
        $this->iconNames()->name($mango, 'mango');

        self::assertSame(['apple' => $apple, 'mango' => $mango, 'zebra' => $zebra], array_intersect_key(
            $this->iconNames()->all(),
            ['zebra' => true, 'apple' => true, 'mango' => true],
        ));
        self::assertSame(['apple', 'mango', 'zebra'], array_values(array_intersect(array_keys($this->iconNames()->all()), ['zebra', 'apple', 'mango'])));
    }

    public function testRenamingAnImageFreesItsFormerName(): void
    {
        $image = $this->anImage();
        $this->iconNames()->name($image, 'before');
        $this->iconNames()->name($image, 'after');

        self::assertSame('after', $this->iconNames()->nameOf($image));
        self::assertNull($this->iconNames()->holderOf('before'));
        self::assertSame([], array_intersect_key($this->iconNames()->all(), ['before' => true]));
        self::assertSame(['after' => $image], array_intersect_key($this->iconNames()->all(), ['after' => true]));
    }

    public function testANameAnotherImageHoldsIsRefusedAndNothingChanges(): void
    {
        $holder = $this->anImage();
        $other = $this->anImage();
        $this->iconNames()->name($holder, 'shared');
        $this->iconNames()->name($other, 'own');

        try {
            $this->iconNames()->name($other, 'shared');
            self::fail('The name of another image was given.');
        } catch (IconNameTakenException) {
        }

        self::assertSame($holder, $this->iconNames()->holderOf('shared'));
        self::assertSame('own', $this->iconNames()->nameOf($other));
    }

    public function testANewImageCannotTakeANameHeldEither(): void
    {
        $this->iconNames()->name($this->anImage(), 'first-come');
        $late = $this->anImage();

        try {
            $this->iconNames()->name($late, 'first-come');
            self::fail('The name of another image was given.');
        } catch (IconNameTakenException) {
        }

        self::assertNull($this->iconNames()->nameOf($late));
    }

    public function testRemovingByNameOrByImageTakesTheNameAway(): void
    {
        $byName = $this->anImage();
        $byImage = $this->anImage();
        $kept = $this->anImage();
        $this->iconNames()->name($byName, 'by-name');
        $this->iconNames()->name($byImage, 'by-image');
        $this->iconNames()->name($kept, 'kept');

        $this->iconNames()->removeName('by-name');
        $this->iconNames()->removeImage($byImage);
        $this->iconNames()->removeName('nobody-has-it');
        $this->iconNames()->removeImage($this->anImage());

        self::assertNull($this->iconNames()->nameOf($byName));
        self::assertNull($this->iconNames()->holderOf('by-image'));
        self::assertSame('kept', $this->iconNames()->nameOf($kept));
    }

    public function testNamingStampsBothDatesAndRenamingOnlyTheChange(): void
    {
        self::mockTime('2026-04-01 09:00:00');
        $image = $this->anImage();
        $this->iconNames()->name($image, 'dated');

        self::assertSame(['2026-04-01 09:00:00', '2026-04-01 09:00:00'], $this->storedIconDates($image));

        self::mockTime('2026-04-02 10:30:00');
        $this->iconNames()->name($image, 'dated');

        self::assertSame(['2026-04-01 09:00:00', '2026-04-01 09:00:00'], $this->storedIconDates($image), 'The same name again changes nothing.');

        $this->iconNames()->name($image, 'dated-again');

        self::assertSame(['2026-04-01 09:00:00', '2026-04-02 10:30:00'], $this->storedIconDates($image));
    }

    private function anImage(): int
    {
        if (0 === $this->lastImage) {
            $this->lastImage = random_int(1000000, 1900000000);
        }

        return ++$this->lastImage;
    }
}
