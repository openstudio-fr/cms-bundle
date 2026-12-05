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

namespace OpenStudio\CmsBundle\Tests\Contract\Content;

use OpenStudio\CmsBundle\Content\Site\Storage\ComponentCodeTakenException;
use OpenStudio\CmsBundle\Content\Site\Storage\ComponentRows;
use OpenStudio\CmsBundle\Content\Site\Storage\ComponentValues;
use OpenStudio\CmsBundle\Content\Site\Storage\StoredComponent;

/**
 * The contract of the storage of the components of the site, written once and
 * run with each adapter: every value read back as written (the JSON as the
 * strings given), a unique code, the order by code, the mark of the call that
 * the database sets null when the row of the ledger goes, the dates from the
 * clock of the core.
 *
 * Left out: four-byte characters (the Thelia connection and the Symfony one do
 * not store them alike) and the case of a code (the engine compares the
 * codes without regard to it, a double in memory does not claim to).
 *
 * After a refusal a case only reads: on Thelia the failed write marks the
 * transaction of the test.
 *
 * The test case uses ClockSensitiveTrait of symfony/clock.
 */
trait ComponentRowsContract
{
    abstract protected function componentRows(): ComponentRows;

    /** A row of the ledger the key of `generation_id` accepts, and its id. */
    abstract protected function aGeneration(): int;

    /** Takes the row of the ledger away, as the purge of the ledger does. */
    abstract protected function dropGeneration(int $id): void;

    /**
     * `created_at` and `updated_at` of the row, as the table holds them.
     *
     * @return array{string, string}
     */
    abstract protected function storedComponentDates(int $id): array;

    /** The last code aCode() gave. */
    private int $lastCode = 0;

    public function testAComponentReadsBackWithEveryValueItWasGiven(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $code = $this->aCode();
        $generation = $this->aGeneration();
        $values = new ComponentValues($code, 'Tarifs', 'Une grille de tarifs', '[{"name":"title"}]', '{"title":"Été"}', '<div>{{ title }}</div>', '.x { color: red; }', '{"model":"m"}', 'ready', $generation);
        $id = $this->componentRows()->add($values, 4);
        $now = new \DateTimeImmutable('2026-06-01 10:00:00');
        $expected = new StoredComponent($id, $code, 'Tarifs', 'Une grille de tarifs', '[{"name":"title"}]', '{"title":"Été"}', '<div>{{ title }}</div>', '.x { color: red; }', '{"model":"m"}', 'ready', $generation, 4, 4, $now, $now);

        self::assertEquals($expected, $this->componentRows()->find($code));
        self::assertEquals($expected, $this->componentRows()->findById($id));
    }

    public function testAbsentValuesReadAsNullAndAStatusAsGiven(): void
    {
        $code = $this->aCode();
        $this->componentRows()->add(new ComponentValues($code, 'L', 'D', null, null, null, null, null, 'draft', null), null);
        $row = $this->componentRows()->find($code);

        self::assertInstanceOf(StoredComponent::class, $row);
        self::assertSame([null, null, null, null, null, 'draft', null, null, null], [$row->props, $row->sample, $row->template, $row->css, $row->provenance, $row->status, $row->generationId, $row->createdBy, $row->updatedBy]);
    }

    public function testAnEmptyTextIsNotANull(): void
    {
        $code = $this->aCode();
        $this->componentRows()->add(new ComponentValues($code, 'L', '', '', '', '', '', '', 'ready', null), 1);
        $row = $this->componentRows()->find($code);

        self::assertInstanceOf(StoredComponent::class, $row);
        self::assertSame(['', '', '', '', '', ''], [$row->description, $row->props, $row->sample, $row->template, $row->css, $row->provenance]);
    }

    public function testALongTemplateAndAccentsComeBackAsTheyWentIn(): void
    {
        $code = $this->aCode();
        $template = str_repeat('<p>{{ été }}</p>', 8000);
        $this->componentRows()->add($this->values($code, template: $template, css: $template), 1);

        $row = $this->componentRows()->find($code);
        self::assertSame([$template, $template], [$row?->template, $row?->css]);
    }

