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

namespace OpenStudio\CmsBundle\Tests\Contract\Skill;

use OpenStudio\CmsBundle\Skill\Storage\SkillCodeTakenException;
use OpenStudio\CmsBundle\Skill\Storage\SkillRows;
use OpenStudio\CmsBundle\Skill\Storage\SkillValues;
use OpenStudio\CmsBundle\Skill\Storage\StoredSkill;

/**
 * The contract of the storage of the skills, written once and run with each
 * adapter: every value read back as written, a unique code, the order by
 * position then code, the named changes that touch the columns they name and
 * no other, the dates from the clock of the core.
 *
 * Left out: four-byte characters (the Thelia connection and the Symfony one do
 * not store them alike) and the case of a code (the engine compares the codes
 * without regard to it, a double in memory does not claim to).
 *
 * After a refusal a case only reads: on Thelia the failed write marks the
 * transaction of the test.
 *
 * The test case uses ClockSensitiveTrait of symfony/clock.
 */
trait SkillRowsContract
{
    abstract protected function skillRows(): SkillRows;

    /**
     * `created_at` and `updated_at` of the row, as the table holds them.
     *
     * @return array{string, string}
     */
    abstract protected function storedSkillDates(string $code): array;

    /** The last code aCode() gave. */
    private int $lastCode = 0;

    public function testASkillReadsBackWithEveryValueItWasGiven(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $code = $this->aCode();
        $id = $this->skillRows()->add(new SkillValues($code, 'Écrire', 'Pour écrire', 'Le texte du site', 'Le texte livré', 'theme', 7, false, true));
        $now = new \DateTimeImmutable('2026-06-01 10:00:00');

        self::assertEquals(new StoredSkill($id, $code, 'Écrire', 'Pour écrire', 'Le texte du site', 'Le texte livré', 'theme', 7, false, true, null, $now, $now), $this->skillRows()->find($code));
    }

    public function testAbsentTextsReadAsNullAndAnEmptyOneDoesNot(): void
    {
        $bare = $this->aCode();
        $empty = $this->aCode();
        $this->skillRows()->add(new SkillValues($bare, 'Bare', null, null, null, 'site', 0, true, false));
        $this->skillRows()->add(new SkillValues($empty, 'Empty', '', '', '', 'site', 0, true, false));

        $bareRow = $this->skillRows()->find($bare);
        $emptyRow = $this->skillRows()->find($empty);
        self::assertInstanceOf(StoredSkill::class, $bareRow);
        self::assertInstanceOf(StoredSkill::class, $emptyRow);
        self::assertSame([null, null, null], [$bareRow->description, $bareRow->body, $bareRow->shippedBody]);
        self::assertSame(['', '', ''], [$emptyRow->description, $emptyRow->body, $emptyRow->shippedBody]);
    }

    public function testALongBodyAndAccentsComeBackAsTheyWentIn(): void
    {
        $code = $this->aCode();
        $body = str_repeat('Écrire clairement. ', 6000);
        $this->skillRows()->add(new SkillValues($code, 'Long', 'd', $body, $body, 'module', 0, true, false));

        self::assertSame([$body, $body], [$this->skillRows()->find($code)?->body, $this->skillRows()->find($code)?->shippedBody]);
    }

    public function testAnUnknownSkillIsNotFoundAndChangesNothing(): void
    {
        $known = $this->aCode();
        $unknown = $this->aCode();
        $this->skillRows()->add($this->values($known, 1));
        $before = $this->skillRows()->find($known);

        $this->skillRows()->write($unknown, 'x', true, 3, 2);
        $this->skillRows()->setBody($unknown, 'x', 2);
        $this->skillRows()->moveTo($unknown, 3);
        $this->skillRows()->reship($unknown, 'n', 'd', 'b', true, true);

        self::assertNull($this->skillRows()->find($unknown));
        self::assertSame([], array_filter($this->skillRows()->all(), static fn (StoredSkill $row): bool => $row->code === $unknown));
        self::assertEquals($before, $this->skillRows()->find($known));
    }

    public function testEverySkillComesByPositionThenCode(): void
    {
        $prefix = 'order'.bin2hex(random_bytes(3));
        $this->skillRows()->add($this->values($prefix.'-d', 9000002));
        $this->skillRows()->add($this->values($prefix.'-b', 9000001));
        $this->skillRows()->add($this->values($prefix.'-c', 9000002));
        $this->skillRows()->add($this->values($prefix.'-a', 9000003));

        self::assertSame(
            [$prefix.'-b', $prefix.'-c', $prefix.'-d', $prefix.'-a'],
            array_values(array_filter(
                array_map(static fn (StoredSkill $row): string => $row->code, $this->skillRows()->all()),
                static fn (string $code): bool => str_starts_with($code, $prefix),
            )),
        );
    }

    public function testACodeAnotherSkillHoldsIsRefusedAndNothingChanges(): void
    {
        $code = $this->aCode();
        $this->skillRows()->add(new SkillValues($code, 'First', null, 'one', 'one', 'module', 1, true, false));

        try {
            $this->skillRows()->add(new SkillValues($code, 'Second', null, 'two', 'two', 'site', 2, false, true));
            self::fail('A second skill took the code.');
        } catch (SkillCodeTakenException) {
        }

        self::assertSame(['First', 'one', 1], [$this->skillRows()->find($code)?->name, $this->skillRows()->find($code)?->body, $this->skillRows()->find($code)?->position]);
    }

