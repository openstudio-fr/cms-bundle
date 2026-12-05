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

namespace App\Tests\Generation;

use OpenStudio\CmsBundle\Generation\ProvenanceMarks;
use OpenStudio\CmsBundle\Tests\Contract\Generation\ProvenanceMarksContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The mark of a generated page on a Symfony host: the same stored text, the same attributes and sentence as Thelia.
 */
final class ProvenanceMarksTest extends KernelTestCase
{
    use ProvenanceMarksContract;

    protected function marks(): ProvenanceMarks
    {
        $marks = self::getContainer()->get('test.'.ProvenanceMarks::class);
        self::assertInstanceOf(ProvenanceMarks::class, $marks);

        return $marks;
    }

    protected function sentenceInFrench(): string
    {
        return 'Contenu généré par une IA (model-x) le 2026-01-02.';
    }
}
