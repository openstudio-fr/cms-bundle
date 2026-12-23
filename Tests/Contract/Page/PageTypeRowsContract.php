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

use OpenStudio\CmsBundle\Page\Storage\PageTypeDescription;
use OpenStudio\CmsBundle\Page\Storage\PageTypeRows;
use OpenStudio\CmsBundle\Page\Storage\StoredPageType;

/**
 * The contract of the storage of the page types, written once and run with each adapter: a code compared as the
 * column compares it (case and accents ignored, `%` and `*` plain characters) and held once, texts per language with
 * no fallback, the texts that go with their type, dates from the clock of the core, to the second, in the time zone
 * of PHP.
 *
 * A code taken is told by a null (`add()`), never by an error: on Thelia the test runs inside a transaction that a
 * refused write has marked, so after one a case only reads.
 *
 * The test case uses ClockSensitiveTrait of symfony/clock.
 */
trait PageTypeRowsContract
{
    abstract protected function pageTypeRows(): PageTypeRows;

    /**
     * `created_at` and `updated_at` of the type, as the table holds them.
     *
     * @return array{string, string}
     */
    abstract protected function storedTypeDates(int $id): array;

    /** The rows of text of the type, whatever their language. */
    abstract protected function storedTypeTextRows(int $id): int;

    /** The last number aCode() gave. */
    private int $lastCode = 0;

    public function testATypeReadsBackAsItWasDescribed(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $code = $this->aCode();
        $id = $this->pageTypeRows()->describe($code, 'fr_FR', 'Recette', 'Une recette de saison', new PageTypeDescription('Brief', 'chaleureux', 'cuisiniers', "- court\n- clair", '[{"code":"serves"}]'));
        $now = new \DateTimeImmutable('2026-06-01 10:00:00');

        self::assertEquals(
            new StoredPageType($id, $code, 'Brief', 'chaleureux', 'cuisiniers', "- court\n- clair", '[{"code":"serves"}]', ['fr_FR' => 'Recette'], ['fr_FR' => 'Une recette de saison'], $now, $now),
            $this->pageTypeRows()->type($code),
        );
    }

    public function testAnUnknownTypeIsNotFound(): void
    {
        self::assertNull($this->pageTypeRows()->type($this->aCode()));
        self::assertFalse($this->pageTypeRows()->has($this->aCode()));
        self::assertNull($this->pageTypeRows()->fieldsOf($this->aCode()));
    }

    public function testACodeIsFoundAsTheColumnComparesItIgnoringCaseAndAccents(): void
    {
        $code = 'crème-'.$this->aCode();
        $id = $this->pageTypeRows()->add($code);

        self::assertTrue($this->pageTypeRows()->has($code));
        self::assertTrue($this->pageTypeRows()->has(mb_strtoupper($code)));
        self::assertTrue($this->pageTypeRows()->has(str_replace('è', 'e', $code)));
        self::assertSame($id, $this->pageTypeRows()->type(mb_strtoupper($code))?->id);
        self::assertSame($code, $this->pageTypeRows()->type(str_replace('è', 'e', $code))?->code, 'The code is read as it was stored.');
    }

    public function testAPercentOrAStarOfACodeIsACharacterNeverAPattern(): void
    {
        $code = $this->aCode();
        $this->pageTypeRows()->writeFields($code.'-abc', '[{"code":"a"}]');

        self::assertFalse($this->pageTypeRows()->has($code.'-a%'));
        self::assertFalse($this->pageTypeRows()->has($code.'-a*'));
        self::assertFalse($this->pageTypeRows()->has($code.'-_bc'));
        self::assertNull($this->pageTypeRows()->type($code.'-a%'));
        self::assertNull($this->pageTypeRows()->fieldsOf($code.'-a%'));
        self::assertNull($this->pageTypeRows()->fieldsOf($code.'-a*'));
    }

