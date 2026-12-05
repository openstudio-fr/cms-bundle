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

namespace OpenStudio\CmsBundle\Tests\Contract\Page;

use OpenStudio\CmsBundle\Page\PageTagExistsException;
use OpenStudio\CmsBundle\Page\Storage\PageTagRows;
use OpenStudio\CmsBundle\Page\Storage\StoredTag;

/**
 * The contract of the storage of the tags, written once and run with each adapter: a name compared as the column
 * compares it (case and accents ignored, `%` and `*` plain characters) and held once, colors stored as given, dates
 * from the clock of the core, to the second, in the time zone of PHP.
 *
 * After a refusal (PageTagExistsException) a case only reads: on Thelia the test runs inside a transaction that the
 * failed write has marked.
 *
 * The test case uses ClockSensitiveTrait of symfony/clock.
 */
trait PageTagRowsContract
{
    abstract protected function pageTagRows(): PageTagRows;

    /**
     * `created_at` and `updated_at` of the tag, as the table holds them.
     *
     * @return array{string, string}
     */
    abstract protected function storedTagDates(int $id): array;

    /** The last number aName() gave. */
    private int $lastName = 0;

    public function testATagReadsBackAsItWasAdded(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $name = $this->aName();
        $tag = $this->pageTagRows()->add($name, '#007040', '#d8e480');
        $now = new \DateTimeImmutable('2026-06-01 10:00:00');

        self::assertEquals(new StoredTag($tag->id, $name, '#007040', '#d8e480', $now, $now), $tag);
        self::assertEquals($tag, $this->pageTagRows()->find($tag->id));
        self::assertEquals($tag, $this->pageTagRows()->findByName($name));
    }

    public function testAColorWrittenNullReadsNull(): void
    {
        $tag = $this->pageTagRows()->add($this->aName(), null, null);

        self::assertNull($tag->color);
        self::assertNull($tag->textColor);
        self::assertNull($this->pageTagRows()->find($tag->id)?->color);
        self::assertNull($this->pageTagRows()->find($tag->id)?->textColor);
    }

    public function testAColorIsStoredAsGivenWhateverItLooksLike(): void
    {
        $tag = $this->pageTagRows()->add($this->aName(), 'red', null);

        self::assertSame('red', $this->pageTagRows()->find($tag->id)?->color);
        self::assertNull($this->pageTagRows()->find($tag->id)->textColor);
    }

    public function testAnUnknownTagIsNotFound(): void
    {
        $tag = $this->pageTagRows()->add($this->aName(), null, null);

        self::assertNull($this->pageTagRows()->find($tag->id + 1000));
        self::assertNull($this->pageTagRows()->findByName($this->aName()));
    }

    public function testANameIsFoundAsTheColumnComparesItIgnoringCaseAndAccents(): void
    {
        $name = 'Crème '.$this->aName();
        $tag = $this->pageTagRows()->add($name, null, null);

        self::assertSame($tag->id, $this->pageTagRows()->findByName(mb_strtolower($name))?->id);
        self::assertSame($tag->id, $this->pageTagRows()->findByName(mb_strtoupper($name))?->id);
        self::assertSame($tag->id, $this->pageTagRows()->findByName(str_replace('è', 'e', $name))?->id);
        self::assertSame($name, $this->pageTagRows()->findByName(mb_strtolower($name))?->name, 'The name is read as it was stored.');
    }

    public function testAPercentOrAStarOfANameIsACharacterNeverAPattern(): void
    {
        $name = $this->aName();
        $this->pageTagRows()->add($name.' bio', null, null);
        $percent = $this->pageTagRows()->add($name.' 100% bio', null, null);
        $star = $this->pageTagRows()->add($name.' a*', null, null);

        self::assertNull($this->pageTagRows()->findByName($name.' 100% b'));
        self::assertNull($this->pageTagRows()->findByName($name.' %'));
        self::assertNull($this->pageTagRows()->findByName($name.' a'));
        self::assertNull($this->pageTagRows()->findByName($name.' _io'));
        self::assertSame($percent->id, $this->pageTagRows()->findByName($name.' 100% bio')?->id);
        self::assertSame($star->id, $this->pageTagRows()->findByName($name.' a*')?->id);
    }

    public function testTheTagsComeInTheOrderTheColumnSortsTheNames(): void
    {
        $prefix = $this->aName();
        $this->pageTagRows()->add($prefix.' cherry', null, null);
        $this->pageTagRows()->add($prefix.' Banana', null, null);
        $this->pageTagRows()->add($prefix.' apple', null, null);

        $names = array_map(static fn (StoredTag $tag): string => $tag->name, $this->pageTagRows()->all());

        self::assertSame([$prefix.' apple', $prefix.' Banana', $prefix.' cherry'], array_values(array_filter($names, static fn (string $name): bool => str_starts_with($name, $prefix))));
    }

    public function testASecondTagOfTheSameNameIsRefusedWhateverItsCaseAndAccents(): void
    {
        $name = 'Été '.$this->aName();
        $first = $this->pageTagRows()->add($name, '#007040', null);
        $before = $this->pageTagRows()->all();

        foreach ([$name, mb_strtoupper($name), mb_strtolower($name), str_replace('É', 'E', $name)] as $taken) {
            try {
                $this->pageTagRows()->add($taken, null, null);
                self::fail('A second tag was added under "'.$taken.'".');
            } catch (PageTagExistsException $exception) {
                self::assertSame($taken, $exception->name);
            }
        }

        self::assertEquals($before, $this->pageTagRows()->all());
        self::assertSame('#007040', $this->pageTagRows()->find($first->id)?->color);
    }

