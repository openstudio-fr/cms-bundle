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

namespace OpenStudio\CmsBundle\Tests\Contract\Generation;

use OpenStudio\CmsBundle\Content\PickedRecord;
use OpenStudio\CmsBundle\Generation\Component\CatalogueSamples;
use OpenStudio\CmsBundle\Generation\Component\SampleRecord;

/**
 * The products, categories and folders the sample of a component may name: those the site shows, the most recent
 * first, each named in the first locale that has a title; never a hidden one, never an id the host does not know, never
 * a form or a menu. A host that sells nothing holds none and gives none.
 */
trait CatalogueSamplesContract
{
    private const int UNKNOWN_ID = 2147480000;

    abstract protected function samples(): CatalogueSamples;

    /** Whether the host has a shop whose records a sample may name. */
    abstract protected function hostHasAShop(): bool;

    /**
     * Three records of the kind, written for the case in the shop of the host: an older one titled `$olderTitle` in
     * the first locale, a newer one titled `$newerTitle` in the second locale only, both shown on the site, then a
     * hidden one.
     *
     * @return array{older: int, newer: int, hidden: int}
     */
    abstract protected function givenRecords(PickedRecord $kind, string $olderTitle, string $newerTitle): array;

    /**
     * Two active languages of the host.
     *
     * @return array{string, string}
     */
    abstract protected function twoLocales(): array;

    public function testAFormAndAMenuAreNeverRecordsOfTheShop(): void
    {
        foreach ([PickedRecord::Form, PickedRecord::Menu] as $kind) {
            self::assertSame([], $this->samples()->offered($kind, 10, $this->twoLocales()), $kind->value);
            self::assertSame([], $this->samples()->shown($kind, [1, 2, 3]), $kind->value);
        }
    }

    public function testTheRecordsShownAreOfferedTheMostRecentFirstEachNamedInTheFirstLocaleWithATitle(): void
    {
        foreach ([PickedRecord::Product, PickedRecord::Category, PickedRecord::Folder] as $kind) {
            if (!$this->hostHasAShop()) {
                self::assertSame([], $this->samples()->offered($kind, 10, $this->twoLocales()), 'A host without a shop offers no '.$kind->value.'.');

                continue;
            }

            $records = $this->givenRecords($kind, 'Ancien '.$kind->value, 'Recent '.$kind->value);
            $offered = $this->samples()->offered($kind, 2, $this->twoLocales());

            self::assertSame([$records['newer'], $records['older']], array_map(static fn (SampleRecord $record): int => $record->id, $offered), $kind->value.': the most recent first, the hidden one left out.');
            self::assertSame([$kind, $kind], array_map(static fn (SampleRecord $record): PickedRecord => $record->record, $offered));
            self::assertStringStartsWith('Recent '.$kind->value, $offered[0]->name, $kind->value.': the title of the second locale, the first having none.');
            self::assertStringStartsWith('Ancien '.$kind->value, $offered[1]->name, $kind->value.': the title of the first locale.');
            self::assertCount(1, $this->samples()->offered($kind, 1, $this->twoLocales()), $kind->value.': at most the limit.');
            self::assertNotContains($records['hidden'], array_map(static fn (SampleRecord $record): int => $record->id, $this->samples()->offered($kind, 1000, $this->twoLocales())), $kind->value.': a hidden record is never offered.');
        }
    }

    public function testOnlyTheIdsOfRecordsTheSiteShowsAreKept(): void
    {
        foreach ([PickedRecord::Product, PickedRecord::Category, PickedRecord::Folder] as $kind) {
            self::assertSame([], $this->samples()->shown($kind, []), $kind->value.': no id, none kept.');

            if (!$this->hostHasAShop()) {
                self::assertSame([], $this->samples()->shown($kind, [1, 2, 3, self::UNKNOWN_ID]), 'A host without a shop shows no '.$kind->value.'.');

                continue;
            }

            $records = $this->givenRecords($kind, 'Ancien '.$kind->value, 'Recent '.$kind->value);
            $shown = $this->samples()->shown($kind, [$records['hidden'], $records['older'], self::UNKNOWN_ID, $records['newer']]);
            sort($shown);

            self::assertSame([min($records['older'], $records['newer']), max($records['older'], $records['newer'])], $shown, $kind->value);
        }
    }
}
