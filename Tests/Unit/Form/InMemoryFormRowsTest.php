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

namespace OpenStudio\CmsBundle\Tests\Unit\Form;

use OpenStudio\CmsBundle\Form\Storage\FormRows;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use OpenStudio\CmsBundle\Tests\Contract\Form\FormRowsContract;
use OpenStudio\CmsBundle\Tests\Support\InMemoryFormRows;

final class InMemoryFormRowsTest extends TestCase
{
    use ClockSensitiveTrait;
    use FormRowsContract;

    private InMemoryFormRows $rows;

    protected function setUp(): void
    {
        $this->rows = new InMemoryFormRows();
    }

    protected function formRows(): FormRows
    {
        return $this->rows;
    }

    protected function storedFormDates(int $formId): array
    {
        return $this->rows->formDates($formId);
    }

    protected function storedFieldDates(int $fieldId): array
    {
        return $this->rows->fieldDates($fieldId);
    }

    protected function storedFormTextRows(int $formId): int
    {
        return $this->rows->formTextRows($formId);
    }

    protected function storedFieldTextRows(int $fieldId): int
    {
        return $this->rows->fieldTextRows($fieldId);
    }

    protected function storedFieldRows(int $formId): int
    {
        return $this->rows->fieldRows($formId);
    }

    protected function storedTotals(): array
    {
        return $this->rows->totals();
    }

    protected function eraseFormRow(int $formId): void
    {
        $this->rows->erase($formId);
    }
}