    public function testRenamingWritesTheNameAndStampsTheUpdateDateAndKeepsTheRest(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $tag = $this->pageTagRows()->add($this->aName(), '#007040', '#ffffff');

        self::mockTime('2026-06-02 11:30:00');
        $renamed = $this->aName();
        $this->pageTagRows()->rename($tag->id, $renamed);

        self::assertEquals(
            new StoredTag($tag->id, $renamed, '#007040', '#ffffff', new \DateTimeImmutable('2026-06-01 10:00:00'), new \DateTimeImmutable('2026-06-02 11:30:00')),
            $this->pageTagRows()->find($tag->id),
        );
        self::assertNull($this->pageTagRows()->findByName($tag->name));
    }

    public function testATagIsRenamedUnderItsOwnNameWithAnotherCase(): void
    {
        $name = $this->aName();
        $tag = $this->pageTagRows()->add($name, null, null);

        $this->pageTagRows()->rename($tag->id, mb_strtoupper($name));

        self::assertSame(mb_strtoupper($name), $this->pageTagRows()->find($tag->id)?->name);
    }

    public function testRenamingToTheNameOfAnotherTagIsRefusedAndChangesNothing(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $taken = 'Été '.$this->aName();
        $this->pageTagRows()->add($taken, null, null);
        $tag = $this->pageTagRows()->add($this->aName(), null, null);

        self::mockTime('2026-06-02 11:30:00');

        foreach ([$taken, mb_strtolower($taken), str_replace('É', 'E', $taken)] as $name) {
            try {
                $this->pageTagRows()->rename($tag->id, $name);
                self::fail('A tag was renamed to the name of another under "'.$name.'".');
            } catch (PageTagExistsException $exception) {
                self::assertSame($name, $exception->name);
            }
        }

        self::assertEquals($tag, $this->pageTagRows()->find($tag->id));
    }

    public function testRenamingAnUnknownTagStoresNothing(): void
    {
        $tag = $this->pageTagRows()->add($this->aName(), null, null);
        $before = $this->pageTagRows()->all();

        $this->pageTagRows()->rename($tag->id + 1000, $this->aName());

        self::assertEquals($before, $this->pageTagRows()->all());
    }

    public function testRecoloringWritesBothColorsAndStampsTheUpdateDate(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $name = $this->aName();
        $tag = $this->pageTagRows()->add($name, '#007040', null);

        self::mockTime('2026-06-01 10:05:00');
        $this->pageTagRows()->recolor($tag->id, '#d40e21', '#ffffff');

        self::assertEquals(
            new StoredTag($tag->id, $name, '#d40e21', '#ffffff', new \DateTimeImmutable('2026-06-01 10:00:00'), new \DateTimeImmutable('2026-06-01 10:05:00')),
            $this->pageTagRows()->find($tag->id),
        );

        $this->pageTagRows()->recolor($tag->id, null, null);

        self::assertNull($this->pageTagRows()->find($tag->id)?->color);
        self::assertNull($this->pageTagRows()->find($tag->id)?->textColor);
    }

    public function testRecoloringAnUnknownTagStoresNothing(): void
    {
        $tag = $this->pageTagRows()->add($this->aName(), '#007040', null);

        $this->pageTagRows()->recolor($tag->id + 1000, '#d40e21', null);

        self::assertSame('#007040', $this->pageTagRows()->find($tag->id)?->color);
    }

    public function testDeletingATagLeavesTheOtherOnes(): void
    {
        $tag = $this->pageTagRows()->add($this->aName(), null, null);
        $other = $this->pageTagRows()->add($this->aName(), null, null);

        $this->pageTagRows()->delete($tag->id);

        self::assertNull($this->pageTagRows()->find($tag->id));
        self::assertNull($this->pageTagRows()->findByName($tag->name));
        self::assertNotNull($this->pageTagRows()->find($other->id));
    }

    public function testDeletingAnUnknownTagIsNoError(): void
    {
        $tag = $this->pageTagRows()->add($this->aName(), null, null);

        $this->pageTagRows()->delete($tag->id + 1000);

        self::assertNotNull($this->pageTagRows()->find($tag->id));
    }

    public function testADeletedNameCanBeAddedAgain(): void
    {
        $name = $this->aName();
        $tag = $this->pageTagRows()->add($name, null, null);
        $this->pageTagRows()->delete($tag->id);

        self::assertSame($name, $this->pageTagRows()->add($name, null, null)->name);
    }

    public function testANameOfTheLongestLengthIsStoredWhole(): void
    {
        $name = $this->aName();
        $name .= str_repeat('é', 100 - mb_strlen($name));
        $tag = $this->pageTagRows()->add($name, null, null);

        self::assertSame(100, mb_strlen($name));
        self::assertSame($name, $this->pageTagRows()->find($tag->id)?->name);
    }

    public function testFourByteCharactersReadBackAsTheyWereWritten(): void
    {
        $tag = $this->pageTagRows()->add('Étiquette 📷 '.$this->aName(), null, null);

        self::assertSame($tag->name, $this->pageTagRows()->find($tag->id)?->name);
        self::assertStringContainsString('📷', (string) $this->pageTagRows()->find($tag->id)->name);
    }

    public function testAddingStampsBothDatesFromTheClockToTheSecondInTheZoneOfPhp(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-03-14 14:09:26.535', new \DateTimeZone('UTC')));

        $tag = $this->pageTagRows()->add($this->aName(), null, null);
        $expected = (new \DateTimeImmutable('2026-03-14 14:09:26', new \DateTimeZone('UTC')))
            ->setTimezone(new \DateTimeZone(date_default_timezone_get()))
            ->format('Y-m-d H:i:s');

        self::assertSame([$expected, $expected], $this->storedTagDates($tag->id));
    }

    private function aName(): string
    {
        return 'contract-'.++$this->lastName.'-'.bin2hex(random_bytes(3));
    }
}
