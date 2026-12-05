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

namespace OpenStudio\CmsBundle\Tests\Contract\Form;

use OpenStudio\CmsBundle\Form\Storage\FieldNameTakenException;
use OpenStudio\CmsBundle\Form\Storage\FieldTexts;
use OpenStudio\CmsBundle\Form\Storage\FieldValues;
use OpenStudio\CmsBundle\Form\Storage\FormCodeTakenException;
use OpenStudio\CmsBundle\Form\Storage\FormRows;
use OpenStudio\CmsBundle\Form\Storage\FormTexts;
use OpenStudio\CmsBundle\Form\Storage\FormValues;
use OpenStudio\CmsBundle\Form\Storage\StoredForm;
use OpenStudio\CmsBundle\Form\Storage\StoredFormField;

/**
 * The contract of the storage of the forms and their fields, written once and run with each
 * adapter: one code per form, the bin keeping it, texts per language with no fallback, fields
 * by position, the fields and the texts that go with their form, values stored as given, dates
 * from the clock of the core, to the second, in the time zone of PHP.
 *
 * After a refusal (FormCodeTakenException, FieldNameTakenException) a case only reads: on Thelia
 * the test runs inside a transaction that the failed write has marked.
 *
 * The test case uses ClockSensitiveTrait of symfony/clock.
 */
trait FormRowsContract
{
    abstract protected function formRows(): FormRows;

    /**
     * `created_at` and `updated_at` of the form, as the table holds them.
     *
     * @return array{string, string}
     */
    abstract protected function storedFormDates(int $formId): array;

    /**
     * `created_at` and `updated_at` of the field, as the table holds them.
     *
     * @return array{string, string}
     */
    abstract protected function storedFieldDates(int $fieldId): array;

    /** The rows of text of the form, whatever their language. */
    abstract protected function storedFormTextRows(int $formId): int;

    /** The rows of text of the field, whatever their language. */
    abstract protected function storedFieldTextRows(int $fieldId): int;

    /** The rows of field of the form. */
    abstract protected function storedFieldRows(int $formId): int;

    /**
     * How many rows the table of forms and the table of fields hold, whatever the form.
     *
     * @return array{int, int}
     */
    abstract protected function storedTotals(): array;

    /** Deletes the row of the form by the storage itself, as a core delete would: nothing of the port. */
    abstract protected function eraseFormRow(int $formId): void;

    /** The last number aCode() gave. */
    private int $lastCode = 0;

    public function testAFormReadsBackAsItWasAdded(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $code = $this->aCode();
        $values = new FormValues($code, false, 'a@example.com, b@example.com', false, 90, true, 42, false);
        $id = $this->formRows()->addForm($values, [
            'fr_FR' => new FormTexts('Contact', 'Écrivez-nous', 'Envoyer', 'Merci', 'Mentions', 'Reçu', 'Bien reçu'),
            'en_US' => new FormTexts('Contact us'),
            'de_DE' => new FormTexts(),
        ]);
        $now = new \DateTimeImmutable('2026-06-01 10:00:00');

        $texts = [
            'de_DE' => new FormTexts(),
            'en_US' => new FormTexts('Contact us'),
            'fr_FR' => new FormTexts('Contact', 'Écrivez-nous', 'Envoyer', 'Merci', 'Mentions', 'Reçu', 'Bien reçu'),
        ];
        $form = $this->formRows()->form($id);

        self::assertEquals(new StoredForm($id, $code, false, 'a@example.com, b@example.com', false, 90, true, 42, false, null, $texts, $now, $now), $form);
        self::assertNotNull($form);
        self::assertSame('Contact us', $form->textIn('en_US')->title);
        self::assertNull($form->textIn('en_US')->description, 'A column written as null reads as null, not as empty.');
        self::assertSame('Écrivez-nous', $form->textIn('fr_FR')->description);
        self::assertFalse($form->isBinned());
        self::assertSame(['title' => null, 'description' => null, 'submitLabel' => null, 'successMessage' => null, 'legalNotice' => null, 'receiptSubject' => null, 'receiptBody' => null], (array) $form->textIn('de_DE'), 'A row of text with nothing written reads as nulls.');
        self::assertSame(['title' => 'Contact us', 'description' => null, 'submitLabel' => null, 'successMessage' => null, 'legalNotice' => null, 'receiptSubject' => null, 'receiptBody' => null], (array) $form->textIn('en_US'));
    }

    public function testAFormAddedWithTheDefaultsReadsTheValuesOfTheTable(): void
    {
        $id = $this->formRows()->addForm(new FormValues($this->aCode()));
        $form = $this->formRows()->form($id);

        self::assertNotNull($form);
        self::assertTrue($form->active);
        self::assertNull($form->recipients);
        self::assertTrue($form->storeSubmissions);
        self::assertSame(365, $form->retentionDays);
        self::assertFalse($form->sendReceipt);
        self::assertNull($form->privacyPolicyPageId);
        self::assertTrue($form->leadEvent);
        self::assertSame([], $form->texts);
    }

