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

use OpenStudio\CmsBundle\Content\PickedRecord;
use OpenStudio\CmsBundle\Generation\Component\CatalogueSamples;
use OpenStudio\CmsBundle\Symfony\Generation\NoCatalogueSamples;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use OpenStudio\CmsBundle\Tests\Contract\Generation\CatalogueSamplesContract;

/**
 * A Symfony application sells nothing: the sample of a component names no product, category or folder.
 */
final class NoCatalogueSamplesTest extends KernelTestCase
{
    use CatalogueSamplesContract;

    public function testTheSamplesAreThoseOfAHostWithoutAShop(): void
    {
        self::assertInstanceOf(NoCatalogueSamples::class, $this->samples());
    }

    protected function samples(): CatalogueSamples
    {
        $samples = self::getContainer()->get('test.'.CatalogueSamples::class);
        self::assertInstanceOf(CatalogueSamples::class, $samples);

        return $samples;
    }

    protected function hostHasAShop(): bool
    {
        return false;
    }

    protected function givenRecords(PickedRecord $kind, string $olderTitle, string $newerTitle): array
    {
        throw new \LogicException('A Symfony application has no shop to write a '.$kind->value.' in.');
    }

    protected function twoLocales(): array
    {
        return ['fr_FR', 'en_US'];
    }
}