    public function testAnUnknownComponentIsNotFoundAndChangesNothing(): void
    {
        $code = $this->aCode();
        $unknown = $this->aCode();
        $id = $this->componentRows()->add($this->values($code), 1);

        $this->componentRows()->rewrite($unknown, $this->values($unknown, label: 'Ghost', status: 'draft'), 2);
        $this->componentRows()->setStatus($unknown, 'draft', 2);
        $this->componentRows()->remove($unknown);

        self::assertNull($this->componentRows()->find($unknown));
        self::assertNull($this->componentRows()->findById($id + 1000));
        $known = $this->componentRows()->find($code);
        self::assertInstanceOf(StoredComponent::class, $known);
        self::assertSame(['Label', 'ready', 1], [$known->label, $known->status, $known->updatedBy]);
    }

    public function testEveryComponentComesByCodeAndByStatus(): void
    {
        $prefix = 'order'.bin2hex(random_bytes(3));
        $this->componentRows()->add($this->values($prefix.'-c', status: 'ready'), 1);
        $this->componentRows()->add($this->values($prefix.'-a', status: 'draft'), 1);
        $this->componentRows()->add($this->values($prefix.'-b', status: 'ready'), 1);
        $mine = static fn (array $rows): array => array_values(array_filter(
            array_map(static fn (StoredComponent $row): string => $row->code, $rows),
            static fn (string $code): bool => str_starts_with($code, $prefix),
        ));

        self::assertSame([$prefix.'-a', $prefix.'-b', $prefix.'-c'], $mine($this->componentRows()->all()));
        self::assertSame([$prefix.'-b', $prefix.'-c'], $mine($this->componentRows()->withStatus('ready')));
        self::assertSame([$prefix.'-a'], $mine($this->componentRows()->withStatus('draft')));
        self::assertSame([], $this->componentRows()->withStatus('no-such-status'));
    }

    public function testACodeAnotherComponentHoldsIsRefusedAndNothingChanges(): void
    {
        $code = $this->aCode();
        $this->componentRows()->add($this->values($code, label: 'First'), 1);

        try {
            $this->componentRows()->add($this->values($code, label: 'Second'), 2);
            self::fail('A second component took the code.');
        } catch (ComponentCodeTakenException) {
        }

        $row = $this->componentRows()->find($code);
        self::assertInstanceOf(StoredComponent::class, $row);
        self::assertSame(['First', 1], [$row->label, $row->createdBy]);
    }

    public function testRewritingChangesEveryValueButTheCodeAndKeepsTheCreatorAndTheCreationDate(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $code = $this->aCode();
        $first = $this->aGeneration();
        $second = $this->aGeneration();
        $id = $this->componentRows()->add(new ComponentValues($code, 'Before', 'Old', '[]', '{}', 'old', 'old', '{"a":1}', 'draft', $first), 3);

        self::mockTime('2026-06-02 11:30:00');
        $this->componentRows()->rewrite($code, new ComponentValues($code, 'After', 'New', '[1]', '{"a":2}', 'new', 'new', null, 'ready', $second), 9);

        self::assertEquals(
            new StoredComponent($id, $code, 'After', 'New', '[1]', '{"a":2}', 'new', 'new', null, 'ready', $second, 3, 9, new \DateTimeImmutable('2026-06-01 10:00:00'), new \DateTimeImmutable('2026-06-02 11:30:00')),
            $this->componentRows()->find($code),
        );

        $this->componentRows()->rewrite($code, $this->values($code, generationId: null), 9);

        self::assertNull($this->componentRows()->find($code)?->generationId, 'A version no call gave takes the mark away.');
    }