    public function testTheCodesComeInTheOrderTheColumnSortsThem(): void
    {
        $prefix = $this->aCode();
        $this->pageTypeRows()->add($prefix.'-cherry');
        $this->pageTypeRows()->add($prefix.'-Banana');
        $this->pageTypeRows()->add($prefix.'-apple');

        $own = static fn (array $codes): array => array_values(array_filter($codes, static fn (string $code): bool => str_starts_with($code, $prefix)));

        self::assertSame([$prefix.'-apple', $prefix.'-Banana', $prefix.'-cherry'], $own($this->pageTypeRows()->codes()));
        self::assertSame([$prefix.'-apple', $prefix.'-Banana', $prefix.'-cherry'], $own(array_map(static fn (StoredPageType $type): string => $type->code, $this->pageTypeRows()->types())));
    }

    public function testAddingStoresATypeWithNothingDescribed(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $code = $this->aCode();
        $id = $this->pageTypeRows()->add($code);
        $now = new \DateTimeImmutable('2026-06-01 10:00:00');

        self::assertNotNull($id);
        self::assertSame($id, $this->pageTypeRows()->type($code)?->id);
        self::assertEquals(new StoredPageType($id, $code, null, null, null, null, null, [], [], $now, $now), $this->pageTypeRows()->type($code));
        self::assertTrue($this->pageTypeRows()->has($code));
    }

    public function testAddingACodeTheColumnTakesForAHeldOneStoresNothing(): void
    {
        $code = 'été-'.$this->aCode();
        $id = $this->pageTypeRows()->add($code);
        $before = $this->pageTypeRows()->codes();

        self::assertNotNull($id);
        self::assertNull($this->pageTypeRows()->add($code), 'The same code.');
        self::assertNull($this->pageTypeRows()->add(mb_strtoupper($code)), 'Another case.');
        self::assertNull($this->pageTypeRows()->add(str_replace('é', 'e', $code)), 'Another spelling of the accents.');

        self::assertSame($before, $this->pageTypeRows()->codes());
        self::assertSame($id, $this->pageTypeRows()->type($code)?->id);
    }

    public function testATextIsReadInItsLanguageWithNoFallback(): void
    {
        $code = $this->aCode();
        $this->pageTypeRows()->describe($code, 'fr_FR', 'Titre', 'Description', new PageTypeDescription(null, null, null, null));
        $type = $this->pageTypeRows()->type($code);

        self::assertNotNull($type);
        self::assertSame('Titre', $type->titleIn('fr_FR'));
        self::assertSame('Description', $type->descriptionIn('fr_FR'));
        self::assertNull($type->titleIn('en_US'));
        self::assertNull($type->descriptionIn('en_US'));
    }

    public function testATextWrittenNullReadsNullAndAnEmptyOneReadsEmpty(): void
    {
        $code = $this->aCode();
        $this->pageTypeRows()->describe($code, 'fr_FR', null, '', new PageTypeDescription(null, null, null, ''));
        $type = $this->pageTypeRows()->type($code);

        self::assertNotNull($type);
        self::assertNull($type->titleIn('fr_FR'));
        self::assertSame('', $type->descriptionIn('fr_FR'));
        self::assertNull($type->brief);
        self::assertSame('', $type->instructions);
    }

    public function testDescribingReplacesWhatWasWrittenInTheLanguageAndKeepsTheOtherLanguages(): void
    {
        $code = $this->aCode();
        $this->pageTypeRows()->describe($code, 'fr_FR', 'Ancien', 'Ancienne description', new PageTypeDescription('Brief', 'ton', 'public', 'règles'));
        $this->pageTypeRows()->describe($code, 'en_US', 'Old', 'Old description', new PageTypeDescription('Brief', 'ton', 'public', 'règles'));
        $this->pageTypeRows()->describe($code, 'fr_FR', 'Nouveau', null, new PageTypeDescription(null, 'autre ton', null, null));
        $type = $this->pageTypeRows()->type($code);

        self::assertNotNull($type);
        self::assertSame('Nouveau', $type->titleIn('fr_FR'));
        self::assertNull($type->descriptionIn('fr_FR'), 'The description of the language is replaced, not kept.');
        self::assertSame('Old', $type->titleIn('en_US'));
        self::assertSame('Old description', $type->descriptionIn('en_US'));
        self::assertNull($type->brief);
        self::assertSame('autre ton', $type->briefTone);
        self::assertNull($type->briefAudience);
        self::assertNull($type->instructions);
    }

