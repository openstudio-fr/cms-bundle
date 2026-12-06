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

namespace App\Tests\Front;

use OpenStudio\CmsBundle\Front\EditButtonLinks;
use OpenStudio\CmsBundle\Locale\EditedLocale;
use OpenStudio\CmsBundle\Symfony\Front\SymfonyEditButtonLinks;
use OpenStudio\CmsBundle\Tests\Contract\Front\EditButtonLinksContract;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Where the edit button leads on a Symfony host: the language is named by its locale, and no item has a document.
 */
final class SymfonyEditButtonLinksTest extends KernelTestCase
{
    use EditButtonLinksContract;

    protected function setUp(): void
    {
        self::bootKernel();
    }

    protected function links(): EditButtonLinks
    {
        $links = self::getContainer()->get('test.'.EditButtonLinks::class);
        self::assertInstanceOf(SymfonyEditButtonLinks::class, $links);

        return $links;
    }

    protected function languageQueryOf(string $locale): array
    {
        return [EditedLocale::PARAMETER => $locale];
    }

    protected function twoLocalesOfTheSite(): array
    {
        return ['fr_FR', 'en_US'];
    }
}