    public function testAnUnknownFormIsNotFound(): void
    {
        $id = $this->formRows()->addForm(new FormValues($this->aCode()));

        self::assertNull($this->formRows()->form($id + 1000));
        self::assertNull($this->formRows()->liveForm($id + 1000));
        self::assertNull($this->formRows()->liveFormByCode('no-such-form'));
        self::assertNull($this->formRows()->formByCode('no-such-form'));
    }

    public function testATextIsReadInItsLanguageWithNoFallback(): void
    {
        $id = $this->formRows()->addForm(new FormValues($this->aCode()), ['fr_FR' => new FormTexts('Titre')]);
        $form = $this->formRows()->form($id);

        self::assertNotNull($form);
        self::assertSame('Titre', $form->textIn('fr_FR')->title);
        self::assertEquals(new FormTexts(), $form->textIn('en_US'));
        self::assertSame(['fr_FR'], array_keys($form->texts));
    }

    public function testAFormIsFoundByItsIdAndItsCodeUnlessItIsInTheBin(): void
    {
        $code = $this->aCode();
        $id = $this->formRows()->addForm(new FormValues($code));

        self::assertSame($id, $this->formRows()->liveForm($id)?->id);
        self::assertSame($id, $this->formRows()->liveFormByCode($code)?->id);
        self::assertSame($id, $this->formRows()->formByCode($code)?->id);

        $this->formRows()->binForm($id);

        self::assertNull($this->formRows()->liveForm($id));
        self::assertNull($this->formRows()->liveFormByCode($code));
        self::assertSame($id, $this->formRows()->form($id)?->id, 'The bin is read by the plain gesture.');
        self::assertSame($id, $this->formRows()->formByCode($code)?->id, 'And by its code, whatever the bin.');
    }

    public function testTheLiveFormIdsAreThoseOfTheFormsOutOfTheBinInAscendingOrder(): void
    {
        // The codes sort the other way round than the ids: a read that leaves the order to an index on the code shows it.
        $first = $this->formRows()->addForm(new FormValues('z-'.$this->aCode()));
        $binned = $this->formRows()->addForm(new FormValues('m-'.$this->aCode()));
        $second = $this->formRows()->addForm(new FormValues('a-'.$this->aCode()));
        $missing = max($first, $binned, $second) + 100000;
        $this->formRows()->binForm($binned);

        self::assertSame([$first, $second], $this->formRows()->liveFormIds([$second, $binned, $missing, $first]));
        self::assertSame([], $this->formRows()->liveFormIds([$binned, $missing]));
        self::assertSame([$second], $this->formRows()->liveFormIds([$second, $second]));
        self::assertSame([], $this->formRows()->liveFormIds([]));

        $this->formRows()->restoreForm($binned);

        self::assertSame([$first, $binned], $this->formRows()->liveFormIds([$binned, $first]), 'A form out of the bin again is live.');
    }

    public function testTheLiveFormsComeByCodeAndLeaveTheBinAndTheFormsKeepItOnes(): void
    {
        $prefix = $this->aCode();
        $this->formRows()->addForm(new FormValues($prefix.'-zebra'));
        $binned = $this->formRows()->addForm(new FormValues($prefix.'-apple'));
        $this->formRows()->addForm(new FormValues($prefix.'-mango'));
        $this->formRows()->binForm($binned);

        $live = $this->codesOf($this->formRows()->liveForms(), $prefix);
        $all = $this->codesOf($this->formRows()->forms(), $prefix);

        self::assertSame([$prefix.'-mango', $prefix.'-zebra'], $live);
        self::assertSame([$prefix.'-apple', $prefix.'-mango', $prefix.'-zebra'], $all);
    }

    public function testTheListsCarryTheTextsOfEveryForm(): void
    {
        $code = $this->aCode();
        $this->formRows()->addForm(new FormValues($code), ['fr_FR' => new FormTexts('Titre'), 'en_US' => new FormTexts('Title')]);

        $found = array_values(array_filter($this->formRows()->liveForms(), static fn (StoredForm $form): bool => $form->code === $code));

        self::assertCount(1, $found);
        self::assertSame('Titre', $found[0]->textIn('fr_FR')->title);
        self::assertSame('Title', $found[0]->textIn('en_US')->title);
    }

    public function testACodeHoldsOneFormAndTheSecondOneIsRefused(): void
    {
        $code = $this->aCode();
        $first = $this->formRows()->addForm(new FormValues($code, retentionDays: 10), ['fr_FR' => new FormTexts('Premier')]);

        try {
            $this->formRows()->addForm(new FormValues($code, retentionDays: 20), ['fr_FR' => new FormTexts('Second')]);
            self::fail('A second form was added under the same code.');
        } catch (FormCodeTakenException) {
        }

        self::assertSame($first, $this->formRows()->liveFormByCode($code)?->id);
        self::assertSame(10, $this->formRows()->form($first)?->retentionDays);
        self::assertSame(1, \count(array_filter($this->formRows()->forms(), static fn (StoredForm $form): bool => $form->code === $code)));
    }