    public function testDescribingKeepsTheFieldsUnlessSomeAreGiven(): void
    {
        $code = $this->aCode();
        $this->pageTypeRows()->describe($code, 'fr_FR', 'A', null, new PageTypeDescription(null, null, null, null, '[{"code":"one"}]'));
        $this->pageTypeRows()->describe($code, 'fr_FR', 'B', null, new PageTypeDescription(null, null, null, null));

        self::assertSame('[{"code":"one"}]', $this->pageTypeRows()->type($code)?->fields);
        self::assertSame('[{"code":"one"}]', $this->pageTypeRows()->fieldsOf($code));

        $this->pageTypeRows()->describe($code, 'fr_FR', 'C', null, new PageTypeDescription(null, null, null, null, '[]'));

        self::assertSame('[]', $this->pageTypeRows()->fieldsOf($code));
    }

    public function testDescribingATypeTheColumnTakesForAHeldOneWritesThatRowAndKeepsItsCode(): void
    {
        $code = $this->aCode();
        $id = $this->pageTypeRows()->add($code);
        $before = $this->pageTypeRows()->codes();

        $described = $this->pageTypeRows()->describe(mb_strtoupper($code), 'fr_FR', 'Titre', null, new PageTypeDescription('Brief', null, null, null));

        self::assertSame($id, $described);
        self::assertSame($before, $this->pageTypeRows()->codes());
        self::assertSame($code, $this->pageTypeRows()->type($code)?->code);
        self::assertSame('Brief', $this->pageTypeRows()->type($code)->brief);
    }

    public function testDescribingCreatesTheTypeAndGivesItsId(): void
    {
        $code = $this->aCode();
        $id = $this->pageTypeRows()->describe($code, 'fr_FR', 'Titre', null, new PageTypeDescription(null, null, null, null));

        self::assertSame($id, $this->pageTypeRows()->type($code)?->id);
        self::assertSame($id, $this->pageTypeRows()->describe($code, 'en_US', 'Title', null, new PageTypeDescription(null, null, null, null)), 'The same type, whatever the language.');
    }

    public function testDescribingStampsTheUpdateDateAndKeepsTheCreationDate(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $code = $this->aCode();
        $id = $this->pageTypeRows()->describe($code, 'fr_FR', 'Titre', null, new PageTypeDescription(null, null, null, null));

        self::mockTime('2026-06-02 11:30:00');
        $this->pageTypeRows()->describe($code, 'fr_FR', 'Autre titre', null, new PageTypeDescription(null, null, null, null));

        self::assertSame(['2026-06-01 10:00:00', '2026-06-02 11:30:00'], $this->storedTypeDates($id));
        self::assertEquals(new \DateTimeImmutable('2026-06-01 10:00:00'), $this->pageTypeRows()->type($code)?->createdAt);
        self::assertEquals(new \DateTimeImmutable('2026-06-02 11:30:00'), $this->pageTypeRows()->type($code)?->updatedAt);
    }

    public function testWritingTheFieldsCreatesTheTypeAndKeepsItsTexts(): void
    {
        $code = $this->aCode();
        $created = $this->pageTypeRows()->writeFields($code, '[{"code":"a"}]');

        self::assertSame($created, $this->pageTypeRows()->type($code)?->id);
        self::assertSame('[{"code":"a"}]', $this->pageTypeRows()->fieldsOf($code));

        $this->pageTypeRows()->describe($code, 'fr_FR', 'Titre', 'Description', new PageTypeDescription('Brief', null, null, null));
        self::assertSame($created, $this->pageTypeRows()->writeFields($code, '[{"code":"b"}]'));

        $type = $this->pageTypeRows()->type($code);
        self::assertNotNull($type);
        self::assertSame('[{"code":"b"}]', $type->fields);
        self::assertSame('Titre', $type->titleIn('fr_FR'));
        self::assertSame('Brief', $type->brief);
    }

