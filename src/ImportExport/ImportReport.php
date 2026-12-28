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

namespace OpenStudio\CmsBundle\ImportExport;

use OpenStudio\CmsBundle\Locale\TranslatableText;

/**
 * What an import did, and what it could not do.
 *
 * An import that answers "done" and leaves three menu entries pointing nowhere
 * is worse than one that fails: the site looks imported. Everything skipped or
 * approximated is counted here and printed by the command.
 */
final class ImportReport
{
    /** @var array<string, int> */
    private array $created = [];

    /** @var array<string, int> */
    private array $replaced = [];

    /** @var array<string, int> */
    private array $skipped = [];

    /** @var list<TranslatableText> */
    private array $warnings = [];

    public function created(string $kind, int $count = 1): void
    {
        $this->created[$kind] = ($this->created[$kind] ?? 0) + $count;
    }

    public function replaced(string $kind, int $count = 1): void
    {
        $this->replaced[$kind] = ($this->replaced[$kind] ?? 0) + $count;
    }

    public function skipped(string $kind, int $count = 1): void
    {
        $this->skipped[$kind] = ($this->skipped[$kind] ?? 0) + $count;
    }

    /**
     * @param string $template the English sentence, with the place of its values: the screen says it in the language of
     *                         who reads it, the command in English
     */
    public function warn(string $template, string|int|float|TranslatableText ...$values): void
    {
        $this->warnings[] = TranslatableText::of($template, ...$values);
    }

    /**
     * @return array<string, int>
     */
    public function createdCounts(): array
    {
        return $this->created;
    }

    /**
     * @return array<string, int>
     */
    public function replacedCounts(): array
    {
        return $this->replaced;
    }

    /**
     * @return array<string, int>
     */
    public function skippedCounts(): array
    {
        return $this->skipped;
    }

    /**
     * In English, for the command.
     *
     * @return list<string>
     */
    public function warnings(): array
    {
        return array_map(strval(...), $this->warnings);
    }

    /**
     * To translate, for the screen.
     *
     * @return list<TranslatableText>
     */
    public function warningTexts(): array
    {
        return $this->warnings;
    }

    public function hasWarnings(): bool
    {
        return [] !== $this->warnings;
    }

    /**
     * @return array{created: array<string, int>, replaced: array<string, int>, skipped: array<string, int>, warnings: list<array{template: string, values: list<mixed>}>}
     */
    public function toArray(): array
    {
        return ['created' => $this->created, 'replaced' => $this->replaced, 'skipped' => $this->skipped, 'warnings' => array_map(static fn (TranslatableText $warning): array => $warning->toArray(), $this->warnings)];
    }

    /**
     * @param array{created: array<string, int>, replaced: array<string, int>, skipped: array<string, int>, warnings: list<array{template: string, values: list<mixed>}>} $report
     */
    public static function fromArray(array $report): self
    {
        $read = new self();
        $read->created = $report['created'];
        $read->replaced = $report['replaced'];
        $read->skipped = $report['skipped'];
        $read->warnings = array_map(TranslatableText::fromArray(...), $report['warnings']);

        return $read;
    }

    /**
     * The kinds the import met, in the order things were imported.
     *
     * @return list<string>
     */
    public function kinds(): array
    {
        return array_keys($this->created + $this->replaced + $this->skipped);
    }

    /**
     * One line per kind, in the order things were imported.
     *
     * @return list<string>
     */
    public function summary(): array
    {
        $lines = [];

        foreach ($this->kinds() as $kind) {
            $lines[] = \sprintf(
                '%s: %d created, %d replaced, %d left alone',
                $kind,
                $this->created[$kind] ?? 0,
                $this->replaced[$kind] ?? 0,
                $this->skipped[$kind] ?? 0,
            );
        }

        return $lines;
    }
}
