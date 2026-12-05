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

namespace App\Tests\Admin;

use OpenStudio\CmsBundle\Form\Storage\FormRows;
use OpenStudio\CmsBundle\Form\Storage\SubmissionRows;
use OpenStudio\CmsBundle\Symfony\Form\DbalFormRows;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use OpenStudio\CmsBundle\Tests\Contract\Admin\SubmissionScreenContract;

/**
 * The answers of a form on a Symfony application, in the minimal layout of the bundle: the contract of the screens.
 */
final class SubmissionScreenTest extends WebTestCase
{
    use ScreenHost;
    use SubmissionScreenContract;

    protected function setUp(): void
    {
        $this->startScreenHost();
        $this->connection()->executeStatement('DELETE FROM '.DbalFormRows::TABLE);
    }

    protected function tearDown(): void
    {
        $this->connection()->executeStatement('DELETE FROM '.DbalFormRows::TABLE);

        parent::tearDown();
    }

    protected function formRows(): FormRows
    {
        $rows = self::getContainer()->get('test.'.FormRows::class);
        self::assertInstanceOf(FormRows::class, $rows);

        return $rows;
    }

    protected function submissionRows(): SubmissionRows
    {
        $rows = self::getContainer()->get('test.'.SubmissionRows::class);
        self::assertInstanceOf(SubmissionRows::class, $rows);

        return $rows;
    }
}