    public function testSettingTheStatusChangesNothingElse(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $code = $this->aCode();
        $generation = $this->aGeneration();
        $this->componentRows()->add($this->values($code, status: 'draft', generationId: $generation), 3);

        self::mockTime('2026-06-02 11:30:00');
        $this->componentRows()->setStatus($code, 'ready', 8);

        $row = $this->componentRows()->find($code);
        self::assertInstanceOf(StoredComponent::class, $row);
        self::assertSame(['ready', $generation, 3, 8, '2026-06-01 10:00:00', '2026-06-02 11:30:00'], [$row->status, $row->generationId, $row->createdBy, $row->updatedBy, $row->createdAt?->format('Y-m-d H:i:s'), $row->updatedAt?->format('Y-m-d H:i:s')]);
        self::assertSame('Label', $row->label);

        $this->componentRows()->setStatus($code, 'draft', 8);

        self::assertSame('draft', $this->componentRows()->find($code)?->status, 'The status is the one given, whichever it is.');
    }

    public function testRemovingTakesOnlyThatComponentAwayAndFreesItsCode(): void
    {
        $gone = $this->aCode();
        $kept = $this->aCode();
        $this->componentRows()->add($this->values($gone), 1);
        $this->componentRows()->add($this->values($kept), 1);

        $this->componentRows()->remove($gone);

        self::assertNull($this->componentRows()->find($gone));
        self::assertNotNull($this->componentRows()->find($kept));

        $this->componentRows()->add($this->values($gone, label: 'Again'), 1);

        self::assertSame('Again', $this->componentRows()->find($gone)?->label);
    }

    public function testTheMarkOfACallGoesWhenTheRowOfTheLedgerGoesAndOnlyThen(): void
    {
        $gone = $this->aGeneration();
        $kept = $this->aGeneration();
        $marked = $this->aCode();
        $other = $this->aCode();
        $this->componentRows()->add($this->values($marked, generationId: $gone), 1);
        $this->componentRows()->add($this->values($other, generationId: $kept), 1);

        $this->dropGeneration($gone);

        self::assertNull($this->componentRows()->find($marked)?->generationId);
        self::assertSame($kept, $this->componentRows()->find($other)?->generationId);
        self::assertSame('Label', $this->componentRows()->find($marked)?->label, 'The component stays.');
    }

    public function testAMarkOfACallTheLedgerDoesNotHoldIsRefusedButNotAsATakenCode(): void
    {
        $code = $this->aCode();
        $missing = $this->aGeneration() + 100000;

        try {
            $this->componentRows()->add($this->values($code, generationId: $missing), 1);
            self::fail('A mark of a call the ledger does not hold was stored.');
        } catch (ComponentCodeTakenException) {
            self::fail('A key that refuses was read as a code already taken.');
        } catch (\Throwable) {
        }

        self::assertNull($this->componentRows()->find($code));
    }

    public function testAddingStampsBothDatesAndTheChangesOnlyTheUpdate(): void
    {
        self::mockTime('2026-04-01 09:00:00');
        $code = $this->aCode();
        $id = $this->componentRows()->add($this->values($code), 1);

        self::assertSame(['2026-04-01 09:00:00', '2026-04-01 09:00:00'], $this->storedComponentDates($id));

        self::mockTime('2026-04-02 10:30:00');
        $this->componentRows()->rewrite($code, $this->values($code, label: 'Again'), 1);

        self::assertSame(['2026-04-01 09:00:00', '2026-04-02 10:30:00'], $this->storedComponentDates($id));

        self::mockTime('2026-04-03 08:00:00');
        $this->componentRows()->setStatus($code, 'ready', 1);

        self::assertSame(['2026-04-01 09:00:00', '2026-04-03 08:00:00'], $this->storedComponentDates($id));
    }

    private function values(string $code, string $label = 'Label', string $status = 'ready', ?int $generationId = null, ?string $template = '<p></p>', ?string $css = null): ComponentValues
    {
        return new ComponentValues($code, $label, 'Description', '[]', '{}', $template, $css, null, $status, $generationId);
    }

    private function aCode(): string
    {
        if (0 === $this->lastCode) {
            $this->lastCode = random_int(100000, 900000);
        }

        return 'c'.++$this->lastCode;
    }
}
