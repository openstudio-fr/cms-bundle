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

use OpenStudio\CmsBundle\Form\Storage\SubmissionRows;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use OpenStudio\CmsBundle\Tests\Contract\Form\SubmissionRowsContract;
use OpenStudio\CmsBundle\Tests\Support\InMemorySubmissionRows;

final class InMemorySubmissionRowsTest extends TestCase
{
    use ClockSensitiveTrait;
    use SubmissionRowsContract;

    private InMemorySubmissionRows $rows;

    private int $lastForm = 0;

    protected function setUp(): void
    {
        $this->rows = new InMemorySubmissionRows();
    }

    protected function submissionRows(): SubmissionRows
    {
        return $this->rows;
    }

    protected function aFormId(): int
    {
        return $this->rows->registerForm(++$this->lastForm);
    }

    protected function eraseFormRow(int $formId): void
    {
        $this->rows->eraseForm($formId);
    }

    protected function storedSubmissionDates(int $id): array
    {
        return $this->rows->dates($id);
    }

    protected function storedSubmissionRows(int $formId): int
    {
        return $this->rows->rowCount($formId);
    }
}
