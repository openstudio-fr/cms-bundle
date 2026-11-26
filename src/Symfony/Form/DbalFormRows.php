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

namespace OpenStudio\CmsBundle\Symfony\Form;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use Doctrine\DBAL\Schema\ForeignKeyConstraint\ReferentialAction;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use OpenStudio\CmsBundle\Form\Storage\FieldNameTakenException;
use OpenStudio\CmsBundle\Form\Storage\FieldTexts;
use OpenStudio\CmsBundle\Form\Storage\FieldValues;
use OpenStudio\CmsBundle\Form\Storage\FormCodeTakenException;
use OpenStudio\CmsBundle\Form\Storage\FormRows;
use OpenStudio\CmsBundle\Form\Storage\FormTexts;
use OpenStudio\CmsBundle\Form\Storage\FormValues;
use OpenStudio\CmsBundle\Form\Storage\StoredForm;
use OpenStudio\CmsBundle\Form\Storage\StoredFormField;
use OpenStudio\CmsBundle\Storage\StoredTime;
use OpenStudio\CmsBundle\Symfony\Storage\CmsTables;

/**
 * The forms and their fields in the tables of `Config/TheliaMain.sql`, through DBAL. Four-byte
 * characters are stored as they are.
 */
final readonly class DbalFormRows implements FormRows
{
    public const string TABLE = 'cms_form';

    public const string TEXTS = 'cms_form_i18n';

    public const string FIELDS = 'cms_form_field';

    public const string FIELD_TEXTS = 'cms_form_field_i18n';

    private const string FORM_COLUMNS = 'id, code, active, recipients, store_submissions, retention_days, send_receipt, privacy_policy_page_id, lead_event, deleted_at, created_at, updated_at';

    private const string FIELD_COLUMNS = 'id, form_id, position, type, name, required, options, created_at, updated_at';

    public function __construct(
        private Connection $connection,
    ) {
    }

    public function form(int $formId): ?StoredForm
    {
        $row = $this->connection->fetchAssociative('SELECT '.self::FORM_COLUMNS.' FROM '.self::TABLE.' WHERE id = ?', [$formId]);

        return false === $row ? null : $this->stored([$row])[0];
    }

    public function liveForm(int $formId): ?StoredForm
    {
        $row = $this->connection->fetchAssociative('SELECT '.self::FORM_COLUMNS.' FROM '.self::TABLE.' WHERE id = ? AND deleted_at IS NULL', [$formId]);

        return false === $row ? null : $this->stored([$row])[0];
    }

    public function formByCode(string $code): ?StoredForm
    {
        $row = $this->connection->fetchAssociative('SELECT '.self::FORM_COLUMNS.' FROM '.self::TABLE.' WHERE code = ?', [$code]);

        return false === $row ? null : $this->stored([$row])[0];
    }

    public function liveFormByCode(string $code): ?StoredForm
    {
        $row = $this->connection->fetchAssociative('SELECT '.self::FORM_COLUMNS.' FROM '.self::TABLE.' WHERE code = ? AND deleted_at IS NULL', [$code]);

        return false === $row ? null : $this->stored([$row])[0];
    }

    public function liveForms(): array
    {
        return $this->stored($this->connection->fetchAllAssociative('SELECT '.self::FORM_COLUMNS.' FROM '.self::TABLE.' WHERE deleted_at IS NULL ORDER BY code'));
    }

    public function liveFormIds(array $formIds): array
    {
        if ([] === $formIds) {
            return [];
        }

        return array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM '.self::TABLE.' WHERE id IN (?) AND deleted_at IS NULL ORDER BY id', [$formIds], [ArrayParameterType::INTEGER]));
    }

    public function forms(): array
    {
        return $this->stored($this->connection->fetchAllAssociative('SELECT '.self::FORM_COLUMNS.' FROM '.self::TABLE.' ORDER BY code'));
    }

    public function privacyPolicyCites(int $pageId): bool
    {
        return false !== $this->connection->fetchOne('SELECT 1 FROM '.self::TABLE.' WHERE privacy_policy_page_id = ? LIMIT 1', [$pageId]);
    }

    public function addForm(FormValues $values, array $texts = []): int
    {
        $now = StoredTime::now();

        try {
            return $this->connection->transactional(function (Connection $connection) use ($values, $texts, $now): int {
                $connection->insert(self::TABLE, [...$this->columns($values), 'created_at' => $now, 'updated_at' => $now]);
                $id = (int) $connection->lastInsertId();

                foreach ($texts as $locale => $text) {
                    $connection->insert(self::TEXTS, ['id' => $id, 'locale' => (string) $locale, ...$this->textColumns($text)]);
                }

                return $id;
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw $this->codeTaken($values->code, $exception);
        }
    }

    public function changeForm(int $formId, FormValues $values, array $texts): void
    {
        $now = StoredTime::now();

        try {
            $this->connection->transactional(function (Connection $connection) use ($formId, $values, $texts, $now): void {
                $columns = [...$this->columns($values), 'updated_at' => $now];
                $connection->executeStatement(
                    'UPDATE '.self::TABLE.' SET '.implode(', ', array_map(static fn (string $column): string => $column.' = ?', array_keys($columns))).' WHERE id = ?',
                    [...array_values($columns), $formId],
                );

                foreach ($texts as $locale => $text) {
                    $written = $this->textColumns($text);
                    // INSERT … SELECT: no row of text without its form.
                    $connection->executeStatement(
                        'INSERT INTO '.self::TEXTS.' (id, locale, '.implode(', ', array_keys($written)).') SELECT id, ?, '.implode(', ', array_fill(0, \count($written), '?')).' FROM '.self::TABLE.' WHERE id = ?'
                        .' ON DUPLICATE KEY UPDATE '.implode(', ', array_map(static fn (string $column): string => $column.' = VALUES('.$column.')', array_keys($written))),
                        [(string) $locale, ...array_values($written), $formId],
                    );
                }
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw $this->codeTaken($values->code, $exception);
        }
    }

    public function binForm(int $formId): void
    {
        $now = StoredTime::now();

        $this->connection->executeStatement('UPDATE '.self::TABLE.' SET deleted_at = ?, updated_at = ? WHERE id = ?', [$now, $now, $formId]);
    }

    public function restoreForm(int $formId): void
    {
        $this->connection->executeStatement('UPDATE '.self::TABLE.' SET deleted_at = NULL, updated_at = ? WHERE id = ?', [StoredTime::now(), $formId]);
    }

    public function fields(int $formId): array
    {
        return $this->fieldsOf($this->connection->fetchAllAssociative(
            'SELECT '.self::FIELD_COLUMNS.' FROM '.self::FIELDS.' WHERE form_id = ? ORDER BY position, id',
            [$formId],
        ));
    }

    public function field(int $formId, int $fieldId): ?StoredFormField
    {
        $row = $this->connection->fetchAssociative('SELECT '.self::FIELD_COLUMNS.' FROM '.self::FIELDS.' WHERE form_id = ? AND id = ?', [$formId, $fieldId]);

        return false === $row ? null : $this->fieldsOf([$row])[0];
    }

    public function fieldCount(int $formId): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM '.self::FIELDS.' WHERE form_id = ?', [$formId]);
    }

    public function fieldNameTaken(int $formId, string $name, ?int $exceptFieldId = null): bool
    {
        $found = null === $exceptFieldId
            ? $this->connection->fetchOne('SELECT 1 FROM '.self::FIELDS.' WHERE form_id = ? AND name = ? LIMIT 1', [$formId, $name])
            : $this->connection->fetchOne('SELECT 1 FROM '.self::FIELDS.' WHERE form_id = ? AND name = ? AND id <> ? LIMIT 1', [$formId, $name, $exceptFieldId]);

        return false !== $found;
    }

    public function nextFieldPosition(int $formId): int
    {
        $last = $this->connection->fetchOne('SELECT position FROM '.self::FIELDS.' WHERE form_id = ? ORDER BY position DESC LIMIT 1', [$formId]);

        return false === $last ? 1 : (int) $last + 1;
    }

    public function addField(int $formId, int $position, FieldValues $values, array $texts = []): int
    {
        $now = StoredTime::now();

        try {
            return $this->connection->transactional(function (Connection $connection) use ($formId, $position, $values, $texts, $now): int {
                $connection->insert(self::FIELDS, ['form_id' => $formId, 'position' => $position, ...$this->fieldColumns($values), 'created_at' => $now, 'updated_at' => $now]);
                $id = (int) $connection->lastInsertId();

                foreach ($texts as $locale => $text) {
                    $connection->insert(self::FIELD_TEXTS, ['id' => $id, 'locale' => (string) $locale, ...$this->fieldTextColumns($text)]);
                }

                return $id;
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw $this->nameTaken($values->name, $exception);
        }
    }

    public function changeField(int $fieldId, FieldValues $values, array $texts): void
    {
        $now = StoredTime::now();

        try {
            $this->connection->transactional(function (Connection $connection) use ($fieldId, $values, $texts, $now): void {
                $columns = [...$this->fieldColumns($values), 'updated_at' => $now];
                $connection->executeStatement(
                    'UPDATE '.self::FIELDS.' SET '.implode(', ', array_map(static fn (string $column): string => $column.' = ?', array_keys($columns))).' WHERE id = ?',
                    [...array_values($columns), $fieldId],
                );

                foreach ($texts as $locale => $text) {
                    $written = $this->fieldTextColumns($text);
                    // INSERT … SELECT: no row of text without its field.
                    $connection->executeStatement(
                        'INSERT INTO '.self::FIELD_TEXTS.' (id, locale, '.implode(', ', array_keys($written)).') SELECT id, ?, '.implode(', ', array_fill(0, \count($written), '?')).' FROM '.self::FIELDS.' WHERE id = ?'
                        .' ON DUPLICATE KEY UPDATE '.implode(', ', array_map(static fn (string $column): string => $column.' = VALUES('.$column.')', array_keys($written))),
                        [(string) $locale, ...array_values($written), $fieldId],
                    );
                }
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw $this->nameTaken($values->name, $exception);
        }
    }

    public function arrangeFields(int $formId, array $positions): void
    {
        $now = StoredTime::now();

        foreach ($positions as $fieldId => $position) {
            $this->connection->executeStatement(
                'UPDATE '.self::FIELDS.' SET position = ?, updated_at = ? WHERE id = ? AND form_id = ? AND position <> ?',
                [$position, $now, $fieldId, $formId, $position],
            );
        }
    }

    public function removeField(int $formId, int $fieldId): void
    {
        // The texts go by the key, as in Thelia.
        $this->connection->delete(self::FIELDS, ['form_id' => $formId, 'id' => $fieldId]);
    }

    public function clearFields(int $formId): void
    {
        $this->connection->delete(self::FIELDS, ['form_id' => $formId]);
    }

    /** The four tables, added to the schema the application generates or migrates. */
    public static function withTables(Schema $schema): Schema
    {
        if ($schema->hasTable(self::TABLE)) {
            return $schema;
        }

        $id = static fn (): Column => Column::editor()->setUnquotedName('id')->setTypeName(Types::INTEGER)->setAutoincrement(true)->create();
        $int = static fn (string $name): Column => Column::editor()->setUnquotedName($name)->setTypeName(Types::INTEGER)->create();
        $nullableInt = static fn (string $name): Column => Column::editor()->setUnquotedName($name)->setTypeName(Types::INTEGER)->setNotNull(false)->create();
        $intWithDefault = static fn (string $name, int $default): Column => Column::editor()->setUnquotedName($name)->setTypeName(Types::INTEGER)->setDefaultValue($default)->create();
        $string = static fn (string $name, int $length): Column => Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length)->create();
        $nullableString = static fn (string $name, int $length): Column => Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length)->setNotNull(false)->create();
        $text = static fn (string $name): Column => Column::editor()->setUnquotedName($name)->setTypeName(Types::TEXT)->setLength(65535)->setNotNull(false)->create();
        $longText = static fn (string $name): Column => Column::editor()->setUnquotedName($name)->setTypeName(Types::TEXT)->setNotNull(false)->create();
        $locale = static fn (): Column => Column::editor()->setUnquotedName('locale')->setTypeName(Types::STRING)->setLength(5)->setDefaultValue('en_US')->create();
        $primary = static fn (string ...$columns): PrimaryKeyConstraint => PrimaryKeyConstraint::editor()->setUnquotedColumnNames(...$columns)->create();
        $cascade = static fn (string $name, string $table): ForeignKeyConstraint => ForeignKeyConstraint::editor()
            ->setUnquotedName($name)
            ->setUnquotedReferencingColumnNames('id')
            ->setUnquotedReferencedTableName($table)
            ->setUnquotedReferencedColumnNames('id')
            ->setOnDeleteAction(ReferentialAction::CASCADE)
            ->create();

        $forms = Table::editor()
            ->setUnquotedName(self::TABLE)
            ->setColumns(
                $id(),
                $string('code', 50),
                CmsTables::flag('active', true),
                $nullableString('recipients', 1024),
                CmsTables::flag('store_submissions', true),
                $intWithDefault('retention_days', 365),
                CmsTables::flag('send_receipt', false),
                $nullableInt('privacy_policy_page_id'),
                CmsTables::flag('lead_event', true),
                CmsTables::timestamp('deleted_at'),
                $nullableInt('created_by'),
                $nullableInt('updated_by'),
                CmsTables::timestamp('created_at'),
                CmsTables::timestamp('updated_at'),
            )
            ->setPrimaryKeyConstraint($primary('id'))
            ->setIndexes(
                Index::editor()->setUnquotedName('unq_cms_form_code')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('code')->create(),
                Index::editor()->setUnquotedName('idx_cms_form_deleted_at')->setUnquotedColumnNames('deleted_at')->create(),
            )
            ->setOptions(CmsTables::OPTIONS)
            ->create();

        $texts = Table::editor()
            ->setUnquotedName(self::TEXTS)
            ->setColumns(
                $int('id'),
                $locale(),
                $nullableString('title', 255),
                $text('description'),
                $nullableString('submit_label', 80),
                $text('success_message'),
                $text('legal_notice'),
                $nullableString('receipt_subject', 255),
                $text('receipt_body'),
            )
            ->setPrimaryKeyConstraint($primary('id', 'locale'))
            ->setForeignKeyConstraints($cascade('cms_form_i18n_fk_42eeb1', self::TABLE))
            ->setOptions(CmsTables::OPTIONS)
            ->create();

        $fields = Table::editor()
            ->setUnquotedName(self::FIELDS)
            ->setColumns(
                $id(),
                $int('form_id'),
                $intWithDefault('position', 0),
                Column::editor()->setUnquotedName('type')->setTypeName(Types::STRING)->setLength(20)->setDefaultValue('text')->create(),
                $string('name', 50),
                CmsTables::flag('required', false),
                $longText('options'),
                CmsTables::timestamp('created_at'),
                CmsTables::timestamp('updated_at'),
            )
            ->setPrimaryKeyConstraint($primary('id'))
            ->setIndexes(
                Index::editor()->setUnquotedName('unq_cms_form_field_form_name')->setType(IndexType::UNIQUE)->setUnquotedColumnNames('form_id', 'name')->create(),
                Index::editor()->setUnquotedName('idx_cms_form_field_form_position')->setUnquotedColumnNames('form_id', 'position')->create(),
            )
            ->setForeignKeyConstraints(
                ForeignKeyConstraint::editor()
                    ->setUnquotedName('fk_cms_form_field_form')
                    ->setUnquotedReferencingColumnNames('form_id')
                    ->setUnquotedReferencedTableName(self::TABLE)
                    ->setUnquotedReferencedColumnNames('id')
                    ->setOnUpdateAction(ReferentialAction::RESTRICT)
                    ->setOnDeleteAction(ReferentialAction::CASCADE)
                    ->create(),
            )
            ->setOptions(CmsTables::OPTIONS)
            ->create();

        $fieldTexts = Table::editor()
            ->setUnquotedName(self::FIELD_TEXTS)
            ->setColumns(
                $int('id'),
                $locale(),
                $nullableString('label', 255),
                $nullableString('placeholder', 255),
                $text('help'),
                $text('choices'),
            )
            ->setPrimaryKeyConstraint($primary('id', 'locale'))
            ->setForeignKeyConstraints($cascade('cms_form_field_i18n_fk_0aecbb', self::FIELDS))
            ->setOptions(CmsTables::OPTIONS)
            ->create();

        return $schema->edit()->addTable($forms)->addTable($texts)->addTable($fields)->addTable($fieldTexts)->create();
    }

    private function codeTaken(string $code, \Throwable $cause): FormCodeTakenException
    {
        return new FormCodeTakenException(\sprintf('A form already holds the code "%s".', $code), 0, $cause);
    }

    private function nameTaken(string $name, \Throwable $cause): FieldNameTakenException
    {
        return new FieldNameTakenException(\sprintf('A field of the form already holds the name "%s".', $name), 0, $cause);
    }

    /**
     * @return array<string, mixed>
     */
    private function columns(FormValues $values): array
    {
        return [
            'code' => $values->code,
            'active' => $values->active ? 1 : 0,
            'recipients' => $values->recipients,
            'store_submissions' => $values->storeSubmissions ? 1 : 0,
            'retention_days' => $values->retentionDays,
            'send_receipt' => $values->sendReceipt ? 1 : 0,
            'privacy_policy_page_id' => $values->privacyPolicyPageId,
            'lead_event' => $values->leadEvent ? 1 : 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function fieldColumns(FieldValues $values): array
    {
        return [
            'type' => $values->type,
            'name' => $values->name,
            'required' => $values->required ? 1 : 0,
            'options' => $values->options,
        ];
    }

    /**
     * @return array<string, ?string>
     */
    private function textColumns(FormTexts $text): array
    {
        return [
            'title' => $text->title,
            'description' => $text->description,
            'submit_label' => $text->submitLabel,
            'success_message' => $text->successMessage,
            'legal_notice' => $text->legalNotice,
            'receipt_subject' => $text->receiptSubject,
            'receipt_body' => $text->receiptBody,
        ];
    }

    /**
     * @return array<string, ?string>
     */
    private function fieldTextColumns(FieldTexts $text): array
    {
        return [
            'label' => $text->label,
            'placeholder' => $text->placeholder,
            'help' => $text->help,
            'choices' => $text->choices,
        ];
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<StoredForm>
     */
    private function stored(array $rows): array
    {
        $texts = [];

        if ([] !== $rows) {
            $found = $this->connection->fetchAllAssociative(
                'SELECT id, locale, title, description, submit_label, success_message, legal_notice, receipt_subject, receipt_body FROM '.self::TEXTS.' WHERE id IN (?) ORDER BY locale',
                [array_map(static fn (array $row): int => (int) $row['id'], $rows)],
                [ArrayParameterType::INTEGER],
            );

            foreach ($found as $row) {
                $string = static fn (string $column): ?string => null === $row[$column] ? null : (string) $row[$column];
                $texts[(int) $row['id']][(string) $row['locale']] = new FormTexts(
                    $string('title'),
                    $string('description'),
                    $string('submit_label'),
                    $string('success_message'),
                    $string('legal_notice'),
                    $string('receipt_subject'),
                    $string('receipt_body'),
                );
            }
        }

        return array_map(static fn (array $row): StoredForm => new StoredForm(
            (int) $row['id'],
            (string) $row['code'],
            1 === (int) $row['active'],
            null === $row['recipients'] ? null : (string) $row['recipients'],
            1 === (int) $row['store_submissions'],
            (int) $row['retention_days'],
            1 === (int) $row['send_receipt'],
            null === $row['privacy_policy_page_id'] ? null : (int) $row['privacy_policy_page_id'],
            1 === (int) $row['lead_event'],
            null === $row['deleted_at'] ? null : StoredTime::read((string) $row['deleted_at']),
            $texts[(int) $row['id']] ?? [],
            null === $row['created_at'] ? null : StoredTime::read((string) $row['created_at']),
            null === $row['updated_at'] ? null : StoredTime::read((string) $row['updated_at']),
        ), $rows);
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<StoredFormField>
     */
    private function fieldsOf(array $rows): array
    {
        $texts = [];

        if ([] !== $rows) {
            $found = $this->connection->fetchAllAssociative(
                'SELECT id, locale, label, placeholder, help, choices FROM '.self::FIELD_TEXTS.' WHERE id IN (?) ORDER BY locale',
                [array_map(static fn (array $row): int => (int) $row['id'], $rows)],
                [ArrayParameterType::INTEGER],
            );

            foreach ($found as $row) {
                $string = static fn (string $column): ?string => null === $row[$column] ? null : (string) $row[$column];
                $texts[(int) $row['id']][(string) $row['locale']] = new FieldTexts($string('label'), $string('placeholder'), $string('help'), $string('choices'));
            }
        }

        return array_map(static fn (array $row): StoredFormField => new StoredFormField(
            (int) $row['id'],
            (int) $row['form_id'],
            (int) $row['position'],
            (string) $row['type'],
            (string) $row['name'],
            1 === (int) $row['required'],
            null === $row['options'] ? null : (string) $row['options'],
            $texts[(int) $row['id']] ?? [],
            null === $row['created_at'] ? null : StoredTime::read((string) $row['created_at']),
            null === $row['updated_at'] ? null : StoredTime::read((string) $row['updated_at']),
        ), $rows);
    }
}