    public function testWritingNoFieldsAtAllEmptiesThemAndKeepsTheType(): void
    {
        $code = $this->aCode();
        $id = $this->pageTypeRows()->writeFields($code, '[{"code":"a"}]');

        self::assertSame($id, $this->pageTypeRows()->writeFields($code, null));

        self::assertNull($this->pageTypeRows()->fieldsOf($code));
        self::assertSame($id, $this->pageTypeRows()->type($code)?->id);
    }

    public function testWritingTheFieldsStampsTheUpdateDateAndKeepsTheCreationDate(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $code = $this->aCode();
        $id = $this->pageTypeRows()->writeFields($code, '[]');

        self::mockTime('2026-06-01 10:05:00');
        $this->pageTypeRows()->writeFields($code, '[{"code":"a"}]');

        self::assertSame(['2026-06-01 10:00:00', '2026-06-01 10:05:00'], $this->storedTypeDates($id));
    }

    public function testWhatATypeAppliesToIsNothingUntilWrittenAndLeavesTheRestAsItWas(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $code = $this->aCode();
        $id = $this->pageTypeRows()->describe($code, 'fr_FR', 'Titre', 'Description', new PageTypeDescription('Brief', 'ton', 'public', 'règles', '[{"code":"a"}]'));

        self::assertNull($this->pageTypeRows()->type($code)?->appliesTo);

        self::mockTime('2026-06-02 11:30:00');
        self::assertSame($id, $this->pageTypeRows()->writeAppliesTo($code, '["page","product"]'));

        self::assertEquals(
            new StoredPageType($id, $code, 'Brief', 'ton', 'public', 'règles', '[{"code":"a"}]', ['fr_FR' => 'Titre'], ['fr_FR' => 'Description'], new \DateTimeImmutable('2026-06-01 10:00:00'), new \DateTimeImmutable('2026-06-02 11:30:00'), '["page","product"]'),
            $this->pageTypeRows()->type($code),
        );
        self::assertSame(['["page","product"]'], array_values(array_map(
            static fn (StoredPageType $type): ?string => $type->appliesTo,
            array_filter($this->pageTypeRows()->types(), static fn (StoredPageType $type): bool => $code === $type->code),
        )));
    }

    public function testDescribingATypeAndWritingItsFieldsKeepWhatItAppliesTo(): void
    {
        $code = $this->aCode();
        $created = $this->pageTypeRows()->writeAppliesTo($code, '["product"]');

        self::assertSame($created, $this->pageTypeRows()->describe($code, 'fr_FR', 'Titre', null, new PageTypeDescription(null, null, null, null, '[]')));
        $this->pageTypeRows()->writeFields($code, '[{"code":"a"}]');

        self::assertSame('["product"]', $this->pageTypeRows()->type($code)?->appliesTo);

        $this->pageTypeRows()->writeAppliesTo($code, null);

        self::assertNull($this->pageTypeRows()->type($code)->appliesTo);
    }

    public function testTheFieldsAreReadAloneAndNullForATypeWithNone(): void
    {
        $code = $this->aCode();
        $this->pageTypeRows()->add($code);

        self::assertNull($this->pageTypeRows()->fieldsOf($code));
        self::assertNull($this->pageTypeRows()->type($code)?->fields);
    }

    public function testDeletingATypeTakesItsTextsAndLeavesTheOtherTypes(): void
    {
        $code = $this->aCode();
        $other = $this->aCode();
        $id = $this->pageTypeRows()->describe($code, 'fr_FR', 'Titre', null, new PageTypeDescription(null, null, null, null));
        $this->pageTypeRows()->describe($code, 'en_US', 'Title', null, new PageTypeDescription(null, null, null, null));
        $otherId = $this->pageTypeRows()->describe($other, 'fr_FR', 'Autre', null, new PageTypeDescription(null, null, null, null));

        $this->pageTypeRows()->delete(mb_strtoupper($code));

        self::assertFalse($this->pageTypeRows()->has($code));
        self::assertNull($this->pageTypeRows()->type($code));
        self::assertSame(0, $this->storedTypeTextRows($id));
        self::assertSame(1, $this->storedTypeTextRows($otherId));
        self::assertSame('Autre', $this->pageTypeRows()->type($other)?->titleIn('fr_FR'));
    }