    public function testAFormInTheBinKeepsItsCode(): void
    {
        $code = $this->aCode();
        $id = $this->formRows()->addForm(new FormValues($code));
        $this->formRows()->binForm($id);

        try {
            $this->formRows()->addForm(new FormValues($code));
            self::fail('The code of a form in the bin was taken.');
        } catch (FormCodeTakenException) {
        }

        self::assertSame($code, $this->formRows()->form($id)?->code);
    }

    public function testBinningStampsTheDeletionAndTheUpdateAndKeepsTheFieldsAndTheTexts(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $id = $this->formRows()->addForm(new FormValues($this->aCode()), ['fr_FR' => new FormTexts('Titre')]);
        $field = $this->formRows()->addField($id, 1, new FieldValues('text', 'name'), ['fr_FR' => new FieldTexts('Nom')]);

        self::mockTime('2026-06-02 11:30:00');
        $this->formRows()->binForm($id);

        $form = $this->formRows()->form($id);
        self::assertNotNull($form);
        self::assertTrue($form->isBinned());
        self::assertEquals(new \DateTimeImmutable('2026-06-02 11:30:00'), $form->deletedAt);
        self::assertEquals(new \DateTimeImmutable('2026-06-01 10:00:00'), $form->createdAt);
        self::assertEquals(new \DateTimeImmutable('2026-06-02 11:30:00'), $form->updatedAt);
        self::assertSame('Titre', $form->textIn('fr_FR')->title);
        self::assertSame('Nom', $this->formRows()->field($id, $field)?->textIn('fr_FR')->label);
    }

    public function testRestoringBringsTheFormBackAndStampsTheUpdate(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $id = $this->formRows()->addForm(new FormValues($this->aCode()));
        $this->formRows()->binForm($id);
        $stays = $this->formRows()->addForm(new FormValues($this->aCode()));
        $this->formRows()->binForm($stays);

        self::mockTime('2026-06-03 08:00:00');
        $this->formRows()->restoreForm($id);
        self::assertTrue($this->formRows()->form($stays)?->isBinned(), 'Another form stays in the bin.');

        $form = $this->formRows()->liveForm($id);
        self::assertNotNull($form);
        self::assertNull($form->deletedAt);
        self::assertSame(['2026-06-01 10:00:00', '2026-06-03 08:00:00'], $this->storedFormDates($id));
    }

    public function testBinningOrRestoringAnUnknownFormChangesNothing(): void
    {
        $id = $this->formRows()->addForm(new FormValues($this->aCode()));

        $this->formRows()->binForm($id + 1000);
        $this->formRows()->restoreForm($id + 1000);

        self::assertNull($this->formRows()->form($id + 1000));
        self::assertNull($this->formRows()->form($id)?->deletedAt);
    }

    public function testChangingAFormWritesEveryValueAndTheTextsGivenAndKeepsTheOthers(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $code = $this->aCode();
        $id = $this->formRows()->addForm(new FormValues($code), [
            'fr_FR' => new FormTexts('Ancien', 'Ancienne description'),
            'en_US' => new FormTexts('Old'),
        ]);

        self::mockTime('2026-06-02 11:30:00');
        $renamed = $this->aCode();
        $this->formRows()->changeForm($id, new FormValues($renamed, false, 'x@example.com', false, 0, true, 7, false), [
            'fr_FR' => new FormTexts('Nouveau'),
            'de_DE' => new FormTexts('Neu', null, 'Senden'),
        ]);

        $texts = [
            'de_DE' => new FormTexts('Neu', null, 'Senden'),
            'en_US' => new FormTexts('Old'),
            'fr_FR' => new FormTexts('Nouveau'),
        ];
        self::assertEquals(
            new StoredForm($id, $renamed, false, 'x@example.com', false, 0, true, 7, false, null, $texts, new \DateTimeImmutable('2026-06-01 10:00:00'), new \DateTimeImmutable('2026-06-02 11:30:00')),
            $this->formRows()->form($id),
        );
        self::assertNull($this->formRows()->form($id)?->textIn('fr_FR')->description, 'A language written again is replaced, not merged column by column.');
    }

    public function testChangingATextAloneStampsTheUpdateDateOfTheForm(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $values = new FormValues($this->aCode());
        $id = $this->formRows()->addForm($values, ['fr_FR' => new FormTexts('Titre')]);

        self::mockTime('2026-06-01 10:05:00');
        $this->formRows()->changeForm($id, $values, ['fr_FR' => new FormTexts('Autre titre')]);

        self::assertSame(['2026-06-01 10:00:00', '2026-06-01 10:05:00'], $this->storedFormDates($id));
    }