    public function testWritingSetsTheTextTheSwitchAndTheAuthorAndTheRankOnlyWhenGiven(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $code = $this->aCode();
        $id = $this->skillRows()->add(new SkillValues($code, 'Name', 'Desc', 'old', 'shipped', 'module', 4, true, true));

        self::mockTime('2026-06-02 11:30:00');
        $this->skillRows()->write($code, 'edited', false, null, 6);

        self::assertEquals(
            new StoredSkill($id, $code, 'Name', 'Desc', 'edited', 'shipped', 'module', 4, false, true, 6, new \DateTimeImmutable('2026-06-01 10:00:00'), new \DateTimeImmutable('2026-06-02 11:30:00')),
            $this->skillRows()->find($code),
        );

        $this->skillRows()->write($code, 'edited again', true, 12, null);

        $row = $this->skillRows()->find($code);
        self::assertSame(['edited again', true, 12, null], [$row?->body, $row?->enabled, $row?->position, $row?->updatedBy]);
    }

    public function testSettingTheBodyChangesTheTextAndTheAuthorOnly(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $code = $this->aCode();
        $this->skillRows()->add(new SkillValues($code, 'Name', 'Desc', 'edited', 'shipped', 'module', 4, false, true));

        self::mockTime('2026-06-02 11:30:00');
        $this->skillRows()->setBody($code, 'shipped', 5);

        $row = $this->skillRows()->find($code);
        self::assertInstanceOf(StoredSkill::class, $row);
        self::assertSame(['Name', 'Desc', 'shipped', 'shipped', 4, false, true, 5, '2026-06-02 11:30:00'], [$row->name, $row->description, $row->body, $row->shippedBody, $row->position, $row->enabled, $row->always, $row->updatedBy, $row->updatedAt?->format('Y-m-d H:i:s')]);

        $this->skillRows()->setBody($code, null, null);

        self::assertNull($this->skillRows()->find($code)?->body);
    }

    public function testMovingChangesTheRankAndNeitherTheAuthorNorTheText(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $code = $this->aCode();
        $this->skillRows()->add($this->values($code, 3));
        $this->skillRows()->write($code, 'written', true, null, 5);

        self::mockTime('2026-06-02 11:30:00');
        $this->skillRows()->moveTo($code, 8);

        $row = $this->skillRows()->find($code);
        self::assertInstanceOf(StoredSkill::class, $row);
        self::assertSame([8, 'written', 5, '2026-06-02 11:30:00'], [$row->position, $row->body, $row->updatedBy, $row->updatedAt?->format('Y-m-d H:i:s')]);
    }

    public function testAChangedShippedFileUpdatesItsColumnsAndTheTextTheSiteReadsOnlyWhenAsked(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $followed = $this->aCode();
        $rewritten = $this->aCode();
        $this->skillRows()->add(new SkillValues($followed, 'Name', 'Desc', 'v1', 'v1', 'module', 2, false, false));
        $this->skillRows()->add(new SkillValues($rewritten, 'Name', 'Desc', 'mine', 'v1', 'module', 2, true, false));
        $this->skillRows()->write($followed, 'v1', false, null, 5);

        self::mockTime('2026-06-02 11:30:00');
        $this->skillRows()->reship($followed, 'Name 2', null, 'v2', true, true);
        $this->skillRows()->reship($rewritten, 'Name 2', 'Desc 2', 'v2', true, false);

        $one = $this->skillRows()->find($followed);
        $two = $this->skillRows()->find($rewritten);
        self::assertInstanceOf(StoredSkill::class, $one);
        self::assertInstanceOf(StoredSkill::class, $two);
        self::assertSame(['Name 2', null, 'v2', 'v2', true, false, 2, 5], [$one->name, $one->description, $one->body, $one->shippedBody, $one->always, $one->enabled, $one->position, $one->updatedBy]);
        self::assertSame(['Name 2', 'Desc 2', 'mine', 'v2', true, true, null], [$two->name, $two->description, $two->body, $two->shippedBody, $two->always, $two->enabled, $two->updatedBy]);
        self::assertSame('2026-06-02 11:30:00', $two->updatedAt?->format('Y-m-d H:i:s'));
    }

    public function testAddingStampsBothDatesAndEveryChangeTheUpdate(): void
    {
        self::mockTime('2026-04-01 09:00:00');
        $code = $this->aCode();
        $this->skillRows()->add($this->values($code, 1));

        self::assertSame(['2026-04-01 09:00:00', '2026-04-01 09:00:00'], $this->storedSkillDates($code));

        foreach ([
            '2026-04-02 10:30:00' => fn () => $this->skillRows()->write($code, 'b', true, null, 1),
            '2026-04-03 08:00:00' => fn () => $this->skillRows()->setBody($code, 'c', 1),
            '2026-04-04 08:00:00' => fn () => $this->skillRows()->moveTo($code, 2),
            '2026-04-05 08:00:00' => fn () => $this->skillRows()->reship($code, 'n', null, 'z', false, false),
        ] as $time => $change) {
            self::mockTime($time);
            $change();

            self::assertSame(['2026-04-01 09:00:00', $time], $this->storedSkillDates($code), $time);
        }
    }

    private function values(string $code, int $position): SkillValues
    {
        return new SkillValues($code, 'Name', 'Desc', 'body', 'body', 'module', $position, true, false);
    }

    private function aCode(): string
    {
        if (0 === $this->lastCode) {
            $this->lastCode = random_int(100000, 900000);
        }

        return 's'.++$this->lastCode;
    }
}