    public function testDeletingATypeTheSiteDoesNotHoldIsNoError(): void
    {
        $code = $this->aCode();
        $this->pageTypeRows()->add($code);

        $this->pageTypeRows()->delete($this->aCode());

        self::assertTrue($this->pageTypeRows()->has($code));
    }

    public function testADeletedCodeCanBeAddedAgain(): void
    {
        $code = $this->aCode();
        $this->pageTypeRows()->add($code);
        $this->pageTypeRows()->delete($code);

        self::assertNotNull($this->pageTypeRows()->add($code));
    }

    public function testEveryTypeCarriesItsTexts(): void
    {
        $prefix = $this->aCode();
        $this->pageTypeRows()->describe($prefix.'-b', 'fr_FR', 'B', 'Bé', new PageTypeDescription(null, null, null, null));
        $this->pageTypeRows()->describe($prefix.'-a', 'en_US', 'A', null, new PageTypeDescription(null, null, null, null));

        $own = array_values(array_filter($this->pageTypeRows()->types(), static fn (StoredPageType $type): bool => str_starts_with($type->code, $prefix)));

        self::assertSame([$prefix.'-a', $prefix.'-b'], array_map(static fn (StoredPageType $type): string => $type->code, $own));
        self::assertSame(['en_US' => 'A'], $own[0]->titles);
        self::assertSame(['en_US' => null], $own[0]->descriptions);
        self::assertSame(['fr_FR' => 'B'], $own[1]->titles);
        self::assertSame(['fr_FR' => 'Bé'], $own[1]->descriptions);
    }

    public function testFourByteCharactersReadBackAsTheyWereWritten(): void
    {
        $code = $this->aCode();
        $this->pageTypeRows()->describe($code, 'fr_FR', 'Titre 📷', 'Description 𝄞', new PageTypeDescription('Brief 😀', 'ton 🗺️', 'public 😀', 'règle 📷', '[{"label":"📷"}]'));
        $type = $this->pageTypeRows()->type($code);

        self::assertNotNull($type);
        self::assertSame('Titre 📷', $type->titleIn('fr_FR'));
        self::assertSame('Description 𝄞', $type->descriptionIn('fr_FR'));
        self::assertSame('Brief 😀', $type->brief);
        self::assertSame('ton 🗺️', $type->briefTone);
        self::assertSame('public 😀', $type->briefAudience);
        self::assertSame('règle 📷', $type->instructions);
        self::assertSame('[{"label":"📷"}]', $type->fields);
        self::assertSame('[{"label":"📷"}]', $this->pageTypeRows()->fieldsOf($code));
    }

    public function testAddingStampsBothDatesFromTheClockToTheSecondInTheZoneOfPhp(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-03-14 14:09:26.535', new \DateTimeZone('UTC')));

        $id = $this->pageTypeRows()->add($this->aCode());
        $described = $this->pageTypeRows()->describe($this->aCode(), 'fr_FR', null, null, new PageTypeDescription(null, null, null, null));
        $fields = $this->pageTypeRows()->writeFields($this->aCode(), '[]');
        $expected = (new \DateTimeImmutable('2026-03-14 14:09:26', new \DateTimeZone('UTC')))
            ->setTimezone(new \DateTimeZone(date_default_timezone_get()))
            ->format('Y-m-d H:i:s');

        self::assertNotNull($id);
        self::assertSame([$expected, $expected], $this->storedTypeDates($id));
        self::assertSame([$expected, $expected], $this->storedTypeDates($described));
        self::assertSame([$expected, $expected], $this->storedTypeDates($fields));
    }

    private function aCode(): string
    {
        return 'contract-'.++$this->lastCode.'-'.bin2hex(random_bytes(3));
    }
}