    public function testChangingAFormLeavesTheBinAsItIs(): void
    {
        $code = $this->aCode();
        $id = $this->formRows()->addForm(new FormValues($code));
        $this->formRows()->binForm($id);

        $this->formRows()->changeForm($id, new FormValues($code, false), []);

        self::assertTrue($this->formRows()->form($id)?->isBinned());
        self::assertFalse($this->formRows()->form($id)->active);
    }

    public function testChangingAFormToTheCodeOfAnotherOneIsRefusedAndToItsOwnIsNot(): void
    {
        $taken = $this->aCode();
        $own = $this->aCode();
        $this->formRows()->addForm(new FormValues($taken));
        $id = $this->formRows()->addForm(new FormValues($own, retentionDays: 5));

        $this->formRows()->changeForm($id, new FormValues($own, retentionDays: 6), []);
        self::assertSame(6, $this->formRows()->form($id)?->retentionDays);

        try {
            $this->formRows()->changeForm($id, new FormValues($taken, retentionDays: 7), ['fr_FR' => new FormTexts('Refused')]);
            self::fail('A form took the code of another one.');
        } catch (FormCodeTakenException) {
        }

        self::assertSame($own, $this->formRows()->form($id)->code);
        self::assertSame(6, $this->formRows()->form($id)->retentionDays);
        self::assertSame([], $this->formRows()->form($id)->texts);
    }

    public function testChangingAnUnknownFormChangesNothingAndStoresNoText(): void
    {
        $id = $this->formRows()->addForm(new FormValues($this->aCode()));
        $unknown = $id + 1000;
        $before = $this->storedTotals();

        $this->formRows()->changeForm($unknown, new FormValues($this->aCode()), ['fr_FR' => new FormTexts('Orphan')]);

        self::assertSame($before, $this->storedTotals(), 'No row was added.');
        self::assertNull($this->formRows()->form($unknown));
        self::assertSame(0, $this->storedFormTextRows($unknown));
        self::assertSame(0, $this->storedFormTextRows($id));
    }

    public function testAFormIsCitedByTheLegalNoticePageItLinksToBinnedOrNot(): void
    {
        $cited = $this->formRows()->addForm(new FormValues($this->aCode(), privacyPolicyPageId: 717171));
        $this->formRows()->addForm(new FormValues($this->aCode(), privacyPolicyPageId: 717172));

        self::assertTrue($this->formRows()->privacyPolicyCites(717171));

        $this->formRows()->binForm($cited);

        self::assertTrue($this->formRows()->privacyPolicyCites(717171), 'A form in the bin still points at its page.');
        self::assertFalse($this->formRows()->privacyPolicyCites(717173));
    }

    public function testAFieldReadsBackAsItWasAdded(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $form = $this->formRows()->addForm(new FormValues($this->aCode()));
        $id = $this->formRows()->addField($form, 4, new FieldValues('select', 'topic', true, '{"rows": 6}'), [
            'fr_FR' => new FieldTexts('Sujet', 'Choisir', 'Aide', "Un\nDeux"),
            'en_US' => new FieldTexts('Topic'),
            'de_DE' => new FieldTexts(),
        ]);
        $now = new \DateTimeImmutable('2026-06-01 10:00:00');

        $texts = [
            'de_DE' => new FieldTexts(),
            'en_US' => new FieldTexts('Topic'),
            'fr_FR' => new FieldTexts('Sujet', 'Choisir', 'Aide', "Un\nDeux"),
        ];
        $field = $this->formRows()->field($form, $id);

        self::assertEquals(new StoredFormField($id, $form, 4, 'select', 'topic', true, '{"rows": 6}', $texts, $now, $now), $field);
        self::assertNotNull($field);
        self::assertNull($field->textIn('en_US')->placeholder, 'A column written as null reads as null.');
        self::assertSame(['label' => null, 'placeholder' => null, 'help' => null, 'choices' => null], (array) $field->textIn('de_DE'), 'A row of text with nothing written reads as nulls.');
        self::assertSame(['label' => 'Topic', 'placeholder' => null, 'help' => null, 'choices' => null], (array) $field->textIn('en_US'));
        self::assertEquals(new FieldTexts(), $field->textIn('es_ES'), 'A language with no row has no text, and no other language answers for it.');
    }

    public function testATextOfAFieldIsReadInItsLanguageWithNoFallback(): void
    {
        $form = $this->formRows()->addForm(new FormValues($this->aCode()));
        $id = $this->formRows()->addField($form, 1, new FieldValues('text', 'name'), ['fr_FR' => new FieldTexts('Nom', 'Votre nom')]);
        $field = $this->formRows()->field($form, $id);

        self::assertNotNull($field);
        self::assertSame('Nom', $field->textIn('fr_FR')->label);
        self::assertSame(['label' => null, 'placeholder' => null, 'help' => null, 'choices' => null], (array) $field->textIn('en_US'));
        self::assertSame(['fr_FR'], array_keys($field->texts));
    }

    public function testAFieldAddedWithTheDefaultsReadsTheValuesOfTheTable(): void
    {
        $form = $this->formRows()->addForm(new FormValues($this->aCode()));
        $id = $this->formRows()->addField($form, 1, new FieldValues('text', 'plain'));
        $field = $this->formRows()->field($form, $id);

        self::assertNotNull($field);
        self::assertFalse($field->required);
        self::assertNull($field->options);
        self::assertSame([], $field->texts);
    }

    public function testTheFieldsComeByPositionThenByIdAndLeaveTheOtherForms(): void
    {
        $form = $this->formRows()->addForm(new FormValues($this->aCode()));
        $other = $this->formRows()->addForm(new FormValues($this->aCode()));
        $third = $this->formRows()->addField($form, 3, new FieldValues('text', 'third'));
        $firstTie = $this->formRows()->addField($form, 1, new FieldValues('text', 'first-tie'));
        $secondTie = $this->formRows()->addField($form, 1, new FieldValues('text', 'second-tie'));
        $this->formRows()->addField($other, 2, new FieldValues('text', 'elsewhere'));

        self::assertSame([$firstTie, $secondTie, $third], array_map(static fn (StoredFormField $field): int => $field->id, $this->formRows()->fields($form)));
        self::assertSame([], $this->formRows()->fields($other + 1000));
    }

    public function testAFieldIsFoundOnItsOwnFormOnly(): void
    {
        $form = $this->formRows()->addForm(new FormValues($this->aCode()));
        $other = $this->formRows()->addForm(new FormValues($this->aCode()));
        $id = $this->formRows()->addField($form, 1, new FieldValues('text', 'name'));

        self::assertNotNull($this->formRows()->field($form, $id));
        self::assertNull($this->formRows()->field($other, $id));
        self::assertNull($this->formRows()->field($form, $id + 1000));
    }

    public function testTheFieldsAreCountedByForm(): void
    {
        $form = $this->formRows()->addForm(new FormValues($this->aCode()));
        $other = $this->formRows()->addForm(new FormValues($this->aCode()));
        $this->formRows()->addField($form, 1, new FieldValues('text', 'a'));
        $this->formRows()->addField($form, 2, new FieldValues('text', 'b'));
        $this->formRows()->addField($other, 1, new FieldValues('text', 'a'));

        self::assertSame(2, $this->formRows()->fieldCount($form));
        self::assertSame(1, $this->formRows()->fieldCount($other));
        self::assertSame(0, $this->formRows()->fieldCount($other + 1000));
    }

    public function testTheNextPositionComesAfterTheHighestOne(): void
    {
        $form = $this->formRows()->addForm(new FormValues($this->aCode()));

        self::assertSame(1, $this->formRows()->nextFieldPosition($form));

        $this->formRows()->addField($form, 5, new FieldValues('text', 'a'));
        $this->formRows()->addField($form, 2, new FieldValues('text', 'b'));

        self::assertSame(6, $this->formRows()->nextFieldPosition($form));

        $other = $this->formRows()->addForm(new FormValues($this->aCode()));
        self::assertSame(1, $this->formRows()->nextFieldPosition($other), 'The fields of another form do not count.');
    }

    public function testANameIsTakenOnTheFormItIsUsedOnAndByAnotherFieldThanTheOneExcepted(): void
    {
        $form = $this->formRows()->addForm(new FormValues($this->aCode()));
        $other = $this->formRows()->addForm(new FormValues($this->aCode()));
        $id = $this->formRows()->addField($form, 1, new FieldValues('text', 'email'));

        self::assertTrue($this->formRows()->fieldNameTaken($form, 'email'));
        self::assertFalse($this->formRows()->fieldNameTaken($form, 'phone'));
        self::assertFalse($this->formRows()->fieldNameTaken($other, 'email'));
        self::assertFalse($this->formRows()->fieldNameTaken($form, 'email', $id), 'A field does not take its own name from itself.');
        self::assertTrue($this->formRows()->fieldNameTaken($form, 'email', $id + 1000));
    }

    public function testAFormHoldsOneFieldPerNameAndTheSecondOneIsRefused(): void
    {
        $form = $this->formRows()->addForm(new FormValues($this->aCode()));
        $other = $this->formRows()->addForm(new FormValues($this->aCode()));
        $first = $this->formRows()->addField($form, 1, new FieldValues('text', 'email'), ['fr_FR' => new FieldTexts('Premier')]);
        $this->formRows()->addField($other, 1, new FieldValues('text', 'email'));

        try {
            $this->formRows()->addField($form, 2, new FieldValues('email', 'email'), ['fr_FR' => new FieldTexts('Second')]);
            self::fail('A second field was added under the same name.');
        } catch (FieldNameTakenException) {
        }

        self::assertSame(1, $this->formRows()->fieldCount($form));
        self::assertSame('text', $this->formRows()->field($form, $first)?->type);
        self::assertSame('Premier', $this->formRows()->field($form, $first)->textIn('fr_FR')->label);
    }

    public function testAFieldOfAFormThatDoesNotExistIsRefusedButNotAsANameTaken(): void
    {
        $form = $this->formRows()->addForm(new FormValues($this->aCode()));

        try {
            $this->formRows()->addField($form + 1000, 1, new FieldValues('text', 'orphan'));
            self::fail('A field was added to a form that does not exist.');
        } catch (FieldNameTakenException) {
            self::fail('The refusal of a missing form was read as a name taken.');
        } catch (\Throwable $refusal) {
            self::assertNotInstanceOf(\PHPUnit\Framework\AssertionFailedError::class, $refusal);
        }

        self::assertSame(0, $this->formRows()->fieldCount($form + 1000));
    }

    public function testChangingAFieldWritesItsValuesAndTheTextsGivenAndKeepsItsPositionAndTheOtherTexts(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $form = $this->formRows()->addForm(new FormValues($this->aCode()));
        $id = $this->formRows()->addField($form, 3, new FieldValues('text', 'old', false, null), [
            'fr_FR' => new FieldTexts('Ancien', 'Ancien repère', 'Ancienne aide', 'A'),
            'en_US' => new FieldTexts('Old'),
        ]);

        self::mockTime('2026-06-02 11:30:00');
        $this->formRows()->changeField($id, new FieldValues('textarea', 'new', true, '{"rows":8}'), [
            'fr_FR' => new FieldTexts('Nouveau'),
            'de_DE' => new FieldTexts('Neu'),
        ]);

        $texts = [
            'de_DE' => new FieldTexts('Neu'),
            'en_US' => new FieldTexts('Old'),
            'fr_FR' => new FieldTexts('Nouveau'),
        ];
        self::assertEquals(
            new StoredFormField($id, $form, 3, 'textarea', 'new', true, '{"rows":8}', $texts, new \DateTimeImmutable('2026-06-01 10:00:00'), new \DateTimeImmutable('2026-06-02 11:30:00')),
            $this->formRows()->field($form, $id),
        );
        self::assertNull($this->formRows()->field($form, $id)?->textIn('fr_FR')->placeholder, 'A language written again is replaced, not merged column by column.');
    }

    public function testChangingATextOfAFieldAloneStampsItsUpdateDate(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $form = $this->formRows()->addForm(new FormValues($this->aCode()));
        $values = new FieldValues('text', 'name');
        $id = $this->formRows()->addField($form, 1, $values, ['fr_FR' => new FieldTexts('Nom')]);

        self::mockTime('2026-06-01 10:05:00');
        $this->formRows()->changeField($id, $values, ['fr_FR' => new FieldTexts('Nom complet')]);

        self::assertSame(['2026-06-01 10:00:00', '2026-06-01 10:05:00'], $this->storedFieldDates($id));
    }

    public function testChangingAFieldToTheNameOfAnotherOneIsRefusedAndToItsOwnIsNot(): void
    {
        $form = $this->formRows()->addForm(new FormValues($this->aCode()));
        $this->formRows()->addField($form, 1, new FieldValues('text', 'taken'));
        $id = $this->formRows()->addField($form, 2, new FieldValues('text', 'own'));

        $this->formRows()->changeField($id, new FieldValues('email', 'own'), []);
        self::assertSame('email', $this->formRows()->field($form, $id)?->type);

        try {
            $this->formRows()->changeField($id, new FieldValues('number', 'taken'), ['fr_FR' => new FieldTexts('Refused')]);
            self::fail('A field took the name of another one.');
        } catch (FieldNameTakenException) {
        }

        self::assertSame('own', $this->formRows()->field($form, $id)->name);
        self::assertSame('email', $this->formRows()->field($form, $id)->type);
        self::assertSame([], $this->formRows()->field($form, $id)->texts);
    }

    public function testChangingAnUnknownFieldChangesNothingAndStoresNoText(): void
    {
        $form = $this->formRows()->addForm(new FormValues($this->aCode()));
        $id = $this->formRows()->addField($form, 1, new FieldValues('text', 'name'));
        $unknown = $id + 1000;
        $before = $this->storedTotals();

        $this->formRows()->changeField($unknown, new FieldValues('text', 'other'), ['fr_FR' => new FieldTexts('Orphan')]);

        self::assertSame($before, $this->storedTotals(), 'No row was added.');
        self::assertSame(1, $this->formRows()->fieldCount($form));
        self::assertSame(0, $this->storedFieldTextRows($unknown));
        self::assertSame('name', $this->formRows()->field($form, $id)?->name);
    }

    public function testArrangingGivesThePositionsAndLeavesTheOnesThatDoNotChangeWithTheirDates(): void
    {
        self::mockTime('2026-06-01 10:00:00');
        $form = $this->formRows()->addForm(new FormValues($this->aCode()));
        $a = $this->formRows()->addField($form, 1, new FieldValues('text', 'a'));
        $b = $this->formRows()->addField($form, 2, new FieldValues('text', 'b'));
        $c = $this->formRows()->addField($form, 3, new FieldValues('text', 'c'));

        self::mockTime('2026-06-02 09:00:00');
        $this->formRows()->arrangeFields($form, [$a => 1, $b => 3, $c => 2]);

        self::assertSame([$a, $c, $b], array_map(static fn (StoredFormField $field): int => $field->id, $this->formRows()->fields($form)));
        self::assertSame(['2026-06-01 10:00:00', '2026-06-01 10:00:00'], $this->storedFieldDates($a));
        self::assertSame(['2026-06-01 10:00:00', '2026-06-02 09:00:00'], $this->storedFieldDates($b));
        self::assertSame(['2026-06-01 10:00:00', '2026-06-02 09:00:00'], $this->storedFieldDates($c));
    }

    public function testArrangingNeverTouchesAFieldOfAnotherFormNorAnUnknownOne(): void
    {
        $form = $this->formRows()->addForm(new FormValues($this->aCode()));
        $other = $this->formRows()->addForm(new FormValues($this->aCode()));
        $mine = $this->formRows()->addField($form, 1, new FieldValues('text', 'mine'));
        $theirs = $this->formRows()->addField($other, 1, new FieldValues('text', 'theirs'));

        $this->formRows()->arrangeFields($form, [$mine => 5, $theirs => 9, $theirs + 1000 => 4]);
        $this->formRows()->arrangeFields($form, []);

        self::assertSame(5, $this->formRows()->field($form, $mine)?->position);
        self::assertSame(1, $this->formRows()->field($other, $theirs)?->position);
    }

    public function testRemovingAFieldTakesItsTextsAndNeverTheFieldOfAnotherForm(): void
    {
        $form = $this->formRows()->addForm(new FormValues($this->aCode()));
        $other = $this->formRows()->addForm(new FormValues($this->aCode()));
        $gone = $this->formRows()->addField($form, 1, new FieldValues('text', 'gone'), ['fr_FR' => new FieldTexts('Parti')]);
        $stays = $this->formRows()->addField($form, 2, new FieldValues('text', 'stays'), ['fr_FR' => new FieldTexts('Reste')]);
        $elsewhere = $this->formRows()->addField($other, 1, new FieldValues('text', 'elsewhere'), ['fr_FR' => new FieldTexts('Ailleurs')]);

        $this->formRows()->removeField($other, $gone);
        self::assertNotNull($this->formRows()->field($form, $gone), 'A field is removed through its own form only.');

        $this->formRows()->removeField($form, $gone);

        self::assertNull($this->formRows()->field($form, $gone));
        self::assertSame(0, $this->storedFieldTextRows($gone));
        self::assertNotNull($this->formRows()->field($form, $stays));
        self::assertSame(1, $this->storedFieldTextRows($stays));
        self::assertSame(1, $this->storedFieldTextRows($elsewhere));
    }

    public function testClearingTheFieldsTakesTheOnesOfTheFormAndTheirTextsOnly(): void
    {
        $form = $this->formRows()->addForm(new FormValues($this->aCode()), ['fr_FR' => new FormTexts('Titre')]);
        $other = $this->formRows()->addForm(new FormValues($this->aCode()));
        $a = $this->formRows()->addField($form, 1, new FieldValues('text', 'a'), ['fr_FR' => new FieldTexts('A')]);
        $this->formRows()->addField($form, 2, new FieldValues('text', 'b'));
        $elsewhere = $this->formRows()->addField($other, 1, new FieldValues('text', 'a'), ['fr_FR' => new FieldTexts('A')]);

        $this->formRows()->clearFields($form);

        self::assertSame([], $this->formRows()->fields($form));
        self::assertSame(0, $this->storedFieldTextRows($a));
        self::assertSame(1, $this->formRows()->fieldCount($other));
        self::assertSame(1, $this->storedFieldTextRows($elsewhere));
        self::assertSame('Titre', $this->formRows()->form($form)?->textIn('fr_FR')->title);
    }

    public function testTheFieldsAndTheTextsGoWhenTheFormIsDeletedByTheStorage(): void
    {
        $form = $this->formRows()->addForm(new FormValues($this->aCode()), ['fr_FR' => new FormTexts('Titre'), 'en_US' => new FormTexts('Title')]);
        $field = $this->formRows()->addField($form, 1, new FieldValues('text', 'name'), ['fr_FR' => new FieldTexts('Nom')]);
        $other = $this->formRows()->addForm(new FormValues($this->aCode()), ['fr_FR' => new FormTexts('Autre')]);
        $this->formRows()->addField($other, 1, new FieldValues('text', 'name'), ['fr_FR' => new FieldTexts('Nom')]);

        $this->eraseFormRow($form);

        self::assertNull($this->formRows()->form($form));
        self::assertSame(0, $this->storedFormTextRows($form));
        self::assertSame(0, $this->storedFieldRows($form));
        self::assertSame(0, $this->storedFieldTextRows($field));
        self::assertSame(1, $this->storedFormTextRows($other), 'The other form keeps its texts.');
        self::assertSame(1, $this->formRows()->fieldCount($other));
    }

    public function testTheLongAndStructuredColumnsAreStoredAsGiven(): void
    {
        $recipients = 'a@example.com,  b@example.com ,c@example.com';
        $options = "{ \"rows\" : 6,\n  \"extra\":[1, 2] }";
        $help = str_repeat('Long help text. ', 600)."\n\n  Indented \\ and \"quoted\" <b>markup</b> & 'apostrophes'";
        $choices = "Un\r\nDeux\n\n Trois ";
        $form = $this->formRows()->addForm(new FormValues($this->aCode(), recipients: $recipients), ['fr_FR' => new FormTexts(description: $help, legalNotice: $help)]);
        $field = $this->formRows()->addField($form, 1, new FieldValues('select', 'pick', options: $options), ['fr_FR' => new FieldTexts('Choix', help: $help, choices: $choices)]);

        self::assertSame($recipients, $this->formRows()->form($form)?->recipients);
        self::assertSame($help, $this->formRows()->form($form)->textIn('fr_FR')->description);
        self::assertSame($help, $this->formRows()->form($form)->textIn('fr_FR')->legalNotice);
        self::assertSame($options, $this->formRows()->field($form, $field)?->options);
        self::assertSame($help, $this->formRows()->field($form, $field)->textIn('fr_FR')->help);
        self::assertSame($choices, $this->formRows()->field($form, $field)->textIn('fr_FR')->choices);
    }

    public function testFourByteCharactersReadBackAsTheyWereWritten(): void
    {
        $code = $this->aCode();
        $form = $this->formRows()->addForm(new FormValues($code, recipients: 'rép📷@example.com'), ['fr_FR' => new FormTexts('Formulaire 📷', receiptBody: 'Merci 😀')]);
        $this->formRows()->changeForm($form, new FormValues($code, recipients: 'rép📷@example.com'), ['en_US' => new FormTexts('Form 𝄞', legalNotice: 'Notice 🗺️')]);
        $field = $this->formRows()->addField($form, 1, new FieldValues('select', 'pick', options: '{"note":"📷 😀"}'), ['fr_FR' => new FieldTexts('Choix 📷', 'Repère 😀', 'Aide 𝄞', "Un 🗺️\nDeux")]);
        $this->formRows()->changeField($field, new FieldValues('select', 'pick', options: '{"note":"📷 😀"}'), ['en_US' => new FieldTexts('Pick 😀')]);

        $stored = $this->formRows()->form($form);
        self::assertNotNull($stored);
        self::assertSame('rép📷@example.com', $stored->recipients);
        self::assertSame('Formulaire 📷', $stored->textIn('fr_FR')->title);
        self::assertSame('Merci 😀', $stored->textIn('fr_FR')->receiptBody);
        self::assertSame('Form 𝄞', $stored->textIn('en_US')->title);
        self::assertSame('Notice 🗺️', $stored->textIn('en_US')->legalNotice);

        $found = $this->formRows()->field($form, $field);
        self::assertNotNull($found);
        self::assertSame('{"note":"📷 😀"}', $found->options);
        self::assertSame('Choix 📷', $found->textIn('fr_FR')->label);
        self::assertSame('Repère 😀', $found->textIn('fr_FR')->placeholder);
        self::assertSame('Aide 𝄞', $found->textIn('fr_FR')->help);
        self::assertSame("Un 🗺️\nDeux", $found->textIn('fr_FR')->choices);
        self::assertSame('Pick 😀', $found->textIn('en_US')->label);
    }

    public function testAddingStampsBothDatesFromTheClockToTheSecondInTheZoneOfPhp(): void
    {
        self::mockTime(new \DateTimeImmutable('2026-03-14 14:09:26.535', new \DateTimeZone('UTC')));

        $form = $this->formRows()->addForm(new FormValues($this->aCode()));
        $field = $this->formRows()->addField($form, 1, new FieldValues('text', 'name'));
        $expected = (new \DateTimeImmutable('2026-03-14 14:09:26', new \DateTimeZone('UTC')))
            ->setTimezone(new \DateTimeZone(date_default_timezone_get()))
            ->format('Y-m-d H:i:s');

        self::assertSame([$expected, $expected], $this->storedFormDates($form));
        self::assertSame([$expected, $expected], $this->storedFieldDates($field));
    }

    /**
     * @param list<StoredForm> $forms
     *
     * @return list<string>
     */
    private function codesOf(array $forms, string $prefix): array
    {
        return array_values(array_filter(
            array_map(static fn (StoredForm $form): string => $form->code, $forms),
            static fn (string $code): bool => str_starts_with($code, $prefix),
        ));
    }

    private function aCode(): string
    {
        return 'contract-'.++$this->lastCode.'-'.bin2hex(random_bytes(3));
    }
}
